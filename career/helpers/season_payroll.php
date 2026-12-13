
<?php

// ============================================
// CAREER PAYROLL - Initialization
// ============================================

// This helper must be called inside the same
// database transaction that starts the season.

// ============================================
// CAREER PAYROLL - Apply Season Salaries
// ============================================

function applyCareerSeasonPayroll(mysqli $con): array
{
    // ============================================
    // CAREER PAYROLL - Lock Active Career
    // ============================================

    $result = $con->query("
        SELECT id, team_id, balance
        FROM career
        WHERE status = 'active'
        LIMIT 1
        FOR UPDATE
    ");

    $career = $result->fetch_assoc();
    $result->free();

    // Normal Team Manager seasons do not
    // require career payroll.
    if (!$career) {
        return [
            'career_active' => false,
            'payroll' => '0.00'
        ];
    }

    $careerId = (int)$career['id'];
    $teamId = (int)$career['team_id'];

    // ============================================
    // CAREER PAYROLL - Squad and Salary Summary
    // ============================================

    $result = $con->execute_query("
        SELECT
            COUNT(*) AS player_count,
            COALESCE(
                SUM(cp.annual_salary),
                0
            ) AS total_salaries
        FROM players AS p
        JOIN career_players AS cp
            ON cp.player_id = p.id
        WHERE p.team_id = ?
    ", [$teamId]);

    $summary = $result->fetch_assoc();
    $result->free();

    $playerCount = (int)$summary['player_count'];
    $totalSalaries = (string)$summary['total_salaries'];

    // ============================================
    // CAREER PAYROLL - Squad Validation
    // ============================================

    if ($playerCount < 20 || $playerCount > 35) {
        throw new RuntimeException(
            'Career squad must contain between 20 and 35 players.'
        );
    }

    // ============================================
    // CAREER PAYROLL - Atomic Balance Deduction
    // ============================================

    // The database compares DECIMAL values,
    // avoiding PHP floating-point calculations.

    $con->execute_query("
        UPDATE career
        SET balance = balance - ?
        WHERE id = ?
          AND status = 'active'
          AND balance >= ?
    ", [
        $totalSalaries,
        $careerId,
        $totalSalaries
    ]);

    if ($con->affected_rows !== 1) {
        throw new RuntimeException(
            'Insufficient balance to pay annual salaries.'
        );
    }

    return [
        'career_active' => true,
        'player_count' => $playerCount,
        'payroll' => $totalSalaries
    ];
}
