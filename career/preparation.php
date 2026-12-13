<?php

// ============================================
// CAREER PREPARATION - Initialization
// ============================================

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/helpers/finance.php';

// ============================================
// CAREER PREPARATION - Season State
// ============================================

$stateResult = $con->query("
    SELECT current_season, phase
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
// CAREER PREPARATION - Load Career
// ============================================

$careerResult = $con->query("
    SELECT
        c.id,
        c.team_id,
        c.balance,
        c.status,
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
// CAREER PREPARATION - Financial Overview
// ============================================

$teamId = (int)$career['team_id'];

$totalSalaries = getCareerTotalSalaries($con, $teamId);

$budget = evaluateCareerBudget(
    (float)$career['balance'],
    $totalSalaries
);

$countResult = $con->execute_query(
    "SELECT COUNT(*) AS player_count
     FROM players
     WHERE team_id = ?",
    [$teamId]
);

$playerCount = (int)$countResult
    ->fetch_assoc()['player_count'];

$countResult->free();

// ============================================
// CAREER PREPARATION - Season Readiness
// ============================================

$canStart = $isPreparing
    && $budget['can_start']
    && $playerCount >= 20
    && $playerCount <= 35;

$con->close();

// ============================================
// CAREER PREPARATION - Display Formatting
// ============================================

function formatCareerMoney(float $amount): string
{
    return number_format($amount, 0, ',', '.') . ' €';
}

?>

<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Career Preparation</title>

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
             CAREER PREPARATION - Header
             ============================================ -->

            <div class="page-header-bar">

                <div>
                    <h1 class="page-title">
                        Season Preparation
                    </h1>

                    <p class="page-subtitle">
                        Season <?= (int)$seasonState['current_season'] ?>
                        — <?= htmlspecialchars($career['team_name']) ?>
                    </p>
                </div>

                <a href="index.php" class="app-button">
                    Back
                </a>

            </div>

            <!-- ============================================
             CAREER PREPARATION - Season Phase
             ============================================ -->

            <section class="content-card">

                <h2>Season Status</h2>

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
                        Financial management is available
                        only during Season Preparation.
                    </p>
                <?php endif; ?>

            </section>

            <!-- ============================================
             CAREER PREPARATION - Budget Overview
             ============================================ -->

            <section class="content-card">

                <h2>Financial Overview</h2>

                <div class="career-finance-grid">

                    <div class="career-finance-item">
                        <span>Current Balance</span>
                        <strong>
                            <?= formatCareerMoney(
                                $budget['balance']
                            ) ?>
                        </strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Annual Salaries</span>
                        <strong>
                            <?= formatCareerMoney(
                                $budget['total_salaries']
                            ) ?>
                        </strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Balance After Salaries</span>
                        <strong>
                            <?= formatCareerMoney(
                                $budget['remaining']
                            ) ?>
                        </strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Squad Size</span>
                        <strong>
                            <?= $playerCount ?> / 35
                        </strong>
                    </div>

                </div>

            </section>

            <!-- ============================================
            CAREER PREPARATION - Squad Navigation
            ============================================ -->

            <section class="content-card">

                <h2>Squad Management</h2>

                <p>
                    View player power, salaries,
                    and remaining contract years.
                </p>

                <a href="players.php" class="app-button">
                    View Career Squad
                </a>

            </section>

            <!-- ============================================
             CAREER PREPARATION - Transfers Navigation
             ============================================ -->

            <section class="content-card">

                <h2>Player Transfers</h2>

                <p>
                    Review player market values,
                    request offers and manage sales.
                </p>

                <a href="transfers.php" class="app-button">
                    Open Transfer Market
                </a>

            </section>

            <!-- ============================================
                CAREER PREPARATION - Season Reports
            ============================================ -->

            <section class="content-card">

                <h2>Season Reports</h2>

                <p>
                    Review player development, expired contracts
                    and youth academy arrivals.
                </p>

                <a href="season_report.php" class="app-button">
                    View Season Reports
                </a>

            </section>

            <!-- ============================================
             CAREER PREPARATION - Readiness
             ============================================ -->

            <section class="content-card">

                <h2>Season Readiness</h2>

                <?php if (!$isPreparing): ?>

                    <p>
                        The current season is in progress.
                        Preparation checks will become available
                        after the season ends.
                    </p>

                <?php elseif ($canStart): ?>



                    <p class="career-finance-success">
                        Your squad and budget meet
                        the requirements for the new season.
                    </p>

                <?php else: ?>

                    <p class="career-finance-error">
                        Your team is not ready to start
                        the new season.
                    </p>

                    <?php if (!$budget['can_start']): ?>
                        <p>
                            Annual salaries exceed the
                            available budget.
                        </p>
                    <?php endif; ?>

                    <?php if ($playerCount < 20): ?>
                        <p>
                            Your squad needs at least
                            20 players.
                        </p>
                    <?php endif; ?>

                <?php endif; ?>

            </section>

        </main>

    </div>

</body>

</html>