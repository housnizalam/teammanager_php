
<?php

// ============================================
// YOUTH ACADEMY - Initialization
// ============================================

require_once __DIR__ . '/name_generator.php';
require_once __DIR__ . '/salary.php';

// ============================================
// YOUTH ACADEMY - Generate Player Position
// ============================================

function generateAcademyPosition(): string
{
    $weights = [
        'GK'  => 10,
        'CB'  => 18,
        'RB'  => 7,
        'LB'  => 7,
        'CDM' => 10,
        'CM'  => 18,
        'CAM' => 8,
        'RW'  => 6,
        'LW'  => 6,
        'ST'  => 10
    ];

    $roll = random_int(1, array_sum($weights));

    foreach ($weights as $position => $weight) {
        $roll -= $weight;

        if ($roll <= 0) {
            return $position;
        }
    }

    throw new RuntimeException(
        'Academy position generation failed.'
    );
}

// ============================================
// YOUTH ACADEMY - Generate Player Data
// ============================================

function generateAcademyPlayer(): array
{
    $identity = generateCareerPlayerIdentity();

    $age = random_int(15, 20);
    $power = random_int(50, 70);
    $developmentFactor = random_int(1, 6);
    $contractYears = random_int(3, 7);

    // Academy players receive 50% of
    // the salary expected for their power.
    $expectedSalary = calculateExpectedSalary($power);

    $annualSalary = (int) round(
        $expectedSalary * 0.5
    );

    return [
        'name' => $identity['name'],
        'nationality' => $identity['nationality'],
        'age' => $age,
        'position' => generateAcademyPosition(),
        'power' => $power,
        'development_factor' => $developmentFactor,
        'annual_salary' => $annualSalary,
        'contract_years' => $contractYears
    ];
}
