<?php

class DbPlugin extends AbstractPicoPlugin
{
    public function onConfigLoaded(array &$config)
    {
        if (!isset($config['database'])) {
            return;
        }

        $db = $config['database'];

        $dsn = "pgsql:host={$db['host']};port={$db['port']};dbname={$db['dbname']}";

        $pdo = new PDO($dsn, $db['user'], $db['password']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        Db::set($pdo);
    }
}
