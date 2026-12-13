<?php

// ============================================
// CAREER PLAYERS - Initialization
// ============================================

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/helpers/salary.php';
require_once __DIR__ . '/helpers/satisfaction.php';

// ============================================
// CAREER PLAYERS - Season State
// ============================================

$stateResult = $con->query("
    SELECT phase, current_season
    FROM season_control
    WHERE id = 1
");

$seasonState = $stateResult->fetch_assoc();
$stateResult->free();

if (!$seasonState) {
    exit('Season state is not initialized.');
}

$isPreparing = $seasonState['phase'] === 'preparation';

// ============================================
// CAREER PLAYERS - Active Career
// ============================================

$careerResult = $con->query("
    SELECT
    c.team_id,
    c.last_season_points,
    t.name AS team_name
    FROM career AS c
    JOIN teams AS t ON t.id = c.team_id
    WHERE c.status = 'active'
    LIMIT 1
");

$career = $careerResult->fetch_assoc();
$careerResult->free();

if (!$career) {
    $con->close();
    header('Location: index.php');
    exit;
}

// ============================================
// CAREER PLAYERS - Team Strength
// ============================================

$teamStrength = min(
    100,
    max(0, (int)$career['last_season_points'])
);

// ============================================
// CAREER PLAYERS - Load Squad
// Do not retrieve the secret development_factor.
// ============================================

$playersResult = $con->execute_query("
    SELECT
        p.id,
        p.name,
        p.age,
        p.position,
        cp.power,
        cp.annual_salary,
        cp.contract_years
    FROM players AS p
    JOIN career_players AS cp
        ON cp.player_id = p.id
    WHERE p.team_id = ?
    ORDER BY
        cp.contract_years ASC,
        p.position ASC,
        p.name ASC
", [
    (int)$career['team_id']
]);

$players = $playersResult->fetch_all(MYSQLI_ASSOC);
$playersResult->free();

$con->close();

// ============================================
// CAREER PLAYERS - Formatting
// ============================================

function careerMoney(float $amount): string
{
    return number_format($amount, 0, ',', '.') . ' €';
}

function careerEscape(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Career Squad</title>

    <link rel="stylesheet"
        href="../assets/css/style.css">

    <link rel="stylesheet"
        href="assets/preparation.css">
</head>

<body class="page-inner">

    <div class="app-shell">

        <?php require_once __DIR__ . '/../helpers/sidebar.php'; ?>

        <main class="app-main">

            <!-- ============================================
             CAREER PLAYERS - Header
             ============================================ -->

            <div class="page-header-bar">

                <div>
                    <h1 class="page-title">Career Squad</h1>

                    <p class="page-subtitle">
                        <?= careerEscape($career['team_name']) ?>
                        — Season
                        <?= (int)$seasonState['current_season'] ?>
                    </p>
                </div>

                <a href="preparation.php" class="app-button">
                    Back
                </a>

            </div>

            <!-- ============================================
             CAREER PLAYERS - Overview
             ============================================ -->

            <section class="content-card">

                <h2>Squad Overview</h2>

                <p>
                    Total Players:
                    <strong><?= count($players) ?></strong>
                </p>

                <p>
                    Current Mode:
                    <strong>
                        <?= $isPreparing
                            ? 'Preparing Mode'
                            : 'Playing Mode' ?>
                    </strong>
                </p>

                <?php if (!$isPreparing): ?>
                    <p>
                        Contract negotiations and transfers
                        are available only during
                        Season Preparation.
                    </p>
                <?php endif; ?>

            </section>

            <!-- ============================================
             CAREER PLAYERS - Squad Table
             ============================================ -->

            <section class="content-card">

                <h2>Players and Contracts</h2>

                <div class="career-table-scroll">

                    <table class="data-table">

                        <thead>
                            <tr>
                                <th>Player</th>
                                <th>Age</th>
                                <th>Position</th>
                                <th>Power</th>
                                <th>Current Salary</th>
                                <th>Expected Salary</th>
                                <th>Satisfaction</th>
                                <th>Contract</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($players as $player): ?>

                                <?php

                                $remainingYears =
                                    (int)$player['contract_years'];

                                $canRenew =
                                    $remainingYears >= 1
                                    && $remainingYears <= 2;

                                $expectedSalary =
                                    calculateExpectedSalary(
                                        (int)$player['power']
                                    );

                                // ============================================
                                // CAREER PLAYERS - Current Satisfaction
                                // ============================================

                                $satisfaction = calculatePlayerSatisfaction(
                                    (int)$player['power'],
                                    $teamStrength,
                                    (float)$player['annual_salary']
                                );

                                ?>

                                <tr>

                                    <td>
                                        <a href="../players/player_details.php?player_id=<?= (int)$player['id'] ?>">
                                            <?= careerEscape($player['name']) ?>
                                        </a>
                                    </td>

                                    <td>
                                        <?= (int)$player['age'] ?>
                                    </td>

                                    <td>
                                        <?= careerEscape($player['position']) ?>
                                    </td>

                                    <td>
                                        <?= (int)$player['power'] ?>
                                    </td>

                                    <td>
                                        <?= careerMoney(
                                            (float)$player['annual_salary']
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= careerMoney($expectedSalary) ?>
                                    </td>

                                    <td>
                                        <?= $satisfaction ?> / 10
                                    </td>

                                    <td>
                                        <?= $remainingYears ?> Years
                                    </td>

                                    <td>
                                        <?php if ($canRenew): ?>

                                            <span class="career-finance-error">
                                                Renewal Available
                                            </span>

                                        <?php else: ?>

                                            <span>
                                                Under Contract
                                            </span>

                                        <?php endif; ?>
                                    </td>

                                    <!-- ============================================
                                    CAREER PLAYERS - Renewal Action
                                   ============================================ -->

                                    <td>
                                        <?php if (
                                            $isPreparing
                                            && $canRenew
                                            && (int)$player['age'] + $remainingYears <= 35
                                        ): ?>

                                            <a
                                                href="contract.php?player_id=<?= (int)$player['id'] ?>"
                                                class="app-button">
                                                Renew Contract
                                            </a>

                                        <?php else: ?>

                                            <span>—</span>

                                        <?php endif; ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (!$players): ?>

                                <tr>
                                    <td colspan="10">
                                        No career players found.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </main>

    </div>

</body>

</html>