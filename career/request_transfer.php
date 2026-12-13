
<?php

// ============================================
// CAREER TRANSFER - Initialization
// ============================================

session_start();

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/helpers/market_value.php';

header('Content-Type: application/json; charset=utf-8');

// ============================================
// CAREER TRANSFER - JSON Response
// ============================================

function transferResponse(int $status, array $data): never
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_THROW_ON_ERROR
    );

    exit;
}

// ============================================
// CAREER TRANSFER - Request Validation
// ============================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    transferResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

try {
    $data = json_decode(
        file_get_contents('php://input'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $e) {
    transferResponse(400, [
        'success' => false,
        'message' => 'Invalid request data.'
    ]);
}

if (!is_array($data)) {
    transferResponse(400, [
        'success' => false,
        'message' => 'Invalid request.'
    ]);
}

// ============================================
// CAREER TRANSFER - CSRF Protection
// ============================================

$token = $data['csrf_token'] ?? null;
$expectedToken = $_SESSION['career_transfer_csrf'] ?? null;

if (
    !is_string($token) ||
    !is_string($expectedToken) ||
    !hash_equals($expectedToken, $token)
) {
    transferResponse(403, [
        'success' => false,
        'message' => 'Invalid security token.'
    ]);
}

$playerId = filter_var(
    $data['player_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$playerId) {
    transferResponse(422, [
        'success' => false,
        'message' => 'Invalid player ID.'
    ]);
}

// ============================================
// CAREER TRANSFER - Generate Offer
// ============================================

try {
    $con->begin_transaction();

    // ============================================
    // TRANSFER - Lock Season State
    // ============================================

    $result = $con->query("
        SELECT current_season, phase
        FROM season_control
        WHERE id = 1
        FOR UPDATE
    ");

    $seasonState = $result->fetch_assoc();
    $result->free();

    if (
        !$seasonState ||
        $seasonState['phase'] !== 'preparation'
    ) {
        throw new RuntimeException(
            'Transfers are only available during Season Preparation.'
        );
    }

    $season = (int)$seasonState['current_season'];

    // ============================================
    // TRANSFER - Load Active Career
    // ============================================

    $result = $con->query("
        SELECT id, team_id
        FROM career
        WHERE status = 'active'
        LIMIT 1
        FOR UPDATE
    ");

    $career = $result->fetch_assoc();
    $result->free();

    if (!$career) {
        throw new RuntimeException('No active career found.');
    }

    $teamId = (int)$career['team_id'];

    // ============================================
    // TRANSFER - Load Player
    // ============================================

    $result = $con->execute_query("
        SELECT
            p.id,
            p.name,
            p.age,
            cp.power,
            cp.contract_years
        FROM players AS p
        JOIN career_players AS cp
            ON cp.player_id = p.id
        WHERE p.id = ?
          AND p.team_id = ?
        FOR UPDATE
    ", [
        $playerId,
        $teamId
    ]);

    $player = $result->fetch_assoc();
    $result->free();

    if (!$player) {
        throw new RuntimeException(
            'Player does not belong to the active career.'
        );
    }

    // ============================================
    // TRANSFER - Contract Eligibility
    // ============================================

    $contractYears = (int)$player['contract_years'];

    if ($contractYears < 1 || $contractYears > 5) {
        throw new RuntimeException(
            'The player cannot be sold with this contract duration.'
        );
    }

    // ============================================
    // TRANSFER - Minimum Squad Size
    // ============================================

    $result = $con->execute_query("
        SELECT COUNT(*) AS player_count
        FROM players
        WHERE team_id = ?
    ", [$teamId]);

    $playerCount = (int)$result
        ->fetch_assoc()['player_count'];

    $result->free();

    if ($playerCount <= 20) {
        throw new RuntimeException(
            'At least 20 players must remain in the squad.'
        );
    }

    // ============================================
    // TRANSFER - One Offer Per Season
    // ============================================

    $result = $con->execute_query("
        SELECT id
        FROM career_transfer_offers
        WHERE player_id = ?
          AND season = ?
    ", [
        $playerId,
        $season
    ]);

    $existingOffer = $result->fetch_assoc();
    $result->free();

    if ($existingOffer) {
        throw new RuntimeException(
            'A transfer offer has already been generated for this player this season.'
        );
    }

    // ============================================
    // TRANSFER - Market Value and Random Offer
    // ============================================

    $marketValue = calculateMarketValue(
        (int)$player['power'],
        (int)$player['age'],
        $contractYears
    );

    if ($marketValue === null) {
        throw new RuntimeException(
            'Player is not eligible for transfer.'
        );
    }

    $offeredAmount = generateTransferOffer($marketValue);

    // ============================================
    // TRANSFER - Save Offer
    // ============================================

    $con->execute_query("
        INSERT INTO career_transfer_offers
            (player_id, season, market_value,
             offered_amount, status)
        VALUES (?, ?, ?, ?, 'pending')
    ", [
        $playerId,
        $season,
        $marketValue,
        $offeredAmount
    ]);

    $offerId = $con->insert_id;

    $con->commit();

    transferResponse(200, [
        'success' => true,
        'offer_id' => $offerId,
        'player_id' => $playerId,
        'player_name' => $player['name'],
        'market_value' => $marketValue,
        'offered_amount' => $offeredAmount,
        'status' => 'pending'
    ]);

} catch (Throwable $e) {

    $con->rollback();

    error_log(
        'Career transfer request failed: '
        . $e->getMessage()
    );

    transferResponse(
        $e instanceof RuntimeException ? 422 : 500,
        [
            'success' => false,
            'message' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Transfer request failed.'
        ]
    );

} finally {
    $con->close();
}
