# NEXUS MES — Produção, Estoque e Logística

Sistema de gestão de produção (MES), estoque com localização, vendas
com curva ABC, e base para logística de entregas. PHP 8.2 +
PostgreSQL.

> **Antes de tudo, leia `docs/ROADMAP.md`** — lista exatamente o que
> está pronto e funcional nesta entrega, e o que ainda precisa ser
> construído (alguns módulos, como o app do entregador e o firmware
> ESP32, são projetos inteiros à parte).

## Instalação

Guia completo em **`docs/INSTALACAO.md`** (Linux + PHP 8.2 +
PostgreSQL + Apache/Nginx). Resumo:

```bash
# 1. banco de dados
sudo -u postgres psql -c "CREATE USER nexus_app WITH PASSWORD 'sua_senha';"
sudo -u postgres psql -c "CREATE DATABASE nexus_mes OWNER nexus_app;"
sudo -u postgres psql -d nexus_mes -f db/schema.sql
sudo -u postgres psql -d nexus_mes -f db/seed.sql   # opcional, dados de exemplo

# 2. configuração
cp .env.example .env
nano .env   # preencha usuário/senha do banco

# 3. primeiro usuário
php scripts/criar_admin.php "Seu Nome" "voce@empresa.com" "SenhaForte123!"

# 3b. (opcional) um entregador de teste, com 3 entregas de exemplo
php scripts/criar_entregador.php "João Motoboy" "joao@empresa.com" "SenhaForte123!"

# 4. suba num servidor PHP (Apache/Nginx — ver docs/INSTALACAO.md)
# ou, só para testar rapidamente:
php -S localhost:8000
```

Acesse `http://localhost:8000` e entre com o usuário criado no passo 3
(vai para o dashboard) ou no passo 3b (vai direto para o app do
entregador, em `/entregador/app.php`).

## Estrutura

```
nexus-mes/
├── index.php              → login (ponto de entrada)
├── logout.php
├── .env.example            → copie para .env e preencha
├── config/
│   ├── config.php          → carrega o .env
│   └── database.php        → conexão PDO com PostgreSQL
├── includes/
│   ├── auth.php             → login, sessão, CSRF, permissões (RBAC)
│   └── nav.php              → navegação compartilhada entre as telas
├── views/
│   ├── dashboard.php        → dashboard em tempo real
│   ├── produtos.php         → cadastro de produtos/matéria-prima (CRUD)
│   ├── usuarios.php         → gerenciamento de usuários (admin)
│   ├── producao.php         → registro de produção + consumo automático
│   ├── alertas.php          → histórico de alertas
│   └── mapa.php             → mapa ao vivo (posição dos entregadores + entregas)
├── entregador/               → PWA do entregador (instalável no celular)
│   ├── app.php               → app shell (lista de entregas, GPS, comprovantes)
│   ├── manifest.json          → manifesto do PWA
│   ├── sw.js                  → service worker (funcionamento offline)
│   └── assets/                → CSS, JS e ícones do app
├── firmware/                  → firmware ESP32 (contador de produção, sensor ambiental)
│   ├── esp32_contador_producao/
│   ├── esp32_sensor_ambiental/
│   └── common/config_exemplo.h → copiar para config.h e preencher (nunca versionar)
├── api/
│   ├── kpis.php             → KPIs agregados do dashboard
│   ├── estoque.php          → consulta de estoque
│   ├── produtos.php         → CRUD de produtos
│   ├── usuarios.php         → CRUD de usuários (admin)
│   ├── niveis_acesso.php    → lista níveis de acesso
│   ├── producao.php         → registra produção + consome matéria-prima (via web)
│   ├── device/               → endpoints chamados pelos dispositivos IoT (chave própria, sem sessão)
│   │   ├── producao.php
│   │   └── sensores.php
│   ├── alertas.php          → listar/resolver alertas
│   ├── entregas.php         → lista/atualiza entregas do entregador logado
│   ├── gps.php               → recebe posições GPS em tempo real
│   ├── comprovantes.php      → upload de foto de comprovante
│   ├── rotas.php              → sequenciamento de rota (vizinho mais próximo)
│   └── mapa.php                → posições ao vivo para o mapa do gestor
├── db/
│   ├── schema.sql          → schema PostgreSQL completo (todos os módulos)
│   └── seed.sql            → dados de exemplo (sem usuários)
├── scripts/
│   ├── criar_admin.php      → cria o 1º usuário com senha hasheada (CLI)
│   ├── criar_entregador.php → cria um entregador de teste + 3 entregas de exemplo
│   ├── worker_alertas.php   → gera/resolve alertas automaticamente (cron)
│   ├── mqtt_bridge.php      → repassa mensagens MQTT recebidas para a API
│   ├── mqtt_bridge.sh       → monta o mosquitto_sub a partir do .env e chama o bridge
│   └── nexus-mqtt-bridge.service → unidade systemd (bridge roda sozinho, sempre)
├── uploads/                → fotos, comprovantes, avatares (protegido contra .php)
├── assets/                 → CSS/JS
└── docs/
    ├── INSTALACAO.md       → guia completo Linux/PHP 8.2
    └── ROADMAP.md          → o que está pronto vs. o que falta
```

