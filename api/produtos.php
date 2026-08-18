<?php
require_once __DIR__ . '/_bootstrap.php';

$pdo = db();
$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    exigirPermissao('produtos', 'ler');

    $tipo = $_GET['tipo'] ?? null;
    $busca = $_GET['busca'] ?? null;

    $sql = 'SELECT id, nome, tipo, unidade, preco_venda, custo_unitario, ativo FROM produtos WHERE 1=1';
    $params = [];
    if ($tipo && $tipo !== 'Todos') { $sql .= ' AND tipo = :tipo'; $params['tipo'] = $tipo; }
    if ($busca) { $sql .= ' AND (nome ILIKE :busca OR id ILIKE :busca)'; $params['busca'] = "%$busca%"; }
    $sql .= ' ORDER BY nome';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    responderJson(['produtos' => $stmt->fetchAll()]);
}

$dados = corpoJson();
if (!validarCsrf($dados['csrf_token'] ?? null)) {
    responderJson(['erro' => 'Sessão inválida — recarregue a página.'], 403);
}

if ($metodo === 'POST') {
    exigirPermissao('produtos', 'escrever');

    $id = trim($dados['id'] ?? '');
    $nome = trim($dados['nome'] ?? '');
    $tipo = $dados['tipo'] ?? '';
    $unidade = trim($dados['unidade'] ?? 'un');
    $precoVenda = $dados['preco_venda'] !== '' ? (float) ($dados['preco_venda'] ?? 0) : null;
    $custoUnitario = $dados['custo_unitario'] !== '' ? (float) ($dados['custo_unitario'] ?? 0) : null;

    if ($id === '' || $nome === '' || !in_array($tipo, ['materia_prima', 'produto_final'], true)) {
        responderJson(['erro' => 'id, nome e tipo (materia_prima ou produto_final) são obrigatórios.'], 400);
    }
    if (!preg_match('/^[A-Za-z0-9\-]{2,20}$/', $id)) {
        responderJson(['erro' => 'Código do produto deve conter só letras, números e hífen (2-20 caracteres).'], 400);
    }

    try {
        $stmt = $pdo->prepare('
            INSERT INTO produtos (id, nome, tipo, unidade, preco_venda, custo_unitario)
            VALUES (:id, :nome, :tipo, :unidade, :preco, :custo)
        ');
        $stmt->execute([
            'id' => $id, 'nome' => $nome, 'tipo' => $tipo, 'unidade' => $unidade ?: 'un',
            'preco' => $precoVenda, 'custo' => $custoUnitario,
        ]);
        responderJson(['ok' => true, 'id' => $id], 201);
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'duplicate key')) {
            responderJson(['erro' => 'Já existe um produto com este código.'], 409);
        }
        error_log($e->getMessage());
        responderJson(['erro' => 'Erro ao salvar produto.'], 500);
    }
}

if ($metodo === 'PUT') {
    exigirPermissao('produtos', 'escrever');

    $id = $dados['id'] ?? '';
    if ($id === '') responderJson(['erro' => 'id é obrigatório'], 400);

    $stmt = $pdo->prepare('
        UPDATE produtos SET nome = :nome, unidade = :unidade,
          preco_venda = :preco, custo_unitario = :custo, ativo = :ativo
        WHERE id = :id
    ');
    $stmt->execute([
        'nome' => trim($dados['nome'] ?? ''),
        'unidade' => trim($dados['unidade'] ?? 'un'),
        'preco' => $dados['preco_venda'] !== '' ? (float) ($dados['preco_venda'] ?? 0) : null,
        'custo' => $dados['custo_unitario'] !== '' ? (float) ($dados['custo_unitario'] ?? 0) : null,
        'ativo' => isset($dados['ativo']) ? (bool) $dados['ativo'] : true,
        'id' => $id,
    ]);
    responderJson(['ok' => true]);
}

if ($metodo === 'DELETE') {
    exigirPermissao('produtos', 'escrever');
    $id = $dados['id'] ?? '';
    if ($id === '') responderJson(['erro' => 'id é obrigatório'], 400);

    // nunca apaga de fato (protege histórico de vendas/movimentações) — apenas inativa
    $stmt = $pdo->prepare('UPDATE produtos SET ativo = false WHERE id = :id');
    $stmt->execute(['id' => $id]);
    responderJson(['ok' => true]);
}

responderJson(['erro' => 'Método não suportado'], 405);
