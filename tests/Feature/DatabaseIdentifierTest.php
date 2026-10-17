<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * SQLite accepts any identifier length but MySQL rejects names over 64
 * characters, which only shows up when migrating a real database.
 */
test('every table, index and foreign key name fits MySQL limits', function () {
    $tooLong = [];

    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        $names = [
            $table,
            ...array_column(Schema::getIndexes($table), 'name'),
            ...array_column(Schema::getForeignKeys($table), 'name'),
        ];

        foreach (array_filter($names) as $name) {
            if (strlen($name) > 64) {
                $tooLong[] = $name;
            }
        }
    }

    expect($tooLong)->toBe([]);
});
