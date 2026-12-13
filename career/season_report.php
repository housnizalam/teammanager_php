
<?php

// ============================================
// CAREER SEASON REPORT - Initialization
// ============================================

require_once __DIR__ . '/../helpers/db.php';

function reportEscape(mixed $value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// ============================================
// CAREER SEASON REPORT - Find Career
// ============================================

$careerResult = $con->query("
    SELECT id, team_id
    FROM career
    ORDER BY id DESC
    LIMIT 1
");

$career = $careerResult->fetch_assoc();
$careerResult->free();

$seasons = [];
$developments = [];
$departures = [];
$arrivals = [];

$selectedSeason = null;

if ($career) {

    $careerId = (int)$career['id'];

    // ============================================
    // REPORT - Available Seasons
    // ============================================

    // Development/departure records use the
    // ending season. Academy arrivals use the
    // following season.

    $result = $con->execute_query("
        SELECT season
        FROM career_player_development
        WHERE career_id = ?

        UNION

        SELECT season
        FROM career_player_departures
        WHERE career_id = ?

        UNION

        SELECT season - 1 AS season
        FROM career_academy_arrivals
        WHERE career_id = ?
          AND season > 1

        ORDER BY season DESC
    ", [
        $careerId,
        $careerId,
        $careerId
    ]);

    $seasons = array_map(
        'intval',
        array_column(
            $result->fetch_all(MYSQLI_ASSOC),
            'season'
        )
    );

    $result->free();

    // ============================================
    // REPORT - Select Season
    // ============================================

    $requestedSeason = filter_input(
        INPUT_GET,
        'season',
        FILTER_VALIDATE_INT
    );

    if (
        $requestedSeason !== false
        && $requestedSeason !== null
        && in_array($requestedSeason, $seasons, true)
    ) {
        $selectedSeason = $requestedSeason;
    } elseif ($seasons) {
        $selectedSeason = $seasons[0];
    }

    // ============================================
    // REPORT - Load Season Data
    // ============================================

    if ($selectedSeason !== null) {

        $result = $con->execute_query("
            SELECT
                player_name,
                old_age,
                new_age,
                old_power,
                new_power,
                power_change,
                development_area
            FROM career_player_development
            WHERE career_id = ?
              AND season = ?
              AND power_change <> 0
            ORDER BY power_change DESC, player_name
        ", [
            $careerId,
            $selectedSeason
        ]);

        $developments = $result->fetch_all(
            MYSQLI_ASSOC
        );
        $result->free();

        // ============================================
        // REPORT - Contract Departures
        // ============================================

        $result = $con->execute_query("
            SELECT
                player_name,
                age,
                position,
                power
            FROM career_player_departures
            WHERE career_id = ?
              AND season = ?
            ORDER BY player_name
        ", [
            $careerId,
            $selectedSeason
        ]);

        $departures = $result->fetch_all(
            MYSQLI_ASSOC
        );
        $result->free();

        // ============================================
        // REPORT - Academy Arrivals
        // ============================================

        $result = $con->execute_query("
            SELECT
                player_name,
                nationality,
                age,
                position,
                power,
                annual_salary,
                contract_years
            FROM career_academy_arrivals
            WHERE career_id = ?
              AND season = ?
            ORDER BY player_name
        ", [
            $careerId,
            $selectedSeason + 1
        ]);

        $arrivals = $result->fetch_all(
            MYSQLI_ASSOC
        );
        $result->free();
    }
}

$con->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Career Season Report</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="assets/season_report.css">
</head>

<body>

