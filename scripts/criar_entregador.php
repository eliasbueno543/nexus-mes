<?php
/**
 * Cria um usuário do tipo "entregador" + o vínculo em entregadores +
 * algumas entregas de exemplo, para testar o app de ponta a ponta.
 *
 *   php scripts/criar_entregador.php "Nome Completo" "email@empresa.com" "SenhaForte123!"
 */

if (php_sapi_name() !== 'cli') {
    die("Este script só pode ser rodado via linha de comando (CLI), por segurança.\n");
}

require_once __DIR__ . '/../includes/auth.php';

[, $nome, $email, $senha] = $argv + [null, null, null, null];

if (!$nome || !$email || !$senha) {
    echo "Uso: php scripts/criar_entregador.php \"Nome Completo\" \"email@empresa.com\" \"SenhaForte123!\"\n";
    exit(1);
}
if (strlen($senha) < 8) {
    echo "A senha deve ter pelo menos 8 caracteres.\n";
    exit(1);
}

$pdo = db();

// nivel_acesso_id do papel "entregador" — ver db/seed.sql (é o 5º nível inserido)
$nivelId = $pdo->query("SELECT id FROM niveis_acesso WHERE nome = 'entregador'")->fetchColumn();
if (!$nivelId) {
    die("Nível de acesso 'entregador' não encontrado — rode db/seed.sql primeiro.\n");
}

try {
    $pdo->beginTransaction();

    $usuarioId = criarUsuario($nome, $email, $senha, (int) $nivelId);

    $stmt = $pdo->prepare('INSERT INTO entregadores (usuario_id, veiculo, placa) VALUES (:uid, :veiculo, :placa) RETURNING id');
    $stmt->execute(['uid' => $usuarioId, 'veiculo' => 'Moto', 'placa' => 'ABC1D23']);
    $entregadorId = $stmt->fetchColumn();

    // entregas de exemplo (coordenadas de referência em São Paulo — ajuste para sua região real)
    $entregasExemplo = [
        ['Ana Souza',    'Rua Augusta, 1200 — São Paulo/SP',       -23.5570, -46.6622, 2],
        ['Carlos Lima',  'Av. Paulista, 900 — São Paulo/SP',        -23.5640, -46.6527, 1],
        ['Beatriz Alves','Rua Oscar Freire, 300 — São Paulo/SP',    -23.5620, -46.6700, 3],
    ];

    $insertEntrega = $pdo->prepare('
        INSERT INTO entregas (entregador_id, cliente_nome, endereco, latitude_destino, longitude_destino, numero_volumes, status)
        VALUES (:did, :nome, :end, :lat, :lng, :vol, \'pendente\')
    ');
    foreach ($entregasExemplo as [$clienteNome, $endereco, $lat, $lng, $volumes]) {
        $insertEntrega->execute([
            'did' => $entregadorId, 'nome' => $clienteNome, 'end' => $endereco,
            'lat' => $lat, 'lng' => $lng, 'vol' => $volumes,
        ]);
    }

    $pdo->commit();
    echo "Entregador criado com sucesso.\n";
    echo "Login: $email\n";
    echo "3 entregas de exemplo cadastradas — acesse /entregador/app.php após o login.\n";
} catch (PDOException $e) {
    $pdo->rollBack();
    if (str_contains($e->getMessage(), 'duplicate key')) {
        echo "Já existe um usuário com este e-mail.\n";
    } else {
        echo "Erro: " . $e->getMessage() . "\n";
    }
    exit(1);
}
