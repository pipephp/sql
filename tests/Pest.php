<?php

use Pipe\SQL;

/** MySQL settings for the integration tests; override with DB_HOST, DB_USER, DB_PASS, DB_NAME. */
function mysql_settings(): array
{
    return [
        getenv('DB_HOST') ?: '127.0.0.1',
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASS') ?: 'pass',
        getenv('DB_NAME') ?: 'test',
    ];
}

/** Shared lazily-configured MySQL connection. */
function db(): SQL
{
    static $db = null;
    if ($db === null) {
        [$host, $user, $pass, $name] = mysql_settings();
        $db = (new SQL())->configure("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass);
    }

    return $db;
}

/** Skip the current test when no MySQL server is reachable. */
function mysql_or_skip(): void
{
    static $available = null;
    if ($available === null) {
        try {
            db()->pdo();
            $available = true;
        } catch (PDOException) {
            $available = false;
        }
    }
    if (!$available) {
        test()->markTestSkipped('MySQL is not available (set DB_HOST, DB_USER, DB_PASS, DB_NAME).');
    }
}

/** In-memory SQLite connection with a users table. */
function sqlite(): SQL
{
    $db = (new SQL())->configure('sqlite::memory:');
    $db->raw('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1)');

    return $db;
}
