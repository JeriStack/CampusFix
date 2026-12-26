<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use CampusFix\Helpers\Logger;

$host = getenv('DB_HOST') ?: 'localhost';
$port = getenv('DB_PORT');
$db   = getenv('DB_NAME') ?: 'campusfix';
$user = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD');
$pass = $password === false ? '' : $password;

$portSegment = ($port !== false && trim($port) !== '' && ctype_digit(trim($port)))
    ? ';port=' . trim($port)
    : '';

try {
    $pdo = new PDO(
        "mysql:host={$host}{$portSegment};dbname={$db};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    Logger::exception($e, 'config/database');
    http_response_code(500);
    die('Database connection failed. Please verify your database configuration and try again.');
}
