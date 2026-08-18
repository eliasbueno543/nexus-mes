<?php
require_once __DIR__ . '/_bootstrap.php';

$usuarioAtual = usuarioLogado();
if ($usuarioAtual['nivel'] !== 'admin') {
    responderJson(['erro' => 'Acesso negado.'], 403);
}

$stmt = db()->query('SELECT id, nome, descricao FROM niveis_acesso ORDER BY id');
responderJson(['niveis' => $stmt->fetchAll()]);
