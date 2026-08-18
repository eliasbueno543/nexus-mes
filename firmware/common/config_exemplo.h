/**
 * NEXUS MES · Template de configuração do firmware
 * ----------------------------------------------------
 * Copie este arquivo para "config.h" na MESMA pasta do .ino que você
 * for gravar, e preencha com os valores reais.
 *
 * NUNCA suba o config.h real (com senhas e certificado) para um
 * repositório público — só o config_exemplo.h deve ir para lá.
 */

#ifndef NEXUS_CONFIG_H
#define NEXUS_CONFIG_H

// --- Wi-Fi ---
#define WIFI_SSID     "NOME_DA_SUA_REDE"
#define WIFI_PASSWORD "SENHA_DA_SUA_REDE"

// --- MQTT ---
#define MQTT_HOST     "mqtt.seudominio.com.br"   // ou o IP do servidor na rede local
#define MQTT_PORT     8883                        // 8883 = MQTT com TLS
#define MQTT_USERNAME "nexus_mqtt"
#define MQTT_PASSWORD "a_mesma_senha_do_.env_MQTT_PASSWORD"

// Identificador ÚNICO deste dispositivo — precisa ser IGUAL ao
// mqtt_client_id cadastrado na tabela dispositivos_iot (db/seed.sql
// já tem exemplos: 'esp32-linha1-001', 'esp32-clima-mp-001')
#define MQTT_CLIENT_ID "esp32-linha1-001"

// Tópico onde este dispositivo publica. Convenção usada no sistema:
//   nexus/producao/<linha>/contagem   → contador de produção
//   nexus/sensores/<zona>/clima       → sensores ambientais
#define MQTT_TOPIC "nexus/producao/linha1/contagem"

// Produto que esta máquina está produzindo no momento (pode virar uma
// leitura dinâmica no futuro; por agora, simples e explícito)
#define PRODUTO_ID "PA-2011"

// --- Certificado da CA (autoridade certificadora) do broker MQTT ---
// Cole aqui o CONTEÚDO do arquivo ca.crt gerado em
// docs/ESP32_MQTT_TLS.md — é assim que o ESP32 confirma que está
// falando com o broker de verdade, e não com um impostor na rede.
static const char CA_CERT[] PROGMEM = R"EOF(
-----BEGIN CERTIFICATE-----
COLE_AQUI_O_CONTEUDO_DO_SEU_ca.crt
GERADO_CONFORME_docs/ESP32_MQTT_TLS.md
-----END CERTIFICATE-----
)EOF";

#endif
