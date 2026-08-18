-- ============================================================
-- NEXUS MES · Schema PostgreSQL completo
-- Produção, estoque, vendas, usuários e logística de entrega
-- Compatível com PostgreSQL 13+
-- ============================================================

CREATE EXTENSION IF NOT EXISTS "pgcrypto"; -- para gen_random_uuid()

-- ------------------------------------------------------------
-- 1. USUÁRIOS E NÍVEIS DE ACESSO
-- ------------------------------------------------------------

CREATE TABLE niveis_acesso (
  id            SERIAL PRIMARY KEY,
  nome          VARCHAR(50) UNIQUE NOT NULL,     -- ex: admin, producao, estoque, vendas, entregador
  descricao     VARCHAR(200),
  permissoes    JSONB NOT NULL DEFAULT '{}'       -- ex: {"estoque":["ler","escrever"],"vendas":["ler"]}
);

INSERT INTO niveis_acesso (nome, descricao, permissoes) VALUES
  ('admin', 'Acesso total ao sistema', '{"*":["*"]}'),
  ('gestor_producao', 'Gestão de produção e OEE', '{"producao":["ler","escrever"],"estoque":["ler"],"alertas":["ler"],"entregas":["ler"]}'),
  ('estoque', 'Gestão de estoque e localização', '{"estoque":["ler","escrever"],"produtos":["ler","escrever"]}'),
  ('vendas', 'Vendas e comparativos', '{"vendas":["ler","escrever"],"estoque":["ler"]}'),
  ('entregador', 'Aplicativo do entregador', '{"entregas":["ler","escrever_propria"]}');

