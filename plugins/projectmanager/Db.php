<?php

class Db
{
    private static $pdo;

    public static function set($pdo)
    {
        self::$pdo = $pdo;
    }

    public static function pdo()
    {
        return self::$pdo;
    }
}
