
<?php

// ============================================
// CAREER TRANSFER - Initialization
// ============================================

session_start();

require_once __DIR__ . '/../helpers/db.php';

header('Content-Type: application/json; charset=utf-8');

// ============================================
// CAREER TRANSFER - JSON Response
// ============================================

function transferDecisionResponse(
    int $status,
    array $data
): never {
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
    transferDecisionResponse(405, [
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
    transferDecisionResponse(400, [
        'success' => false,
        'message' => 'Invalid request data.'
    ]);
}

if (!is_array($data)) {
    transferDecisionResponse(400, [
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
    transferDecisionResponse(403, [
        'success' => false,
        'message' => 'Invalid security token.'
    ]);
}

$offerId = filter_var(
    $data['offer_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$decision = $data['decision'] ?? null;

if (
    $offerId === false ||
    $offerId === null ||
    !in_array($decision, ['accept', 'reject'], true)
) {
    transferDecisionResponse(422, [
        'success' => false,
        'message' => 'Invalid transfer decision.'
    ]);
}

// ============================================
// CAREER TRANSFER - Process Decision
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
            'Transfers are allowed only during Season Preparation.'
        );
    }

    $season = (int)$seasonState['current_season'];

    // ============================================
    // TRANSFER - Lock Active Career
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
        throw new RuntimeException(
            'No active career found.'
        );
    }

    $careerId = (int)$career['id'];
    $teamId = (int)$career['team_id'];

    // ============================================
    // TRANSFER - Load Pending Offer
    // ============================================

    $result = $con->execute_query("
        SELECT
            o.id,
            o.player_id,
            o.offered_amount,
            o.status,
            cp.contract_years,
            p.name AS player_name
        FROM career_transfer_offers AS o
        JOIN career_players AS cp
            ON cp.player_id = o.player_id
        JOIN players AS p
            ON p.id = cp.player_id
        WHERE o.id = ?
          AND o.season = ?
          AND p.team_id = ?
        FOR UPDATE
    ", [
        $offerId,
        $season,
        $teamId
    ]);

    $offer = $result->fetch_assoc();
    $result->free();

    if (!$offer) {
        throw new RuntimeException(
            'Transfer offer not found.'
        );
    }

    if ($offer['status'] !== 'pending') {
        throw new RuntimeException(
            'This transfer offer is already closed.'
        );
    }

    $playerId = (int)$offer['player_id'];
    $offeredAmount = $offer['offered_amount'];

    // ============================================
    // TRANSFER - Reject Offer
    // ============================================

    if ($decision === 'reject') {

        $con->execute_query("
            UPDATE career_transfer_offers
            SET status = 'rejected'
            WHERE id = ?
              AND status = 'pending'
        ", [$offerId]);

        if ($con->affected_rows !== 1) {
            throw new RuntimeException(
                'Unable to reject this offer.'
            );
        }

        $response = [
            'success' => true,
            'decision' => 'rejected',
            'message' => 'Transfer offer rejected.'
        ];
    } else {

        // ============================================
        // TRANSFER - Minimum Squad Size
        // ============================================

        $result = $con->execute_query("
            SELECT COUNT(*) AS player_count
            FROM players
            WHERE team_id = ?
        ", [$teamId]);

        // ============================================
        // TRANSFER - Revalidate Contract Eligibility
        // ============================================

        // The contract may have changed after
        // the transfer offer was generated.

        $contractYears = (int)$offer['contract_years'];

        if ($contractYears < 1 || $contractYears > 5) {
            throw new RuntimeException(
                'This player is no longer eligible for transfer.'
            );
        }

        $playerCount = (int)$result
            ->fetch_assoc()['player_count'];

        $result->free();

        if ($playerCount <= 20) {
            throw new RuntimeException(
                'A transfer must leave at least 20 players in the squad.'
            );
        }

        // ============================================
        // TRANSFER - Delete Sold Player
        // ============================================

        // career_players and transfer offers
        // are removed through ON DELETE CASCADE.

        $con->execute_query("
            DELETE FROM players
            WHERE id = ?
              AND team_id = ?
        ", [
            $playerId,
            $teamId
        ]);

        if ($con->affected_rows !== 1) {
            throw new RuntimeException(
                'Player could not be transferred.'
            );
        }

        // ============================================
        // TRANSFER - Credit Club Balance
        // ============================================

        // Keep the DECIMAL amount as a database value.
        // Do not convert money to floating point.

        $con->execute_query("
            UPDATE career
            SET balance = balance + ?
            WHERE id = ?
              AND status = 'active'
        ", [
            $offeredAmount,
            $careerId
        ]);

        if ($con->affected_rows !== 1) {
            throw new RuntimeException(
                'Club balance could not be updated.'
            );
        }

        $response = [
            'success' => true,
            'decision' => 'accepted',
            'player_name' => $offer['player_name'],
            'received_amount' => $offeredAmount,
            'message' => 'Player sold successfully.'
        ];
    }

    // ============================================
    // TRANSFER - Commit Decision
    // ============================================

    $con->commit();

    transferDecisionResponse(200, $response);
} catch (Throwable $e) {

    $con->rollback();

    error_log(
        'Career transfer decision failed: '
            . $e->getMessage()
    );

    transferDecisionResponse(
        $e instanceof RuntimeException ? 422 : 500,
        [
            'success' => false,
            'message' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Transfer decision failed.'
        ]
    );
} finally {
    $con->close();
}
