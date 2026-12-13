
<?php

// ============================================
// CAREER ACADEMY - Initialization
// ============================================

require_once __DIR__ . '/academy_generator.php';

// ============================================
// CAREER ACADEMY - Apply New Players
// ============================================

function applyCareerYouthAcademy(
    mysqli $con,
    int $nextSeason
): array {

    // ============================================
    // ACADEMY - Find Active Career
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
            'generated' => 0,
            'emergency' => 0
        ];
    }

    $careerId = (int)$career['id'];
    $teamId = (int)$career['team_id'];

    // ============================================
    // ACADEMY - Check Squad Size
    // ============================================

    $result = $con->execute_query("
        SELECT COUNT(*) AS total
        FROM players AS p
        JOIN career_players AS cp
            ON cp.player_id = p.id
        WHERE p.team_id = ?
    ", [$teamId]);

    $currentCount = (int)$result
        ->fetch_assoc()['total'];

    $result->free();

    if ($currentCount > 35) {
        throw new RuntimeException(
            'Career squad exceeds 35 players.'
        );
    }

    // ============================================
    // ACADEMY - Calculate New Player Count
    // ============================================

    // Normal intake: 0 to 5 players.
    $normalCount = min(
        random_int(0, 5),
        35 - $currentCount
    );

    // Emergency intake fills the squad to
    // at least 20 players when necessary.
    $minimumRequired = max(
        0,
        20 - $currentCount
    );

    $totalToGenerate = max(
        $normalCount,
        $minimumRequired
    );

    $emergencyCount = max(
        0,
        $totalToGenerate - $normalCount
    );

    // ============================================
    // ACADEMY - Generate and Save Players
    // ============================================

    for ($i = 0; $i < $totalToGenerate; $i++) {

        $player = generateAcademyPlayer();

        // ============================================
        // ACADEMY - Create Player
        // ============================================

        $con->execute_query("
            INSERT INTO players (
                name,
                age,
                position,
                team_id,
                matches,
                goals,
                assists,
                rating
            )
            VALUES (?, ?, ?, ?, 0, 0, 0, 0)
        ", [
            $player['name'],
            $player['age'],
            $player['position'],
            $teamId
        ]);

        $playerId = (int)$con->insert_id;

        // ============================================
        // ACADEMY - Create Career Attributes
        // ============================================

        $con->execute_query("
            INSERT INTO career_players (
                player_id,
                nationality,
                power,
                development_factor,
                annual_salary,
                contract_years
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ", [
            $playerId,
            $player['nationality'],
            $player['power'],
            $player['development_factor'],
            $player['annual_salary'],
            $player['contract_years']
        ]);

        // ============================================
        // ACADEMY - Save Arrival History
        // ============================================

        $con->execute_query("
            INSERT INTO career_academy_arrivals (
                career_id,
                player_id,
                season,
                player_name,
                nationality,
                age,
                position,
                power,
                annual_salary,
                contract_years
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $careerId,
            $playerId,
            $nextSeason,
            $player['name'],
            $player['nationality'],
            $player['age'],
            $player['position'],
            $player['power'],
            $player['annual_salary'],
            $player['contract_years']
        ]);
    }

    return [
        'generated' => $totalToGenerate,
        'emergency' => $emergencyCount
    ];
}
