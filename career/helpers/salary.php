<?php

// ============================================
// CAREER MODE - Expected Annual Salary
// ============================================

function calculateExpectedSalary(int $power): int
{
    $normalizedPower = max(0, $power - 50) / 50;

    $salary = 100000
        + 39900000 * pow($normalizedPower, 3);

    return (int) round($salary);
}