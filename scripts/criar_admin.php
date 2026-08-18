<?php
/**
 * Cria o primeiro usuário administrador do sistema.
 * Rodar UMA VEZ, via linha de comando (nunca pelo navegador):
 *
 *   php scripts/criar_admin.php "Nome Completo" "email@empresa.com" "SenhaForte123!"
 *
 * A senha é hasheada com password_hash() antes de ir para o banco —
 * nunca é armazenada nem trafega em texto puro além deste comando local.
 */

if (php_sapi_name() !== 'cli') {
    die("Este script só pode ser rodado via linha de comando (CLI), por segurança.\n");
}

require_once __DIR__ . '/../includes/auth.php';

[, $nome, $email, $senha] = $argv + [null, null, null, null];

if (!$nome || !$email || !$senha) {
    echo "Uso: php scripts/criar_admin.php \"Nome Completo\" \"email@empresa.com\" \"SenhaForte123!\"\n";
    exit(1);
}

if (strlen($senha) < 8) {
    echo "A senha deve ter pelo menos 8 caracteres.\n";
    exit(1);
}

try {
    $id = criarUsuario($nome, $email, $senha, 1); // nivel_acesso_id 1 = admin (ver db/schema.sql)
    echo "Usuário administrador criado com sucesso. id: $id\n";
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), 'duplicate key')) {
        echo "Já existe um usuário com este e-mail.\n";
    } else {
        echo "Erro ao criar usuário: " . $e->getMessage() . "\n";
    }
    exit(1);
}
