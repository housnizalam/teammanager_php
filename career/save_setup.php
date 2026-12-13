
<?php

// ============================================
// CAREER SETUP - Initialization
// ============================================

session_start();

require_once __DIR__ . '/../helpers/db.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/helpers/salary.php';
require_once __DIR__ . '/helpers/nationalities.php';

header('Content-Type: application/json; charset=utf-8');

function setupResponse(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setupResponse(405, 'Method not allowed.');
}

// ============================================
// CAREER SETUP - Validate Request
// ============================================

try {
    $data = json_decode(
        file_get_contents('php://input'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $e) {
    setupResponse(400, 'Invalid request data.');
}

if (!is_array($data)) {
    setupResponse(400, 'Invalid request data.');
}

$token = $data['csrf_token'] ?? null;
$expectedToken = $_SESSION['career_setup_csrf'] ?? null;

if (
    !is_string($token) ||
    !is_string($expectedToken) ||
    !hash_equals($expectedToken, $token)
) {
    setupResponse(403, 'Invalid security token.');
}

// ============================================
// CAREER SETUP - Validate Team Name Type
// ============================================

$teamName = $data['team_name'] ?? null;
$players = $data['players'] ?? null;

if (!is_string($teamName)) {
    setupResponse(422, 'Invalid club name.');
}

$teamName = trim($teamName);

if (
    !is_string($teamName) ||
    !preg_match('/^.{1,100}$/us', $teamName)
) {
    setupResponse(422, 'Invalid club name.');
}

if (
    !is_array($players) ||
    !array_is_list($players) ||
    count($players) < 20 ||
    count($players) > 25
) {
    setupResponse(422, 'The squad must contain 20–25 players.');
}

// ============================================
// CAREER SETUP - Validate Players and Budget
// ============================================

$validPositions = playerPositions();
$validNationalities = getCareerNationalities();
$validatedPlayers = [];
$totalSalaries = 0;

foreach ($players as $player) {
    if (!is_array($player)) {
        setupResponse(422, 'Invalid player data.');
    }

    $name = $player['name'] ?? null;
    $nationality = $player['nationality'] ?? null;
    $position = $player['position'] ?? null;
    $power = $player['power'] ?? null;

    if (!is_string($name)) {
        setupResponse(422, 'Invalid player name.');
    }

    $name = trim($name);

    if (
        !preg_match('/^.{1,100}$/us', $name) ||
        !is_string($nationality) ||
        !in_array($nationality, $validNationalities, true) ||
        !is_string($position) ||
        !in_array($position, $validPositions, true) ||
        (
            !is_int($power)
            || $power < 1
            || $power > 100
        )
    ) {
        setupResponse(422, 'Invalid player information.');
    }

    $salary = calculateExpectedSalary($power);

    if ($salary < 0 || $salary > 9999999999999) {
        setupResponse(422, 'Salary is outside the supported range.');
    }

    $totalSalaries += $salary;

    if ($totalSalaries > 20000000) {
        setupResponse(422, 'The annual salary budget was exceeded.');
    }

    $validatedPlayers[] = [
        'name' => $name,
        'nationality' => $nationality,
        'position' => $position,
        'power' => $power,
        'salary' => $salary
    ];
}

// ============================================
// CAREER SETUP - Atomic Database Creation
// ============================================

try {
    $con->begin_transaction();

    // Lock the singleton season row to serialize career creation.
    $result = $con->query("
        SELECT phase
        FROM season_control
        WHERE id = 1
        FOR UPDATE
    ");

    $state = $result->fetch_assoc();
    $result->free();

    if (!$state || $state['phase'] !== 'preparation') {
        throw new RuntimeException(
            'Career creation is only allowed in Preparing Mode.'
        );
    }

    $result = $con->query("SELECT id FROM career LIMIT 1");
    $careerExists = $result->num_rows > 0;
    $result->free();

    if ($careerExists) {
        throw new RuntimeException('A career already exists.');
    }

    // Avoid duplicate club names.
    $result = $con->execute_query(
        "SELECT id FROM teams WHERE name = ? LIMIT 1",
        [$teamName]
    );

    $nameExists = $result->num_rows > 0;
    $result->free();

    if ($nameExists) {
        throw new RuntimeException('This club name already exists.');
    }

    // ============================================
    // CAREER SETUP - Create Club
    // ============================================

    $con->execute_query(
        "INSERT INTO teams (name, nation, matches, points)
         VALUES (?, 'Career', 0, 0)",
        [$teamName]
    );

    $teamId = $con->insert_id;

    $con->execute_query(
        "INSERT INTO career (team_id, balance, status)
         VALUES (?, 20000000, 'active')",
        [$teamId]
    );

    // ============================================
    // CAREER SETUP - Create Initial Squad
    // ============================================

    foreach ($validatedPlayers as $player) {
        $age = random_int(15, 35);
        $developmentFactor = random_int(1, 6);
        $contractYears = random_int(3, 7);

         $playerId = $con->insert_id;

        $con->execute_query(
            "INSERT INTO career_players
        (player_id, nationality, power,
         development_factor, annual_salary,
         contract_years)
     VALUES (?, ?, ?, ?, ?, ?)",
            [
                $playerId,
                $player['nationality'],
                $player['power'],
                $developmentFactor,
                $player['salary'],
                $contractYears
            ]
        );

       

        $con->execute_query(
            "INSERT INTO career_players
                (player_id, power, development_factor,
                 annual_salary, contract_years)
             VALUES (?, ?, ?, ?, ?)",
            [
                $playerId,
                $player['power'],
                $developmentFactor,
                $player['salary'],
                $contractYears
            ]
        );
    }

    $con->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Career created successfully.'
    ]);
} catch (Throwable $e) {
    $con->rollback();

    error_log('Career setup failed: ' . $e->getMessage());

    setupResponse(
        422,
        $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Career creation failed.'
    );
} finally {
    $con->close();
}
