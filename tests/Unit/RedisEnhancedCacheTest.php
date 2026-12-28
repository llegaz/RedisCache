<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests\Unit;

use PHPUnit\Framework\Attributes\Group;

/**
 * <code>RedisEnhancedCache</code> tests
 *
 *
 *
 * @todo implement this
 *
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class RedisEnhancedCacheTest extends SimpleCacheTest
{
    /**
     * @todo Test RedisEnhancedCache::fetchFromPool  in depth !
     *
     * that is to say: HMGET
     */
    #[Group('todo')]
    public function testFetchFromPool(): void
    {
        $this->markTestIncomplete('todo');
    }

    #[Group('todo')]
    public function testHasInPool(): void
    {
        $this->markTestIncomplete('todo');
    }

    /*
        public function setHsetPoolExpiration(string $pool, int $expirationTime = self::HOURS_EXPIRATION_TIME): bool
        public function deleteFromPool(array $keys, string $pool): bool
        public function storeToPool(array $values, string $pool): bool    => multiple scenarios !! (test with RedisCache::DOES_NOT_EXIST var)
    */
}