## Segurança — decisões importantes

- Senhas: `password_hash()` (bcrypt), nunca texto puro.
- Login: bloqueio temporário após tentativas erradas seguidas
  (configurável no `.env`).
- SQL: 100% *prepared statements* via PDO — em nenhum lugar do código
  o input do usuário é concatenado direto numa query.
- Sessão: cookie `HttpOnly` + `SameSite=Lax`, id regenerado no login.
- CSRF: token obrigatório em todo POST (login, alertas, etc).
- Upload: pasta `uploads/` bloqueada contra execução de PHP, mesmo que
  alguém consiga enviar um arquivo malicioso.
- `.env`: nunca é servido pelo navegador (bloqueado no `.htaccess`/Nginx).

## Níveis de acesso (RBAC)

Já vêm cadastrados em `db/seed.sql` → tabela `niveis_acesso`:
`admin`, `gestor_producao`, `estoque`, `vendas`, `entregador` — cada
um com permissões por módulo (`{"estoque": ["ler","escrever"]}`).
Ajustável direto no banco, sem precisar mexer em código.

## App do entregador (PWA)

Instalável no celular como app nativo (Chrome/Safari → "Adicionar à
tela inicial"), funciona offline, e cobre:

- Lista de entregas do dia, sequenciadas por rota
- GPS em tempo real (`watchPosition`, envia posição a cada ~15s)
- Botão "Navegar" que abre o Google Maps já com o destino
- Confirmação de entrega com foto de comprovante + observação
- Número de volumes por entrega
- Sequenciamento automático de rota (algoritmo de vizinho mais
  próximo a partir do depósito, configurável em `.env`)
- Fila offline: se a internet cair no meio de uma rota, GPS e
  mudanças de status ficam guardados no aparelho e sincronizam
  sozinhos quando a conexão volta (fotos precisam de conexão no
  momento do envio)

Para testar: `php scripts/criar_entregador.php "Nome" "email" "senha"`
já cria um entregador com 3 entregas de exemplo — ver
`docs/ROADMAP.md` para o passo a passo completo.

## Dispositivos IoT (ESP32 + MQTT com TLS)

Firmware pronto em `firmware/` para dois cenários: contador de
produção (linha) e sensor ambiental (temperatura/umidade). Caminho
completo dos dados:

```
ESP32 --MQTT+TLS--> Mosquitto --mosquitto_sub--> bridge PHP --HTTP--> API --> PostgreSQL
```

O guia completo — geração de certificados TLS, configuração do
broker, autenticação de dispositivo, e como gravar o firmware — está
em **`docs/ESP32_MQTT_TLS.md`**. Dá pra testar o caminho inteiro sem
nenhum ESP32 físico ainda, só com `mosquitto_pub` simulando uma
mensagem (o guia mostra o comando exato).

Cada dispositivo autentica na API por uma chave própria
(`DEVICE_API_KEY` no `.env`) — não usa login de usuário, já que um
ESP32 não tem navegador nem sessão.
