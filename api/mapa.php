<?php
require_once __DIR__ . '/_bootstrap.php';

exigirPermissao('entregas', 'ler');
$pdo = db();

// última posição conhecida de cada entregador ativo
$posicoes = $pdo->query("
    SELECT DISTINCT ON (g.entregador_id) g.entregador_id, u.nome AS entregador_nome,
           g.latitude, g.longitude, g.criado_em
    FROM entregas_gps g
    JOIN entregadores d ON d.id = g.entregador_id AND d.ativo = true
    JOIN usuarios u ON u.id = d.usuario_id
    ORDER BY g.entregador_id, g.criado_em DESC
")->fetchAll();

// entregas ainda não concluídas, com coordenadas de destino
$entregas = $pdo->query("
    SELECT e.id, e.cliente_nome, e.endereco, e.latitude_destino, e.longitude_destino,
           e.status, e.sequencia_rota, e.entregador_id, u.nome AS entregador_nome
    FROM entregas e
    JOIN entregadores d ON d.id = e.entregador_id
    JOIN usuarios u ON u.id = d.usuario_id
    WHERE e.status IN ('pendente', 'em_rota')
      AND e.latitude_destino IS NOT NULL AND e.longitude_destino IS NOT NULL
    ORDER BY e.entregador_id, e.sequencia_rota NULLS LAST
")->fetchAll();

responderJson(['posicoes' => $posicoes, 'entregas' => $entregas, 'atualizado_em' => date('c')]);
