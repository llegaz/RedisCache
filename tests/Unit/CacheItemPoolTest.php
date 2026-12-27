<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests\Unit;

use LLegaz\Cache\Pool\CacheEntryPool as SUT;
use LLegaz\Cache\RedisEnhancedCache;
use LLegaz\Redis\PredisClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Predis\Response\Status;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\InvalidArgumentException;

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

    /** @var array<string, string|array<string, string>> strings and hashes, shared by our fake redis */
    private array $store = [];

    /** @var array<string, int> */
    private array $expiries = [];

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
            ->onlyMethods(['__call', 'disconnect'])
            ->addMethods(['ping'])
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
        $predisClient->method('__call')->willReturnCallback($this->fakeRedis(...));

        /** @var RedisEnhancedCache $cache */
        $cache = (new RedisEnhancedCache('not valid', 0, null, 'lol', 0, false, $predisClient))->setDoNotUseLaxRuleFlag();
        //$cache = (new RedisEnhancedCache('not valid', 0, null, 'lol', 0, false, $this->createPredisMock()))->setDoNotUseLaxRuleFlag();
        $this->pool = new SUT($cache);
        $this->customPool = new SUT($cache, 'custom name');
        /**
         * @todo yeaah you totally have to rework this !
         */
        \LLegaz\Redis\RedisClientsPool::setOracle([
            'host' => 'not valid',
            'port' => 0,
            'scheme' => 'lol',
            'database' => 0,
            'persistent' => false,
            'client_id' => 2026
        ]);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        unset($this->pool);
        unset($this->customPool);
    }

    public function testGetDefaultPoolName(): void
    {
        $this->assertSame('DEFAULT_Cache_Pool', $this->pool->printCachePool());
    }

    public function testGetCustomPoolName(): void
    {
        $this->assertSame('Cache_Pool_custom_name', $this->customPool->printCachePool());
    }

    private function store(string $key, mixed $value): void
    {
        self::assertTrue($this->pool->save($this->pool->getItem($key)->set($value)));
    }

    private function assertMiss(string $key): void
    {
        self::assertFalse($this->pool->hasItem($key));
        $item = $this->pool->getItem($key);
        self::assertFalse($item->isHit());
        self::assertNull($item->get());
    }

    public function testMiss(): void
    {
        self::assertSame('unknown', $this->pool->getItem('unknown')->getKey());
        $this->assertMiss('unknown');
    }

    public function testGetItemsReturnsEveryKeyIncludingMisses(): void
    {
        $this->store('hit', 'value');

        $found = [];
        foreach ($this->pool->getItems(['hit', 'miss']) as $key => $item) {
            self::assertSame((string) $key, $item->getKey());
            $found[$key] = $item->isHit();
        }

        self::assertEquals(['hit' => true, 'miss' => false], $found);
    }

    public function testGetItemsWithNoKeys(): void
    {
        $items = iterator_to_array($this->pool->getItems([]));
        self::assertCount(0, $items);
    }

    public static function values(): iterable
    {
        yield 'string' => ['text'];
        yield 'empty string' => [''];
        yield 'zero' => [0];
        yield 'float' => [1.5];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'null' => [null];
        yield 'array' => [['a' => 1, 'b' => [null, false]]];
        yield 'object' => [(object) ['a' => 1]];
    }

    #[DataProvider('values')]
    public function testRoundTripPreservesType(mixed $value): void
    {
        $this->store('key', $value);
        $item = $this->pool->getItem('key');

        self::assertTrue($item->isHit());
        is_object($value)
            ? self::assertEquals($value, $item->get())
            : self::assertSame($value, $item->get());
    }

    public function testSetWithoutSaveDoesNotPersist(): void
    {
        $item = $this->pool->getItem('key');

        self::assertSame($item, $item->set('value'));
        self::assertSame($item, $item->expiresAfter(60));
        self::assertSame($item, $item->expiresAt(null));
        $this->assertMiss('key');
    }

    public static function expirations(): iterable
    {
        yield 'past date' => ['expiresAt', new \DateTimeImmutable('-1 hour')];
        yield 'zero ttl' => ['expiresAfter', 0];
        yield 'negative ttl' => ['expiresAfter', -1];
    }

    #[DataProvider('expirations')]
    public function testExpiredItemIsAMiss(string $method, mixed $when): void
    {
        $this->store('key', 'old');
        $item = $this->pool->getItem('key')->set('new');
        $item->$method($when);
        $this->pool->save($item);

        $this->assertMiss('key');
    }

    public function testFutureExpirationIsAHit(): void
    {
        $item = $this->pool->getItem('key')->set('value')->expiresAfter(new \DateInterval('PT1H'));
        $this->pool->save($item);

        self::assertTrue($this->pool->getItem('key')->isHit());
    }

    public function testDelete(): void
    {
        $this->store('a', 1);
        $this->store('b', 2);
        $this->store('c', 3);

        self::assertTrue($this->pool->deleteItem('a'));
        self::assertTrue($this->pool->deleteItems(['b', 'unknown']));
        self::assertTrue($this->pool->deleteItem('unknown'));
        $this->assertMiss('a');
        $this->assertMiss('b');
        self::assertTrue($this->pool->hasItem('c'));
    }

    public function testDeferredIsVisibleThenCommitted(): void
    {
        self::assertTrue($this->pool->saveDeferred($this->pool->getItem('key')->set('first')));
        self::assertTrue($this->pool->saveDeferred($this->pool->getItem('key')->set('last')));

        self::assertTrue($this->pool->hasItem('key'));
        self::assertSame('last', $this->pool->getItem('key')->get());
        self::assertFalse($this->customPool->hasItem('key'));

        self::assertTrue($this->pool->commit());
        self::assertSame('last', $this->pool->getItem('key')->get());
    }

    public function testCommitWithNothingDeferred(): void
    {
        self::assertTrue($this->pool->commit());
    }

    public static function removals(): iterable
    {
        yield 'deleteItem' => ['deleteItem', ['key']];
        yield 'deleteItems' => ['deleteItems', [['key']]];
        yield 'clear' => ['clear', []];
    }

    #[DataProvider('removals')]
    public function testRemovalDiscardsDeferred(string $method, array $args): void
    {
        $this->pool->saveDeferred($this->pool->getItem('key')->set('value'));

        self::assertTrue($this->pool->$method(...$args));
        $this->pool->commit();

        $this->assertMiss('key');
    }

    public function testPoolsAreIsolated(): void
    {
        $this->store('key', 'first');
        self::assertFalse($this->customPool->hasItem('key'));

        $this->customPool->save($this->customPool->getItem('key')->set('second'));
        self::assertSame('first', $this->pool->getItem('key')->get());

        self::assertTrue($this->customPool->clear());
        self::assertTrue($this->pool->hasItem('key'));
    }

    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        foreach (str_split('{}()/\\@:') as $char) {
            yield "reserved $char" => ["a{$char}b"];
        }
    }

    #[DataProvider('invalidKeys')]
    public function testInvalidKeyIsRejectedEverywhere(string $key): void
    {
        $calls = [
            fn () => $this->pool->getItem($key),
            // getItems peut être paresseux : on force l'itération
            fn () => iterator_to_array($this->iterate($this->pool->getItems(['ok', $key]))),
            fn () => $this->pool->hasItem($key),
            fn () => $this->pool->deleteItem($key),
            fn () => $this->pool->deleteItems(['ok', $key]),
        ];

        foreach ($calls as $index => $call) {
            try {
                $call();
                self::fail("Appel n°$index : InvalidArgumentException attendue");
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function iterate(iterable $items): \Generator
    {
        yield from $items;
    }

    public function testMinimumRequiredKeyIsSupported(): void
    {
        $key = 'AZaz09_.' . str_repeat('x', 56); // 64 caractères

        $this->store($key, 'value');

        self::assertSame('value', $this->pool->getItem($key)->get());
    }

    public static function saveMethods(): iterable
    {
        yield 'save' => ['save'];
        yield 'saveDeferred' => ['saveDeferred'];
    }

    /** Foreign items (from other libs) are rejected: their TTL is unreadable. Not required by PSR-6. */
    #[DataProvider('saveMethods')]
    public function testForeignItemIsNotStored(string $method): void
    {
        $foreign = $this->createMock(CacheItemInterface::class);
        $foreign->method('getKey')->willReturn('foreign');
        $foreign->expects(self::never())->method('set');

        try {
            self::assertFalse($this->pool->$method($foreign));
        } catch (InvalidArgumentException $e) {
            $this->addToAssertionCount(1);
        }

        $this->pool->commit();
        $this->assertMiss('foreign');
    }

    /** @param array<mixed> $args */
    private function fakeRedis(string $command, array $args): mixed
    {
        foreach ($this->expiries as $key => $time) {
            if ($time <= time()) {
                unset($this->store[$key], $this->expiries[$key]);
            }
        }

        $key = is_string($args[0] ?? null) ? $args[0] : '';
        $ok = Status::get('OK');

        switch (strtolower($command)) {
            case 'client':
                return strtolower((string) ($args[0] ?? '')) === 'list'
                    ? [['id' => '1', 'addr' => '127.0.0.1:50000', 'name' => '', 'db' => '0', 'cmd' => 'client']]
                    : $ok;
            case 'get':
                return $this->store[$key] ?? null;
            case 'mget':
                $keys = is_array($args[0]) ? $args[0] : $args;

                return array_map(fn ($k) => $this->store[$k] ?? null, array_values($keys));
            case 'set':
                $this->store[$key] = (string) $args[1];
                unset($this->expiries[$key]);
                $unit = strtoupper((string) ($args[2] ?? ''));
                if ($unit === 'EX' || $unit === 'PX') {
                    $this->expiries[$key] = time() + (int) ($unit === 'EX' ? $args[3] : $args[3] / 1000);
                }

                return $ok;
            case 'setex':
                $this->store[$key] = (string) $args[2];
                $this->expiries[$key] = time() + (int) $args[1];

                return $ok;
            case 'mset':
                foreach ($args[0] as $k => $v) {
                    $this->store[$k] = (string) $v;
                    unset($this->expiries[$k]);
                }

                return $ok;
            case 'hget':
                return $this->store[$key][$args[1]] ?? null;
            case 'hmget':
                return array_map(fn ($f) => $this->store[$key][$f] ?? null, array_values($args[1]));
            case 'hset':
                $isNew = !isset($this->store[$key][$args[1]]);
                $this->store[$key][$args[1]] = (string) $args[2];

                return (int) $isNew;
            case 'hmset':
                foreach ($args[1] as $field => $v) {
                    $this->store[$key][$field] = (string) $v;
                }

                return $ok;
            case 'hexists':
                return (int) isset($this->store[$key][$args[1]]);
            case 'exists':
                return (int) isset($this->store[$key]);
            case 'expire':
                if (!isset($this->store[$key])) {
                    return 0;
                }
                $this->expiries[$key] = time() + (int) $args[1];

                return 1;
            case 'del':
                $count = 0;
                foreach (is_array($args[0]) ? $args[0] : $args as $k) {
                    $count += (int) isset($this->store[$k]);
                    unset($this->store[$k], $this->expiries[$k]);
                }

                return $count;
            case 'flushdb':
            case 'flushall':
                $this->store = $this->expiries = [];

                return $ok;
            default:
                self::fail("Redis command not faked: $command");
        }
    }
}
