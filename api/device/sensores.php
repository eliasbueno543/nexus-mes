<?php
/**
 * Recebe leituras de sensores ambientais (temperatura/umidade) vindas
 * de dispositivos ESP32, via o bridge MQTT→HTTP.
 *
 * Payload esperado:
 *   { "mqtt_client_id": "esp32-clima-mp-001", "temperatura": 23.4, "umidade": 51.2 }
 */
require_once __DIR__ . '/../../includes/device_auth.php';

header('Content-Type: application/json; charset=utf-8');
exigirChaveDispositivo();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não suportado']);
    exit;
}

$dados = json_decode(file_get_contents('php://input'), true) ?? [];
$mqttClientId = trim($dados['mqtt_client_id'] ?? '');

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

$pdo = db();
$inserir = $pdo->prepare('INSERT INTO sensores_leituras (dispositivo_id, tipo_leitura, valor) VALUES (:did, :tipo, :valor)');

$leituras = 0;
if (isset($dados['temperatura']) && is_numeric($dados['temperatura'])) {
    $inserir->execute(['did' => $dispositivo['id'], 'tipo' => 'temperatura', 'valor' => $dados['temperatura']]);
    $leituras++;
}
if (isset($dados['umidade']) && is_numeric($dados['umidade'])) {
    $inserir->execute(['did' => $dispositivo['id'], 'tipo' => 'umidade', 'valor' => $dados['umidade']]);
    $leituras++;
}

if ($leituras === 0) {
    http_response_code(400);
    echo json_encode(['erro' => 'Envie ao menos "temperatura" ou "umidade".']);
    exit;
}

http_response_code(201);
echo json_encode(['ok' => true, 'leituras_gravadas' => $leituras]);
