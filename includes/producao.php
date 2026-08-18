<?php
/**
 * Núcleo de registro de produção: cria o evento, dá entrada do produto
 * final no estoque e debita a matéria-prima da ficha técnica — tudo
 * numa transação. Usado tanto por api/producao.php (operador via web)
 * quanto por api/device/producao.php (ESP32 via MQTT bridge), para
 * nunca ter duas implementações da mesma regra de negócio.
 *
 * Lança exceção em caso de erro — quem chama decide como responder.
 */
function registrarProducao(PDO $pdo, int $maquinaId, string $produtoId, int $quantidadeBoa, int $quantidadeRefugo, ?int $turno, ?string $usuarioId): array
{
    if ($maquinaId <= 0 || $produtoId === '' || ($quantidadeBoa <= 0 && $quantidadeRefugo <= 0)) {
        throw new InvalidArgumentException('Informe máquina, produto e uma quantidade maior que zero.');
    }

    $pdo->beginTransaction();
    try {
        // 1. registra o evento de produção
        $stmt = $pdo->prepare('
            INSERT INTO producao_eventos (maquina_id, produto_id, quantidade_boa, quantidade_refugo, turno)
            VALUES (:maquina, :produto, :boa, :refugo, :turno) RETURNING id
        ');
        $stmt->execute([
            'maquina' => $maquinaId, 'produto' => $produtoId,
            'boa' => $quantidadeBoa, 'refugo' => $quantidadeRefugo, 'turno' => $turno,
        ]);
        $eventoId = $stmt->fetchColumn();

        // 2. dá entrada do produto final no estoque
        $localProdutoFinal = $pdo->prepare('SELECT localizacao_id FROM estoque WHERE produto_id = :pid ORDER BY localizacao_id LIMIT 1');
        $localProdutoFinal->execute(['pid' => $produtoId]);
        $localPA = $localProdutoFinal->fetchColumn();

        $materiaisConsumidos = [];

        if ($localPA && $quantidadeBoa > 0) {
            $pdo->prepare('
                UPDATE estoque SET quantidade = quantidade + :qtd, atualizado_em = now()
                WHERE produto_id = :pid AND localizacao_id = :loc
            ')->execute(['qtd' => $quantidadeBoa, 'pid' => $produtoId, 'loc' => $localPA]);

            $pdo->prepare('
                INSERT INTO movimentacoes_estoque (produto_id, tipo, quantidade, localizacao_destino, usuario_id, producao_evento_id)
                VALUES (:pid, \'entrada\', :qtd, :loc, :uid, :evento)
            ')->execute([
                'pid' => $produtoId, 'qtd' => $quantidadeBoa, 'loc' => $localPA,
                'uid' => $usuarioId, 'evento' => $eventoId,
            ]);
        }

        // 3. consome matéria-prima da ficha técnica automaticamente
        $totalProduzido = $quantidadeBoa + $quantidadeRefugo;

        if ($totalProduzido > 0) {
            $composicao = $pdo->prepare('SELECT materia_prima_id, quantidade_por_un FROM composicao_produto WHERE produto_final_id = :pid');
            $composicao->execute(['pid' => $produtoId]);

            foreach ($composicao->fetchAll() as $item) {
                $quantidadeConsumida = $item['quantidade_por_un'] * $totalProduzido;

                $localMp = $pdo->prepare('SELECT localizacao_id FROM estoque WHERE produto_id = :pid ORDER BY localizacao_id LIMIT 1');
                $localMp->execute(['pid' => $item['materia_prima_id']]);
                $loc = $localMp->fetchColumn();
                if (!$loc) continue;

                $pdo->prepare('
                    UPDATE estoque SET quantidade = GREATEST(quantidade - :qtd, 0), atualizado_em = now()
                    WHERE produto_id = :pid AND localizacao_id = :loc
                ')->execute(['qtd' => $quantidadeConsumida, 'pid' => $item['materia_prima_id'], 'loc' => $loc]);

                $pdo->prepare('
                    INSERT INTO movimentacoes_estoque (produto_id, tipo, quantidade, localizacao_origem, usuario_id, producao_evento_id)
                    VALUES (:pid, \'consumo_producao\', :qtd, :loc, :uid, :evento)
                ')->execute([
                    'pid' => $item['materia_prima_id'], 'qtd' => $quantidadeConsumida, 'loc' => $loc,
                    'uid' => $usuarioId, 'evento' => $eventoId,
                ]);

                $materiaisConsumidos[] = ['produto_id' => $item['materia_prima_id'], 'quantidade' => $quantidadeConsumida];
            }
        }

        $pdo->commit();
        return ['evento_id' => $eventoId, 'materiais_consumidos' => $materiaisConsumidos];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
