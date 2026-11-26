<?php
require_once __DIR__ . '/../config.php';
function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }
    return $pdo;
}
function q(string $sql, array $params=[]): PDOStatement {
    $st=db()->prepare($sql); $st->execute($params); return $st;
}
function one(string $sql,array $params=[]): ?array { $r=q($sql,$params)->fetch(); return $r ?: null; }
function all(string $sql,array $params=[]): array { return q($sql,$params)->fetchAll(); }
