<?php
/**
 * Recebe eventos de produção vindos de dispositivos (ESP32 contador),
 * via o bridge MQTT→HTTP (scripts/mqtt_bridge.php). Não usa sessão de
 * usuário — autentica por chave de dispositivo (ver includes/device_auth.php).
 *
 * Payload esperado (JSON), publicado pelo ESP32 em MQTT e repassado
 * pelo bridge:
 *   {
 *     "mqtt_client_id": "esp32-linha1-001",
 *     "produto_id": "PA-2011",
 *     "quantidade_boa": 3,
 *     "quantidade_refugo": 0
 *   }
 */
require_once __DIR__ . '/../../includes/device_auth.php';
require_once __DIR__ . '/../../includes/producao.php';

header('Content-Type: application/json; charset=utf-8');
exigirChaveDispositivo();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não suportado']);
    exit;
}

$dados = json_decode(file_get_contents('php://input'), true) ?? [];

$mqttClientId = trim($dados['mqtt_client_id'] ?? '');
$produtoId = trim($dados['produto_id'] ?? '');
$quantidadeBoa = (int) ($dados['quantidade_boa'] ?? 0);
$quantidadeRefugo = (int) ($dados['quantidade_refugo'] ?? 0);

if ($mqttClientId === '') {
    http_response_code(400);
    echo json_encode(['erro' => 'mqtt_client_id é obrigatório.']);
    exit;
}

$dispositivo = validarEAtualizarDispositivo($mqttClientId);
if (!$dispositivo) {
    http_response_code(404);
    echo json_encode(['erro' => 'Dispositivo não cadastrado em dispositivos_iot.']);
    exit;
}
if (!$dispositivo['maquina_id']) {
    http_response_code(400);
    echo json_encode(['erro' => 'Este dispositivo não está vinculado a nenhuma máquina (dispositivos_iot.maquina_id).']);
    exit;
}

try {
    $resultado = registrarProducao(
        db(),
        (int) $dispositivo['maquina_id'],
        $produtoId,
        $quantidadeBoa,
        $quantidadeRefugo,
        null,   // turno: pode ser calculado depois a partir do horário, se precisar
        null    // usuario_id: nulo porque foi um dispositivo, não uma pessoa
    );
    http_response_code(201);
    echo json_encode(['ok' => true] + $resultado);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['erro' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Erro ao registrar produção via dispositivo: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['erro' => 'Erro ao registrar produção.']);
}
