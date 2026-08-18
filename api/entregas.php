<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/entregas.php';

exigirLogin();

$pdo = db();
$entregador = entregadorAtual();

if (!$entregador) {
    responderJson(['erro' => 'Este usuário não está vinculado a um cadastro de entregador.'], 403);
}

$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    exigirPermissao('entregas', 'ler');
    $status = $_GET['status'] ?? null;

    $sql = "
        SELECT e.id, e.cliente_nome, e.endereco, e.latitude_destino, e.longitude_destino,
               e.numero_volumes, e.sequencia_rota, e.status, e.criado_em, e.entregue_em,
               c.foto_path, c.observacao AS comprovante_observacao
        FROM entregas e
        LEFT JOIN comprovantes_entrega c ON c.entrega_id = e.id
        WHERE e.entregador_id = :did
    ";
    $params = ['did' => $entregador['id']];
    if ($status && $status !== 'todas') {
        $sql .= ' AND e.status = :status';
        $params['status'] = $status;
    } else {
        // por padrão, só o dia de hoje + o que ainda não foi entregue
        $sql .= " AND (e.status != 'entregue' OR e.entregue_em::date = CURRENT_DATE)";
    }
    $sql .= ' ORDER BY e.sequencia_rota NULLS LAST, e.criado_em';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    responderJson(['entregas' => $stmt->fetchAll(), 'entregador' => $entregador]);
}

$dados = corpoJson();
if (!validarCsrf($dados['csrf_token'] ?? null)) {
    responderJson(['erro' => 'Sessão inválida — recarregue o app.'], 403);
}

if ($metodo === 'PATCH') {
    exigirPermissao('entregas', 'escrever_propria');
    $entregaId = $dados['id'] ?? '';
    $novoStatus = $dados['status'] ?? '';

    if (!in_array($novoStatus, ['em_rota', 'entregue', 'falhou'], true)) {
        responderJson(['erro' => 'Status inválido.'], 400);
    }
    if (!entregaPertenceA($entregaId, $entregador['id'])) {
        responderJson(['erro' => 'Esta entrega não pertence a você.'], 403);
    }

    $stmt = $pdo->prepare("UPDATE entregas SET status = :status, entregue_em = " . ($novoStatus === 'entregue' ? 'now()' : 'entregue_em') . " WHERE id = :id");
    $stmt->execute(['status' => $novoStatus, 'id' => $entregaId]);

    responderJson(['ok' => true]);
}

responderJson(['erro' => 'Método não suportado'], 405);
