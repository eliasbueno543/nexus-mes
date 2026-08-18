-- Dados de exemplo do NEXUS MES
-- Usuários NÃO entram aqui de propósito — crie o admin com:
--   php scripts/criar_admin.php "Seu Nome" "voce@empresa.com" "SenhaForte123!"

INSERT INTO produtos (id, nome, tipo, unidade, preco_venda, custo_unitario) VALUES
  ('MP-1042','Resistor SMD 10k Ω','materia_prima','un', NULL, 0.03),
  ('MP-1187','Placa PCB 4 camadas','materia_prima','un', NULL, 4.20),
  ('MP-1233','Sensor de temperatura DS18B20','materia_prima','un', NULL, 1.85),
  ('MP-1298','Módulo Wi-Fi ESP32','materia_prima','un', NULL, 9.40),
  ('PA-2011','Kit Sensor Ambiental X100','produto_final','un', 49.90, 22.10),
  ('PA-2045','Gateway IoT Hub G2','produto_final','un', 89.90, 41.30),
  ('PA-2078','Nó de Monitoramento N3','produto_final','un', 44.90, 19.80),
  ('PA-2110','Estação Meteorológica Compacta','produto_final','un', 139.90, 68.00);

INSERT INTO composicao_produto (produto_final_id, materia_prima_id, quantidade_por_un) VALUES
  ('PA-2011','MP-1233',1), ('PA-2011','MP-1298',1), ('PA-2011','MP-1042',6),
  ('PA-2078','MP-1233',1), ('PA-2078','MP-1042',4), ('PA-2078','MP-1187',1);

INSERT INTO localizacoes (id, corredor, nivel, zona) VALUES
  ('A-03','A',3,'MP'), ('A-05','A',5,'MP'),
  ('B-01','B',1,'MP'), ('B-04','B',4,'MP'),
  ('C-02','C',2,'PA'), ('D-01','D',1,'PA'),
  ('D-05','D',5,'PA'), ('E-03','E',3,'PA');

INSERT INTO estoque (produto_id, localizacao_id, quantidade, quantidade_minima) VALUES
  ('MP-1042','A-03',18400,5000),
  ('MP-1187','A-05',640,800),
  ('MP-1233','B-01',2100,1000),
  ('MP-1298','B-04',310,500),
  ('PA-2011','C-02',540,200),
  ('PA-2045','D-01',96,150),
  ('PA-2078','D-05',812,300),
  ('PA-2110','E-03',44,100);

INSERT INTO maquinas (nome, localizacao_id, capacidade_nominal_h) VALUES
  ('Linha SMT 1', 'C-02', 320),
  ('Linha de Montagem 2', 'D-01', 180);

INSERT INTO producao_eventos (maquina_id, produto_id, quantidade_boa, quantidade_refugo, turno, criado_em) VALUES
  (1, 'PA-2011', 42, 1, 1, now() - interval '2 hours'),
  (1, 'PA-2011', 38, 0, 1, now() - interval '1 hour'),
  (2, 'PA-2078', 20, 2, 1, now() - interval '90 minutes');

INSERT INTO paradas_maquina (maquina_id, motivo, planejada, inicio, fim) VALUES
  (1, 'Troca de bobina', false, now() - interval '3 hours', now() - interval '2 hours 45 minutes'),
  (2, 'Manutenção preventiva', true, now() - interval '5 hours', now() - interval '4 hours');

INSERT INTO vendas (produto_id, quantidade, valor_unitario, vendido_em) VALUES
  ('PA-2011', 120, 49.90, now() - interval '5 days'),
  ('PA-2011', 80, 49.90, now() - interval '20 days'),
  ('PA-2078', 60, 44.90, now() - interval '10 days'),
  ('PA-2045', 25, 89.90, now() - interval '15 days'),
  ('PA-2110', 8, 139.90, now() - interval '3 days');

INSERT INTO alertas (tipo, nivel, mensagem, referencia_id) VALUES
  ('estoque_baixo', 'critico', 'Gateway IoT Hub G2 abaixo do estoque mínimo em D-01', 'PA-2045'),
  ('estoque_baixo', 'atencao', 'Placa PCB 4 camadas abaixo do estoque mínimo em A-05', 'MP-1187');

INSERT INTO dispositivos_iot (nome, tipo, localizacao_id, maquina_id, mqtt_topic, mqtt_client_id) VALUES
  ('ESP32 Contador Linha 1', 'esp32_contador', 'C-02', 1, 'nexus/producao/linha1/contagem', 'esp32-linha1-001'),
  ('ESP32 Sensor Clima MP', 'esp32_sensor', 'A-03', NULL, 'nexus/sensores/zona-mp/clima', 'esp32-clima-mp-001');
