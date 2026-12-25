<?php

declare(strict_types=1);

namespace LLegaz\Cache\Entry;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use LLegaz\Cache\RedisCache;

class CacheEntry extends AbstractCacheEntry
{
    private mixed $value = null;
    private bool $isHit = false;
    private ?DateTimeImmutable $expiry = null;

    public function __construct(private readonly string $key)
    {
    }

    public function expiresAfter(int|DateInterval|null $time): static
    {
        $time ??= RedisCache::DAY_EXPIRATION_TIME;
        $now = new DateTimeImmutable();

        $this->expiry = $time instanceof DateInterval ? $now->add($time) : $now->modify(sprintf('+%d seconds', max(0, $time)));

        return $this;
    }

    public function expiresAt(?DateTimeInterface $expiration): static
    {
        if ($expiration === null) {
            return $this->expiresAfter(null);
        }

        $this->expiry = DateTimeImmutable::createFromInterface($expiration);

        return $this;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function get(): mixed
    {
        return $this->value;
    }

    public function set(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function isHit(): bool
    {
        return $this->isHit;
    }

    public function hit(): static
    {
        $this->isHit = true;

        return $this;
    }

    public function miss(): static
    {
        $this->isHit = false;

        return $this;
    }


    /** Remaining seconds, or -1 if no expiration was set */
    public function getTTL(): int
    {
        return $this->expiry === null ? -1 : max(0, $this->expiry->getTimestamp() - time());
    }

    public function isExpired(): bool
    {
        return $this->expiry !== null && $this->expiry <= new DateTimeImmutable();
    }

    /**
     * for units (shouldn't be used, use isExpired() instead)
     *
     * @return DateTimeInterface|null
     */
    public function getExpirationDate(): ?DateTimeInterface
    {
        return $this->expiry;
    }
}
