<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Test unitaire trivial du socle PHPUnit.
 *
 * Conservé comme point d'ancrage de la suite unitaire ; il ne teste aucune
 * logique applicative.
 */
class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(true);
    }
}
