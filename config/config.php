<?php
/**
 * Carrega o arquivo .env para dentro de $_ENV / getenv(), sem depender
 * de nenhuma biblioteca externa (evita exigir Composer só para isso).
 */

function carregarEnv(string $caminho): void
{
    if (!file_exists($caminho)) {
        http_response_code(500);
        die('Arquivo .env não encontrado. Copie .env.example para .env e preencha os valores — veja docs/INSTALACAO.md.');
    }

    foreach (file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
        $linha = trim($linha);
        if ($linha === '' || str_starts_with($linha, '#')) {
            continue;
        }
        if (!str_contains($linha, '=')) {
            continue;
        }
        [$chave, $valor] = explode('=', $linha, 2);
        $chave = trim($chave);
        $valor = trim($valor, " \t\n\r\0\x0B\"'");

        if (!array_key_exists($chave, $_ENV)) {
            $_ENV[$chave] = $valor;
            putenv("$chave=$valor");
        }
    }
}

function env(string $chave, $padrao = null)
{
    return $_ENV[$chave] ?? getenv($chave) ?: $padrao;
}

carregarEnv(__DIR__ . '/../.env');

date_default_timezone_set('America/Sao_Paulo');

error_reporting(E_ALL);
ini_set('display_errors', env('APP_DEBUG') === 'true' ? '1' : '0');
ini_set('log_errors', '1');