<main class="career-report">

    <!-- ============================================
         CAREER REPORT - Header
    ============================================ -->

    <header class="career-report__header">

        <div>
            <h1>Career Season Report</h1>
            <p>
                Player development, contract departures
                and youth academy arrivals.
            </p>
        </div>

        <a href="preparation.php"
           class="career-report__back">
            Back to Career
        </a>

    </header>

    <?php if (!$career): ?>

        <p>No Career Mode has been created yet.</p>

    <?php elseif (!$seasons): ?>

        <p>No season reports are available yet.</p>

    <?php else: ?>

        <!-- ============================================
             CAREER REPORT - Season Selector
        ============================================ -->

        <form method="get"
              class="career-report__selector">

            <label for="season">
                Season
            </label>

            <select
                id="season"
                name="season"
                onchange="this.form.submit()"
            >
                <?php foreach ($seasons as $season): ?>

                    <option
                        value="<?= $season ?>"
                        <?= $season === $selectedSeason
                            ? 'selected'
                            : '' ?>
                    >
                        Season <?= $season ?>
                    </option>

                <?php endforeach; ?>
            </select>

            <noscript>
                <button type="submit">
                    Show Report
                </button>
            </noscript>

        </form>

        <!-- ============================================
             CAREER REPORT - Development
        ============================================ -->

        <section class="career-report__section">

            <h2>
                Player Development
                (<?= count($developments) ?>)
            </h2>

            <?php if (!$developments): ?>

                <p>No power changes this season.</p>

            <?php else: ?>

                <div class="career-report__table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Player</th>
                                <th>Age</th>
                                <th>Old Power</th>
                                <th>New Power</th>
                                <th>Change</th>
                                <th>Development Area</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($developments as $player): ?>

                            <?php
                            $change = (int)$player['power_change'];
                            ?>

                            <tr>
                                <td>
                                    <?= reportEscape(
                                        $player['player_name']
                                    ) ?>
                                </td>

                                <td>
                                    <?= (int)$player['old_age'] ?>
                                    →
                                    <?= (int)$player['new_age'] ?>
                                </td>

                                <td>
                                    <?= (int)$player['old_power'] ?>
                                </td>

                                <td>
                                    <?= (int)$player['new_power'] ?>
                                </td>

                                <td class="<?= $change > 0
                                    ? 'career-report__positive'
                                    : 'career-report__negative' ?>">
                                    <?= $change > 0 ? '+' : '' ?>
                                    <?= $change ?>
                                </td>

                                <td>
                                    <?= reportEscape(
                                        $player['development_area']
                                            ?? '—'
                                    ) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

        <!-- ============================================
             CAREER REPORT - Departures
        ============================================ -->

        <section class="career-report__section">

            <h2>
                Expired Contracts
                (<?= count($departures) ?>)
            </h2>

            <?php if (!$departures): ?>

                <p>No players left due to contract expiration.</p>

            <?php else: ?>

                <div class="career-report__table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Player</th>
                                <th>Age</th>
                                <th>Position</th>
                                <th>Power</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($departures as $player): ?>

                            <tr>
                                <td>
                                    <?= reportEscape(
                                        $player['player_name']
                                    ) ?>
                                </td>
                                <td><?= (int)$player['age'] ?></td>
                                <td>
                                    <?= reportEscape(
                                        $player['position']
                                    ) ?>
                                </td>
                                <td><?= (int)$player['power'] ?></td>
                            </tr>

                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

        <!-- ============================================
             CAREER REPORT - Academy
        ============================================ -->

        <section class="career-report__section">

            <h2>
                Youth Academy Arrivals
                (<?= count($arrivals) ?>)
            </h2>

            <p>
                Players joining in Season
                <?= $selectedSeason + 1 ?>
            </p>

            <?php if (!$arrivals): ?>

                <p>No academy arrivals this season.</p>

            <?php else: ?>

                <div class="career-report__table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Player</th>
                                <th>Nationality</th>
                                <th>Age</th>
                                <th>Position</th>
                                <th>Power</th>
                                <th>Salary</th>
                                <th>Contract</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($arrivals as $player): ?>

                            <tr>
                                <td>
                                    <?= reportEscape(
                                        $player['player_name']
                                    ) ?>
                                </td>

                                <td>
                                    <?= reportEscape(
                                        $player['nationality']
                                    ) ?>
                                </td>

                                <td><?= (int)$player['age'] ?></td>

                                <td>
                                    <?= reportEscape(
                                        $player['position']
                                    ) ?>
                                </td>

                                <td><?= (int)$player['power'] ?></td>

                                <td>
                                    <?= number_format(
                                        (float)$player['annual_salary'],
                                        0
                                    ) ?> €
                                </td>

                                <td>
                                    <?= (int)$player['contract_years'] ?>
                                    years
                                </td>
                            </tr>

                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</main>

</body>
</html>
