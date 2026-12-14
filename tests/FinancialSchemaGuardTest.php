<?php

namespace Tests;

use App\Services\FinancialSchemaGuard;
use PHPUnit\Framework\TestCase;

class FinancialSchemaGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FinancialSchemaGuard::reset();
    }

    public function testScratchSchemaReady(): void
    {
        // Scratch DB has migration 027 (via scratch_only and now the official file).
        $_ENV['APP_ENV'] = 'e2e';
        $this->assertTrue(FinancialSchemaGuard::assertReady());
    }

    public function testProductionGateThrowsWhenCacheForcedMissing(): void
    {
        // Prime the cache as "missing" by directly setting private state via
        // reflection — a cheap stand-in for "DB is missing the index".
        $ref = new \ReflectionClass(FinancialSchemaGuard::class);
        $okProp = $ref->getProperty('ok');     $okProp->setAccessible(true); $okProp->setValue(null, false);
        $reasonProp = $ref->getProperty('reason'); $reasonProp->setAccessible(true); $reasonProp->setValue(null, 'synthetic');

        $prev = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'production';
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Financial schema not ready');
            FinancialSchemaGuard::assertReady();
        } finally {
            $_ENV['APP_ENV'] = $prev ?? 'e2e';
            FinancialSchemaGuard::reset();
        }
    }
}
