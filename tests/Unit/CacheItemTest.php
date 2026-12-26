<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests\Unit;

/**
 * Test PSR-6 implementation
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 * 
 * @todo maybe extends CacheItemPoolTest rather than CacheEntryTest that is pretty much  standalone
 *       to achieve these tests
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
    public function testGet(): void
    {
        $this->markTestIncomplete('todo');
    }

    public function testSet(): void
    {
        $this->markTestIncomplete('todo');
    }

    /**
     * get value + get key
     * test on "non empty" pool
     */
    public function testGetWithCacheHit(): void
    {
        $this->markTestIncomplete('todo');
    }

}
