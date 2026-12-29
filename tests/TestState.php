<?php

declare(strict_types=1);

namespace LLegaz\Cache\Tests;

/**
 * Static Class Property: used to spread variables across non isolated tests processes
 *
 *
 * @package RedisCache
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class TestState
{
    //public static bool $adapterClassDisplayed = false;

    /**
     * keep the persistent connection to redis server id
     *
     * @var int
     */
    public static int $pid = 0;
}
