<?php
/**
 * Incluído no topo de todo arquivo em /api. Garante que só usuários
 * autenticados acessam a API e que a resposta é sempre JSON.
 */
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
iniciarSessaoSegura();

if (!usuarioLogado()) {
    http_response_code(401);
    echo json_encode(['erro' => 'Não autenticado.']);
    exit;
}

function responderJson($dados, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function corpoJson(): array
{
    $dados = json_decode(file_get_contents('php://input'), true);
    return is_array($dados) ? $dados : [];
}
