<?php
/**
 * Recalcula a ordem das entregas pendentes do entregador logado.
 *
 * Algoritmo: vizinho mais próximo (nearest neighbor) a partir do depósito.
 * Não é o ótimo matemático (isso é NP-difícil de verdade — o "problema do
 * caixeiro viajante"), mas na prática dá uma rota boa o suficiente sem
 * precisar de uma API paga de mapas, e roda instantaneamente mesmo com
 * dezenas de paradas. Se no futuro quiser rotas mais precisas (respeitando
 * ruas de verdade, mão única, trânsito), o próximo passo é trocar isso por
 * uma chamada à OSRM ou Google Directions API — a estrutura já está pronta
 * para isso, só troca a função calcularSequencia().
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/entregas.php';

exigirPermissao('entregas', 'escrever_propria');

$pdo = db();
$entregador = entregadorAtual();
if (!$entregador) {
    responderJson(['erro' => 'Este usuário não está vinculado a um cadastro de entregador.'], 403);
}

$dados = corpoJson();
if (!validarCsrf($dados['csrf_token'] ?? null)) {
    responderJson(['erro' => 'Sessão inválida.'], 403);
}

// coordenadas do depósito/ponto de partida — ajuste para o endereço real
$depositoLat = (float) ($dados['origem_lat'] ?? env('DEPOSITO_LAT', -23.5505));
$depositoLng = (float) ($dados['origem_lng'] ?? env('DEPOSITO_LNG', -46.6333));

$stmt = $pdo->prepare("
    SELECT id, latitude_destino, longitude_destino
    FROM entregas
    WHERE entregador_id = :did AND status IN ('pendente', 'em_rota')
      AND latitude_destino IS NOT NULL AND longitude_destino IS NOT NULL
");
$stmt->execute(['did' => $entregador['id']]);
$pendentes = $stmt->fetchAll();

if (empty($pendentes)) {
    responderJson(['ok' => true, 'ordem' => [], 'aviso' => 'Nenhuma entrega pendente com coordenadas cadastradas.']);
}

// vizinho mais próximo, começando do depósito
$restantes = $pendentes;
$atualLat = $depositoLat;
$atualLng = $depositoLng;
$ordem = [];
$posicao = 1;

while (!empty($restantes)) {
    $menorIndice = null;
    $menorDistancia = INF;

    foreach ($restantes as $i => $entrega) {
        $d = distanciaKm($atualLat, $atualLng, (float) $entrega['latitude_destino'], (float) $entrega['longitude_destino']);
        if ($d < $menorDistancia) {
            $menorDistancia = $d;
            $menorIndice = $i;
        }
    }

    $escolhida = $restantes[$menorIndice];
    $ordem[] = ['id' => $escolhida['id'], 'sequencia' => $posicao, 'distancia_do_anterior_km' => round($menorDistancia, 2)];

    $atualLat = (float) $escolhida['latitude_destino'];
    $atualLng = (float) $escolhida['longitude_destino'];
    unset($restantes[$menorIndice]);
    $restantes = array_values($restantes);
    $posicao++;
}

$pdo->beginTransaction();
try {
    $upd = $pdo->prepare('UPDATE entregas SET sequencia_rota = :seq WHERE id = :id');
    foreach ($ordem as $item) {
        $upd->execute(['seq' => $item['sequencia'], 'id' => $item['id']]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('Erro ao salvar sequência de rota: ' . $e->getMessage());
    responderJson(['erro' => 'Erro ao salvar a rota.'], 500);
}

$distanciaTotal = array_sum(array_column($ordem, 'distancia_do_anterior_km'));
responderJson(['ok' => true, 'ordem' => $ordem, 'distancia_total_km' => round($distanciaTotal, 2)]);
