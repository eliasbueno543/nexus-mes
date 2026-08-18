<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/entregas.php';

$pdo = db();
$entregador = entregadorAtual();

if (!$entregador) {
    responderJson(['erro' => 'Este usuário não está vinculado a um cadastro de entregador.'], 403);
}

$metodo = $_SERVER['REQUEST_METHOD'];

// posição mais recente de todos os entregadores ativos — usado por um futuro
// mapa ao vivo no dashboard do gestor
if ($metodo === 'GET') {
    exigirPermissao('entregas', 'ler');

    $stmt = $pdo->query("
        SELECT DISTINCT ON (g.entregador_id) g.entregador_id, u.nome AS entregador_nome,
               g.latitude, g.longitude, g.criado_em
        FROM entregas_gps g
        JOIN entregadores d ON d.id = g.entregador_id
        JOIN usuarios u ON u.id = d.usuario_id
        ORDER BY g.entregador_id, g.criado_em DESC
    ");
    responderJson(['posicoes' => $stmt->fetchAll()]);
}

if ($metodo === 'POST') {
    exigirPermissao('entregas', 'escrever_propria');

    $dados = corpoJson();
    if (!validarCsrf($dados['csrf_token'] ?? null)) {
        responderJson(['erro' => 'Sessão inválida.'], 403);
    }

    $lat = $dados['latitude'] ?? null;
    $lng = $dados['longitude'] ?? null;
    $precisao = $dados['precisao_m'] ?? null;
    $entregaId = $dados['entrega_id'] ?? null;

    if ($lat === null || $lng === null || !is_numeric($lat) || !is_numeric($lng)) {
        responderJson(['erro' => 'latitude e longitude são obrigatórias.'], 400);
    }

    if ($entregaId && !entregaPertenceA($entregaId, $entregador['id'])) {
        responderJson(['erro' => 'Esta entrega não pertence a você.'], 403);
    }

    $stmt = $pdo->prepare('
        INSERT INTO entregas_gps (entregador_id, entrega_id, latitude, longitude, precisao_m)
        VALUES (:did, :eid, :lat, :lng, :prec)
    ');
    $stmt->execute([
        'did' => $entregador['id'], 'eid' => $entregaId ?: null,
        'lat' => $lat, 'lng' => $lng, 'prec' => $precisao,
    ]);
    responderJson(['ok' => true], 201);
}

responderJson(['erro' => 'Método não suportado'], 405);
