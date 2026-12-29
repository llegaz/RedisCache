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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Bac à sable fonctionnel pour tester rapidement du code comme en CLI.
 *
 * Exécution :
 *   vendor/bin/phpunit tests/Functional/SandboxFunctionalTest.php
 *   vendor/bin/phpunit --filter testPlayground tests/Functional/SandboxFunctionalTest.php
 */
final class SandboxFunctionalTest extends TestCase
{
    #[Test]
    public function playground(): void
    {
        $this->expectNotToPerformAssertions();
        $rec = (new \LLegaz\Cache\RedisEnhancedCache());
        $rec = (new \LLegaz\Cache\RedisEnhancedCache())->setAllKeysToStringFlag();
        $return = $rec->storeToPool(['fooo', 'baar']);
        $this->log($return == 1 ? '' : 'x');
        $return = $rec->storeToPool(['fooo']);
        $this->log($return == 1 ? '' : 'x');

        $return = $rec->getRedis()->hset('test', (string) 0, 'fooo');
        $this->log($return == 1 ? '' : 'x');
        $return = $rec->getRedis()->hmset('test', ['fooo', 'baar']);
        $this->log($return == 1 ? '' : 'x');
    }

    public function testStoreToPoolWithInvalidKeyException() {
        $rec = new \LLegaz\Cache\RedisEnhancedCache();
        $this->expectException(\LLegaz\Cache\Exception\InvalidKeyException::class);
        $return = $rec->storeToPool(['%=%=% item does not exist %=%=%' => 'fooo', '%=%=% item does not exist %=%=%' => 'baar']);
        $this->log($return);
    }

    public function testStoreToPoolWithInvalidArgumentException() {
        $rec = new \LLegaz\Cache\RedisEnhancedCache();
        $this->expectException(\LLegaz\Cache\Exception\InvalidArgumentException::class);
        $return = $rec->storeToPool(['fooo' => '%=%=% item does not exist %=%=%', 'baar' => '%=%=% item does not exist %=%=%']);
        $this->log($return);
    }

    private function log(mixed ...$vars): void
    {
        foreach ($vars as $var) {
            fwrite(STDERR, print_r($var, true)/* . PHP_EOL*/);
        }
    }
}