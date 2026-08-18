<?php
require_once __DIR__ . '/_bootstrap.php';

exigirPermissao('alertas', 'ler');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query('SELECT * FROM alertas ORDER BY resolvido ASC, criado_em DESC LIMIT 100');
    responderJson(['alertas' => $stmt->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dados = corpoJson();
    if (!validarCsrf($dados['csrf_token'] ?? null)) {
        responderJson(['erro' => 'CSRF inválido.'], 403);
    }
    exigirPermissao('alertas', 'escrever');

    $id = $dados['id'] ?? null;
    if (!$id) {
        responderJson(['erro' => 'id é obrigatório'], 400);
    }

    $stmt = $pdo->prepare('UPDATE alertas SET resolvido = true, resolvido_em = now() WHERE id = :id');
    $stmt->execute(['id' => $id]);
    responderJson(['ok' => true]);
}

responderJson(['erro' => 'Método não suportado'], 405);
