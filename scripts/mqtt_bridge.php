<?php
/**
 * NEXUS MES · Bridge MQTT → HTTP
 * ---------------------------------
 * Em vez de implementar o protocolo MQTT em PHP (arriscado de fazer
 * errado, e reinventa a roda), este script usa o cliente `mosquitto_sub`
 * (parte do pacote mosquitto-clients, já testado e mantido pela própria
 * comunidade Mosquitto) para se inscrever nos tópicos, e repassa cada
 * mensagem recebida para a API via HTTP — que é o protocolo que o resto
 * do sistema já fala.
 *
 * Modo de usar (roda como processo contínuo, gerenciado pelo systemd —
 * ver docs/ESP32_MQTT_TLS.md):
 *
 *   mosquitto_sub -h $MQTT_HOST -p $MQTT_PORT --cafile $MQTT_CA_CERT_PATH \
 *     -u $MQTT_USERNAME -P $MQTT_PASSWORD -t 'nexus/#' -v \
 *     | php scripts/mqtt_bridge.php
 *
 * O `-v` faz o mosquitto_sub imprimir "topico payload" por linha — é
 * esse formato que este script espera ler da entrada padrão (STDIN).
 */

if (php_sapi_name() !== 'cli') {
    die("Este script só pode ser rodado via linha de comando.\n");
}

require_once __DIR__ . '/../config/config.php';

$apiBaseUrl = rtrim(env('APP_URL', 'http://localhost'), '/');
$deviceKey = env('DEVICE_API_KEY', '');

if ($deviceKey === '') {
    fwrite(STDERR, "DEVICE_API_KEY não configurada no .env — o bridge não pode autenticar na API. Abortando.\n");
    exit(1);
}

echo "[bridge] iniciado. Lendo mensagens MQTT da entrada padrão...\n";

/**
 * Encaminha o payload para a API via HTTP, com a chave de dispositivo.
 * Não deixa o bridge inteiro cair se uma chamada falhar — só loga e segue.
 */
function encaminharParaApi(string $urlCompleta, array $payload, string $deviceKey): void
{
    $ch = curl_init($urlCompleta);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-Device-Key: ' . $deviceKey],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
    ]);
    $resposta = curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erroCurl = curl_error($ch);
    curl_close($ch);

    if ($erroCurl) {
        fwrite(STDERR, "[bridge] erro de conexão com a API: $erroCurl\n");
        return;
    }
    if ($codigo >= 400) {
        fwrite(STDERR, "[bridge] API respondeu $codigo: $resposta\n");
        return;
    }
    echo "[bridge] encaminhado com sucesso ($codigo): " . substr($resposta, 0, 120) . "\n";
}

while (($linha = fgets(STDIN)) !== false) {
    $linha = trim($linha);
    if ($linha === '') continue;

    // formato do "mosquitto_sub -v": "<topico> <payload json>"
    $primeiroEspaco = strpos($linha, ' ');
    if ($primeiroEspaco === false) {
        fwrite(STDERR, "[bridge] linha ignorada (formato inesperado): $linha\n");
        continue;
    }

    $topico = substr($linha, 0, $primeiroEspaco);
    $payloadBruto = substr($linha, $primeiroEspaco + 1);

    $payload = json_decode($payloadBruto, true);
    if (!is_array($payload)) {
        fwrite(STDERR, "[bridge] payload não é JSON válido em '$topico': $payloadBruto\n");
        continue;
    }

    // roteamento por padrão de tópico — ajuste aqui se você mudar a
    // convenção de tópicos usada no firmware (ver docs/ESP32_MQTT_TLS.md)
    if (str_contains($topico, '/producao/')) {
        encaminharParaApi("$apiBaseUrl/api/device/producao.php", $payload, $deviceKey);
    } elseif (str_contains($topico, '/sensores/')) {
        encaminharParaApi("$apiBaseUrl/api/device/sensores.php", $payload, $deviceKey);
    } else {
        echo "[bridge] tópico sem rota conhecida, ignorado: $topico\n";
    }
}

echo "[bridge] entrada padrão fechada — encerrando.\n";
