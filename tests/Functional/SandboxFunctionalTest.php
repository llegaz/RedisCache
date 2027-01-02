<?php

declare(strict_types=1);
/**
 * @todo test some functional scenario like using byte / binaries or specific encoding as redis keys
 *
 * @todo persistent !!!!!!!!!!!!! (integration suite + functional + units + automatize all those in ONE BIG SUITE !)
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */

namespace Tests\Functional;

use LLegaz\Cache\RedisEnhancedCache;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Bac à sable fonctionnel pour tester rapidement du code comme en CLI.
 *
 */
final class SandboxFunctionalTest extends TestCase
{
    #[Test]
    public function playground(): void
    {
        $this->expectNotToPerformAssertions();
        $rec = (new RedisEnhancedCache());
        $rec = (new RedisEnhancedCache())->setAllKeysToStringFlag();
        $return = $rec->storeToPool(['fooo', 'baar']);
        $this->log($return == 1 ? '' : 'x');
        $return = $rec->storeToPool(['fooo']);
        $this->log($return == 1 ? '' : 'x');
        $return = $rec->storeToPool(['fooo' => null, 'baar' => null]);
        $this->log($return == 1 ? '' : 'x');
        $return = $rec->storeToPool(['fooo' => null]);
        $this->log($return == 1 ? '' : 'x');

        /**
         * @todo typical scenario about why our RedisAdapter class should carry
         *       simple redis command like <code>hset</code> or <code>hmset</code> !
         */
        if (defined('LLEGAZ_DEBUG') && LLEGAZ_DEBUG) {
            $return = $rec->getRedis()->hset('test', (string) 0, 'fooo');
            $this->log($return == 1 ? '' : 'x');
            $return = $rec->getRedis()->hmset('test', ['fooo', 'baar']);
            $this->log($return == 1 ? '' : 'x');
        }
    }

    public function testStoreToPoolWithInvalidKeyException(): void
    {
        $rec = new RedisEnhancedCache();
        $this->expectException(\LLegaz\Cache\Exception\InvalidKeyException::class);
        $return = $rec->storeToPool(['%=%=% item does not exist %=%=%' => 'fooo']);
        $this->log($return);
    }

    public function testStoreToPoolWithInvalidArgumentException(): void
    {
        $rec = new RedisEnhancedCache();
        $this->expectException(\LLegaz\Cache\Exception\InvalidArgumentException::class);
        $return = $rec->storeToPool(['fooo' => '%=%=% item does not exist %=%=%', 'baar' => '%=%=% item does not exist %=%=%']);
        $this->log($return);
    }

    public function testPoolGetItemsSingleKey(): void
    {
        $rec = new RedisEnhancedCache();
        $expected = 'gobelin+dwarf=gwarf';
        $cachePool = new \LLegaz\Cache\Pool\CacheEntryPool($rec);
        $gwarf = $cachePool->getItem('gwarf');
        $gwarf->set($expected);
        $cachePool->save($gwarf);
        $items = $cachePool->getItems(['gwarf']);
        foreach ($items as $item) {
            $this->assertSame($expected, $item->get());
        }
    }

    private function log(mixed ...$vars): void
    {
        foreach ($vars as $var) {
            fwrite(STDERR, print_r($var, true)/* . PHP_EOL*/);
        }
    }
}
