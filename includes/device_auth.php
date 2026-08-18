<?php
/**
 * Autenticação para dispositivos (ESP32 via bridge MQTT→HTTP), separada
 * da autenticação de usuários porque um dispositivo não tem navegador,
 * cookie de sessão, nem passa por login/senha humano.
 *
 * Modelo: uma chave estática (DEVICE_API_KEY no .env) enviada no header
 * "X-Device-Key". Isso autentica "é um dispositivo legítimo do meu
 * sistema", não "qual dispositivo" — a identificação de qual sensor/linha
 * enviou o dado vem do próprio payload (mqtt_client_id), validado contra
 * a tabela dispositivos_iot.
 *
 * Isso é adequado para dispositivos atrás do bridge MQTT (que já exige
 * TLS + usuário/senha do broker para sequer publicar uma mensagem — ver
 * docs/ESP32_MQTT_TLS.md). Não é adequado para expor esses endpoints
 * direto na internet pública sem o bridge na frente.
 */
require_once __DIR__ . '/../config/database.php';

function exigirChaveDispositivo(): void
{
    $chaveEnviada = $_SERVER['HTTP_X_DEVICE_KEY'] ?? '';
    $chaveEsperada = env('DEVICE_API_KEY', '');

    if ($chaveEsperada === '' || !hash_equals($chaveEsperada, $chaveEnviada)) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['erro' => 'Chave de dispositivo inválida.']);
        exit;
    }
}

/**
 * Confere que o mqtt_client_id informado está cadastrado e ativo, e
 * atualiza o "visto por último" — é assim que o dashboard sabe se um
 * dispositivo está online/offline de verdade, não por simulação.
 */
function validarEAtualizarDispositivo(string $mqttClientId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM dispositivos_iot WHERE mqtt_client_id = :cid');
    $stmt->execute(['cid' => $mqttClientId]);
    $dispositivo = $stmt->fetch();

    if (!$dispositivo) {
        return null;
    }

    $pdo->prepare('UPDATE dispositivos_iot SET online = true, ultima_comunicacao = now() WHERE id = :id')
        ->execute(['id' => $dispositivo['id']]);

    return $dispositivo;
}
