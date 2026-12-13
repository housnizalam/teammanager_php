<?php

// ============================================
// CAREER MODE - Initialization
// ============================================

require_once __DIR__ . '/../helpers/db.php';

// ============================================
// CAREER MODE - Season State
// ============================================

$seasonResult = $con->query("
    SELECT current_season, phase
    FROM season_control
    WHERE id = 1
");

$seasonState = $seasonResult->fetch_assoc();
$seasonResult->close();

if (!$seasonState) {
    exit('Season state is not initialized.');
}

$isPreparing = $seasonState['phase'] === 'preparation';

// ============================================
// CAREER MODE - Existing Career
// ============================================

$careerResult = $con->query("
    SELECT
        c.id,
        c.status,
        c.balance,
        t.name AS team_name
    FROM career AS c
    LEFT JOIN teams AS t ON t.id = c.team_id
    LIMIT 1
");

$career = $careerResult->fetch_assoc();
$careerResult->close();

$con->close();

?>

<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Career Mode</title>

    <link rel="stylesheet"
        href="../assets/css/style.css">
</head>

<body class="page-inner">

    <div class="app-shell">

        <!-- ============================================
             CAREER MODE - Sidebar
             ============================================ -->

        <?php require_once __DIR__ . '/../helpers/sidebar.php'; ?>

        <main class="app-main">

            <!-- ============================================
                 CAREER MODE - Header
                 ============================================ -->

            <div class="page-header-bar">

                <div>
                    <h1 class="page-title">Career Mode</h1>

                    <p class="page-subtitle">
                        Build and manage your own football club.
                    </p>
                </div>

                <?php require_once __DIR__ . '/../helpers/back_button.php'; ?>

            </div>

            <!-- ============================================
     CAREER MODE - Setup Navigation
     ============================================ -->

            <?php if (!$career): ?>

                <div class="content-card">
                    <a class="app-button" href="setup.php">
                        Open Club Setup
                    </a>
                </div>

            <?php endif; ?>

            <!-- ============================================
                 CAREER MODE - Current Status
                 ============================================ -->

            <section class="content-card">

                <h2>Career Status</h2>

                <?php if ($career): ?>

                    <p>
                        Team:
                        <strong>
                            <?= htmlspecialchars(
                                $career['team_name'] ?? 'Not created',
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>
                    </p>

                    <p>
                        Status:
                        <strong>
                            <?= htmlspecialchars(
                                $career['status'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>
                    </p>

                    <p>
                        Balance:
                        <strong>
                            <?= number_format(
                                (float)$career['balance'],
                                0,
                                ',',
                                '.'
                            ) ?> €
                        </strong>
                    </p>

                    <?php if ($career['status'] === 'active'): ?>

                        <!-- ============================================
                        CAREER MODE - Preparation Navigation
                        ============================================ -->

                        <a
                            href="preparation.php"
                            class="app-button">
                            Financial Preparation
                        </a>

                    <?php endif; ?>

                <?php elseif (!$isPreparing): ?>

                    <p>
                        Career Mode can only be started
                        during Season Preparation.
                    </p>

                <?php else: ?>

                    <h3>Start a New Career</h3>

                    <p>
                        Create your own football club,
                        develop young players and manage
                        your team's finances.
                    </p>

                    <p>
                        Starting Budget:
                        <strong>20,000,000 €</strong>
                    </p>

                    <p>
                        Initial Squad:
                        <strong>20–25 Players</strong>
                    </p>

                    <p>
                        Starting League:
                        <strong>Rest of World</strong>
                    </p>

                <?php endif; ?>

            </section>

        </main>

    </div>

</body>

</html>