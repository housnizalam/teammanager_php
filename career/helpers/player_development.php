
<?php

// ============================================
// CAREER DEVELOPMENT - Calculate Power Change
// ============================================

function calculateCareerPowerChange(
    int $power,
    int $age,
    int $developmentFactor,
    int $roll
): int {

    if ($developmentFactor < 1 || $developmentFactor > 6) {
        throw new InvalidArgumentException(
            'Development factor must be between 1 and 6.'
        );
    }

    if ($roll < 1 || $roll > 10) {
        throw new InvalidArgumentException(
            'Development roll must be between 1 and 10.'
        );
    }

    $change = 0;

    // ============================================
    // DEVELOPMENT - Age Rules
    // ============================================

    if ($age <= 19) {

        // 80% chance of improvement.
        if ($roll > 2) {
            $change = $developmentFactor;
        }

    } elseif ($age <= 25) {

        // 60% chance of improvement.
        if ($roll > 4) {
            $change = $developmentFactor;
        }

    } elseif ($age <= 30) {

        // 40% chance of improvement.
        if ($roll > 6) {
            $change = $developmentFactor;
        }

    } elseif ($age <= 34) {

        // 20% chance of improvement.
        if ($roll > 8) {
            $change = $developmentFactor;
        }

        // 20% chance of decline.
        if ($roll <= 2) {
            $change = -(7 - $developmentFactor);
        }

    } else {

        // Age 35+: no improvement.
        // 40% chance of decline.
        if ($roll <= 4) {
            $change = -(7 - $developmentFactor);
        }
    }

    // ============================================
    // DEVELOPMENT - High Power Penalties
    // ============================================

    // Penalties depend on the player's power
    // before applying the seasonal change.

    if ($power >= 90) {

        if ($change >= 3) {
            $change -= 3;
        } else {
            $change -= 2;
        }

    } elseif ($power >= 85) {

        if ($change >= 2) {
            $change -= 2;
        } else {
            $change -= 1;
        }

    } elseif ($power >= 80) {

        // This penalty only reduces growth.
        // It must not turn zero growth into decline.
        if ($change > 0) {
            $change = max(0, $change - 1);
        }
    }

    return $change;
}

// ============================================
// CAREER DEVELOPMENT - Development Area
// ============================================

function generateCareerDevelopmentArea(): string
{
    $areas = [
        'Skill',
        'Physical',
        'Focus',
        'Skill + Physical',
        'Skill + Focus',
        'Physical + Focus',
        'Skill + Physical + Focus'
    ];

    return $areas[random_int(0, count($areas) - 1)];
}

// ============================================
// CAREER DEVELOPMENT - Process One Player
// ============================================

function developCareerPlayer(
    int $power,
    int $age,
    int $developmentFactor
): array {

    $roll = random_int(1, 10);

    $change = calculateCareerPowerChange(
        $power,
        $age,
        $developmentFactor,
        $roll
    );

    return [
        'old_power' => $power,
        'new_power' => $power + $change,
        'change' => $change,
        'development_area' => $change > 0
            ? generateCareerDevelopmentArea()
            : null,
        'new_age' => $age + 1
    ];
}
