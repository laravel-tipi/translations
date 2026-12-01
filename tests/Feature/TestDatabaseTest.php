<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tipi\Translations\Tests\TestCase;

/*
 | The suite runs on the server TRANSLATIONS_TEST_DB names, not on one a
 | wrong port or a compatible driver happens to reach, and only on
 | supported versions: MySQL 8.4, PostgreSQL 15 or later, SQLite 3.37 or
 | later.
 */

it('runs on the configured database, in a supported version', function (): void {
    $connection = DB::connection();

    expect($connection->getDriverName())->toBe(TestCase::databaseDriver());

    match (TestCase::databaseDriver()) {
        'sqlite' => expect($connection->getDatabaseName())->toBe(':memory:')
            ->and(version_compare((string) $connection->scalar('select sqlite_version()'), '3.37.0', '>='))->toBeTrue(),
        'mysql' => expect($connection->scalar('select version()'))->not->toContain('MariaDB')->toStartWith('8.4.'),
        'pgsql' => expect($connection->scalar('select version()'))->toStartWith('PostgreSQL')
            ->and((int) $connection->scalar('show server_version_num'))->toBeGreaterThanOrEqual(150000),
    };
});

it('reaches a separate secondary database', function (): void {
    DB::connection('secondary')->getSchemaBuilder()->create('probe', fn ($table) => $table->id());

    expect(DB::connection('secondary')->getSchemaBuilder()->hasTable('probe'))->toBeTrue()
        ->and(DB::connection()->getSchemaBuilder()->hasTable('probe'))->toBeFalse();
});
