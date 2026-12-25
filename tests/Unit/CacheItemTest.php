<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests\Unit;

/**
 * Test PSR-6 implementation
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class CacheItemTest extends CacheEntryTest
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
    }

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * @todo just do
     * get value + get key
     * test on empty pool
     */
    public function testGet()
    {
        $this->assertFalse(false);
    }

    public function testSet()
    {
        $this->assertFalse(false);
    }

    /**
     * get value + get key
     * test on "non empty" pool
     */
    public function testGetWithCacheHit()
    {
        $this->assertFalse(false);
    }

}
