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

    /** @var list<string> */
    private array $failingCommands = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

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
    protected function setUp(): void
    {
        parent::setUp();
        $predisClient = $this->getMockBuilder(PredisClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['__call', 'disconnect'])
            ->getMock()
        ;
        $predisClient
            ->expects($this->any())
            ->method('disconnect')
            ->willReturnSelf()
        ;

        /**
         * fakeRedis debug helper (used only for local dev)
         */
        if (defined('LLEGAZ_DEBUG') && LLEGAZ_DEBUG) {
            $predisClient->method('__call')->willReturnCallback(function (string $c, array $a) {
                try {
                    return $this->fakeRedis($c, $a);
                } catch (\Throwable $e) {
                    fwrite(STDERR, "\n$c => " . get_class($e) . ': ' . $e->getMessage() . "\n");

                    throw $e;
                }
            });
        } else {
            $predisClient->method('__call')->willReturnCallback($this->fakeRedis(...));
        }


        /** @var RedisEnhancedCache $cache */
        $cache = (new RedisEnhancedCache('not valid', 0, null, 'lol', 0, false, $predisClient))
            ->setDoNotUseLaxRuleFlag()
            //->setParanoid(false)
        ;
        $this->pool = new SUT($cache);
        $cache2 = clone $cache;
        $this->customPool = new SUT($cache2->setAllKeysToStringFlag(), 'custom name');
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $this->failingCommands = [];
        unset($this->pool, $this->customPool);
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
            $name = $item->getKey();
            self::assertSame($name, $key);
            $found[$name] = $item->isHit();
        }

        self::assertEquals(['hit' => true, 'miss' => false], $found);
    }

    public function testGetItemsWithNoKeys(): void
    {
        $items = iterator_to_array($this->pool->getItems([]));
        self::assertCount(0, $items);
    }

    /**
     *
     * @return iterable<string, array<mixed>>
     */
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

    /**
     *
     * @return iterable<string, array<mixed>>
     */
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

    /**
     *
     * @return iterable<string, array<mixed>>
     */
    public static function removals(): iterable
    {
        yield 'deleteItem' => ['deleteItem', ['key']];
        yield 'deleteItems' => ['deleteItems', [['key']]];
        yield 'clear' => ['clear', []];
    }

    /**
     *
     * @param string $method
     * @param array<mixed> $args
     * @return void
     */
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

    /**
     *
     * @return iterable<string, array<string>>
     */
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

    /**
     *
     * @param iterable<CacheItemInterface> $items
     * @return \Generator
     */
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

    /**
     *
     * @return iterable<string, array<string>>
     */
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

    public function testDeleteDeferredAlsoRemovesPersistedValue(): void
    {
        $this->store('key', 'old');
        $this->pool->saveDeferred($this->pool->getItem('key')->set('new'));

        self::assertTrue($this->pool->deleteItem('key'));
        $this->pool->commit();

        $this->assertMiss('key');
    }

    public function testGetItemsSeesDeferred(): void
    {
        $this->pool->saveDeferred($this->pool->getItem('key')->set('value'));

        foreach ($this->pool->getItems(['key']) as $item) {
            self::assertTrue($item->isHit());
            self::assertSame('value', $item->get());
        }

        /**
         * @todo remove this and understand what is happening on destructor call
         */
        self::assertTrue($this->pool->commit());
    }

    public function testNumericKey(): void
    {
        self::assertTrue($this->pool->save($this->pool->getItem('123')->set('value')));

        self::assertSame('value', $this->pool->getItem('123')->get());
    }

    public function testRedisFailureReturnsFalse(): void
    {
        $this->store('key', 'value');
        $this->failingCommands = ['del', 'hdel'];

        self::assertFalse($this->pool->deleteItem('key'));
        self::assertFalse($this->pool->deleteItems(['key']));
    }

    private function toStr(mixed $value): string
    {
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            self::fail('Expected a stringable Redis argument');
        }

        return (string) $value;
    }

    private function toInt(mixed $value): int
    {
        if (!is_numeric($value)) {
            self::fail('Expected a numeric Redis argument');
        }

        return (int) $value;
    }

    /** @return array<mixed> */
    private function toArray(mixed $value): array
    {
        if (!is_array($value)) {
            self::fail('Expected an array Redis argument');
        }

        return $value;
    }

    /** @return array<string, string> */
    private function hash(string $key): array
    {
        $value = $this->store[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * @todo class/trait this big function
     *
     * @param array<mixed> $args
     */
    private function fakeRedis(string $command, array $args): mixed
    {
        if (in_array(strtolower($command), $this->failingCommands, true)) {
            throw new \Predis\ClientException('simulated failure');
        }
        foreach ($this->expiries as $key => $time) {
            if ($time <= time()) {
                unset($this->store[$key], $this->expiries[$key]);
            }
        }

        $key = is_string($args[0] ?? null) ? $args[0] : '';
        $ok = Status::get('OK');

        switch (strtolower($command)) {
            case 'get':
                return $this->store[$key] ?? null;
            case 'mget':
                $keys = is_array($args[0]) ? $args[0] : $args;

                return array_map(fn ($k) => $this->store[$this->toStr($k)] ?? null, array_values($keys));
            case 'set':
                $this->store[$key] = $this->toStr($args[1]);
                unset($this->expiries[$key]);
                $unit = strtoupper($this->toStr($args[2] ?? ''));
                if ($unit === 'EX' || $unit === 'PX') {
                    $ttl = $this->toInt($args[3]);
                    $this->expiries[$key] = time() + ($unit === 'EX' ? $ttl : intdiv($ttl, 1000));
                }

                return $ok;
            case 'setex':
                $this->store[$key] = $this->toStr($args[2]);
                $this->expiries[$key] = time() + $this->toInt($args[1]);

                return $ok;
            case 'mset':
                foreach ($this->toArray($args[0]) as $k => $v) {
                    $this->store[(string) $k] = $this->toStr($v);
                    unset($this->expiries[(string) $k]);
                }

                return $ok;
            case 'hget':
                return $this->hash($key)[$this->toStr($args[1])] ?? null;
            case 'hmget':
                $hash = $this->hash($key);

                return array_map(
                    fn ($f) => $hash[$this->toStr($f)] ?? null,
                    array_values($this->toArray($args[1]))
                );
            case 'hset':
                $hash = $this->hash($key);
                $field = $this->toStr($args[1]);
                $isNew = !isset($hash[$field]);
                $hash[$field] = $this->toStr($args[2]);
                $this->store[$key] = $hash;

                return (int) $isNew;
            case 'hmset':
                $hash = $this->hash($key);
                foreach ($this->toArray($args[1]) as $field => $v) {
                    $hash[(string) $field] = $this->toStr($v);
                }
                $this->store[$key] = $hash;

                return $ok;
            case 'hexists':
            case 'sismember':
                return (int) isset($this->hash($key)[$this->toStr($args[1])]);
            case 'exists':
                return (int) isset($this->store[$key]);
            case 'expire':
                if (!isset($this->store[$key])) {
                    return 0;
                }
                $this->expiries[$key] = time() + $this->toInt($args[1]);

                return 1;
            case 'del':
                $count = 0;
                foreach (is_array($args[0]) ? $args[0] : $args as $k) {
                    $k = $this->toStr($k);
                    $count += (int) isset($this->store[$k]);
                    unset($this->store[$k], $this->expiries[$k]);
                }

                return $count;
            case 'flushdb':
            case 'flushall':
                $this->store = $this->expiries = [];

                return $ok;
            case 'hdel':
            case 'srem':
                $hash = $this->hash($key);
                $count = 0;
                foreach (is_array($args[1]) ? $args[1] : array_slice($args, 1) as $field) {
                    $field = $this->toStr($field);
                    $count += (int) isset($hash[$field]);
                    unset($hash[$field]);
                }
                if ($count > 0) {
                    $this->store[$key] = $hash;
                    if ($hash === []) {
                        unset($this->store[$key], $this->expiries[$key]);
                    }
                }

                return $count;
            case 'hgetall':
                return $this->store[$key] ?? [];
            case 'hkeys':
            case 'smembers':
                return array_map('strval', array_keys($this->hash($key)));
            case 'hlen':
                return count($this->hash($key));
            case 'sadd': // un set = tableau membre => '1'
                $hash = $this->hash($key);
                $count = 0;
                foreach (is_array($args[1]) ? $args[1] : array_slice($args, 1) as $member) {
                    $member = $this->toStr($member);
                    $count += (int) !isset($hash[$member]);
                    $hash[$member] = '1';
                }
                $this->store[$key] = $hash;

                return $count;
            case 'ttl': // -2 : clé absente, -1 : sans expiration
                if (!isset($this->store[$key])) {
                    return -2;
                }

                return isset($this->expiries[$key]) ? $this->expiries[$key] - time() : -1;
            case 'persist':
                $had = isset($this->expiries[$key]);
                unset($this->expiries[$key]);

                return (int) $had;
            case 'keys':
                return array_values(array_filter(
                    array_map('strval', array_keys($this->store)),
                    fn (string $k) => fnmatch($key, $k)
                ));
            case 'ping':
                return Status::get('PONG');
            case 'select': // no DB switch
                return $ok;
            default:
                self::fail("Redis command not faked: $command");
        }
    }
}
