
<?php

// ============================================
// CAREER TESTS - Initialization
// ============================================

require_once __DIR__ . '/../helpers/salary.php';
require_once __DIR__ . '/../helpers/finance.php';
require_once __DIR__ . '/../helpers/market_value.php';
require_once __DIR__ . '/../helpers/satisfaction.php';
require_once __DIR__ . '/../helpers/player_development.php';

// ============================================
// CAREER TESTS - Assertion Helper
// ============================================

function checkCareerTest(
    string $name,
    mixed $actual,
    mixed $expected
): void {

    if ($actual !== $expected) {
        throw new RuntimeException(
            "FAILED: $name | Expected: "
            . var_export($expected, true)
            . " | Actual: "
            . var_export($actual, true)
        );
    }

    echo "[PASS] $name" . PHP_EOL;
}

// ============================================
// CAREER TESTS - Salary
// ============================================

checkCareerTest(
    'Salary Calculation',
    calculateExpectedSalary(50),
    100000
);

// ============================================
// CAREER TESTS - Market Value
// ============================================

checkCareerTest(
    'Market Value',
    calculateMarketValue(50, 23, 3),
    1000000
);

checkCareerTest(
    'Transfer Contract Restriction',
    calculateMarketValue(50, 23, 6),
    null
);

// ============================================
// CAREER TESTS - Satisfaction
// ============================================

checkCareerTest(
    'Player Satisfaction',
    calculatePlayerSatisfaction(50, 0, 100000),
    8
);

// ============================================
// CAREER TESTS - Revenue
// ============================================

checkCareerTest(
    'Season Revenue',
    calculateCareerRevenue(10),
    50000000
);

// ============================================
// CAREER TESTS - Player Development
// ============================================

checkCareerTest(
    'Young Player Improvement',
    calculateCareerPowerChange(60, 18, 4, 10),
    4
);

checkCareerTest(
    'Young Player No Improvement',
    calculateCareerPowerChange(60, 18, 4, 1),
    0
);

echo PHP_EOL . "All Career tests passed." . PHP_EOL;
