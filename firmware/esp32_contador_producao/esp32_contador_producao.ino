/**
 * NEXUS MES · ESP32 — Contador de produção
 * -------------------------------------------
 * Conta pulsos de um sensor (indutivo, óptico/break-beam, ou um simples
 * botão para testar) instalado na linha de produção — cada pulso =
 * uma peça produzida. Publica a contagem acumulada via MQTT (TLS) a
 * cada PUBLISH_INTERVAL_MS, para não sobrecarregar o broker publicando
 * a cada peça individual.
 *
 * LIGAÇÃO (exemplo com sensor indutivo NPN normalmente aberto):
 *   Sensor VCC  -> ESP32 3V3 (ou 5V, dependendo do sensor — confira o datasheet)
 *   Sensor GND  -> ESP32 GND
 *   Sensor OUT  -> ESP32 GPIO 4  (PINO_SENSOR_BOA, configurado com INPUT_PULLUP)
 *   (opcional) botão/sensor de refugo -> ESP32 GPIO 5 (PINO_SENSOR_REFUGO)
 *
 * BIBLIOTECAS NECESSÁRIAS (via Library Manager da Arduino IDE / PlatformIO):
 *   - PubSubClient (Nick O'Leary)
 *   - WiFi e WiFiClientSecure já vêm com o core do ESP32, não precisa instalar
 *
 * Antes de compilar: copie firmware/common/config_exemplo.h para
 * config.h nesta mesma pasta, e preencha com seus dados reais.
 */

#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <PubSubClient.h>
#include "config.h"

#define PINO_SENSOR_BOA     4
#define PINO_SENSOR_REFUGO  5
#define DEBOUNCE_MS         30      // ignora pulsos repetidos num intervalo menor que isso (ruído mecânico/elétrico)
#define PUBLISH_INTERVAL_MS 5000    // publica a contagem acumulada a cada 5s

volatile uint32_t contadorBoa = 0;
volatile uint32_t contadorRefugo = 0;
volatile unsigned long ultimoPulsoBoa = 0;
volatile unsigned long ultimoPulsoRefugo = 0;

WiFiClientSecure wifiClientSeguro;
PubSubClient mqttClient(wifiClientSeguro);

unsigned long ultimaPublicacao = 0;

void IRAM_ATTR isrSensorBoa() {
  unsigned long agora = millis();
  if (agora - ultimoPulsoBoa > DEBOUNCE_MS) {
    contadorBoa++;
    ultimoPulsoBoa = agora;
  }
}

void IRAM_ATTR isrSensorRefugo() {
  unsigned long agora = millis();
  if (agora - ultimoPulsoRefugo > DEBOUNCE_MS) {
    contadorRefugo++;
    ultimoPulsoRefugo = agora;
  }
}

void conectarWifi() {
  Serial.printf("Conectando ao Wi-Fi '%s'...\n", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  unsigned long inicio = millis();
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
    // depois de 30s sem conseguir, reinicia o ESP32 — evita ficar
    // travado pra sempre numa rede instável
    if (millis() - inicio > 30000) {
      Serial.println("\nFalha ao conectar Wi-Fi por 30s — reiniciando.");
      ESP.restart();
    }
  }
  Serial.printf("\nWi-Fi conectado. IP: %s\n", WiFi.localIP().toString().c_str());
}

void reconectarMqtt() {
  while (!mqttClient.connected()) {
    Serial.print("Conectando ao broker MQTT...");
    if (mqttClient.connect(MQTT_CLIENT_ID, MQTT_USERNAME, MQTT_PASSWORD)) {
      Serial.println(" conectado.");
    } else {
      Serial.printf(" falhou, rc=%d. Tentando de novo em 5s.\n", mqttClient.state());
      delay(5000);
    }
  }
}

void publicarContagem() {
  // copia os contadores voláteis e zera atomicamente (desliga interrupções
  // por um instante curtíssimo, só para não perder nenhum pulso durante a cópia)
  noInterrupts();
  uint32_t boa = contadorBoa;
  uint32_t refugo = contadorRefugo;
  contadorBoa = 0;
  contadorRefugo = 0;
  interrupts();

  if (boa == 0 && refugo == 0) {
    return; // nada produzido neste intervalo — não publica mensagem à toa
  }

  char payload[256];
  snprintf(payload, sizeof(payload),
    "{\"mqtt_client_id\":\"%s\",\"produto_id\":\"%s\",\"quantidade_boa\":%u,\"quantidade_refugo\":%u}",
    MQTT_CLIENT_ID, PRODUTO_ID, boa, refugo);

  bool ok = mqttClient.publish(MQTT_TOPIC, payload);
  Serial.printf("Publicado em %s: %s (%s)\n", MQTT_TOPIC, payload, ok ? "ok" : "FALHOU");
}

void setup() {
  Serial.begin(115200);
  delay(500);

  pinMode(PINO_SENSOR_BOA, INPUT_PULLUP);
  pinMode(PINO_SENSOR_REFUGO, INPUT_PULLUP);
  attachInterrupt(digitalPinToInterrupt(PINO_SENSOR_BOA), isrSensorBoa, FALLING);
  attachInterrupt(digitalPinToInterrupt(PINO_SENSOR_REFUGO), isrSensorRefugo, FALLING);

  conectarWifi();

  wifiClientSeguro.setCACert(CA_CERT);   // confia SÓ na CA configurada — não aceita qualquer certificado
  mqttClient.setServer(MQTT_HOST, MQTT_PORT);
}

void loop() {
  if (WiFi.status() != WL_CONNECTED) {
    conectarWifi();
  }
  if (!mqttClient.connected()) {
    reconectarMqtt();
  }
  mqttClient.loop();

  if (millis() - ultimaPublicacao >= PUBLISH_INTERVAL_MS) {
    ultimaPublicacao = millis();
    publicarContagem();
  }
}
