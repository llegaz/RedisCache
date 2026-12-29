<?php

declare(strict_types=1);

namespace LLegaz\Redis\Tests\Unit;

use LLegaz\Redis\RedisAdapter as SUT;
use LLegaz\Redis\RedisClientInterface;

/**
 * RC = Redis client instead of predis
 *
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class RedisCheckTest extends \LLegaz\Redis\Tests\RedisAdapterTestBase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->redisAdapter = new SUT(
            RedisClientInterface::DEFAULTS['host'],
            RedisClientInterface::DEFAULTS['port'],
            null,
            RedisClientInterface::DEFAULTS['scheme'],
            RedisClientInterface::DEFAULTS['database'],
            RedisClientInterface::DEFAULTS['persistent']
        );
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($this->redisAdapter);
    }

    protected function getSelfClient(): RedisClientInterface
    {
        return $this->redisAdapter->getRedis();
    }

}
