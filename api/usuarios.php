<?php
require_once __DIR__ . '/_bootstrap.php';

// módulo sensível: além da checagem de permissão, exige explicitamente nível admin
$usuarioAtual = usuarioLogado();
if ($usuarioAtual['nivel'] !== 'admin') {
    responderJson(['erro' => 'Apenas administradores podem gerenciar usuários.'], 403);
}

$pdo = db();
$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    $stmt = $pdo->query('
        SELECT u.id, u.nome, u.email, u.ativo, u.ultimo_login, n.id AS nivel_id, n.nome AS nivel_nome
        FROM usuarios u JOIN niveis_acesso n ON n.id = u.nivel_acesso_id
        ORDER BY u.nome
    ');
    responderJson(['usuarios' => $stmt->fetchAll()]);
}

if ($metodo === 'GET_NIVEIS') { /* não usado via HTTP, ver endpoint abaixo */ }

$dados = corpoJson();
if (!validarCsrf($dados['csrf_token'] ?? null)) {
    responderJson(['erro' => 'Sessão inválida — recarregue a página.'], 403);
}

if ($metodo === 'POST') {
    $nome = trim($dados['nome'] ?? '');
    $email = trim($dados['email'] ?? '');
    $senha = $dados['senha'] ?? '';
    $nivelId = (int) ($dados['nivel_acesso_id'] ?? 0);

    if ($nome === '' || $email === '' || strlen($senha) < 8 || $nivelId <= 0) {
        responderJson(['erro' => 'Preencha nome, e-mail, senha (mín. 8 caracteres) e nível de acesso.'], 400);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        responderJson(['erro' => 'E-mail inválido.'], 400);
    }

    try {
        $id = criarUsuario($nome, $email, $senha, $nivelId);
        responderJson(['ok' => true, 'id' => $id], 201);
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'duplicate key')) {
            responderJson(['erro' => 'Já existe um usuário com este e-mail.'], 409);
        }
        error_log($e->getMessage());
        responderJson(['erro' => 'Erro ao criar usuário.'], 500);
    }
}

if ($metodo === 'PATCH') {
    $id = $dados['id'] ?? '';
    if ($id === '') responderJson(['erro' => 'id é obrigatório'], 400);

    // impede o admin de se auto-desativar por engano
    if ($id === $usuarioAtual['id'] && isset($dados['ativo']) && !$dados['ativo']) {
        responderJson(['erro' => 'Você não pode desativar seu próprio usuário.'], 400);
    }

    $stmt = $pdo->prepare('UPDATE usuarios SET nivel_acesso_id = :nivel, ativo = :ativo WHERE id = :id');
    $stmt->execute([
        'nivel' => (int) ($dados['nivel_acesso_id'] ?? 0),
        'ativo' => isset($dados['ativo']) ? (bool) $dados['ativo'] : true,
        'id' => $id,
    ]);
    responderJson(['ok' => true]);
}

if ($metodo === 'PUT' && ($dados['acao'] ?? '') === 'resetar_senha') {
    $id = $dados['id'] ?? '';
    $novaSenha = $dados['nova_senha'] ?? '';
    if (strlen($novaSenha) < 8) {
        responderJson(['erro' => 'A nova senha deve ter pelo menos 8 caracteres.'], 400);
    }
    $hash = password_hash($novaSenha, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('UPDATE usuarios SET senha_hash = :hash, tentativas_login = 0, bloqueado_ate = NULL WHERE id = :id');
    $stmt->execute(['hash' => $hash, 'id' => $id]);
    responderJson(['ok' => true]);
}

responderJson(['erro' => 'Método não suportado'], 405);
