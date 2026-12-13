
<?php

// ============================================
// POWER HISTORY CHART - Prepare Data
// ============================================

$chartPoints = [];

if (!empty($powerHistory)) {

    $first = $powerHistory[0];

    $chartPoints[] = [
        'label' => 'Start',
        'power' => (int)$first['old_power']
    ];

    foreach ($powerHistory as $record) {
        $chartPoints[] = [
            'label' => 'S' . (int)$record['season'],
            'power' => (int)$record['new_power']
        ];
    }
}

?>

<section class="content-card career-power-history">

    <h2>Career Power History</h2>

    <?php if (!$chartPoints): ?>

        <p>No completed Career seasons yet.</p>

    <?php else: ?>

        <?php

        // ============================================
        // POWER HISTORY CHART - Calculate Coordinates
        // ============================================

        $values = array_column($chartPoints, 'power');

        $minimum = min($values) - 5;
        $maximum = max($values) + 5;
        $range = max(1, $maximum - $minimum);

        $left = 65;
        $right = 755;
        $top = 30;
        $bottom = 215;

        $count = count($chartPoints);

        $coordinates = [];

        foreach ($chartPoints as $index => $point) {

            $x = $left + (
                ($right - $left) * $index / max(1, $count - 1)
            );

            $y = $bottom - (
                ($point['power'] - $minimum)
                / $range
                * ($bottom - $top)
            );

            $coordinates[] = [
                'x' => round($x, 2),
                'y' => round($y, 2),
                'label' => $point['label'],
                'power' => $point['power']
            ];
        }

        $linePoints = implode(
            ' ',
            array_map(
                fn($point) => $point['x'] . ',' . $point['y'],
                $coordinates
            )
        );

        ?>

        <!-- ============================================
             POWER HISTORY CHART - SVG
        ============================================ -->

        <div class="career-power-history__scroll">

            <svg
                viewBox="0 0 820 280"
                role="img"
                aria-label="Player power across Career seasons"
            >

                <!-- Axes -->
                <line
                    x1="<?= $left ?>"
                    y1="<?= $top ?>"
                    x2="<?= $left ?>"
                    y2="<?= $bottom ?>"
                    class="career-power-history__axis"
                />

                <line
                    x1="<?= $left ?>"
                    y1="<?= $bottom ?>"
                    x2="<?= $right ?>"
                    y2="<?= $bottom ?>"
                    class="career-power-history__axis"
                />

                <!-- Power Labels -->
                <text x="15" y="<?= $top + 5 ?>">
                    <?= $maximum ?>
                </text>

                <text x="15" y="<?= $bottom + 5 ?>">
                    <?= $minimum ?>
                </text>

                <!-- Development Line -->
                <polyline
                    points="<?= htmlspecialchars(
                        $linePoints,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                    class="career-power-history__line"
                />

                <!-- Season Points -->
                <?php foreach ($coordinates as $point): ?>

                    <circle
                        cx="<?= $point['x'] ?>"
                        cy="<?= $point['y'] ?>"
                        r="5"
                        class="career-power-history__point"
                    >
                        <title>
                            <?= htmlspecialchars($point['label']) ?>:
                            <?= $point['power'] ?>
                        </title>
                    </circle>

                    <text
                        x="<?= $point['x'] ?>"
                        y="<?= $point['y'] - 13 ?>"
                        text-anchor="middle"
                    >
                        <?= $point['power'] ?>
                    </text>

                    <text
                        x="<?= $point['x'] ?>"
                        y="244"
                        text-anchor="middle"
                    >
                        <?= htmlspecialchars($point['label']) ?>
                    </text>

                <?php endforeach; ?>

            </svg>

        </div>

    <?php endif; ?>

</section>
