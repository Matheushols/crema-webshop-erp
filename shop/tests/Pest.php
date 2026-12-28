<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Support/helpers.php';

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->beforeEach(function (): void {
    $this->withoutVite();
    $this->seed();
})->in('Feature', 'Contract', 'Invariants');

// Locking only shows between separate connections, so nothing here may run inside one test transaction.
pest()->extend(TestCase::class)->use(DatabaseMigrations::class)->beforeEach(function (): void {
    $this->seed();
})->in('Concurrency');
