<?php
/**
 * NEXUS MES · Worker de alertas automáticos
 * --------------------------------------------
 * Roda periodicamente (via cron, ver docs/INSTALACAO.md) e:
 *   1. Gera alertas de estoque abaixo do mínimo
 *   2. Gera alertas de máquina parada há muito tempo
 *   3. Gera alertas de OEE baixo no dia
 *   4. Resolve automaticamente alertas cuja condição não é mais verdadeira
 *
 * Uso manual (para testar): php scripts/worker_alertas.php
 * Uso em produção (crontab -e), a cada 5 minutos:
 *   */5 * * * * /usr/bin/php /var/www/nexus-mes/scripts/worker_alertas.php >> /var/log/nexus-mes-alertas.log 2>&1
 */

if (php_sapi_name() !== 'cli') {
    die("Este script só pode ser rodado via linha de comando (cron), por segurança.\n");
}

require_once __DIR__ . '/../config/database.php';

const LIMIAR_OEE = 0.60;             // abaixo disso, gera alerta
const LIMIAR_PARADA_MINUTOS = 30;    // máquina parada há mais tempo que isso, sem "fim", gera alerta

$pdo = db();
$totalGerados = 0;
$totalResolvidos = 0;

function existeAlertaAberto(PDO $pdo, string $tipo, string $referenciaId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM alertas WHERE tipo = :tipo AND referencia_id = :ref AND resolvido = false LIMIT 1');
    $stmt->execute(['tipo' => $tipo, 'ref' => $referenciaId]);
    return (bool) $stmt->fetchColumn();
}

function criarAlerta(PDO $pdo, string $tipo, string $nivel, string $mensagem, string $referenciaId): void
{
    $stmt = $pdo->prepare('INSERT INTO alertas (tipo, nivel, mensagem, referencia_id) VALUES (:tipo, :nivel, :msg, :ref)');
    $stmt->execute(['tipo' => $tipo, 'nivel' => $nivel, 'msg' => $mensagem, 'ref' => $referenciaId]);
}

function resolverAlerta(PDO $pdo, string $tipo, string $referenciaId): void
{
    $stmt = $pdo->prepare("UPDATE alertas SET resolvido = true, resolvido_em = now() WHERE tipo = :tipo AND referencia_id = :ref AND resolvido = false");
    $stmt->execute(['tipo' => $tipo, 'ref' => $referenciaId]);
}

// ------------------------------------------------------------
// 1. Estoque abaixo do mínimo
// ------------------------------------------------------------
$itensEstoque = $pdo->query('
    SELECT p.id, p.nome, e.quantidade, e.quantidade_minima, e.localizacao_id
    FROM estoque e JOIN produtos p ON p.id = e.produto_id
    WHERE p.ativo = true
')->fetchAll();

foreach ($itensEstoque as $item) {
    $abaixoDoMinimo = $item['quantidade'] < $item['quantidade_minima'];

    if ($abaixoDoMinimo && !existeAlertaAberto($pdo, 'estoque_baixo', $item['id'])) {
        $nivel = $item['quantidade'] < ($item['quantidade_minima'] * 0.5) ? 'critico' : 'atencao';
        criarAlerta(
            $pdo, 'estoque_baixo', $nivel,
            "{$item['nome']} abaixo do estoque mínimo em {$item['localizacao_id']} (" . (int) $item['quantidade'] . '/' . (int) $item['quantidade_minima'] . ')',
            $item['id']
        );
        $totalGerados++;
        echo "[alerta novo] estoque baixo: {$item['nome']}\n";
    }

    if (!$abaixoDoMinimo) {
        resolverAlerta($pdo, 'estoque_baixo', $item['id']);
    }
}

// ------------------------------------------------------------
// 2. Máquinas paradas há muito tempo (sem "fim" preenchido)
// ------------------------------------------------------------
$paradasAbertas = $pdo->query("
    SELECT pm.id, pm.maquina_id, pm.motivo, pm.inicio, m.nome AS maquina_nome,
           EXTRACT(EPOCH FROM (now() - pm.inicio)) / 60.0 AS minutos_parada
    FROM paradas_maquina pm JOIN maquinas m ON m.id = pm.maquina_id
    WHERE pm.fim IS NULL
")->fetchAll();

foreach ($paradasAbertas as $parada) {
    $refId = 'parada-' . $parada['id'];
    if ($parada['minutos_parada'] >= LIMIAR_PARADA_MINUTOS && !existeAlertaAberto($pdo, 'maquina_parada', $refId)) {
        criarAlerta(
            $pdo, 'maquina_parada', 'critico',
            "{$parada['maquina_nome']} parada há " . round($parada['minutos_parada']) . " minutos ({$parada['motivo']})",
            $refId
        );
        $totalGerados++;
        echo "[alerta novo] máquina parada: {$parada['maquina_nome']}\n";
    }
}

// ------------------------------------------------------------
// 3. OEE baixo no dia
// ------------------------------------------------------------
$oeeHoje = $pdo->query("
    SELECT maquina_id, maquina_nome,
           ROUND((disponibilidade * performance * qualidade)::numeric, 4) AS oee
    FROM vw_oee_diario
    WHERE dia = date_trunc('day', now())
")->fetchAll();

foreach ($oeeHoje as $m) {
    $refId = 'oee-' . $m['maquina_id'] . '-' . date('Y-m-d');
    if ($m['oee'] !== null && $m['oee'] < LIMIAR_OEE && !existeAlertaAberto($pdo, 'oee_baixo', $refId)) {
        criarAlerta(
            $pdo, 'oee_baixo', 'atencao',
            "{$m['maquina_nome']} com OEE de " . round($m['oee'] * 100, 1) . "% hoje, abaixo da meta de " . (LIMIAR_OEE * 100) . '%',
            $refId
        );
        $totalGerados++;
        echo "[alerta novo] OEE baixo: {$m['maquina_nome']}\n";
    }
}

echo "Worker concluído. Alertas novos: $totalGerados.\n";
