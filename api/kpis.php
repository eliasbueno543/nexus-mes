<?php
require_once __DIR__ . '/_bootstrap.php';

$pdo = db();

// estoque abaixo do mínimo
$estoqueBaixo = $pdo->query('
    SELECT p.id, p.nome, e.quantidade, e.quantidade_minima, e.localizacao_id
    FROM estoque e
    JOIN produtos p ON p.id = e.produto_id
    WHERE e.quantidade < e.quantidade_minima
    ORDER BY (e.quantidade::float / NULLIF(e.quantidade_minima,0)) ASC
    LIMIT 10
')->fetchAll();

// alertas em aberto
$alertas = $pdo->query('
    SELECT id, tipo, nivel, mensagem, criado_em
    FROM alertas WHERE resolvido = false
    ORDER BY criado_em DESC LIMIT 10
')->fetchAll();

// OEE de hoje por máquina
$oeeHoje = $pdo->query("
    SELECT maquina_id, maquina_nome, disponibilidade, performance, qualidade,
           ROUND((disponibilidade * performance * qualidade)::numeric, 4) AS oee
    FROM vw_oee_diario
    WHERE dia = date_trunc('day', now())
    ORDER BY maquina_nome
")->fetchAll();

// vendas do mês atual
$vendasMes = $pdo->query("
    SELECT COALESCE(SUM(receita),0) AS receita_mes, COALESCE(SUM(unidades_vendidas),0) AS unidades_mes
    FROM vw_vendas_mensais
    WHERE mes = date_trunc('month', now())
")->fetch();

// top 5 curva ABC
$curvaAbc = $pdo->query('
    SELECT c.produto_id, p.nome, c.receita_total, c.classe, c.pct_acumulado
    FROM vw_curva_abc c JOIN produtos p ON p.id = c.produto_id
    ORDER BY c.receita_total DESC LIMIT 5
')->fetchAll();

responderJson([
    'estoque_baixo' => $estoqueBaixo,
    'alertas'       => $alertas,
    'oee_hoje'      => $oeeHoje,
    'vendas_mes'    => $vendasMes,
    'curva_abc'     => $curvaAbc,
    'atualizado_em' => date('c'),
]);
