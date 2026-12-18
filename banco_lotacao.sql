-- Banco da lotação (u128975241_lotacao). Importe no phpMyAdmin, no banco da lotação.
-- As tabelas de usuários e professores ficam no cadastro da escola (somente leitura).

CREATE TABLE IF NOT EXISTS lotacoes (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  curso            VARCHAR(160) NOT NULL,
  fonte_pdf        VARCHAR(200) NULL,
  criado_por       INT UNSIGNED NOT NULL,            -- id do usuário no cadastro da escola
  criado_por_nome  VARCHAR(120) NOT NULL,
  criado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_lotacoes_data (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lotacao_itens (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lotacao_id      INT UNSIGNED NOT NULL,
  serie           TINYINT UNSIGNED NOT NULL,          -- 1, 2 ou 3 (turma)
  componente      VARCHAR(160) NOT NULL,
  tipo            VARCHAR(20) NOT NULL,               -- base_comum, tecnica, diversificada
  aulas_sem_1     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  aulas_sem_2     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  professor_id    INT UNSIGNED NULL,                  -- id do professor no cadastro da escola
  professor_nome  VARCHAR(120) NULL,
  PRIMARY KEY (id),
  KEY idx_itens_lotacao (lotacao_id),
  KEY idx_itens_professor (professor_id),
  CONSTRAINT fk_itens_lotacao FOREIGN KEY (lotacao_id) REFERENCES lotacoes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
