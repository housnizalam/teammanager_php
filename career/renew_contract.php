
<?php

// ============================================
// CAREER CONTRACT - Initialization
// ============================================

session_start();

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/helpers/satisfaction.php';

header('Content-Type: application/json; charset=utf-8');

function contractResponse(int $code, array $data): never
{
    http_response_code($code);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

// ============================================
// CAREER CONTRACT - Money Helpers
// Use integer cents to avoid floating-point
// errors when increasing offers by 20%.
// ============================================

function contractToCents(string $amount): int
{
    if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $amount)) {
        throw new RuntimeException('Invalid salary amount.');
    }

    $parts = explode('.', $amount);

    $euros = (int)$parts[0];
    $cents = (int)str_pad($parts[1] ?? '0', 2, '0');

    return $euros * 100 + $cents;
}

function contractFromCents(int $cents): string
{
    return intdiv($cents, 100)
        . '.'
        . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

// ============================================
// CAREER CONTRACT - Request Validation
// ============================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    contractResponse(405, ['message' => 'Method not allowed.']);
}

try {
    $data = json_decode(
        file_get_contents('php://input'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $e) {
    contractResponse(400, ['message' => 'Invalid JSON.']);
}

if (!is_array($data)) {
    contractResponse(400, ['message' => 'Invalid request.']);
}

$token = $data['csrf_token'] ?? null;
$expectedToken = $_SESSION['career_contract_csrf'] ?? null;

if (
    !is_string($token) ||
    !is_string($expectedToken) ||
    !hash_equals($expectedToken, $token)
) {
    contractResponse(403, ['message' => 'Invalid security token.']);
}

$playerId = filter_var(
    $data['player_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($playerId === false) {
    contractResponse(422, ['message' => 'Invalid player ID.']);
}

// ============================================
// CAREER CONTRACT - Negotiation Transaction
// ============================================

try {
    $con->begin_transaction();

    // ============================================
    // CONTRACT - Verify Season Phase
    // ============================================

    $result = $con->query("
        SELECT current_season, phase
        FROM season_control
        WHERE id = 1
        FOR UPDATE
    ");

    $seasonState = $result->fetch_assoc();
    $result->free();

    if (!$seasonState || $seasonState['phase'] !== 'preparation') {
        throw new RuntimeException(
            'Negotiations are allowed only during Season Preparation.'
        );
    }

    $season = (int)$seasonState['current_season'];

    // ============================================
    // CONTRACT - Load Career Player
    // ============================================

    $result = $con->execute_query("
        SELECT
            p.age,
            cp.power,
            cp.annual_salary,
            cp.contract_years,
            c.last_season_points
        FROM career AS c
        JOIN players AS p
            ON p.team_id = c.team_id
        JOIN career_players AS cp
            ON cp.player_id = p.id
        WHERE c.status = 'active'
          AND p.id = ?
        FOR UPDATE
    ", [$playerId]);

    $player = $result->fetch_assoc();
    $result->free();

    if (!$player) {
        throw new RuntimeException('Career player not found.');
    }

    $remainingYears = (int)$player['contract_years'];
    $age = (int)$player['age'];

    if ($remainingYears < 1 || $remainingYears > 2) {
        throw new RuntimeException(
            'Renewal requires one or two contract years remaining.'
        );
    }

    // Renewal is forbidden if the current
    // contract expires after age 35.
    if ($age + $remainingYears > 35) {
        throw new RuntimeException(
            'Player is not eligible for contract renewal.'
        );
    }

    // ============================================
    // CONTRACT - Previous Attempts
    // ============================================

    $result = $con->execute_query("
        SELECT attempts, last_offered_salary
        FROM career_contract_negotiations
        WHERE player_id = ? AND season = ?
        FOR UPDATE
    ", [$playerId, $season]);

    $negotiation = $result->fetch_assoc();
    $result->free();

    $attempts = (int)($negotiation['attempts'] ?? 0);

    if ($attempts >= 5) {
        throw new RuntimeException(
            'Maximum renewal attempts reached for this season.'
        );
    }

    // ============================================
    // CONTRACT - Determine Offer
    // ============================================

    if ($attempts === 0) {

        // The user freely chooses the first offer.
        $submittedSalary = $data['offered_salary'] ?? null;

        if (!is_string($submittedSalary)) {
            throw new RuntimeException(
                'The first offer requires a salary amount.'
            );
        }

        $offeredCents = contractToCents($submittedSalary);

    } else {

        // Later offers are exactly 20% higher
        // than the previous rejected offer.
        $previousCents = contractToCents(
            (string)$negotiation['last_offered_salary']
        );

        $offeredCents = intdiv(
            $previousCents * 120 + 50,
            100
        );
    }

    if ($offeredCents > 999999999999999) {
        throw new RuntimeException('Salary exceeds the allowed storage range.');
    }

    $offeredSalary = contractFromCents($offeredCents);

    // ============================================
    // CONTRACT - Satisfaction and Decision
    // ============================================

    $teamStrength = min(
        100,
        max(0, (int)$player['last_season_points'])
    );

    $satisfaction = calculatePlayerSatisfaction(
        (int)$player['power'],
        $teamStrength,
        (float)$offeredSalary
    );

    $accepted = random_int(1, 100) <= $satisfaction * 10;

    $attempts++;

    // ============================================
    // CONTRACT - Save Negotiation Result
    // ============================================

    $con->execute_query("
        INSERT INTO career_contract_negotiations
            (player_id, season, attempts, last_offered_salary)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            attempts = VALUES(attempts),
            last_offered_salary = VALUES(last_offered_salary)
    ", [
        $playerId,
        $season,
        $attempts,
        $offeredSalary
    ]);

    $response = [
        'success' => true,
        'accepted' => $accepted,
        'attempts' => $attempts,
        'offered_salary' => $offeredSalary,
        'satisfaction' => $satisfaction
    ];

    // ============================================
    // CONTRACT - Apply Accepted Renewal
    // ============================================

    if ($accepted) {
        $extensionYears = random_int(3, 7);
        $newContractYears = $remainingYears + $extensionYears;

        $con->execute_query("
            UPDATE career_players
            SET annual_salary = ?,
                contract_years = ?
            WHERE player_id = ?
        ", [
            $offeredSalary,
            $newContractYears,
            $playerId
        ]);

        $response['contract_years'] = $newContractYears;
    }

    $con->commit();

    contractResponse(200, $response);

} catch (Throwable $e) {
    $con->rollback();

    error_log('Career contract negotiation: ' . $e->getMessage());

    contractResponse(
        $e instanceof RuntimeException ? 422 : 500,
        [
            'success' => false,
            'message' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Contract negotiation failed.'
        ]
    );
} finally {
    $con->close();
}
