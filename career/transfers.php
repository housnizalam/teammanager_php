
<?php

// ============================================
// CAREER TRANSFERS - Initialization
// ============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/helpers/market_value.php';

$_SESSION['career_transfer_csrf'] ??= bin2hex(random_bytes(32));

// ============================================
// CAREER TRANSFERS - Season and Career
// ============================================

$result = $con->query("
    SELECT current_season, phase
    FROM season_control
    WHERE id = 1
");

$seasonState = $result->fetch_assoc();
$result->free();

if (!$seasonState) {
    exit('Season state is not initialized.');
}

$isPreparing = $seasonState['phase'] === 'preparation';
$season = (int)$seasonState['current_season'];

$result = $con->query("
    SELECT c.team_id, t.name AS team_name
    FROM career AS c
    JOIN teams AS t ON t.id = c.team_id
    WHERE c.status = 'active'
    LIMIT 1
");

$career = $result->fetch_assoc();
$result->free();

if (!$career) {
    $con->close();
    header('Location: index.php');
    exit;
}

// ============================================
// CAREER TRANSFERS - Load Players and Offers
// ============================================

$result = $con->execute_query("
    SELECT
        p.id,
        p.name,
        p.age,
        p.position,
        cp.power,
        cp.contract_years,
        o.id AS offer_id,
        o.offered_amount,
        o.market_value AS saved_market_value,
        o.status AS offer_status
    FROM players AS p
    JOIN career_players AS cp
        ON cp.player_id = p.id
    LEFT JOIN career_transfer_offers AS o
        ON o.player_id = p.id
       AND o.season = ?
    WHERE p.team_id = ?
    ORDER BY p.position, p.name
", [
    $season,
    (int)$career['team_id']
]);

$players = $result->fetch_all(MYSQLI_ASSOC);
$result->free();
$con->close();

$playerCount = count($players);

// ============================================
// CAREER TRANSFERS - Formatting
// ============================================

function transferEscape(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function transferMoney(float $amount): string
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

    <title>Career Transfers</title>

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
             CAREER TRANSFERS - Header
             ============================================ -->

        <div class="page-header-bar">

            <div>
                <h1 class="page-title">Player Transfers</h1>

                <p class="page-subtitle">
                    <?= transferEscape($career['team_name']) ?>
                    — Season <?= $season ?>
                </p>
            </div>

            <a href="preparation.php" class="app-button">
                Back
            </a>

        </div>

        <!-- ============================================
             CAREER TRANSFERS - Information
             ============================================ -->

        <section class="content-card">

            <h2>Transfer Market</h2>

            <p>
                Squad Size:
                <strong><?= $playerCount ?> / 35</strong>
            </p>

            <p>
                One transfer offer per player per season.
                Selling requires at least 21 players
                before the transfer.
            </p>

            <?php if (!$isPreparing): ?>
                <p>
                    Transfers are available only
                    during Preparing Mode.
                </p>
            <?php endif; ?>

            <p id="transfer-feedback" role="status"></p>

        </section>

        <!-- ============================================
             CAREER TRANSFERS - Players Table
             ============================================ -->

        <section class="content-card">

            <h2>Players and Offers</h2>

            <div class="career-table-scroll">

                <table class="data-table">

                    <thead>
                        <tr>
                            <th>Player</th>
                            <th>Age</th>
                            <th>Position</th>
                            <th>Power</th>
                            <th>Contract</th>
                            <th>Market Value</th>
                            <th>Received Offer</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($players as $player): ?>

                        <?php
                        $years = (int)$player['contract_years'];

                        $marketValue = calculateMarketValue(
                            (int)$player['power'],
                            (int)$player['age'],
                            $years
                        );

                        $offerStatus = $player['offer_status'];

                        $canRequest =
                            $isPreparing
                            && $playerCount > 20
                            && $marketValue !== null
                            && $offerStatus === null;
                        ?>

                        <tr>

                            <td>
                                <?= transferEscape($player['name']) ?>
                            </td>

                            <td><?= (int)$player['age'] ?></td>

                            <td>
                                <?= transferEscape($player['position']) ?>
                            </td>

                            <td><?= (int)$player['power'] ?></td>

                            <td><?= $years ?> Years</td>

                            <td>
                                <?= $marketValue === null
                                    ? 'Not available'
                                    : transferMoney($marketValue) ?>
                            </td>

                            <td>
                                <?php if ($offerStatus !== null): ?>
                                    <?= transferMoney(
                                        (float)$player['offered_amount']
                                    ) ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <td>

                                <?php if (
                                    $offerStatus === 'pending'
                                ): ?>

                                    <?php if ($isPreparing): ?>

                                        <button
                                            type="button"
                                            class="transfer-action"
                                            data-decision="accept"
                                            data-offer-id="<?= (int)$player['offer_id'] ?>">
                                            Accept
                                        </button>

                                        <button
                                            type="button"
                                            class="transfer-action"
                                            data-decision="reject"
                                            data-offer-id="<?= (int)$player['offer_id'] ?>">
                                            Reject
                                        </button>

                                    <?php else: ?>

                                        Pending

                                    <?php endif; ?>

                                <?php elseif (
                                    $offerStatus === 'rejected'
                                ): ?>

                                    Rejected

                                <?php elseif ($canRequest): ?>

                                    <button
                                        type="button"
                                        class="transfer-request"
                                        data-player-id="<?= (int)$player['id'] ?>">
                                        Request Offer
                                    </button>

                                <?php else: ?>

                                    —

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$players): ?>

                        <tr>
                            <td colspan="8">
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

<!-- ============================================
     CAREER TRANSFERS - Client Configuration
     ============================================ -->

<script>
    window.careerTransferConfig = {
        csrfToken: <?= json_encode(
            $_SESSION['career_transfer_csrf'],
            JSON_HEX_TAG | JSON_HEX_AMP |
            JSON_HEX_APOS | JSON_HEX_QUOT
        ) ?>
    };
</script>

<script src="assets/transfers.js"></script>

</body>
</html>
