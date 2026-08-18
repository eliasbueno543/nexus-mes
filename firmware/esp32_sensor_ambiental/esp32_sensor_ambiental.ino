/**
 * NEXUS MES · ESP32 — Sensor ambiental (temperatura/umidade)
 * ---------------------------------------------------------------
 * Lê um sensor DHT22 periodicamente e publica via MQTT (TLS).
 *
 * LIGAÇÃO:
 *   DHT22 VCC -> ESP32 3V3
 *   DHT22 GND -> ESP32 GND
 *   DHT22 OUT -> ESP32 GPIO 15 (com resistor de pull-up de 10kΩ entre OUT e VCC,
 *                a maioria dos módulos DHT22 já vem com esse resistor embutido)
 *
 * BIBLIOTECAS NECESSÁRIAS:
 *   - DHT sensor library (Adafruit)
 *   - Adafruit Unified Sensor (dependência da anterior)
 *   - PubSubClient (Nick O'Leary)
 *
 * Antes de compilar: copie firmware/common/config_exemplo.h para
 * config.h nesta mesma pasta, preencha os dados, e ajuste MQTT_TOPIC
 * para o padrão de sensores, ex: "nexus/sensores/zona-mp/clima".
 */

#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <PubSubClient.h>
#include <DHT.h>
#include "config.h"

#define PINO_DHT           15
#define TIPO_DHT           DHT22
#define LEITURA_INTERVAL_MS 30000   // uma leitura a cada 30s — sensores ambientais não precisam de segundo a segundo

DHT dht(PINO_DHT, TIPO_DHT);
WiFiClientSecure wifiClientSeguro;
PubSubClient mqttClient(wifiClientSeguro);

unsigned long ultimaLeitura = 0;

void conectarWifi() {
  Serial.printf("Conectando ao Wi-Fi '%s'...\n", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  unsigned long inicio = millis();
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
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

void lerEPublicar() {
  float temperatura = dht.readTemperature();
  float umidade = dht.readHumidity();

  if (isnan(temperatura) || isnan(umidade)) {
    Serial.println("Falha ao ler o sensor DHT22 — pulando esta leitura.");
    return;
  }

  char payload[200];
  snprintf(payload, sizeof(payload),
    "{\"mqtt_client_id\":\"%s\",\"temperatura\":%.1f,\"umidade\":%.1f}",
    MQTT_CLIENT_ID, temperatura, umidade);

  bool ok = mqttClient.publish(MQTT_TOPIC, payload);
  Serial.printf("Publicado em %s: %s (%s)\n", MQTT_TOPIC, payload, ok ? "ok" : "FALHOU");
}

void setup() {
  Serial.begin(115200);
  delay(500);

  dht.begin();
  conectarWifi();

  wifiClientSeguro.setCACert(CA_CERT);
  mqttClient.setServer(MQTT_HOST, MQTT_PORT);
}

void loop() {
  if (WiFi.status() != WL_CONNECTED) conectarWifi();
  if (!mqttClient.connected()) reconectarMqtt();
  mqttClient.loop();

  if (millis() - ultimaLeitura >= LEITURA_INTERVAL_MS) {
    ultimaLeitura = millis();
    lerEPublicar();
  }
}
