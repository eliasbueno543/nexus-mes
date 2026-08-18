<?php
/**
 * Conexão única (singleton) com o PostgreSQL via PDO.
 * Usa prepared statements em todo o sistema — nunca concatene SQL.
 */

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s',
        env('DB_HOST', '127.0.0.1'),
        env('DB_PORT', '5432'),
        env('DB_NAME', 'nexus_mes')
    );

    try {
        $pdo = new PDO($dsn, env('DB_USER'), env('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        error_log('Falha ao conectar ao banco: ' . $e->getMessage());
        http_response_code(500);
        die('Não foi possível conectar ao banco de dados. Verifique o .env e se o PostgreSQL está rodando (docs/INSTALACAO.md).');
    }

    return $pdo;
}
