<?php

namespace App\Support;

/** The organization the current request or job works for. With none set, tenant queries return nothing. */
class Tenant
{
    private static ?int $id = null;

    public static function id(): ?int { return self::$id; }

    public static function set(?int $id): void { self::$id = $id; }

    public static function run(int $id, callable $work): mixed
    {
        $before = self::$id;
        self::$id = $id;
        try {
            return $work();
        } finally {
            self::$id = $before;
        }
    }
}
