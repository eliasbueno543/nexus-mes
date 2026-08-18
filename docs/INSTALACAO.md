# Instalação — NEXUS MES (Linux + PHP 8.2)

Guia para Ubuntu/Debian. Os comandos de pacote mudam um pouco em
outras distros (CentOS/RHEL usam `dnf`/`yum`), mas os passos são os
mesmos.

## 1. Instalar PHP 8.2 e extensões necessárias

```bash
sudo apt update
sudo apt install -y php8.2 php8.2-fpm php8.2-pgsql php8.2-mbstring php8.2-curl php8.2-xml
php -v   # confirme que mostra 8.2.x
```

## 2. Instalar e configurar o PostgreSQL

```bash
sudo apt install -y postgresql postgresql-contrib

sudo -u postgres psql -c "CREATE USER nexus_app WITH PASSWORD 'troque_esta_senha';"
sudo -u postgres psql -c "CREATE DATABASE nexus_mes OWNER nexus_app;"

# aplica o schema completo
sudo -u postgres psql -d nexus_mes -f db/schema.sql

# (opcional) popula com dados de exemplo
sudo -u postgres psql -d nexus_mes -f db/seed.sql
```

## 3. Configurar o `.env`

```bash
cp .env.example .env
nano .env   # preencha DB_USER, DB_PASSWORD e os demais valores
```

## 4. Criar o primeiro usuário administrador

Nunca crie usuários direto no banco com senha em texto puro — use o
script, que aplica `password_hash()` corretamente:

```bash
php scripts/criar_admin.php "Seu Nome" "voce@empresa.com" "SenhaForte123!"
```

## 5. Servidor web — Apache

```bash
sudo apt install -y apache2 libapache2-mod-php8.2
sudo a2enmod rewrite headers
```

Crie `/etc/apache2/sites-available/nexus-mes.conf`:

```apache
<VirtualHost *:80>
    ServerName nexus.seudominio.com.br
    DocumentRoot /var/www/nexus-mes

    <Directory /var/www/nexus-mes>
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/nexus-mes-error.log
    CustomLog ${APACHE_LOG_DIR}/nexus-mes-access.log combined
</VirtualHost>
```

```bash
sudo a2ensite nexus-mes.conf
sudo systemctl reload apache2
```

## 5b. Servidor web — Nginx (alternativa)

```nginx
server {
    listen 80;
    server_name nexus.seudominio.com.br;
    root /var/www/nexus-mes;
    index index.php;

    location ~ /\.env { deny all; }
    location ~ ^/(config|includes|db|scripts)/ { deny all; }
    location ~ ^/uploads/.*\.php$ { deny all; }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
}
```

## 6. Permissões de arquivos

```bash
sudo chown -R www-data:www-data /var/www/nexus-mes
sudo chmod -R 755 /var/www/nexus-mes
sudo chmod -R 775 /var/www/nexus-mes/uploads   # a aplicação precisa escrever fotos/comprovantes aqui
sudo chmod 640 /var/www/nexus-mes/.env         # só o dono/grupo leem o .env
```

## 6b. Agendar o worker de alertas automáticos (cron)

O worker avalia estoque baixo, máquina parada e OEE baixo, e gera (ou
resolve) alertas sozinho — sem ninguém precisar olhar o painel.

```bash
sudo crontab -u www-data -e
```

Adicione a linha (roda a cada 5 minutos):

```
*/5 * * * * /usr/bin/php /var/www/nexus-mes/scripts/worker_alertas.php >> /var/log/nexus-mes-alertas.log 2>&1
```

Para testar manualmente antes de agendar:

```bash
php scripts/worker_alertas.php
```


## 7. Testar

Acesse `http://seu-servidor/` — deve aparecer a tela de login. Entre
com o usuário criado no passo 4. Se dashboard não carregar dados,
confira o log de erros do PHP (`/var/log/apache2/nexus-mes-error.log`
ou `php8.2-fpm` no caso do Nginx) e se o `.env` está com as credenciais
corretas do PostgreSQL.

## 8. Dispositivos IoT (ESP32 + MQTT com TLS)

Passo a passo completo — instalação do broker, geração de
certificados TLS, e como gravar o firmware — em
**`docs/ESP32_MQTT_TLS.md`**.

## Checklist de segurança antes de ir para produção

- [ ] `.env` com `APP_DEBUG=false` e `SESSION_SECURE_COOKIE=true`
- [ ] HTTPS configurado (Let's Encrypt via `certbot`) — sessão e login
      nunca devem trafegar em HTTP puro, **e o app PWA do entregador
      exige HTTPS para funcionar fora de `localhost`** (Service Worker
      e geolocalização são bloqueados pelo navegador em HTTP puro)
- [ ] Senha do PostgreSQL forte e diferente da usada em desenvolvimento
- [ ] Backup automático do banco (`pg_dump` agendado via cron)
- [ ] `uploads/` fora do alcance de execução PHP (já coberto pelo
      `.htaccess`/bloco Nginx acima — confirme que está ativo)

## O que ainda falta para produção completa

Este pacote entrega a base funcional (login, banco completo, API,
dashboard, cadastros, produção com consumo automático, alertas
automáticos). Os módulos abaixo, por serem projetos maiores em si,
ainda precisam ser desenvolvidos — veja `docs/ROADMAP.md`:

- Firmware ESP32 com MQTT+TLS
- App PWA do entregador (GPS, fotos, otimização de rota)
- Telas de cadastro de entregas
