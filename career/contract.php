<?php

// ============================================
// CAREER CONTRACT UI - Initialization
// ============================================

session_start();

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/helpers/satisfaction.php';

$_SESSION['career_contract_csrf'] ??= bin2hex(random_bytes(32));

$playerId = filter_input(
    INPUT_GET,
    'player_id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$playerId) {
    http_response_code(400);
    exit('Invalid player ID.');
}

// ============================================
// CAREER CONTRACT UI - Load Season
// ============================================

$result = $con->query("
    SELECT current_season, phase
    FROM season_control
    WHERE id = 1
");

$season = $result->fetch_assoc();
$result->free();

if (!$season) {
    exit('Season state not found.');
}

// ============================================
// CAREER CONTRACT UI - Load Player
// ============================================

$result = $con->execute_query("
    SELECT
        p.id,
        p.name,
        p.age,
        cp.power,
        cp.annual_salary,
        cp.contract_years,
        c.last_season_points
    FROM career AS c
    JOIN players AS p ON p.team_id = c.team_id
    JOIN career_players AS cp ON cp.player_id = p.id
    WHERE c.status = 'active'
      AND p.id = ?
", [$playerId]);

$player = $result->fetch_assoc();
$result->free();

if (!$player) {
    http_response_code(404);
    exit('Career player not found.');
}

// ============================================
// CAREER CONTRACT UI - Negotiation State
// ============================================

$result = $con->execute_query("
    SELECT attempts, last_offered_salary
    FROM career_contract_negotiations
    WHERE player_id = ? AND season = ?
", [
    $playerId,
    (int)$season['current_season']
]);

$negotiation = $result->fetch_assoc();
$result->free();

$con->close();

$attempts = (int)($negotiation['attempts'] ?? 0);
$remaining = (int)$player['contract_years'];
$teamStrength = min(
    100,
    max(0, (int)$player['last_season_points'])
);

$expectedSalary = calculateExpectedSalary(
    (int)$player['power']
);

$currentSalary = (float)$player['annual_salary'];

$currentSatisfaction = calculatePlayerSatisfaction(
    (int)$player['power'],
    $teamStrength,
    $currentSalary
);

$eligible =
    $season['phase'] === 'preparation'
    && $remaining >= 1
    && $remaining <= 2
    && (int)$player['age'] + $remaining <= 35
    && $attempts < 5;

$lastOffer = $negotiation['last_offered_salary'] ?? null;

$nextOffer = $lastOffer !== null
    ? round((float)$lastOffer * 1.20, 2)
    : null;

function contractMoney(float $amount): string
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

    <title>Contract Renewal</title>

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
             CAREER CONTRACT UI - Header
             ============================================ -->

            <div class="page-header-bar">

                <div>
                    <h1 class="page-title">Contract Renewal</h1>
                    <p class="page-subtitle">
                        <?= htmlspecialchars($player['name']) ?>
                    </p>
                </div>

                <a href="preparation.php" class="app-button">
                    Back to Career
                </a>

            </div>

            <!-- ============================================
             CAREER CONTRACT UI - Player Information
             ============================================ -->

            <section class="content-card">

                <h2>Player Information</h2>

                <div class="career-finance-grid">

                    <div class="career-finance-item">
                        <span>Power</span>
                        <strong><?= (int)$player['power'] ?></strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Contract Remaining</span>
                        <strong><?= $remaining ?> Years</strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Current Annual Salary</span>
                        <strong><?= contractMoney($currentSalary) ?></strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Expected Annual Salary</span>
                        <strong><?= contractMoney($expectedSalary) ?></strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Current Satisfaction</span>
                        <strong><?= $currentSatisfaction ?> / 10</strong>
                    </div>

                    <div class="career-finance-item">
                        <span>Attempts Remaining</span>
                        <strong><?= max(0, 5 - $attempts) ?> / 5</strong>
                    </div>

                </div>

            </section>

            <!-- ============================================
             CAREER CONTRACT UI - Negotiation
             ============================================ -->

            <section class="content-card">

                <h2>Salary Offer</h2>

                <?php if (!$eligible): ?>

                    <p>
                        Contract renewal is currently unavailable.
                        Check the season phase, contract eligibility
                        or remaining negotiation attempts.
                    </p>

                <?php else: ?>

                    <?php if ($attempts === 0): ?>

                        <p>
                            First offer: choose any non-negative
                            annual salary.
                        </p>

                        <label for="contract-offer">
                            Offered Annual Salary (€)
                        </label>

                        <input
                            type="number"
                            id="contract-offer"
                            min="0"
                            max="9999999999999"
                            step="0.01"
                            value="<?= htmlspecialchars((string)$currentSalary) ?>">

                    <?php else: ?>

                        <p>
                            Previous offer rejected.
                            The next offer must be 20% higher.
                        </p>

                        <p>
                            Next Offer:
                            <strong>
                                <?= contractMoney($nextOffer) ?>
                            </strong>
                        </p>

                    <?php endif; ?>

                    <p>
                        Satisfaction with Offer:
                        <strong id="contract-preview">
                            —
                        </strong>
                    </p>

                    <p id="contract-result" role="status"></p>

                    <button
                        type="button"
                        id="contract-submit">
                        Submit Offer
                    </button>

                <?php endif; ?>

            </section>

        </main>

    </div>

    <?php if ($eligible): ?>

        <script>
            // ============================================
            // CAREER CONTRACT UI - Configuration
            // ============================================

            const playerId = <?= (int)$playerId ?>;
            const power = <?= (int)$player['power'] ?>;
            const teamStrength = <?= (int)$teamStrength ?>;
            const expectedSalary = <?= json_encode($expectedSalary) ?>;
            const attempts = <?= $attempts ?>;

            const nextOffer = <?= json_encode($nextOffer) ?>;

            const csrfToken = <?= json_encode(
                                    $_SESSION['career_contract_csrf'],
                                    JSON_THROW_ON_ERROR
                                ) ?>;

            const offerInput = document.getElementById('contract-offer');
            const submitButton = document.getElementById('contract-submit');
            const preview = document.getElementById('contract-preview');
            const resultElement = document.getElementById('contract-result');

            // ============================================
            // CAREER CONTRACT UI - Satisfaction Preview
            // ============================================

            function updatePreview() {
                const salary = attempts === 0 ?
                    Number(offerInput.value) :
                    nextOffer;

                if (
                    (attempts === 0 && offerInput.value.trim() === '') ||
                    !Number.isFinite(salary) ||
                    salary < 0 ||
                    salary > 9999999999999
                ) {
                    preview.textContent = 'Invalid salary';
                    submitButton.disabled = true;
                    return;
                }

                submitButton.disabled = false;

                const efficiency = (power - 50) * 2;

                const teamEffect = -Math.trunc(
                    (efficiency - teamStrength) / 10
                );

                const salaryEffect = Math.trunc(
                    ((salary - expectedSalary) / expectedSalary) * 10
                );

                const satisfaction = Math.max(
                    0,
                    Math.min(10, 8 + teamEffect + salaryEffect)
                );

                preview.textContent = `${satisfaction} / 10`;
            }

            if (offerInput) {
                offerInput.addEventListener('input', updatePreview);
            }

            updatePreview();

            // ============================================
            // CAREER CONTRACT UI - Submit Offer
            // ============================================

            submitButton.addEventListener('click', async () => {
                updatePreview();

                if (submitButton.disabled) return;

                const offer = attempts === 0 ?
                    offerInput.value :
                    null;

                if (!confirm('Submit this contract offer?')) {
                    return;
                }

                submitButton.disabled = true;
                resultElement.textContent = 'Processing offer...';

                try {
                    const response = await fetch('renew_contract.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            csrf_token: csrfToken,
                            player_id: playerId,
                            offered_salary: offer
                        })
                    });

                    const data = await response.json();

                    if (!response.ok || !data.success) {
                        throw new Error(
                            data.message || 'Negotiation failed.'
                        );
                    }

                    if (data.accepted) {
                        alert(
                            `Offer accepted!\n` +
                            `New salary: ${data.offered_salary} €\n` +
                            `Contract: ${data.contract_years} years`
                        );

                        window.location.href = 'preparation.php';
                    } else {
                        alert(
                            `Offer rejected.\n` +
                            `Satisfaction: ${data.satisfaction}/10\n` +
                            `Attempts used: ${data.attempts}/5`
                        );

                        window.location.reload();
                    }

                } catch (error) {
                    resultElement.textContent = error.message;
                    submitButton.disabled = false;
                }
            });
        </script>

    <?php endif; ?>

</body>

</html>