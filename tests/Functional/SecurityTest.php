<?php

declare(strict_types=1);

use LLegaz\Cache\Pool\CacheEntryPool;
use LLegaz\Cache\RedisCache as SUT;
use LLegaz\Cache\RedisEnhancedCache as SUT2;

/**
 * @todo trigger exception on "\" character
 *
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class SecurityTest extends \PHPUnit\Framework\TestCase
{
    protected SUT $cache;

    protected CacheEntryPool $pool;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = new SUT();
        $this->pool = new CacheEntryPool(new SUT2());

        $this->cache->clear();
        $this->pool->clear();
    }
    /**
     * Security test: Ensure special characters in keys don't cause
     * command injection or unexpected behavior.
     */
    public function testSpecialCharactersDoNotCauseInjectionPSR16(): void
    {
        // Attempt "injection-like" patterns
        $dangerousKeys = [
            'key|FLUSHALL',
            'key`FLUSHALL`',
            'key$(FLUSHALL)',
        ];

        $this->cache->set('canary', 'chirp');

        foreach ($dangerousKeys as $key) {
            // Should work without executing any injection
            $this->cache->set($key, 'safe_value');
            $this->assertEquals('safe_value', $this->cache->get($key));
            $this->cache->delete($key);
        }

        // Verify no side effects (cache not flushed)
        $this->assertEquals('chirp', $this->cache->get('canary'));
    }

    public function testSpecialCharactersDoNotCauseInjectionPSR6(): void
    {

        // Attempt "injection-like" patterns
        $dangerousKeys = [
            'key|FLUSHALL',
            'key`FLUSHALL`',
            'key$(FLUSHALL)',
        ];

        $item = $this->pool->getItem('canary');
        $item->set('chirp');
        $this->pool->save($item);

        foreach ($dangerousKeys as $key) {
            // Should work without executing any injection
            $item = $this->pool->getItem($key);
            $item->set('safe value!');
            $this->pool->save($item);
            $this->assertEquals('safe value!', $this->pool->getItem($key)->get());
            $this->pool->deleteItem($key);
        }

        // Verify no side effects (cache not flushed)
        $this->assertEquals('chirp', $this->pool->getItem('canary')->get());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function values(): iterable
    {
        yield 'serialized object' => ['O:8:"stdClass":0:{}'];
        yield 'object with leading space' => [' O:8:"stdClass":0:{}'];
        yield 'serialized false' => ['b:0;'];
        yield 'serialized null' => ['N;'];
        yield 'false positive' => ['a: see below'];
        yield 'truncated' => ['a:2:{'];
        yield 'empty' => [''];
        yield 'null bytes' => ["a\0b"];
        yield 'false' => [false];
        yield 'null' => [null];
        yield 'zero' => [0];
        yield 'infinite float' => [INF];
        yield 'nested array' => [['a' => [new \stdClass()]]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('values')]
    public function testRoundTrip(mixed $value): void
    {
        $cache = new SUT();
        $cache->set('k', $value);

        self::assertSame(serialize($value), serialize($cache->get('k')));
    }
}
