-- Portal de clientes MV · tabelas novas (MySQL / MariaDB do Umbler)
-- Rode uma vez no phpMyAdmin, no MESMO banco do portal atual. Só cria tabelas novas:
-- não mexe em portal_revisoes nem em portal_tentativas, e o portal antigo continua funcionando.
-- (O portal novo também cria estas tabelas sozinho se elas não existirem.)

CREATE TABLE IF NOT EXISTS portal_usuarios (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  login VARCHAR(60) NOT NULL UNIQUE,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(190) NULL,
  papel VARCHAR(20) NOT NULL,            -- admin | equipe | cliente
  senha_hash VARCHAR(255) NULL,          -- password_hash(); NULL = ainda não criou a senha
  ativo TINYINT NOT NULL DEFAULT 1,
  criado_em VARCHAR(30) NOT NULL,
  ultimo_acesso VARCHAR(30) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_acessos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id BIGINT NOT NULL,
  projeto VARCHAR(60) NOT NULL,
  nivel VARCHAR(20) NOT NULL DEFAULT 'aprovador',   -- aprovador | leitura
  restrito TINYINT NOT NULL DEFAULT 0,              -- 1 = vê abas restritas (ex.: Leads)
  UNIQUE (usuario_id, projeto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id BIGINT NOT NULL,
  token_hash CHAR(64) NOT NULL,          -- sha256 do link; o link em si nunca fica guardado
  tipo VARCHAR(20) NOT NULL,             -- convite | senha
  expira INTEGER NOT NULL,
  usado TINYINT NOT NULL DEFAULT 0,
  criado_em VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_arquivados (
  revisao_id BIGINT NOT NULL PRIMARY KEY, -- registro de portal_revisoes desfeito (nada é apagado)
  usuario VARCHAR(60) NOT NULL,
  criado_em VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
