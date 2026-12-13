
<?php

// ============================================
// CAREER NAME GENERATOR - Data Loading
// ============================================

function loadCareerNames(): array
{
    static $countries = null;

    if ($countries !== null) {
        return $countries;
    }

    $path = __DIR__ . '/../data/names.json';

    if (!is_file($path)) {
        throw new RuntimeException(
            'Career names.json file was not found.'
        );
    }

    $json = file_get_contents($path);

    if ($json === false) {
        throw new RuntimeException(
            'Unable to read names.json.'
        );
    }

    $data = json_decode(
        $json,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($data)) {
        throw new RuntimeException(
            'Invalid names database.'
        );
    }

    // ============================================
    // NAME GENERATOR - Validate Country Records
    // ============================================

    $countries = [];

    foreach ($data as $entry) {
        if (
            !is_array($entry)
            || !is_string($entry['country'] ?? null)
            || !is_array($entry['firstNames'] ?? null)
            || !is_array($entry['secondNames'] ?? null)
            || count($entry['firstNames']) === 0
            || count($entry['secondNames']) === 0
        ) {
            throw new RuntimeException(
                'Invalid country entry in names.json.'
            );
        }

        $country = $entry['country'];

        if ($country === '' || isset($countries[$country])) {
            throw new RuntimeException(
                'Empty or duplicate country in names.json.'
            );
        }

        foreach (
            array_merge(
                $entry['firstNames'],
                $entry['secondNames']
            ) as $name
        ) {
            if (!is_string($name) || trim($name) === '') {
                throw new RuntimeException(
                    'Invalid name in names.json.'
                );
            }
        }

        $countries[$country] = [
            'firstNames' => array_values(
                $entry['firstNames']
            ),
            'secondNames' => array_values(
                $entry['secondNames']
            )
        ];
    }

    if (!$countries) {
        throw new RuntimeException(
            'No countries available in names.json.'
        );
    }

    return $countries;
}

// ============================================
// CAREER NAME GENERATOR - Weighted Nationality
// ============================================

function selectCareerNationality(array $countries): string
{
    $weights = require __DIR__
        . '/../config/nationality_weights.php';

    $totalWeight = 0;

    foreach ($countries as $country => $names) {
        $weight = $weights[$country] ?? 1;

        if (!is_int($weight) || $weight < 1) {
            throw new RuntimeException(
                'Invalid nationality weight.'
            );
        }

        $totalWeight += $weight;
    }

    $random = random_int(1, $totalWeight);

    foreach ($countries as $country => $names) {
        $random -= $weights[$country] ?? 1;

        if ($random <= 0) {
            return $country;
        }
    }

    throw new RuntimeException(
        'Nationality selection failed.'
    );
}

// ============================================
// CAREER NAME GENERATOR - Full Player Identity
// ============================================

function generateCareerPlayerIdentity(): array
{
    $countries = loadCareerNames();

    $nationality = selectCareerNationality(
        $countries
    );

    $names = $countries[$nationality];

    $firstNames = $names['firstNames'];
    $secondNames = $names['secondNames'];

    $firstName = $firstNames[
        random_int(0, count($firstNames) - 1)
    ];

    $secondName = $secondNames[
        random_int(0, count($secondNames) - 1)
    ];

    return [
        'name' => $firstName . ' ' . $secondName,
        'nationality' => $nationality
    ];
}
