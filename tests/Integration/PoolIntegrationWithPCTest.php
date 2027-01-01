<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests\Integration;

use Cache\IntegrationTests\CachePoolTest;
use LLegaz\Cache\Pool\CacheEntryPool as SUT;
use LLegaz\Cache\RedisEnhancedCache;
use LLegaz\Cache\Tests\TestState as pcState;
use LLegaz\Redis\Tests\TestState;
use PHPUnit\Framework\Attributes\Before;
use Psr\Cache\CacheItemPoolInterface;

if (!defined('SKIP_INTEGRATION_TESTS')) {
    define('SKIP_INTEGRATION_TESTS', true);
}

/**
 * Test PSR-6 implementation with <b>Persistent Connections</b>
 *
 * check @link https://github.com/php-cache/integration-tests
 *
 * @todo refactor needed here in accordance with cache-integration (prolly strip all those TE testing)
 * @todo don't forget to test/handle states (and states resetting) in Persistent connection (next incoming refactor)
 */
class PoolIntegrationWithPCTest extends CachePoolTest
{
    private static string $bigKey = '';

    public static function setUpBeforeClass(): void
    {
        //36 KB
        for ($i = 36864; $i > 0; $i--) {
            self::$bigKey .= 'a';
        }
        parent::setUpBeforeClass();
    }

    /**
     * @before
     */
    #[Before]
    public function setupService(): void
    {
        parent::setupService();
        /** @phpstan-ignore-next-line */
        if (SKIP_INTEGRATION_TESTS) {
            $this->markTestSkipped('INTEGRATION TESTS are skipped when executing Units tests only.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        /** @phpstan-ignore-next-line */
        if (SKIP_INTEGRATION_TESTS) {
            // don't forget that tests are deleoppers' tools (and not only an approval seal)
            $this->markTestSkipped('INTEGRATION TESTS are skipped when executing Units tests only.');
        }
    }

    /**
     *
     * Data provider for invalid array keys.
     *
     * @return non-empty-list<array<int, string>>
     */
    public static function invalidKeys(): array
    {
        $bigKey = '';
        //36 KB
        for ($i = 36864; $i > 0; $i--) {
            $bigKey .= 'a';
        }

        return  array_merge(
            parent::invalidKeys(),
            array_merge(
                self::invalidArrayKeys(),
                [
                [''],
                ['key with withespace'],
                [self::$bigKey]
            ]
            )
        );
    }


    /**
     * We now have less key scenarios with keys restrained to strings type
     * (which is the case thanks to PSR-16 v3 from <b>psr/simple-cache</b> repository).
     *
     * @link https://github.com/php-fig/simple-cache The <b>psr/simple-cache</b> repository.
     *
     * @return array<int, array<string>>
     */
    public static function invalidArrayKeys(): array
    {
        return [
            [''],
            ['{str'],
            ['rand{'],
            ['rand{str'],
            ['rand}str'],
            ['rand\\str'],
            ['key with withespace'],
            ['key   with    tabs'],
            ['key' . PHP_EOL . 'with' . PHP_EOL . 'CRLF'],
            ['key\nFLUSHALL'], // insecure key
            [self::$bigKey],
        ];
    }


    /**
     *  @todo TypeError suite tests needed see <code>CacheIntegrationTest</code> class
     *
     * @done in cache/integration-tests 1.0.5
     */
    /**
     * @todo uncomment these to test on pool fields expiration (later)
     *
     * @return void
     *//*
    public function testCommittedItemStillExpires(): void
    {
        $item = $this->cache->getItem('deferred_ttl')->set('value')->expiresAfter(2);
        $this->cache->saveDeferred($item);
        $this->cache->commit();

        sleep(3);

        $this->assertFalse($this->cache->hasItem('deferred_ttl'));
    }*/

    /**
     *
     * @return CacheItemPoolInterface
     */
    public function createCachePool(): CacheItemPoolInterface
    {
        $cache = new RedisEnhancedCache('localhost', 6379, null, 'tcp', 0, true);

        /**
         * @todo handle persistent conn id
         */
        if (!pcState::$pid) {

        }
        /**

        /**
         * display adapter class used (Predis or php-redis)
         *
         * @todo work to display this before php units and test suite start
         */
        if (!TestState::$adapterClassDisplayed) {
            TestState::$adapterClassDisplayed = true;
            fwrite(STDERR, PHP_EOL);
            dump($cache->getRedis()->toString() . ' adapter used.');
        }

        return new SUT($cache->setDoNotUseLaxRuleFlag());
    }
}
