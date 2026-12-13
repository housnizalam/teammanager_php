
<?php

// ============================================
// CAREER FINANCE - Configuration
// ============================================

const CAREER_BASE_REVENUE = 20_000_000;
const CAREER_REVENUE_PER_POINT = 3_000_000;

// ============================================
// CAREER FINANCE - Season Revenue
// ============================================

function calculateCareerRevenue(int $points): int
{
    return CAREER_BASE_REVENUE
        + max(0, $points) * CAREER_REVENUE_PER_POINT;
}

// ============================================
// CAREER FINANCE - Total Annual Salaries
// ============================================

function getCareerTotalSalaries(
    mysqli $con,
    int $teamId
): float {
    $result = $con->execute_query(
        "SELECT COALESCE(SUM(cp.annual_salary), 0)
            AS total_salaries
         FROM career_players AS cp
         JOIN players AS p
           ON p.id = cp.player_id
         WHERE p.team_id = ?",
        [$teamId]
    );

    $row = $result->fetch_assoc();
    $result->free();

    return (float)$row['total_salaries'];
}

// ============================================
// CAREER FINANCE - Budget Evaluation
// ============================================

function evaluateCareerBudget(
    float $balance,
    float $totalSalaries
): array {
    $remaining = $balance - $totalSalaries;

    return [
        'balance' => $balance,
        'total_salaries' => $totalSalaries,
        'remaining' => $remaining,
        'can_start' => $remaining >= 0
    ];
}
