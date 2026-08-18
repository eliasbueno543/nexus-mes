# ESP32 + MQTT com TLS — guia completo

Este guia cobre a parte que faltava: os dispositivos físicos (ESP32)
falando com o sistema. O caminho completo é:

```
ESP32 --MQTT+TLS--> Mosquitto (broker) --mosquitto_sub--> bridge PHP --HTTP--> API --> PostgreSQL
```

O broker nunca fala direto com o PostgreSQL — isso é proposital: o
bridge (`scripts/mqtt_bridge.php`) reaproveita toda a validação e
regra de negócio que a API já tem (ex: consumo automático de
matéria-prima), em vez de duplicar essa lógica num outro lugar.

## 1. Instalar o broker Mosquitto

```bash
sudo apt install -y mosquitto mosquitto-clients
sudo systemctl enable mosquitto
```

## 2. Gerar os certificados TLS

Este exemplo cria uma CA própria — perfeitamente adequado para uso
interno (dispositivos na sua rede/fábrica). Se o broker for exposto
publicamente na internet, prefira um certificado de uma CA real (ex:
Let's Encrypt, se o broker tiver um domínio público).

```bash
sudo mkdir -p /etc/nexus-mes/mqtt
cd /etc/nexus-mes/mqtt

# 1) Autoridade certificadora (CA) própria
sudo openssl genrsa -out ca.key 2048
sudo openssl req -new -x509 -days 3650 -key ca.key -out ca.crt \
  -subj "/CN=NexusMES-CA"

# 2) Certificado do servidor (broker)
sudo openssl genrsa -out server.key 2048
sudo openssl req -new -key server.key -out server.csr \
  -subj "/CN=mqtt.seudominio.com.br"   # ou o IP do servidor, se for só uso interno
sudo openssl x509 -req -in server.csr -CA ca.crt -CAkey ca.key \
  -CAcreateserial -out server.crt -days 825

sudo chmod 600 /etc/nexus-mes/mqtt/*.key
```

Guarde o `ca.crt` — você vai precisar colar o conteúdo dele dentro do
firmware do ESP32 (`config.h` → `CA_CERT`), é assim que o dispositivo
confirma que está falando com o broker de verdade.

## 3. Configurar o Mosquitto

Crie o usuário/senha que os dispositivos (e o bridge) vão usar:

```bash
sudo mosquitto_passwd -c /etc/mosquitto/passwd nexus_mqtt
# vai pedir a senha — use a mesma que você colocar em MQTT_PASSWORD no .env
```

Edite `/etc/mosquitto/conf.d/nexus-mes.conf`:

```conf
listener 8883
cafile   /etc/nexus-mes/mqtt/ca.crt
certfile /etc/nexus-mes/mqtt/server.crt
keyfile  /etc/nexus-mes/mqtt/server.key

# TLS só de servidor (o broker se autentica pro dispositivo via
# certificado; o dispositivo se autentica pro broker via usuário/senha,
# já protegidos pela criptografia TLS). Isso é suficiente pra maioria
# dos casos. Para segurança adicional (TLS mútuo, cada dispositivo com
# seu próprio certificado), troque para "require_certificate true" e
# gere um certificado por dispositivo com o mesmo processo do passo 2.
require_certificate false

allow_anonymous false
password_file /etc/mosquitto/passwd
acl_file /etc/mosquitto/acl.conf
```

Crie `/etc/mosquitto/acl.conf` (restringe o que cada usuário pode
publicar/assinar — aqui simplificado para um usuário único usado por
todos os dispositivos; para restringir por dispositivo, crie um
usuário MQTT por ESP32 e libere só o tópico dele):

```conf
user nexus_mqtt
topic readwrite nexus/#
```

```bash
sudo systemctl restart mosquitto
sudo systemctl status mosquitto   # confirme que subiu sem erro
```

## 4. Testar o broker antes de mexer no ESP32

Em dois terminais:

```bash
# terminal 1 — fica escutando
mosquitto_sub -h localhost -p 8883 --cafile /etc/nexus-mes/mqtt/ca.crt \
  -u nexus_mqtt -P sua_senha -t 'nexus/#' -v

# terminal 2 — publica uma mensagem de teste
mosquitto_pub -h localhost -p 8883 --cafile /etc/nexus-mes/mqtt/ca.crt \
  -u nexus_mqtt -P sua_senha -t 'nexus/producao/linha1/contagem' \
  -m '{"mqtt_client_id":"esp32-linha1-001","produto_id":"PA-2011","quantidade_boa":5,"quantidade_refugo":0}'
```

Se a mensagem aparecer no terminal 1, o broker + TLS estão funcionando.

## 5. Subir o bridge MQTT → HTTP

```bash
# preencha DEVICE_API_KEY no seu .env (gere com: openssl rand -hex 32)
sudo cp scripts/nexus-mqtt-bridge.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now nexus-mqtt-bridge
sudo systemctl status nexus-mqtt-bridge
tail -f /var/log/nexus-mes-mqtt-bridge.log
```

Repita o `mosquitto_pub` de teste do passo 4 — se tudo estiver certo,
o log do bridge deve mostrar "encaminhado com sucesso", e uma nova
linha deve aparecer em `producao_eventos` no banco (confirme com
`SELECT * FROM producao_eventos ORDER BY criado_em DESC LIMIT 5;`).

## 6. Preparar o cadastro do dispositivo no sistema

Antes do ESP32 conseguir gravar dados de verdade, ele precisa existir
em `dispositivos_iot`, vinculado a uma máquina (para contadores de
produção) — `db/seed.sql` já cadastra dois exemplos. Para um novo
dispositivo:

```sql
INSERT INTO dispositivos_iot (nome, tipo, localizacao_id, maquina_id, mqtt_topic, mqtt_client_id)
VALUES ('ESP32 Contador Linha 2', 'esp32_contador', 'D-01', 2,
        'nexus/producao/linha2/contagem', 'esp32-linha2-001');
```

## 7. Gravar o firmware no ESP32

1. Instale a [Arduino IDE](https://www.arduino.cc/en/software) (ou use
   PlatformIO, se preferir).
2. Adicione o suporte a placas ESP32: Preferências → URLs adicionais
   de gerenciadores de placas →
   `https://raw.githubusercontent.com/espressif/arduino-esp32/gh-pages/package_esp32_index.json`
3. Instale as placas "esp32" pelo Gerenciador de Placas.
4. Instale as bibliotecas (Gerenciador de Bibliotecas):
   - **PubSubClient** (Nick O'Leary)
   - **DHT sensor library** + **Adafruit Unified Sensor** (só para o
     firmware de sensor ambiental)
5. Abra `firmware/esp32_contador_producao/esp32_contador_producao.ino`
   (ou o de sensor ambiental).
6. Copie `firmware/common/config_exemplo.h` para `config.h`, **na
   mesma pasta do .ino**, e preencha:
   - `WIFI_SSID` / `WIFI_PASSWORD`
   - `MQTT_HOST`, `MQTT_USERNAME`, `MQTT_PASSWORD`
   - `MQTT_CLIENT_ID` — precisa bater com o cadastrado em
     `dispositivos_iot.mqtt_client_id`
   - `CA_CERT` — cole o conteúdo do `ca.crt` gerado no passo 2
7. Conecte o ESP32 via USB, selecione a placa e a porta correta, e
   grave (Sketch → Upload / botão de seta).
8. Abra o Monitor Serial (115200 baud) para acompanhar o log de
   conexão Wi-Fi/MQTT e confirmar que está publicando.

## Checklist de segurança

- [ ] `config.h` (com senhas e certificado) **nunca** vai para um
      repositório público — só `config_exemplo.h` deve ser versionado
- [ ] Senha MQTT forte, diferente entre ambientes de teste e produção
- [ ] `allow_anonymous false` no Mosquitto (já configurado acima)
- [ ] `DEVICE_API_KEY` gerada aleatoriamente (`openssl rand -hex 32`),
      nunca um valor previsível
- [ ] Se o broker ficar acessível pela internet (não só rede interna),
      considere `require_certificate true` (TLS mútuo) para exigir
      certificado por dispositivo, não só usuário/senha

## Resolução de problemas

**ESP32 não conecta no Wi-Fi** — confirme que a rede é 2.4GHz (o ESP32
não suporta 5GHz).

**MQTT falha com rc=5** — usuário/senha incorretos, ou
`allow_anonymous` mal configurado.

**Erro de handshake TLS** — geralmente é o certificado errado colado
em `CA_CERT`, ou o `MQTT_HOST` no `config.h` não bate com o `CN` usado
ao gerar `server.crt`.

**Bridge não recebe nada** — confirme que o `mosquitto_sub` manual
(passo 4) funciona primeiro; se funcionar mas o bridge não mostrar
nada, cheque `systemctl status nexus-mqtt-bridge` e o log em
`/var/log/nexus-mes-mqtt-bridge.log`.

**Dispositivo publica mas a API rejeita (404)** — o `mqtt_client_id`
enviado pelo ESP32 não bate com nenhum registro em `dispositivos_iot`
— confira o passo 6.
