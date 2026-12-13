<?php

// ============================================
// START SEASON - Initialization
// ============================================

require_once __DIR__ . "/../helpers/db.php";
require_once __DIR__ . "/../career/helpers/season_payroll.php";

if (
    $_SERVER["REQUEST_METHOD"] !== "POST"
    || ($_POST["start_season"] ?? "") !== "yes"
) {
    http_response_code(405);
    exit("Invalid Start Season request.");
}

try {
    $con->begin_transaction();

    // ============================================
    // START SEASON - Verify Preparation Mode
    // ============================================

    $result = $con->query("
        SELECT phase
        FROM season_control
        WHERE id = 1
        FOR UPDATE
    ");

    $state = $result->fetch_assoc();
    $result->close();

    if (!$state || $state["phase"] !== "preparation") {
        throw new RuntimeException(
            "Start Season is only allowed in Preparing Mode."
        );
    }

    // ============================================
    // START SEASON - Career Payroll
    // ============================================

    // Validate squad size and deduct annual salaries.
    // This runs inside the existing transaction.
    // If it fails, Playing Mode will not be activated.

    $payrollResult = applyCareerSeasonPayroll($con);

    // ============================================
    // START SEASON - Activate Playing Mode
    // ============================================

    $con->query("
    UPDATE season_control
    SET phase = 'playing'
    WHERE id = 1
");

    $con->commit();
    $con->close();

    header("Location: ../index.php");
    exit;
} catch (Throwable $e) {

    $con->rollback();

    http_response_code(500);

    exit("Error while starting the season: "
        . $e->getMessage());
}