CREATE TABLE usuarios (
  id                UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  nome              VARCHAR(150) NOT NULL,
  email             VARCHAR(150) UNIQUE NOT NULL,
  senha_hash        VARCHAR(255) NOT NULL,        -- gerado com password_hash() do PHP (bcrypt/argon2)
  nivel_acesso_id   INT NOT NULL REFERENCES niveis_acesso(id),
  avatar_path       VARCHAR(255),
  ativo             BOOLEAN NOT NULL DEFAULT true,
  tentativas_login  SMALLINT NOT NULL DEFAULT 0,   -- para bloqueio após tentativas falhas
  bloqueado_ate     TIMESTAMPTZ,
  ultimo_login      TIMESTAMPTZ,
  criado_em         TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE sessoes (
  id            VARCHAR(128) PRIMARY KEY,          -- id de sessão do PHP
  usuario_id    UUID REFERENCES usuarios(id) ON DELETE CASCADE,
  ip            VARCHAR(45),
  user_agent    VARCHAR(255),
  criado_em     TIMESTAMPTZ NOT NULL DEFAULT now(),
  expira_em     TIMESTAMPTZ NOT NULL
);

CREATE TABLE logs_acesso (
  id            BIGSERIAL PRIMARY KEY,
  usuario_id    UUID REFERENCES usuarios(id),
  acao          VARCHAR(50) NOT NULL,             -- login_sucesso, login_falha, logout, etc
  ip            VARCHAR(45),
  detalhes      JSONB,
  criado_em     TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ------------------------------------------------------------
-- 2. PRODUTOS, MATÉRIA-PRIMA, LOCALIZAÇÃO E ESTOQUE
-- ------------------------------------------------------------

CREATE TYPE tipo_produto AS ENUM ('materia_prima', 'produto_final');

CREATE TABLE produtos (
  id              VARCHAR(20) PRIMARY KEY,
  nome            VARCHAR(200) NOT NULL,
  tipo            tipo_produto NOT NULL,
  unidade         VARCHAR(10) NOT NULL DEFAULT 'un',
  preco_venda     NUMERIC(12,2),
  custo_unitario  NUMERIC(12,2),
  ativo           BOOLEAN NOT NULL DEFAULT true,
  criado_em       TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- receita/ficha técnica: quanto de cada matéria-prima um produto final consome
CREATE TABLE composicao_produto (
  produto_final_id   VARCHAR(20) REFERENCES produtos(id),
  materia_prima_id    VARCHAR(20) REFERENCES produtos(id),
  quantidade_por_un   NUMERIC(12,4) NOT NULL,
  PRIMARY KEY (produto_final_id, materia_prima_id)
);

CREATE TABLE localizacoes (
  id              VARCHAR(10) PRIMARY KEY,   -- ex: 'A-03'
  corredor        CHAR(1) NOT NULL,
  nivel           INT NOT NULL,
  zona            VARCHAR(2) NOT NULL        -- 'MP' matéria-prima | 'PA' produto acabado
);

CREATE TABLE estoque (
  produto_id        VARCHAR(20) REFERENCES produtos(id),
  localizacao_id    VARCHAR(10) REFERENCES localizacoes(id),
  quantidade        NUMERIC NOT NULL DEFAULT 0,
  quantidade_minima NUMERIC NOT NULL DEFAULT 0,
  atualizado_em     TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (produto_id, localizacao_id)
);

CREATE TYPE tipo_movimentacao AS ENUM ('entrada', 'saida', 'transferencia', 'consumo_producao');

CREATE TABLE movimentacoes_estoque (
  id                  BIGSERIAL PRIMARY KEY,
  produto_id          VARCHAR(20) REFERENCES produtos(id),
  tipo                tipo_movimentacao NOT NULL,
  quantidade          NUMERIC NOT NULL,
  localizacao_origem  VARCHAR(10) REFERENCES localizacoes(id),
  localizacao_destino VARCHAR(10) REFERENCES localizacoes(id),
  dispositivo_id      INT,                    -- referencia dispositivos_iot, sem FK forçada (pode ser manual)
  usuario_id          UUID REFERENCES usuarios(id),
  producao_evento_id  BIGINT,                 -- preenchido quando é consumo automático da produção
  criado_em           TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_mov_produto_data ON movimentacoes_estoque(produto_id, criado_em DESC);

-- ------------------------------------------------------------
-- 3. PRODUÇÃO SEGUNDO A SEGUNDO E OEE
-- ------------------------------------------------------------

CREATE TABLE maquinas (
  id                    SERIAL PRIMARY KEY,
  nome                  VARCHAR(100) NOT NULL,
  localizacao_id        VARCHAR(10) REFERENCES localizacoes(id),
  capacidade_nominal_h  NUMERIC NOT NULL,      -- unidades/hora na velocidade ideal
  ativa                 BOOLEAN NOT NULL DEFAULT true
);

-- cada linha = uma leitura/pulso de produção (ex: contador de peças a cada segundo)
CREATE TABLE producao_eventos (
  id                BIGSERIAL PRIMARY KEY,
  maquina_id        INT REFERENCES maquinas(id),
  produto_id        VARCHAR(20) REFERENCES produtos(id),
  quantidade_boa    INT NOT NULL DEFAULT 0,    -- peças boas produzidas neste evento
  quantidade_refugo INT NOT NULL DEFAULT 0,    -- peças rejeitadas/defeituosas
  turno             SMALLINT,                  -- 1, 2, 3
  criado_em         TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_producao_maquina_data ON producao_eventos(maquina_id, criado_em DESC);

-- paradas de máquina, usadas para calcular disponibilidade (OEE)
CREATE TABLE paradas_maquina (
  id            BIGSERIAL PRIMARY KEY,
  maquina_id    INT REFERENCES maquinas(id),
  motivo        VARCHAR(150) NOT NULL,          -- manutenção, troca de ferramenta, falta de material...
  planejada     BOOLEAN NOT NULL DEFAULT false,
  inicio        TIMESTAMPTZ NOT NULL,
  fim           TIMESTAMPTZ
);

-- view que calcula OEE (Disponibilidade x Performance x Qualidade) por máquina/dia
CREATE VIEW vw_oee_diario AS
WITH producao_dia AS (
  SELECT
    maquina_id,
    date_trunc('day', criado_em) AS dia,
    SUM(quantidade_boa)    AS total_boas,
    SUM(quantidade_refugo) AS total_refugo,
    SUM(quantidade_boa + quantidade_refugo) AS total_produzido
  FROM producao_eventos
  GROUP BY maquina_id, date_trunc('day', criado_em)
),
paradas_dia AS (
  SELECT
    maquina_id,
    date_trunc('day', inicio) AS dia,
    SUM(EXTRACT(EPOCH FROM (COALESCE(fim, now()) - inicio)) / 3600.0) AS horas_paradas
  FROM paradas_maquina
  GROUP BY maquina_id, date_trunc('day', inicio)
)
SELECT
  p.maquina_id,
  m.nome AS maquina_nome,
  p.dia,
  p.total_boas,
  p.total_refugo,
  p.total_produzido,
  COALESCE(pa.horas_paradas, 0) AS horas_paradas,
  GREATEST(24 - COALESCE(pa.horas_paradas, 0), 0.01) AS horas_disponiveis,
  -- disponibilidade = tempo rodando / tempo planejado
  ROUND((GREATEST(24 - COALESCE(pa.horas_paradas, 0), 0.01) / 24.0)::numeric, 4) AS disponibilidade,
  -- performance = produção real / produção teórica no tempo disponível
  ROUND(LEAST(1, p.total_produzido / NULLIF(GREATEST(24 - COALESCE(pa.horas_paradas,0),0.01) * m.capacidade_nominal_h, 0))::numeric, 4) AS performance,
  -- qualidade = peças boas / total produzido
  ROUND((p.total_boas / NULLIF(p.total_produzido, 0))::numeric, 4) AS qualidade
FROM producao_dia p
JOIN maquinas m ON m.id = p.maquina_id
LEFT JOIN paradas_dia pa ON pa.maquina_id = p.maquina_id AND pa.dia = p.dia;

-- ------------------------------------------------------------
-- 4. VENDAS, COMPARATIVOS E CURVA ABC
-- ------------------------------------------------------------

CREATE TABLE vendas (
  id                  BIGSERIAL PRIMARY KEY,
  produto_id          VARCHAR(20) REFERENCES produtos(id),
  quantidade          NUMERIC NOT NULL,
  valor_unitario      NUMERIC(12,2) NOT NULL,
  valor_total         NUMERIC(14,2) GENERATED ALWAYS AS (quantidade * valor_unitario) STORED,
  vendido_em          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_vendas_produto_data ON vendas(produto_id, vendido_em DESC);

-- comparativo mensal/anual pronto para consulta direta
CREATE VIEW vw_vendas_mensais AS
SELECT
  produto_id,
  date_trunc('month', vendido_em) AS mes,
  SUM(quantidade)    AS unidades_vendidas,
  SUM(valor_total)   AS receita
FROM vendas
GROUP BY produto_id, date_trunc('month', vendido_em);

CREATE VIEW vw_vendas_anuais AS
SELECT
  produto_id,
  date_trunc('year', vendido_em) AS ano,
  SUM(quantidade)    AS unidades_vendidas,
  SUM(valor_total)   AS receita
FROM vendas
GROUP BY produto_id, date_trunc('year', vendido_em);

-- curva ABC: classifica produtos por participação acumulada na receita dos últimos 12 meses
CREATE VIEW vw_curva_abc AS
WITH receita_produto AS (
  SELECT produto_id, SUM(valor_total) AS receita_total
  FROM vendas
  WHERE vendido_em >= now() - interval '12 months'
  GROUP BY produto_id
),
ordenado AS (
  SELECT
    produto_id, receita_total,
    SUM(receita_total) OVER (ORDER BY receita_total DESC) AS receita_acumulada,
    SUM(receita_total) OVER () AS receita_geral
  FROM receita_produto
)
SELECT
  produto_id,
  receita_total,
  ROUND((receita_acumulada / NULLIF(receita_geral,0) * 100)::numeric, 2) AS pct_acumulado,
  CASE
    WHEN receita_acumulada / NULLIF(receita_geral,0) <= 0.80 THEN 'A'
    WHEN receita_acumulada / NULLIF(receita_geral,0) <= 0.95 THEN 'B'
    ELSE 'C'
  END AS classe
FROM ordenado
ORDER BY receita_total DESC;

-- previsão simples de estoque: média móvel de consumo dos últimos 30 dias x dias de cobertura restante
CREATE VIEW vw_previsao_estoque AS
WITH consumo_30d AS (
  SELECT produto_id, SUM(quantidade) / 30.0 AS consumo_medio_dia
  FROM movimentacoes_estoque
  WHERE tipo IN ('saida','consumo_producao') AND criado_em >= now() - interval '30 days'
  GROUP BY produto_id
),
saldo AS (
  SELECT produto_id, SUM(quantidade) AS saldo_total
  FROM estoque GROUP BY produto_id
)
SELECT
  s.produto_id,
  s.saldo_total,
  COALESCE(c.consumo_medio_dia, 0) AS consumo_medio_dia,
  CASE WHEN COALESCE(c.consumo_medio_dia,0) > 0
    THEN ROUND((s.saldo_total / c.consumo_medio_dia)::numeric, 1)
    ELSE NULL
  END AS dias_de_cobertura
FROM saldo s
LEFT JOIN consumo_30d c ON c.produto_id = s.produto_id;

-- ------------------------------------------------------------
-- 5. ALERTAS AUTOMÁTICOS
-- ------------------------------------------------------------

CREATE TABLE alertas (
  id            BIGSERIAL PRIMARY KEY,
  tipo          VARCHAR(40) NOT NULL,          -- estoque_baixo, maquina_parada, oee_baixo, entrega_atrasada...
  nivel         VARCHAR(10) NOT NULL DEFAULT 'info', -- info, atencao, critico
  mensagem      VARCHAR(300) NOT NULL,
  referencia_id VARCHAR(50),                    -- id do produto/máquina/entrega relacionado
  resolvido     BOOLEAN NOT NULL DEFAULT false,
  criado_em     TIMESTAMPTZ NOT NULL DEFAULT now(),
  resolvido_em  TIMESTAMPTZ
);

-- ------------------------------------------------------------
-- 6. DISPOSITIVOS IoT (ESP32 / MQTT)
-- ------------------------------------------------------------

CREATE TABLE dispositivos_iot (
  id                  SERIAL PRIMARY KEY,
  nome                VARCHAR(100) NOT NULL,
  tipo                VARCHAR(30) NOT NULL,     -- esp32_contador, esp32_sensor, leitor_rfid...
  localizacao_id      VARCHAR(10) REFERENCES localizacoes(id),
  maquina_id          INT REFERENCES maquinas(id),
  mqtt_topic          VARCHAR(150) NOT NULL UNIQUE,
  mqtt_client_id      VARCHAR(100) NOT NULL UNIQUE,
  certificado_fingerprint VARCHAR(255),          -- fingerprint do certificado TLS do dispositivo
  online              BOOLEAN NOT NULL DEFAULT false,
  ultima_comunicacao  TIMESTAMPTZ
);

-- ------------------------------------------------------------
-- 7. ENTREGAS, GPS E COMPROVANTES
-- ------------------------------------------------------------

CREATE TABLE entregadores (
  id            UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  usuario_id    UUID UNIQUE REFERENCES usuarios(id),
  veiculo       VARCHAR(50),
  placa         VARCHAR(10),
  ativo         BOOLEAN NOT NULL DEFAULT true
);

CREATE TYPE status_entrega AS ENUM ('pendente','em_rota','entregue','falhou','cancelada');

CREATE TABLE entregas (
  id                UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  entregador_id     UUID REFERENCES entregadores(id),
  cliente_nome      VARCHAR(150) NOT NULL,
  endereco          VARCHAR(255) NOT NULL,
  latitude_destino  NUMERIC(10,7),
  longitude_destino NUMERIC(10,7),
  numero_volumes    INT NOT NULL DEFAULT 1,
  sequencia_rota    INT,                          -- ordem otimizada de entrega no dia
  status            status_entrega NOT NULL DEFAULT 'pendente',
  criado_em         TIMESTAMPTZ NOT NULL DEFAULT now(),
  entregue_em       TIMESTAMPTZ
);

-- rastreamento de GPS em tempo real (uma linha por posição reportada pelo app)
CREATE TABLE entregas_gps (
  id            BIGSERIAL PRIMARY KEY,
  entregador_id UUID REFERENCES entregadores(id),
  entrega_id    UUID REFERENCES entregas(id),
  latitude      NUMERIC(10,7) NOT NULL,
  longitude     NUMERIC(10,7) NOT NULL,
  precisao_m    NUMERIC(6,1),
  criado_em     TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_gps_entregador_data ON entregas_gps(entregador_id, criado_em DESC);

CREATE TABLE comprovantes_entrega (
  id            BIGSERIAL PRIMARY KEY,
  entrega_id    UUID REFERENCES entregas(id),
  foto_path     VARCHAR(255),
  assinatura_path VARCHAR(255),
  observacao    VARCHAR(300),
  criado_em     TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ------------------------------------------------------------
-- Índices adicionais de apoio ao dashboard em tempo real
-- ------------------------------------------------------------
CREATE INDEX idx_alertas_resolvido ON alertas(resolvido, criado_em DESC);
CREATE INDEX idx_entregas_status ON entregas(status, entregador_id);
