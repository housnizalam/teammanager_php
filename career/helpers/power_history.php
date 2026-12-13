
<?php

// ============================================
// CAREER POWER HISTORY - Load Player History
// ============================================

function loadCareerPowerHistory(
    mysqli $con,
    int $playerId,
    int $teamId
): ?array {

    // Check whether the player belongs
    // to the active Career team.

    $result = $con->execute_query("
        SELECT c.id AS career_id
        FROM career_players AS cp
        JOIN players AS p
            ON p.id = cp.player_id
        JOIN career AS c
            ON c.team_id = p.team_id
        WHERE cp.player_id = ?
          AND p.team_id = ?
          AND c.status = 'active'
        LIMIT 1
    ", [$playerId, $teamId]);

    $career = $result->fetch_assoc();
    $result->free();

    if (!$career) {
        return null;
    }

    // ============================================
    // CAREER POWER HISTORY - Season Records
    // ============================================

    $result = $con->execute_query("
        SELECT
            season,
            old_power,
            new_power
        FROM career_player_development
        WHERE career_id = ?
          AND player_id = ?
        ORDER BY season ASC
    ", [
        (int)$career['career_id'],
        $playerId
    ]);

    $history = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();

    return $history;
}
