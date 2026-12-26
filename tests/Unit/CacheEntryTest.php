<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests\Unit;

use DateInterval;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use LLegaz\Cache\Entry\CacheEntry as SUT;
use LLegaz\Cache\RedisCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CacheEntryTest extends TestCase
{
    protected SUT $entry;

    protected function setUp(): void
    {
        $this->entry = new SUT('key');
    }

    private function assertExpiresIn(int $seconds): void
    {
        self::assertEqualsWithDelta($seconds, $this->entry->getTTL(), 1);
        self::assertNotNull($this->entry->getExpirationDate());
        self::assertEqualsWithDelta(time() + $seconds, $this->entry->getExpirationDate()->getTimestamp(), 1);
    }

    public function testDefaultState(): void
    {
        self::assertSame('key', $this->entry->getKey());
        self::assertNull($this->entry->get());
        self::assertFalse($this->entry->isHit());
        self::assertSame(-1, $this->entry->getTTL());
        self::assertNull($this->entry->getExpirationDate());
        self::assertFalse($this->entry->isExpired());
    }

    /**
     * 
     * @return array<string, mixed>
     */
    public static function values(): array
    {
        return [
            'null' => [null],
            'false' => [false],
            'zero' => [0],
            'empty string' => [''],
            'empty array' => [[]],
            'binary' => ["\0\xFF"],
            'object' => [new \stdClass()],
        ];
    }

    #[DataProvider('values')]
    public function testValueIsKeptAsIs(mixed $value): void
    {
        self::assertSame($this->entry, $this->entry->set($value));
        self::assertSame($value, $this->entry->get());
        self::assertFalse($this->entry->isHit());
    }

    public function testHitAndMiss(): void
    {
        self::assertTrue($this->entry->hit()->isHit());
        self::assertFalse($this->entry->miss()->isHit());
    }

    /**
     * 
     * @return array<string, array<int, mixed>>
     */
    public static function durations(): array
    {
        return [
            'one second' => [1, 1],
            'one hour' => [3600, 3600],
            'interval' => [new DateInterval('PT1H'), 3600],
            'null' => [null, RedisCache::DAY_EXPIRATION_TIME],
        ];
    }

    #[DataProvider('durations')]
    public function testExpiresAfter(int|DateInterval|null $time, int $expected): void
    {
        self::assertSame($this->entry, $this->entry->expiresAfter($time));
        $this->assertExpiresIn($expected);
        self::assertFalse($this->entry->isExpired());
    }

    /**
     * 
     * @return array<string, list<DateInterval|int>>
     */
    public static function alreadyExpired(): array
    {
        $inverted = new DateInterval('PT1H');
        $inverted->invert = 1;

        return [
            'zero' => [0],
            'negative' => [-1],
            'huge negative' => [PHP_INT_MIN],
            'inverted interval' => [$inverted],
        ];
    }

    #[DataProvider('alreadyExpired')]
    public function testNonPositiveDurationExpires(int|DateInterval $time): void
    {
        $this->entry->expiresAfter($time);

        self::assertSame(0, $this->entry->getTTL());
        self::assertTrue($this->entry->isExpired());
    }

    public function testExpiresAtFutureInAnotherTimezone(): void
    {
        $date = new DateTimeImmutable('+1 hour', new DateTimeZone('Asia/Tokyo'));
        $this->entry->expiresAt($date);

        $this->assertExpiresIn(3600);
    }

    public function testExpiresAtPast(): void
    {
        $this->entry->expiresAt(new DateTimeImmutable('-1 second'));

        self::assertSame(0, $this->entry->getTTL());
        self::assertTrue($this->entry->isExpired());
    }

    public function testExpiresAtNull(): void
    {
        $this->entry->expiresAt(null);

        $this->assertExpiresIn(RedisCache::DAY_EXPIRATION_TIME);
    }

    public function testLastExpirationWins(): void
    {
        $this->entry->expiresAfter(0)->expiresAfter(60);

        $this->assertExpiresIn(60);
        self::assertFalse($this->entry->isExpired());
    }

    public function testCallerCannotMutateExpiry(): void
    {
        $date = new DateTime('+1 hour');
        $this->entry->expiresAt($date);
        $date->modify('-1 day');

        $dlc = $this->entry->getExpirationDate();
        if ($dlc instanceof DateTime) {
            $dlc->modify('-1 day');
        }

        self::assertFalse($this->entry->isExpired());
    }

    public function testActuallyExpiresOverTime(): void
    {
        $this->entry->expiresAfter(1);
        sleep(2);

        self::assertTrue($this->entry->isExpired());
    }
}
