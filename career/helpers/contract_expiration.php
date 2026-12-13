
<?php

// ============================================
// CAREER CONTRACT EXPIRATION - Initialization
// ============================================

// This helper runs inside the existing
// End Season database transaction.

// ============================================
// CAREER CONTRACT EXPIRATION - Process Contracts
// ============================================

function applyCareerContractExpiration(
    mysqli $con,
    int $season
): array {

    // ============================================
    // CONTRACT EXPIRATION - Active Career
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
        return [
            'extended' => 0,
            'departed' => 0
        ];
    }

    $careerId = (int)$career['id'];
    $teamId = (int)$career['team_id'];

    // ============================================
    // CONTRACT EXPIRATION - Load Career Players
    // ============================================

    $result = $con->execute_query("
        SELECT
            p.id,
            p.name,
            p.age,
            p.position,
            cp.power,
            cp.contract_years
        FROM players AS p
        JOIN career_players AS cp
            ON cp.player_id = p.id
        WHERE p.team_id = ?
        ORDER BY p.id
        FOR UPDATE
    ", [$teamId]);

    $players = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();

    $updated = 0;
    $departed = 0;

    // ============================================
    // CONTRACT EXPIRATION - Process Each Player
    // ============================================

    foreach ($players as $player) {

        $playerId = (int)$player['id'];
        $remainingYears = (int)$player['contract_years'];

        if ($remainingYears < 1) {
            throw new RuntimeException(
                'Invalid player contract duration.'
            );
        }

        // ============================================
        // CONTRACT EXPIRATION - Active Contract
        // ============================================

        if ($remainingYears > 1) {

            $con->execute_query("
                UPDATE career_players
                SET contract_years = contract_years - 1
                WHERE player_id = ?
                  AND contract_years > 1
            ", [$playerId]);

            if ($con->affected_rows !== 1) {
                throw new RuntimeException(
                    'Unable to update player contract.'
                );
            }

            $updated++;
            continue;
        }

        // ============================================
        // CONTRACT EXPIRATION - Save Departure
        // ============================================

        // Save the player's age and power after
        // the annual development process.

        $con->execute_query("
            INSERT INTO career_player_departures (
                career_id,
                player_id,
                season,
                player_name,
                age,
                position,
                power,
                reason
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, 'contract_expired')
        ", [
            $careerId,
            $playerId,
            $season,
            $player['name'],
            (int)$player['age'],
            $player['position'],
            (int)$player['power']
        ]);

        // ============================================
        // CONTRACT EXPIRATION - Remove Player
        // ============================================

        // Only delete players belonging to
        // the currently active Career team.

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
                'Unable to remove expired Career player.'
            );
        }

        // Related career contracts and offers
        // are removed through ON DELETE CASCADE.
        // Historical development and departure
        // records remain available.

        $departed++;
    }

    return [
        'extended' => $updated,
        'departed' => $departed
    ];
}
