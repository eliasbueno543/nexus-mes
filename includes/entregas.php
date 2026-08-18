<?php
/**
 * Resolve o registro de entregadores correspondente ao usuário logado.
 * Toda ação do app do entregador passa por aqui — garante que ele só
 * enxerga/altera as próprias entregas, nunca as de outra pessoa.
 */
function entregadorAtual(): ?array
{
    $usuario = usuarioLogado();
    if (!$usuario) return null;

    $stmt = db()->prepare('SELECT id, usuario_id, veiculo, placa, ativo FROM entregadores WHERE usuario_id = :uid');
    $stmt->execute(['uid' => $usuario['id']]);
    $entregador = $stmt->fetch();
    return $entregador ?: null;
}

/**
 * Confirma que uma entrega pertence ao entregador informado.
 * Usar antes de QUALQUER escrita (status, GPS, comprovante).
 */
function entregaPertenceA(string $entregaId, string $entregadorId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM entregas WHERE id = :eid AND entregador_id = :did');
    $stmt->execute(['eid' => $entregaId, 'did' => $entregadorId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Distância aproximada entre dois pontos (fórmula de Haversine), em km.
 * Usada pelo sequenciamento de rota.
 */
function distanciaKm(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $R = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}
