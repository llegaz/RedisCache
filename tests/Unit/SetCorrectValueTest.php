<?php
/**
 * @todo review and make this work (tests here are disabled with annotation require below)
 *        -- requires PHP >= 99
 * 
 */
declare(strict_types=1);

use LLegaz\Redis\RedisCache; // à adapter
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class Bomb
{
    public function __wakeup(): void
    {
        throw new \RuntimeException('boom');
    }
}

/** @requires PHP >= 99 */
final class SetCorrectValueTest extends TestCase
{
    private function decode(string $value): mixed
    {
        // sans constructeur : aucune connexion Redis nécessaire
        $cache = (new \ReflectionClass(RedisCache::class))->newInstanceWithoutConstructor();

        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willThrowException(new \RuntimeException('logger HS'));
        (new \ReflectionProperty(RedisCache::class, 'logger'))->setValue($cache, $logger);

        $method = new \ReflectionMethod(RedisCache::class, 'setCorrectValue');

        return $method->invokeArgs($cache, [&$value]);
    }

    public function testNeverThrows(): void
    {
        $expected = (new \ReflectionClass(RedisCache::class))->getConstant('DOES_NOT_EXIST');

        self::assertSame($expected, $this->decode(serialize(new Bomb())));
    }

    public function testPaddedPayloadStaysAString(): void
    {
        $attack = ' ' . serialize(new \stdClass()) . "\n";

        self::assertSame($attack, $this->decode($attack));
    }
}