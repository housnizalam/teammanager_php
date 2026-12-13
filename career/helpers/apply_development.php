
<?php

// ============================================
// CAREER DEVELOPMENT - Initialization
// ============================================

require_once __DIR__ . '/player_development.php';

// ============================================
// CAREER DEVELOPMENT - Apply Season Changes
// ============================================

function applyCareerDevelopment(
    mysqli $con,
    int $season
): int {

    // ============================================
    // DEVELOPMENT - Find Active Career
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

    // No active Career Mode:
    // do not modify any regular players.
    if (!$career) {
        return 0;
    }

    $careerId = (int)$career['id'];
    $teamId = (int)$career['team_id'];

    // ============================================
    // DEVELOPMENT - Load Career Squad
    // ============================================

    $result = $con->execute_query("
        SELECT
            p.id,
            p.name,
            p.age,
            cp.power,
            cp.development_factor
        FROM players AS p
        JOIN career_players AS cp
            ON cp.player_id = p.id
        WHERE p.team_id = ?
        ORDER BY p.id
        FOR UPDATE
    ", [$teamId]);

    $players = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();

    $processed = 0;

    // ============================================
    // DEVELOPMENT - Process Each Player
    // ============================================

    foreach ($players as $player) {

        $playerId = (int)$player['id'];
        $oldAge = (int)$player['age'];
        $oldPower = (int)$player['power'];

        $development = developCareerPlayer(
            $oldPower,
            $oldAge,
            (int)$player['development_factor']
        );

        $newAge = (int)$development['new_age'];
        $newPower = (int)$development['new_power'];
        $powerChange = (int)$development['change'];

        // ============================================
        // DEVELOPMENT - Save Season History
        // ============================================

        $con->execute_query("
            INSERT INTO career_player_development (
                career_id,
                player_id,
                season,
                player_name,
                old_age,
                new_age,
                old_power,
                new_power,
                power_change,
                development_area
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $careerId,
            $playerId,
            $season,
            $player['name'],
            $oldAge,
            $newAge,
            $oldPower,
            $newPower,
            $powerChange,
            $development['development_area']
        ]);

        // ============================================
        // DEVELOPMENT - Update Current Player
        // ============================================

        $con->execute_query("
            UPDATE players
            SET age = ?
            WHERE id = ?
              AND team_id = ?
        ", [
            $newAge,
            $playerId,
            $teamId
        ]);

        if ($con->affected_rows !== 1) {
            throw new RuntimeException(
                'Unable to update Career player age.'
            );
        }

        $con->execute_query("
            UPDATE career_players
            SET power = ?
            WHERE player_id = ?
        ", [
            $newPower,
            $playerId
        ]);

        $processed++;
    }

    return $processed;
}
