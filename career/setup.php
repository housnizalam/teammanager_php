<?php

// ============================================
// CAREER SETUP - Session and CSRF
// ============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_SESSION['career_setup_csrf'] ??= bin2hex(random_bytes(32));

// ============================================
// CAREER SETUP - Initialization
// ============================================

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/../helpers/functions.php';
// ============================================
// CAREER SETUP - Available Nationalities
// ============================================

require_once __DIR__ . '/helpers/nationalities.php';

$nationalities = getCareerNationalities();

$positions = playerPositions();

$stateResult = $con->query("
    SELECT phase
    FROM season_control
    WHERE id = 1
");

$seasonState = $stateResult->fetch_assoc();
$stateResult->close();

$careerResult = $con->query("
    SELECT id FROM career LIMIT 1
");

$hasCareer = $careerResult->num_rows > 0;
$careerResult->close();
$con->close();

$isPreparing = ($seasonState['phase'] ?? '') === 'preparation';

?>

<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Create Career - Football Manager</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/setup.css">
</head>

<body class="page-inner">

    <div class="app-shell">

        <?php require_once __DIR__ . '/../helpers/sidebar.php'; ?>

        <main class="app-main">

            <!-- ============================================
             CAREER SETUP - Header
             ============================================ -->

            <div class="page-header-bar">
                <div>
                    <h1 class="page-title">Create Your Club</h1>
                    <p class="page-subtitle">
                        Build your initial squad and manage your budget.
                    </p>
                </div>

                <a href="index.php" class="app-button">
                    Back
                </a>
            </div>

            <?php if ($hasCareer): ?>

                <section class="content-card">
                    <p>A career already exists.</p>
                </section>

            <?php else: ?>

                <?php if (!$isPreparing): ?>
                    <section class="content-card">
                        <p>
                            Preview Mode: You can test this setup page,
                            but a career can only be created during
                            Season Preparation.
                        </p>
                    </section>
                <?php endif; ?>

                <!-- ============================================
                 CAREER SETUP - Team Information
                 ============================================ -->

                <section class="content-card career-setup-section">

                    <h2>Club Information</h2>

                    <label for="career-team-name">Club Name</label>

                    <input
                        type="text"
                        id="career-team-name"
                        maxlength="100"
                        placeholder="Enter your club name">

                    <p>Starting League: <strong>Rest of World</strong></p>

                </section>

                <!-- ============================================
                 CAREER SETUP - Budget Overview
                 ============================================ -->

                <section class="content-card career-setup-section">

                    <h2>Initial Budget</h2>

                    <div class="career-budget-grid">

                        <div>
                            <span>Available Budget</span>
                            <strong>€20,000,000</strong>
                        </div>

                        <div>
                            <span>Annual Salaries</span>
                            <strong id="career-total-salaries">€0</strong>
                        </div>

                        <div>
                            <span>Remaining Balance</span>
                            <strong id="career-remaining-budget">€20,000,000</strong>
                        </div>

                    </div>

                    <p id="career-budget-message" role="status"></p>

                </section>

                <!-- ============================================
                 CAREER SETUP - Player Editor
                 ============================================ -->

                <section class="content-card career-setup-section">

                    <div class="career-setup-toolbar">
                        <div>
                            <h2>Initial Squad</h2>
                            <p>
                                Players:
                                <strong id="career-player-count">20 / 25</strong>
                            </p>
                        </div>

                        <button
                            type="button"
                            id="career-add-player"
                            class="app-button">
                            Add Player
                        </button>
                    </div>

                    <div class="career-table-scroll">
                        <table class="data-table career-setup-table">

                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Player Name</th>
                                    <th>Nationality</th>
                                    <th>Position</th>
                                    <th>Power</th>
                                    <th>Annual Salary</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody id="career-player-rows"></tbody>

                        </table>
                    </div>

                    <p id="career-setup-validation" role="status"></p>

                    <button
                        type="button"
                        id="career-create-button"
                        disabled>
                        Create Club
                    </button>

                </section>

            <?php endif; ?>

        </main>

    </div>

    <?php if (!$hasCareer): ?>

        <script>
            // ============================================
            // CAREER SETUP - Configuration
            // ============================================

            const CAREER_BUDGET = 20_000_000;
            const MIN_PLAYERS = 20;
            const MAX_PLAYERS = 25;

            const isPreparing = <?= json_encode($isPreparing) ?>;

            const csrfToken = <?= json_encode(
                                    $_SESSION['career_setup_csrf'],
                                    JSON_THROW_ON_ERROR
                                ) ?>;

            const createButton = document.getElementById(
                'career-create-button'
            );

            const positions = <?= json_encode(
                                    $positions,
                                    JSON_THROW_ON_ERROR
                                ) ?>;

            // ============================================
            // CAREER SETUP - Nationalities Configuration
            // ============================================

            const nationalities = <?= json_encode(
                                        $nationalities,
                                        JSON_THROW_ON_ERROR
                                    ) ?>;

            const playerRows = document.getElementById('career-player-rows');
            const addPlayerButton = document.getElementById('career-add-player');

            const formatter = new Intl.NumberFormat('de-DE', {
                style: 'currency',
                currency: 'EUR',
                maximumFractionDigits: 0
            });

            // ============================================
            // CAREER SETUP - Salary Calculation
            // Display preview only.
            // PHP remains the authoritative calculation.
            // ============================================

            function calculateSalary(power) {
                const normalized = Math.max(0, power - 50) / 50;

                return Math.round(
                    100000 + 39900000 * Math.pow(normalized, 3)
                );
            }

            // ============================================
            // CAREER SETUP - Add Player Row
            // ============================================

            function addPlayer() {
                if (playerRows.rows.length >= MAX_PLAYERS) return;

                const row = document.createElement('tr');

                row.innerHTML = `
        <td class="career-row-number"></td>
        <td>
            <input class="career-player-name"
                   type="text"
                   maxlength="100"
                   placeholder="Player name">
        </td>
        <td>
    <select class="career-player-nationality" required>
        <option value="">Select Nationality</option>
    </select>
</td>
<td>
    <select class="career-player-position"></select>
</td>
        <td>
            <input class="career-player-power"
       type="number"
       min="1"
       max="100"
       step="1"
       value="50">
        </td>
        <td class="career-player-salary"></td>
        <td>
            <button type="button"
                    class="career-remove-player">
                Remove
            </button>
        </td>
    `;

                // ============================================
                // CAREER SETUP - Populate Nationalities
                // ============================================

                const nationalitySelect = row.querySelector(
                    '.career-player-nationality'
                );

                nationalities.forEach(nationality => {
                    const option = document.createElement('option');

                    option.value = nationality;
                    option.textContent = nationality;

                    nationalitySelect.appendChild(option);
                });

                const positionSelect = row.querySelector(
                    '.career-player-position'
                );

                positions.forEach(position => {
                    const option = document.createElement('option');
                    option.value = position;
                    option.textContent = position;
                    positionSelect.appendChild(option);
                });

                row.querySelector('.career-remove-player')
                    .addEventListener('click', () => {
                        if (playerRows.rows.length <= MIN_PLAYERS) return;

                        row.remove();
                        updateSetup();
                    });

                row.addEventListener('input', updateSetup);
                row.addEventListener('change', updateSetup);

                playerRows.appendChild(row);

                updateSetup();
            }

            // ============================================
            // CAREER SETUP - Update Budget and Validation
            // ============================================

            function updateSetup() {
                let totalSalaries = 0;
                let validPlayers = true;

                const rows = [...playerRows.rows];

                rows.forEach((row, index) => {
                    row.querySelector('.career-row-number')
                        .textContent = index + 1;

                    const name = row.querySelector(
                        '.career-player-name'
                    ).value.trim();

                    const nationality = row.querySelector(
                        '.career-player-nationality'
                    ).value;

                    const powerInput = row.querySelector(
                        '.career-player-power'
                    );

                    const power = Number(powerInput.value);

                    const validPower =
                        powerInput.value.trim() !== '' &&
                        Number.isSafeInteger(power) &&
                        power >= 1 &&
                        power <= 100;

                    const salary = validPower ?
                        calculateSalary(power) :
                        0;

                    if (
                        !name ||
                        !nationalities.includes(nationality) ||
                        !validPower ||
                        !Number.isSafeInteger(salary)
                    ) {
                        validPlayers = false;
                    }

                    totalSalaries += salary;

                    row.querySelector('.career-player-salary')
                        .textContent = Number.isFinite(salary) ?
                        formatter.format(salary) :
                        'Invalid';

                    row.querySelector('.career-remove-player')
                        .disabled = rows.length <= MIN_PLAYERS;
                });

                const remaining = CAREER_BUDGET - totalSalaries;

                document.getElementById('career-total-salaries')
                    .textContent = formatter.format(totalSalaries);

                document.getElementById('career-remaining-budget')
                    .textContent = formatter.format(remaining);

                document.getElementById('career-player-count')
                    .textContent = `${rows.length} / ${MAX_PLAYERS}`;

                addPlayerButton.disabled = rows.length >= MAX_PLAYERS;

                const budgetMessage = document.getElementById(
                    'career-budget-message'
                );

                budgetMessage.textContent = remaining < 0 ?
                    'Budget exceeded. Reduce player salaries.' :
                    'Budget is within the available limit.';

                budgetMessage.classList.toggle(
                    'career-error',
                    remaining < 0
                );

                const teamName = document.getElementById(
                    'career-team-name'
                ).value.trim();

                const isValid =
                    teamName.length > 0 &&
                    validPlayers &&
                    rows.length >= MIN_PLAYERS &&
                    rows.length <= MAX_PLAYERS &&
                    Number.isSafeInteger(totalSalaries) &&
                    remaining >= 0;

                document.getElementById('career-setup-validation')
                    .textContent = isValid ?
                    'Squad and budget are valid.' :
                    'Enter a club name, complete all player fields and stay within budget.';

                // ============================================
                // CAREER SETUP - Create Button State
                // ============================================

                createButton.disabled = !isValid || !isPreparing;
            }

            // ============================================
            // CAREER SETUP - Save Club
            // ============================================

            createButton.addEventListener('click', async () => {
                updateSetup();

                if (createButton.disabled) return;

                const teamName = document.getElementById(
                    'career-team-name'
                ).value.trim();

                const players = [...playerRows.rows].map(row => ({
                    name: row.querySelector(
                        '.career-player-name'
                    ).value.trim(),

                    nationality: row.querySelector(
                        '.career-player-nationality'
                    ).value,

                    position: row.querySelector(
                        '.career-player-position'
                    ).value,

                    power: Number(row.querySelector(
                        '.career-player-power'
                    ).value)
                }));

                if (!confirm(
                        'Create this club? The initial squad will be saved.'
                    )) {
                    return;
                }

                createButton.disabled = true;

                const messageElement = document.getElementById(
                    'career-setup-validation'
                );

                messageElement.textContent = 'Creating club...';

                try {
                    const response = await fetch('save_setup.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            csrf_token: csrfToken,
                            team_name: teamName,
                            players: players
                        })
                    });

                    const result = await response.json();

                    if (!response.ok || !result.success) {
                        throw new Error(
                            result.message || 'Club creation failed.'
                        );
                    }

                    window.location.href = 'index.php';

                } catch (error) {
                    messageElement.textContent = error.message;
                    createButton.disabled = false;
                }
            });

            // ============================================
            // CAREER SETUP - Initialization
            // ============================================

            addPlayerButton.addEventListener('click', addPlayer);

            document.getElementById('career-team-name')
                .addEventListener('input', updateSetup);

            for (let i = 0; i < MIN_PLAYERS; i++) {
                addPlayer();
            }
        </script>

    <?php endif; ?>

</body>

</html>