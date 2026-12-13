
<?php

// ============================================
// CAREER NATIONALITIES - Load Available Countries
// ============================================

function getCareerNationalities(): array
{
    static $nationalities = null;

    if ($nationalities !== null) {
        return $nationalities;
    }

    $path = __DIR__ . '/../data/names.json';

    $json = file_get_contents($path);

    if ($json === false) {
        throw new RuntimeException(
            'Unable to load nationality data.'
        );
    }

    $countries = json_decode(
        $json,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($countries)) {
        throw new RuntimeException(
            'Invalid nationality data.'
        );
    }

    $nationalities = [];

    foreach ($countries as $country) {
        $name = $country['country'] ?? null;

        if (
            is_string($name) &&
            $name !== '' &&
            mb_strlen($name) <= 100
        ) {
            $nationalities[] = $name;
        }
    }

    $nationalities = array_values(
        array_unique($nationalities)
    );

    sort($nationalities, SORT_NATURAL | SORT_FLAG_CASE);

    return $nationalities;
}
