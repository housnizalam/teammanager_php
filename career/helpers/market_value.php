
<?php

// ============================================
// CAREER MARKET VALUE - Initialization
// ============================================

require_once __DIR__ . '/salary.php';

// ============================================
// CAREER MARKET VALUE - Calculate Player Value
// ============================================

function calculateMarketValue(
    int $power,
    int $age,
    int $contractYears
): ?int {

    // ============================================
    // MARKET VALUE - Transfer Eligibility
    // ============================================

    // Players with more than 5 contract years
    // remaining cannot be sold.
    if ($contractYears < 1 || $contractYears > 5) {
        return null;
    }

    // ============================================
    // MARKET VALUE - Expected Salary
    // ============================================

    $expectedSalary = calculateExpectedSalary($power);

    // ============================================
    // MARKET VALUE - Age Adjustment
    // ============================================

    // At age 23: value = expected salary * 10.
    // Each year younger adds half an annual salary.
    // Each year older subtracts half an annual salary.
    $ageMultiplier = max(
        0,
        10 + (23 - $age) / 2
    );

    $baseValue = $expectedSalary * $ageMultiplier;

    // ============================================
    // MARKET VALUE - Contract Adjustment
    // ============================================

    $contractMultiplier = match ($contractYears) {
        1 => 0.50,
        2 => 0.70,
        default => 1.00
    };

    return (int)round(
        $baseValue * $contractMultiplier
    );
}

// ============================================
// CAREER MARKET VALUE - Generate Transfer Offer
// ============================================

function generateTransferOffer(int $marketValue): int
{
    // Random multiplier between 0.75 and 1.25,
    // with increments of 0.01.
    $percentage = random_int(75, 125);

    return (int)round(
        $marketValue * $percentage / 100
    );
}
