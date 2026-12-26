<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests\Unit;

use LLegaz\Cache\Pool\CacheEntryPool as SUT;
use LLegaz\Cache\RedisEnhancedCache;
use LLegaz\Redis\PredisClient;
use PHPUnit\Framework\TestCase;
use Predis\Response\Status;

/**
 * Test PSR-6 implementation
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class CacheItemPoolTest extends TestCase
{
    /**
     *
     * @var \LLegaz\Cache\Pool\CacheEntryPool $pool (default pool)
     */
    protected SUT $pool;

    /**
     *
     * @var \LLegaz\Cache\Pool\CacheEntryPool $customPool
     */
    protected SUT $customPool;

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
        $predisClient = $this->getMockBuilder(PredisClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['disconnect'])
            ->addMethods([
                'ping',
                'select',
                ])
            ->getMock()
        ;
        $predisClient
            ->expects($this->any())
            ->method('disconnect')
            ->willReturnSelf()
        ;
        $predisClient
            ->expects($this->any())
            ->method('ping')
            ->willReturn(new Status('PONG'))
        ;

        /** @var RedisEnhancedCache $cache */
        $cache = (new RedisEnhancedCache())->setRedis($predisClient);
        $this->pool = new SUT($cache);
        $this->customPool = new SUT($cache, 'custom name');
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        unset($this->pool);
        unset($this->customPool);
    }

    /**
     * @todo rework deeply tests here
     */
    public function testGetDefaultPoolName(): void
    {
        $this->assertSame('DEFAULT_Cache_Pool', $this->pool->printCachePool());
    }

    public function testGetCustomPoolName(): void
    {
        $this->assertSame('Cache_Pool_custom_name', $this->customPool->printCachePool());
    }
}
