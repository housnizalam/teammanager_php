
<?php
require_once __DIR__ . "/../helpers/db.php";
require_once __DIR__ . "/../helpers/season_awards.php";
require_once __DIR__ . "/../career/helpers/finance.php";
require_once __DIR__ . "/../career/helpers/apply_development.php";
require_once __DIR__ . "/../career/helpers/contract_expiration.php";
require_once __DIR__ . "/../career/helpers/apply_academy.php";

if (($_POST["end_season"] ?? "") != "yes") {
    exit("End Season was not confirmed.");
}


try {
    $con->begin_transaction();
    // ============================================
    // END SEASON - Verify Playing Mode
    // ============================================

    $stateResult = $con->query("
        SELECT current_season, phase
        FROM season_control
        WHERE id = 1
        FOR UPDATE
    ");

    $seasonState = $stateResult->fetch_assoc();
    $stateResult->close();

    if (!$seasonState || $seasonState["phase"] !== "playing") {
        throw new RuntimeException(
            "End Season is only allowed in Playing Mode."
        );
    }

    // ============================================
    // END SEASON - Resolve current season
    // ============================================

    $seasonResult = $con->query("
        SELECT COALESCE(MAX(seasons), 0) + 1
            AS current_season
        FROM teams_archive
    ");

    $currentSeason = (int)$seasonResult
        ->fetch_assoc()['current_season'];

    $seasonResult->free();

    if ((int)$seasonState["current_season"] !== $currentSeason) {
        throw new RuntimeException(
            "Season state does not match the archive."
        );
    }

    // ============================================
    // END SEASON - Save Best XI and Awards
    // Must run before resetting player statistics.
    // ============================================

    saveSeasonAwards($con, $currentSeason);

    // 1. Spieler archivieren


    $sql = "SELECT players.*, teams.name AS team_name
            FROM players
            JOIN teams ON players.team_id = teams.id
            WHERE players.matches > 0";

    $players = $con->query($sql);

    while ($player = $players->fetch_assoc()) {

        $id = $player["id"];

        // Prüfen, ob Spieler im Archiv existiert
        $sql = "SELECT * FROM players_archive WHERE player_id = ?";
        $res = $con->execute_query($sql, [$id]);
        $archive = $res->fetch_assoc();
        $res->close();

        if ($archive) {

            // Alte und neue Statistiken addieren
            $seasons = $archive["seasons"] + 1;
            $matches = $archive["matches"] + $player["matches"];
            $goals = $archive["goals"] + $player["goals"];
            $assists = $archive["assists"] + $player["assists"];


            /* ============================================
            END SEASON - Player Rating Calculation
            ============================================ */

            if ((float)$player["rating"] > 0) {

                // Player has a rating this season:
                // Calculate the average as before.
                $rating = (
                    $archive["rating"] * $archive["seasons"]
                    + $player["rating"]
                ) / $seasons;
            } else {

                // Player has no rating this season:
                // Decrease high historical ratings by 0.5.
                $rating = (float)$archive["rating"];

                if ($rating >= 7.0) {
                    $rating -= 0.5;
                }
            }


            $sql = "UPDATE players_archive
                    SET name = ?, age = ?, position = ?,
                        team_name = ?, seasons = ?,
                        matches = ?, goals = ?, assists = ?,
                        rating = ?
                    WHERE player_id = ?";

            $con->execute_query($sql, [
                $player["name"],
                $player["age"],
                $player["position"],
                $player["team_name"],
                $seasons,
                $matches,
                $goals,
                $assists,
                $rating,
                $id
            ]);
        } else {

            // Spieler zum ersten Mal archivieren
            $sql = "INSERT INTO players_archive
                    (player_id, name, age, position, team_name,
                     seasons, matches, goals, assists, rating)
                    VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?)";

            $con->execute_query($sql, [
                $id,
                $player["name"],
                $player["age"],
                $player["position"],
                $player["team_name"],
                $player["matches"],
                $player["goals"],
                $player["assists"],
                $player["rating"]
            ]);
        }
    }

    $players->close();


    // ============================================
    // END SEASON - Inactive Players Rating Decay
    // ============================================

    // Players with no matches and no rating this season
    // lose 0.5 from their archived rating if it is >= 7.

    $con->query("
    UPDATE players_archive AS pa
    JOIN players AS p ON pa.player_id = p.id
    SET pa.rating = pa.rating - 0.5
    WHERE p.matches = 0
      AND p.rating = 0
      AND pa.rating >= 7
");


    // 2. Teams archivieren

    $sql = "SELECT * FROM teams WHERE matches > 0";
    $teams = $con->query($sql);

    while ($team = $teams->fetch_assoc()) {

        $id = $team["id"];

        $sql = "SELECT * FROM teams_archive WHERE team_id = ?";
        $res = $con->execute_query($sql, [$id]);
        $archive = $res->fetch_assoc();
        $res->close();

        if ($archive) {

            $sql = "UPDATE teams_archive
                    SET name = ?, nation = ?,
                        seasons = seasons + 1,
                        matches = matches + ?,
                        points = points + ?
                    WHERE team_id = ?";

            $con->execute_query($sql, [
                $team["name"],
                $team["nation"],
                $team["matches"],
                $team["points"],
                $id
            ]);
        } else {

            $sql = "INSERT INTO teams_archive
                    (team_id, name, nation, seasons, matches, points)
                    VALUES (?, ?, ?, 1, ?, ?)";

            $con->execute_query($sql, [
                $id,
                $team["name"],
                $team["nation"],
                $team["matches"],
                $team["points"]
            ]);
        }
    }

    $teams->close();


    // ============================================
    // END SEASON - Career Revenue
    // ============================================

    // Read the career team's current-season points
    // before team statistics are reset.

    $careerResult = $con->query("
        SELECT
            c.id AS career_id,
            t.points AS season_points
        FROM career AS c
        JOIN teams AS t
            ON t.id = c.team_id
        WHERE c.status = 'active'
        LIMIT 1
        FOR UPDATE
    ");

    $careerData = $careerResult->fetch_assoc();
    $careerResult->free();

    if ($careerData) {

        $careerId = (int)$careerData['career_id'];
        $seasonPoints = (int)$careerData['season_points'];

        // Base revenue: 20 million euros.
        // Additional revenue: 3 million per point.
        $seasonRevenue = calculateCareerRevenue(
            $seasonPoints
        );

        // ============================================
        // END SEASON - Update Career Finances
        // ============================================

        $con->execute_query("
            UPDATE career
            SET balance = balance + ?,
                last_season_points = ?
            WHERE id = ?
              AND status = 'active'
        ", [
            $seasonRevenue,
            $seasonPoints,
            $careerId
        ]);

        if ($con->affected_rows !== 1) {
            throw new RuntimeException(
                'Unable to update Career Mode revenue.'
            );
        }
    }

    // ============================================
    // END SEASON - Career Player Development
    // ============================================

    // Player statistics and team archives have
    // already been saved for the ending season.
    //
    // Only active Career Mode players are affected.

    $developedPlayers = applyCareerDevelopment(
        $con,
        $currentSeason
    );

    // ============================================
    // END SEASON - Career Contract Expiration
    // ============================================

    // Must run after player development and aging.
    // Expired players are saved in departure history
    // before being removed from the active squad.

    $contractResults = applyCareerContractExpiration(
        $con,
        $currentSeason
    );

    // ============================================
    // END SEASON - Career Youth Academy
    // ============================================

    // New academy players join the NEXT season.
    // This must run after contract expiration.

    $academyResults = applyCareerYouthAcademy(
        $con,
        $currentSeason + 1
    );


    // 3. Aktuelle Statistiken zurücksetzen

    $con->query(
        "UPDATE players
         SET matches = 0, goals = 0,
             assists = 0, rating = 0"
    );

    $con->query(
        "UPDATE teams
         SET matches = 0, points = 0"
    );


    // ============================================
    // END SEASON - Initialize Next Season Tournaments
    // ============================================

    $nextSeason = $currentSeason + 1;

    $competitions = [
        'league_england',
        'league_spain',
        'league_italy',
        'league_germany',
        'league_france',
        'league_portugal',
        'league_netherlands',
        'league_turkey',
        'league_rest',
        'champions',
        'europa'
    ];

    foreach ($competitions as $competition) {
        $con->execute_query(
            "INSERT INTO tournaments
            (season, competition, is_played)
         VALUES (?, ?, 0)
         ON DUPLICATE KEY UPDATE id = id",
            [$nextSeason, $competition]
        );
    }


    // ============================================
    // END SEASON - Enter Preparation Mode
    // ============================================

    $con->execute_query(
        "UPDATE season_control
         SET current_season = ?,
             phase = 'preparation'
         WHERE id = 1",
        [$nextSeason]
    );

    // Alle Änderungen speichern
    $con->commit();

    $con->close();

    header("Location: ../index.php");
    exit;
} catch (Throwable $e) {

    // Bei Fehler alles rückgängig machen
    $con->rollback();

    exit("Error while ending the season: " . $e->getMessage());
}
