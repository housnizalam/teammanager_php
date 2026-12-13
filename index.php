<?php

// ============================================
// SEASON MANAGEMENT - Current State
// ============================================

require_once __DIR__ . "/helpers/db.php";

$result = $con->query("
    SELECT current_season, phase
    FROM season_control
    WHERE id = 1
");

$seasonState = $result->fetch_assoc();
$result->close();

if (!$seasonState) {
    exit("Season state is not initialized.");
}

$isPlaying = $seasonState["phase"] === "playing";

$con->close();

?>

<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Football Team Manager</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="page-home">

    <div class="app-shell">

        <!-- SIDEBAR -->
        <?php require_once __DIR__ . "/helpers/sidebar.php"; ?>

        <!-- MAIN CONTENT -->
        <main class="app-main">

            <h1>Football Team Manager</h1>

            <h2>Main Menu</h2>

            <div class="app-panel">
                <p>
                    Manage your teams, track player statistics,
                    and build football history.
                </p>

                <a class="app-button" href="teams/teams.php">
                    View Teams
                </a>

                <a class="app-button" href="players/players.php">
                    View Players
                </a>
            </div>

            <!-- TOURNAMENTS SECTION -->
            <h2>Tournaments</h2>

            <div class="app-panel">

                <h3>Available Tournaments</h3>

                <p>
                    Manage league standings, European competitions,
                    and tournament results.
                </p>

                <!-- TOURNAMENTS NAVIGATION -->
                <a href="tournaments/leagues.php" class="app-button">
                    Leagues
                </a>

                <a href="tournaments/champions.php" class="app-button">
                    Champions League
                </a>

                <a href="tournaments/europa.php" class="app-button">
                    Europa League
                </a>

            </div>

            <!-- ============================================
     SEASON MANAGEMENT - Status and Action
     ============================================ -->

            <h2>Season Management</h2>

            <div class="app-panel">

                <h3>
                    Season <?= (int)$seasonState["current_season"] ?>
                </h3>

                <p>
                    Current Mode:
                    <strong>
                        <?= $isPlaying
                            ? "Playing Mode"
                            : "Preparing Mode" ?>
                    </strong>
                </p>

                <?php if ($isPlaying): ?>

                    <form
                        action="season/end_season.php"
                        method="POST"
                        onsubmit="return confirm('Are you sure you want to end the season?');">

                        <button type="submit"
                            name="end_season"
                            value="yes">
                            End Season
                        </button>

                    </form>

                <?php else: ?>

                    <form
                        action="season/start_season.php"
                        method="POST"
                        onsubmit="return confirm('Start the new season?');">

                        <button type="submit"
                            name="start_season"
                            value="yes">
                            Start Season
                        </button>

                    </form>

                <?php endif; ?>

            </div>

            <!-- ============================================
     CAREER MODE - Navigation
     ============================================ -->

            <h2>Career Mode</h2>

            <div class="app-panel">

                <p>
                    Create and manage your own football club.
                </p>

                <a href="career/index.php" class="app-button">
                    Open Career Mode
                </a>

            </div>

            <div class="app-panel">

                <h2>Archive</h2>

                <p>
                    <a href="archive/teams_archive.php">
                        View Teams Archive
                    </a>
                </p>

                <p>
                    <a href="archive/players_archive.php">
                        View Players Archive
                    </a>
                </p>

            </div>

        </main>

    </div>

</body>

</html>