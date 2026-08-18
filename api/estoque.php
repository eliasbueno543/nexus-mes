<?php
require_once __DIR__ . '/_bootstrap.php';

exigirPermissao('estoque', 'ler');

$pdo = db();
$tipo = $_GET['tipo'] ?? null;
$busca = $_GET['busca'] ?? null;

$sql = '
    SELECT p.id, p.nome, p.tipo, p.unidade, e.localizacao_id, e.quantidade, e.quantidade_minima
    FROM produtos p
    JOIN estoque e ON e.produto_id = p.id
    WHERE 1=1
';
$params = [];

if ($tipo) {
    $sql .= ' AND p.tipo = :tipo';
    $params['tipo'] = $tipo;
}
if ($busca) {
    $sql .= ' AND (p.nome ILIKE :busca OR p.id ILIKE :busca)';
    $params['busca'] = "%$busca%";
}

$sql .= ' ORDER BY p.nome';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

responderJson(['itens' => $stmt->fetchAll()]);
