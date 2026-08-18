<?php
/**
 * Registra eventos de produção (segundo a segundo, ou por lote) e,
 * na mesma transação, consome automaticamente a matéria-prima da
 * ficha técnica (composicao_produto) e dá entrada do produto final
 * no estoque — sem nenhum passo manual.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/producao.php';

$pdo = db();
$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    exigirPermissao('producao', 'ler');

    $maquinaId = $_GET['maquina_id'] ?? null;
    $sql = "
        SELECT pe.id, pe.maquina_id, m.nome AS maquina_nome, pe.produto_id, p.nome AS produto_nome,
               pe.quantidade_boa, pe.quantidade_refugo, pe.turno, pe.criado_em
        FROM producao_eventos pe
        JOIN maquinas m ON m.id = pe.maquina_id
        JOIN produtos p ON p.id = pe.produto_id
        WHERE 1=1
    ";
    $params = [];
    if ($maquinaId) { $sql .= ' AND pe.maquina_id = :mid'; $params['mid'] = $maquinaId; }
    $sql .= ' ORDER BY pe.criado_em DESC LIMIT 50';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $maquinas = $pdo->query('SELECT id, nome, capacidade_nominal_h FROM maquinas WHERE ativa = true ORDER BY nome')->fetchAll();
    $produtos = $pdo->query("SELECT id, nome FROM produtos WHERE tipo = 'produto_final' AND ativo = true ORDER BY nome")->fetchAll();

    responderJson(['eventos' => $stmt->fetchAll(), 'maquinas' => $maquinas, 'produtos' => $produtos]);
}

if ($metodo === 'POST') {
    exigirPermissao('producao', 'escrever');

    $dados = corpoJson();
    if (!validarCsrf($dados['csrf_token'] ?? null)) {
        responderJson(['erro' => 'Sessão inválida — recarregue a página.'], 403);
    }

    try {
        $resultado = registrarProducao(
            $pdo,
            (int) ($dados['maquina_id'] ?? 0),
            trim($dados['produto_id'] ?? ''),
            (int) ($dados['quantidade_boa'] ?? 0),
            (int) ($dados['quantidade_refugo'] ?? 0),
            $dados['turno'] !== '' ? (int) ($dados['turno'] ?? null) : null,
            usuarioLogado()['id']
        );
        responderJson(['ok' => true] + $resultado, 201);
    } catch (InvalidArgumentException $e) {
        responderJson(['erro' => $e->getMessage()], 400);
    } catch (Throwable $e) {
        error_log('Erro ao registrar produção: ' . $e->getMessage());
        responderJson(['erro' => 'Erro ao registrar produção. Nada foi alterado no estoque.'], 500);
    }
}

responderJson(['erro' => 'Método não suportado'], 405);

