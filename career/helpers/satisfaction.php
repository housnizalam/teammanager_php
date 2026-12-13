
<?php

// ============================================
// CAREER SATISFACTION - Initialization
// ============================================

require_once __DIR__ . '/salary.php';

// ============================================
// CAREER SATISFACTION - Configuration
// ============================================

const CAREER_BASE_SATISFACTION = 8;
const CAREER_MIN_SATISFACTION = 0;
const CAREER_MAX_SATISFACTION = 10;

// ============================================
// CAREER SATISFACTION - Player Efficiency
// ============================================

function calculatePlayerEfficiency(int $power): int
{
    return ($power - 50) * 2;
}

// ============================================
// CAREER SATISFACTION - Calculate Satisfaction
// ============================================

function calculatePlayerSatisfaction(
    int $power,
    int $teamStrength,
    float $offeredSalary
): int {

    // ============================================
    // SATISFACTION - Team Strength Effect
    // ============================================

    $playerEfficiency = calculatePlayerEfficiency($power);

    $teamDifference = $playerEfficiency - $teamStrength;

    // PHP integer conversion truncates toward zero.
    $teamEffect = -(int)($teamDifference / 10);

    // ============================================
    // SATISFACTION - Salary Effect
    // ============================================

    $expectedSalary = calculateExpectedSalary($power);

    $salaryDifferencePercent = (
        ($offeredSalary - $expectedSalary)
        / $expectedSalary
    ) * 100;

    $salaryEffect = (int)($salaryDifferencePercent / 10);

    // ============================================
    // SATISFACTION - Final Result
    // ============================================

    $satisfaction = CAREER_BASE_SATISFACTION
        + $teamEffect
        + $salaryEffect;

    return max(
        CAREER_MIN_SATISFACTION,
        min(CAREER_MAX_SATISFACTION, $satisfaction)
    );
}
