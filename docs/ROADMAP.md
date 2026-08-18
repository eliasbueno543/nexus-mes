# Roadmap — o que está pronto e o que falta

Você pediu ~20 módulos de uma vez — na prática, um MES de produção +
um app de logística de entregas + integração de hardware IoT. Construí
isso em 4 blocos, sempre sendo honesto sobre o que está funcional de
verdade vs. o que ainda precisa de trabalho.

## ✅ Pronto e funcional

| Módulo | Status |
|---|---|
| `index.php` — login | bcrypt, proteção contra força bruta, CSRF, sessão segura |
| Usuários e níveis de acesso | Schema + RBAC + tela de gerenciamento completa |
| PostgreSQL — schema completo | Todas as tabelas dos 20 módulos, com views prontas |
| Cadastro de produtos/matéria-prima | Tela CRUD completa |
| Estoque e localização | Schema + API |
| Produção segundo a segundo | Tela de registro **+ endpoint para dispositivos IoT** |
| Entrada/saída e consumo automático | Registrar produção (pela tela OU por um ESP32) debita a matéria-prima da ficha técnica sozinho, numa transação |
| OEE | View SQL: Disponibilidade × Performance × Qualidade |
| Vendas mensal/anual | Views prontas |
| Curva ABC | View pronta, classifica A/B/C automaticamente |
| Previsão de estoque | View de consumo médio × dias de cobertura |
| Alertas automáticos | Worker via cron — gera e resolve sozinho |
| Dashboard em tempo real | Atualiza via polling a cada 5s |
| App PWA do entregador | Instalável, funciona offline |
| GPS em tempo real | `watchPosition` a cada ~15s |
| Rastreamento de entregas | Status pendente → em rota → entregue/falhou |
| Fotos e comprovantes | Upload validado de verdade (tipo real do arquivo) |
| Sequenciamento de rota | Vizinho mais próximo a partir do depósito |
| **Firmware ESP32** | **Funcional**: contador de produção + sensor ambiental, com reconexão automática de Wi-Fi/MQTT |
| **MQTT com TLS** | **Funcional**: broker Mosquitto com TLS, bridge MQTT→HTTP, autenticação de dispositivo por chave própria |
| Dispositivos IoT (cadastro) | Tabela pronta, atualizada automaticamente (online/offline, última comunicação) quando o dispositivo publica |
| `.env` + estrutura de uploads | Prontos, com proteção contra execução de PHP malicioso |
| `.gitignore` | Protege `.env` e `config.h` do firmware de vazar num repositório |
| Instalação Linux/PHP 8.2 | Guia completo, incluindo cron do worker e systemd do bridge MQTT |

## 🔧 Ajustes que valem a pena, mas dependem do seu caso real

Nada aqui é "raso" — é só que só faz sentido fechar com informação que
só você tem:

1. **Sensor físico real** — o firmware assume um sensor indutivo/óptico
   simples fechando um contato (padrão comum em contadores de linha).
   Se seu sensor for diferente (encoder, PLC com saída Modbus, câmera de
   visão computacional), a lógica de contagem em `esp32_contador_producao.ino`
   precisa se adaptar — a parte de MQTT/TLS/API continua igual.
2. **Certificado TLS de produção** — o guia usa uma CA própria (ótimo
   para rede interna). Se o broker for exposto na internet pública,
   trocar para um certificado de CA real é só repetir o passo 2 do
   guia com uma CA de verdade.
3. **ACL por dispositivo** — hoje todos os ESP32 compartilham um único
   usuário MQTT. Para isolar (um dispositivo comprometido não conseguir
   publicar em nome de outro), crie um usuário MQTT por dispositivo —
   o guia explica onde ajustar.
4. **Rota "de verdade" nas ruas** — o sequenciamento atual é linha reta
   (vizinho mais próximo). Trocar por OSRM/Google Directions é uma
   troca isolada em `api/rotas.php`.

## ✅ Mapa ao vivo — concluído

`views/mapa.php` + `api/mapa.php`: mostra a posição atual de cada
entregador e as entregas pendentes/em rota, num mapa escuro (Leaflet +
tiles gratuitos do CartoDB, sem precisar de chave de API paga).
Atualiza sozinho a cada 10s. Acessível para `admin` e `gestor_producao`.

## Testando o sistema de ponta a ponta

```bash
# 1. usuário admin
php scripts/criar_admin.php "Seu Nome" "voce@empresa.com" "SenhaForte123!"

# 2. entregador de teste com 3 entregas
php scripts/criar_entregador.php "João Motoboy" "joao@empresa.com" "SenhaForte123!"

# 3. broker MQTT + bridge (ver docs/ESP32_MQTT_TLS.md passo a passo)
sudo systemctl start mosquitto
sudo systemctl start nexus-mqtt-bridge

# 4. simula um ESP32 publicando (sem precisar do hardware físico ainda)
mosquitto_pub -h localhost -p 8883 --cafile /etc/nexus-mes/mqtt/ca.crt \
  -u nexus_mqtt -P sua_senha -t 'nexus/producao/linha1/contagem' \
  -m '{"mqtt_client_id":"esp32-linha1-001","produto_id":"PA-2011","quantidade_boa":5,"quantidade_refugo":0}'

# 5. confira no dashboard — o evento de produção deve aparecer,
#    e o estoque de matéria-prima já deve ter sido debitado sozinho
```

## Ordem concluída

1. ~~Telas de cadastro (produtos, usuários) + worker de alertas~~ ✅
2. ~~Consumo automático de matéria-prima na produção~~ ✅
3. ~~App PWA do entregador (GPS, fotos, rota)~~ ✅
4. ~~Firmware ESP32 + MQTT/TLS~~ ✅

Os 20 itens da lista original têm uma base real e funcional agora. Os
5 pontos da seção "ajustes" acima são o tipo de decisão que vale a
pena tomar junto, olhando pro seu caso específico (qual sensor, qual
provedor de mapas, etc) — chame quando quiser ir a fundo em algum
deles.
