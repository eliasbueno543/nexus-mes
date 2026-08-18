#!/bin/bash
# ============================================================
# NEXUS MES · Wrapper do bridge MQTT
# Lê as credenciais do .env, assina os tópicos via mosquitto_sub
# (com TLS) e alimenta o bridge PHP que grava no banco.
# Uso: ./scripts/mqtt_bridge.sh   (ou via systemd, ver docs/ESP32_MQTT_TLS.md)
# ============================================================

set -e
cd "$(dirname "$0")/.."

if ! command -v mosquitto_sub &> /dev/null; then
  echo "mosquitto_sub não encontrado. Instale com: sudo apt install mosquitto-clients"
  exit 1
fi

if [ ! -f .env ]; then
  echo ".env não encontrado. Copie .env.example para .env e preencha as credenciais MQTT."
  exit 1
fi

set -a
source .env
set +a

TLS_FLAG=""
if [ "$MQTT_USE_TLS" = "true" ]; then
  TLS_FLAG="--cafile $MQTT_CA_CERT_PATH"
fi

echo "Conectando ao broker $MQTT_HOST:$MQTT_PORT (TLS: $MQTT_USE_TLS)..."

mosquitto_sub -h "$MQTT_HOST" -p "$MQTT_PORT" $TLS_FLAG \
  -u "$MQTT_USERNAME" -P "$MQTT_PASSWORD" \
  -t 'nexus/#' -v \
  | php scripts/mqtt_bridge.php
