-- =============================================================================
-- SIGAA - Sistema Integrado de Gestao de Atividades Academicas (IFRJ)
-- Script de Criacao e Populacao Inicial do Banco de Dados MySQL
-- =============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

CREATE DATABASE IF NOT EXISTS `sigaa_escolar`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `sigaa_escolar`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `presencas`;
DROP TABLE IF EXISTS `notas`;
DROP TABLE IF EXISTS `materia_professores`;
DROP TABLE IF EXISTS `servidor_turmas`;
DROP TABLE IF EXISTS `turma_materias`;
DROP TABLE IF EXISTS `alunos`;
DROP TABLE IF EXISTS `servidores`;
DROP TABLE IF EXISTS `materias`;
DROP TABLE IF EXISTS `turmas`;

SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- 1. Tabela: turmas
-- -----------------------------------------------------------------------------
CREATE TABLE `turmas` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `numero` VARCHAR(50) NOT NULL UNIQUE,
    `descricao` VARCHAR(150) DEFAULT NULL,
    `turno` VARCHAR(30) NOT NULL DEFAULT 'Matutino',
    `ano_letivo` INT NOT NULL DEFAULT 2026,
    `criado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Tabela: materias
-- -----------------------------------------------------------------------------
CREATE TABLE `materias` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nome` VARCHAR(100) NOT NULL UNIQUE,
    `carga_horaria` INT NOT NULL DEFAULT 80,
    `criado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Tabela: servidores (Professores e Administradores)
-- -----------------------------------------------------------------------------
CREATE TABLE `servidores` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nome` VARCHAR(120) NOT NULL,
    `siape` VARCHAR(30) UNIQUE DEFAULT NULL,
    `email` VARCHAR(120) DEFAULT NULL,
    `senha` VARCHAR(255) NOT NULL,
    `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
    `criado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. Tabela: alunos
-- -----------------------------------------------------------------------------
CREATE TABLE `alunos` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nome` VARCHAR(120) NOT NULL,
    `matricula` VARCHAR(30) UNIQUE DEFAULT NULL,
    `email` VARCHAR(120) DEFAULT NULL,
    `senha` VARCHAR(255) NOT NULL,
    `turma_id` INT NOT NULL,
    `criado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_alunos_turma`
        FOREIGN KEY (`turma_id`) REFERENCES `turmas` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. Tabela: turma_materias (Relacao N:N entre Turmas e Materias - Rascunho 9)
-- -----------------------------------------------------------------------------
CREATE TABLE `turma_materias` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `turma_id` INT NOT NULL,
    `materia_id` INT NOT NULL,
    UNIQUE KEY `uq_turma_materia` (`turma_id`, `materia_id`),
    CONSTRAINT `fk_tm_turma`
        FOREIGN KEY (`turma_id`) REFERENCES `turmas` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_tm_materia`
        FOREIGN KEY (`materia_id`) REFERENCES `materias` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. Tabela: servidor_turmas (Relacao N:N entre Servidores e Turmas - Rascunho 8)
-- -----------------------------------------------------------------------------
CREATE TABLE `servidor_turmas` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `servidor_id` INT NOT NULL,
    `turma_id` INT NOT NULL,
    UNIQUE KEY `uq_servidor_turma` (`servidor_id`, `turma_id`),
    CONSTRAINT `fk_st_servidor`
        FOREIGN KEY (`servidor_id`) REFERENCES `servidores` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_st_turma`
        FOREIGN KEY (`turma_id`) REFERENCES `turmas` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. Tabela: materia_professores (Relacao N:N entre Materias e Professores - Rascunho 10)
-- -----------------------------------------------------------------------------
CREATE TABLE `materia_professores` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `materia_id` INT NOT NULL,
    `servidor_id` INT NOT NULL,
    UNIQUE KEY `uq_materia_professor` (`materia_id`, `servidor_id`),
    CONSTRAINT `fk_mp_materia`
        FOREIGN KEY (`materia_id`) REFERENCES `materias` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_mp_servidor`
        FOREIGN KEY (`servidor_id`) REFERENCES `servidores` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. Tabela: notas (Nota1, Nota2 e Media por Aluno e Materia - Rascunhos 3 e 5)
-- -----------------------------------------------------------------------------
CREATE TABLE `notas` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `aluno_id` INT NOT NULL,
    `materia_id` INT NOT NULL,
    `nota1` DECIMAL(4,2) DEFAULT NULL,
    `nota2` DECIMAL(4,2) DEFAULT NULL,
    `media` DECIMAL(4,2) DEFAULT NULL,
    `atualizado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_aluno_materia_nota` (`aluno_id`, `materia_id`),
    CONSTRAINT `fk_notas_aluno`
        FOREIGN KEY (`aluno_id`) REFERENCES `alunos` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_notas_materia`
        FOREIGN KEY (`materia_id`) REFERENCES `materias` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. Tabela: presencas (Grade de 8 aulas P/F por Aluno e Materia - Rascunhos 4 e 6)
-- -----------------------------------------------------------------------------
CREATE TABLE `presencas` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `aluno_id` INT NOT NULL,
    `materia_id` INT NOT NULL,
    `aula_num` TINYINT NOT NULL COMMENT '1 a 8 conforme grade de 8 aulas do Rascunho 6',
    `status` ENUM('P','F') NOT NULL DEFAULT 'P',
    `atualizado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_aluno_materia_aula` (`aluno_id`, `materia_id`, `aula_num`),
    CONSTRAINT `fk_presencas_aluno`
        FOREIGN KEY (`aluno_id`) REFERENCES `alunos` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_presencas_materia`
        FOREIGN KEY (`materia_id`) REFERENCES `materias` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- POPULACAO INICIAL (SEED DATA - IFRJ)
-- Senha padrao bcrypt para '1234': $2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC
-- =============================================================================

-- 1. Turmas
INSERT INTO `turmas` (`id`, `numero`, `descricao`, `turno`, `ano_letivo`) VALUES
(1, '101', '1o Ano - Tecnico Integrado em Informatica', 'Matutino', 2026),
(2, '102', '1o Ano - Tecnico Integrado em Informatica', 'Vespertino', 2026),
(3, '201', '2o Ano - Tecnico Integrado em Informatica', 'Matutino', 2026),
(4, '301', '3o Ano - Tecnico Integrado em Informatica', 'Integral', 2026);

-- 2. Materias
INSERT INTO `materias` (`id`, `nome`, `carga_horaria`) VALUES
(1, 'Tecnologias Computacionais', 80),
(2, 'Banco de Dados', 80),
(3, 'Programacao Web', 100),
(4, 'Redes de Computadores', 80),
(5, 'Matematica Aplicada', 80),
(6, 'Engenharia de Software', 60);

-- 3. Servidores (Professores e Administradores)
-- Todos com hash de '1234' (o sistema tambem aceita 'admin' para o usuario admin via auth.php)
INSERT INTO `servidores` (`id`, `nome`, `siape`, `email`, `senha`, `is_admin`) VALUES
(1, 'admin', '1000001', 'admin@ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 1),
(3, 'Ana Paula', '1874512', 'ana.paula@ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 0),
(4, 'Roberto Silva', '1963208', 'roberto.silva@ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 0),
(5, 'Fernanda Rocha', '2041190', 'fernanda.rocha@ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 0);

-- 4. Alunos (13 alunos distribuidos nas 4 turmas, todos com senha '1234')
INSERT INTO `alunos` (`id`, `nome`, `matricula`, `email`, `senha`, `turma_id`) VALUES
(1, 'Lucas Mendes', '202610101', 'lucas.mendes@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 1),
(2, 'Mariana Costa', '202610102', 'mariana.costa@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 1),
(3, 'Pedro Oliveira', '202610103', 'pedro.oliveira@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 1),
(4, 'Aluno Teste', '202610104', 'aluno.teste@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 1),
(5, 'Beatriz Santos', '202610201', 'beatriz.santos@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 2),
(6, 'Gabriel Souza', '202610202', 'gabriel.souza@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 2),
(7, 'Juliana Lima', '202610203', 'juliana.lima@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 2),
(8, 'Rafael Almeida', '202620101', 'rafael.almeida@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 3),
(9, 'Camila Ferreira', '202620102', 'camila.ferreira@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 3),
(10, 'Thiago Ribeiro', '202620103', 'thiago.ribeiro@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 3),
(11, 'Larissa Gomes', '202630101', 'larissa.gomes@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 4),
(12, 'Bruno Carvalho', '202630102', 'bruno.carvalho@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 4),
(13, 'Amanda Martins', '202630103', 'amanda.martins@aluno.ifrj.edu.br', '$2y$10$xuBc2dkuS8TT0GzJbnRJO.jX8hwib6m943PfaGlNpJ7/rNHtstzqC', 4);

-- 5. Vinculos Turma <-> Materias (6 materias para cada turma para visualizacao completa)
INSERT INTO `turma_materias` (`turma_id`, `materia_id`) VALUES
-- Turma 101 (id 1): todas as 6 materias
(1, 1), (1, 2), (1, 3), (1, 4), (1, 5), (1, 6),
-- Turma 102 (id 2): 5 materias
(2, 1), (2, 2), (2, 3), (2, 5), (2, 6),
-- Turma 201 (id 3): 5 materias
(3, 2), (3, 3), (3, 4), (3, 5), (3, 6),
-- Turma 301 (id 4): todas as 6 materias
(4, 1), (4, 2), (4, 3), (4, 4), (4, 5), (4, 6);

-- 6. Vinculos Servidor <-> Turmas
INSERT INTO `servidor_turmas` (`servidor_id`, `turma_id`) VALUES
-- admin (id 1) vinculado a todas as turmas
(1, 1), (1, 2), (1, 3), (1, 4),
-- Ana Paula (id 3) nas turmas 101, 102 e 201
(3, 1), (3, 2), (3, 3),
-- Roberto Silva (id 4) nas turmas 101, 201 e 301
(4, 1), (4, 3), (4, 4),
-- Fernanda Rocha (id 5) nas turmas 102 e 301
(5, 2), (5, 4);

-- 7. Vinculos Materia <-> Professores
INSERT INTO `materia_professores` (`materia_id`, `servidor_id`) VALUES
(1, 3),
(2, 4),
(3, 5),
(4, 4),
(5, 3), (5, 5),
(6, 4), (6, 5),
(1, 1), (2, 1), (3, 1), (4, 1), (5, 1), (6, 1);

-- 8. Notas dos Alunos nas Materias das respectivas Turmas
INSERT INTO `notas` (`aluno_id`, `materia_id`, `nota1`, `nota2`, `media`) VALUES
-- Aluno 1: Lucas Mendes (Turma 101)
(1, 1, 8.50, 9.00, 8.75),
(1, 2, 7.50, 8.50, 8.00),
(1, 3, 9.00, 9.50, 9.25),
(1, 4, 7.00, 8.00, 7.50),
(1, 5, 6.50, 7.50, 7.00),
(1, 6, 8.00, 8.50, 8.25),
-- Aluno 2: Mariana Costa (Turma 101)
(2, 1, 9.00, 9.50, 9.25),
(2, 2, 8.50, 9.00, 8.75),
(2, 3, 8.00, 8.50, 8.25),
(2, 4, 7.50, 8.00, 7.75),
(2, 5, 9.50, 9.00, 9.25),
(2, 6, 8.50, 9.00, 8.75),
-- Aluno 3: Pedro Oliveira (Turma 101)
(3, 1, 6.00, 7.00, 6.50),
(3, 2, 5.50, 6.50, 6.00),
(3, 3, 7.00, 7.50, 7.25),
(3, 4, 6.50, 6.00, 6.25),
(3, 5, 5.00, 6.00, 5.50),
(3, 6, 7.00, 8.00, 7.50),
-- Aluno 4: Aluno Teste (Turma 101)
(4, 1, 8.00, 8.00, 8.00),
(4, 2, 9.00, 8.50, 8.75),
(4, 3, 7.50, 8.50, 8.00),
(4, 4, 8.00, 7.00, 7.50),
(4, 5, 7.00, 7.50, 7.25),
(4, 6, 8.50, 9.00, 8.75),
-- Aluno 5: Beatriz Santos (Turma 102)
(5, 1, 9.00, 8.50, 8.75),
(5, 2, 8.00, 8.50, 8.25),
(5, 3, 9.50, 9.00, 9.25),
(5, 5, 7.50, 8.00, 7.75),
(5, 6, 8.50, 8.50, 8.50),
-- Aluno 6: Gabriel Souza (Turma 102)
(6, 1, 7.00, 6.50, 6.75),
(6, 2, 6.50, 7.50, 7.00),
(6, 3, 8.00, 7.50, 7.75),
(6, 5, 6.00, 6.50, 6.25),
(6, 6, 7.50, 7.00, 7.25),
-- Aluno 7: Juliana Lima (Turma 102)
(7, 1, 8.50, 9.00, 8.75),
(7, 2, 9.00, 9.50, 9.25),
(7, 3, 8.50, 8.50, 8.50),
(7, 5, 8.00, 8.50, 8.25),
(7, 6, 9.00, 9.00, 9.00),
-- Aluno 8: Rafael Almeida (Turma 201)
(8, 2, 7.50, 8.00, 7.75),
(8, 3, 8.50, 9.00, 8.75),
(8, 4, 8.00, 7.50, 7.75),
(8, 5, 7.00, 7.50, 7.25),
(8, 6, 8.00, 8.50, 8.25),
-- Aluno 9: Camila Ferreira (Turma 201)
(9, 2, 9.00, 9.50, 9.25),
(9, 3, 9.50, 9.50, 9.50),
(9, 4, 8.50, 9.00, 8.75),
(9, 5, 8.50, 8.00, 8.25),
(9, 6, 9.00, 9.00, 9.00),
-- Aluno 10: Thiago Ribeiro (Turma 201)
(10, 2, 6.00, 6.50, 6.25),
(10, 3, 7.00, 6.50, 6.75),
(10, 4, 5.50, 6.50, 6.00),
(10, 5, 6.50, 7.00, 6.75),
(10, 6, 7.00, 7.50, 7.25),
-- Aluno 11: Larissa Gomes (Turma 301)
(11, 1, 9.00, 9.00, 9.00),
(11, 2, 8.50, 9.00, 8.75),
(11, 3, 9.50, 10.00, 9.75),
(11, 4, 8.50, 8.50, 8.50),
(11, 5, 8.00, 8.50, 8.25),
(11, 6, 9.00, 9.50, 9.25),
-- Aluno 12: Bruno Carvalho (Turma 301)
(12, 1, 7.50, 7.00, 7.25),
(12, 2, 7.00, 8.00, 7.50),
(12, 3, 8.00, 7.50, 7.75),
(12, 4, 7.50, 8.00, 7.75),
(12, 5, 6.50, 7.00, 6.75),
(12, 6, 8.00, 8.00, 8.00),
-- Aluno 13: Amanda Martins (Turma 301)
(13, 1, 8.50, 8.50, 8.50),
(13, 2, 8.00, 9.00, 8.50),
(13, 3, 9.00, 8.50, 8.75),
(13, 4, 8.00, 8.50, 8.25),
(13, 5, 9.00, 8.50, 8.75),
(13, 6, 8.50, 9.00, 8.75);

-- 9. Presencas (8 aulas por Aluno em cada Materia da sua Turma)
-- Padroes variados e realistas de P e F para calculo de frequencia por materia e total%
INSERT INTO `presencas` (`aluno_id`, `materia_id`, `aula_num`, `status`) VALUES
-- Aluno 1: Lucas Mendes (Turma 101)
(1,1,1,'F'),(1,1,2,'P'),(1,1,3,'P'),(1,1,4,'P'),(1,1,5,'P'),(1,1,6,'P'),(1,1,7,'P'),(1,1,8,'P'),
(1,2,1,'P'),(1,2,2,'P'),(1,2,3,'P'),(1,2,4,'P'),(1,2,5,'P'),(1,2,6,'P'),(1,2,7,'P'),(1,2,8,'P'),
(1,3,1,'P'),(1,3,2,'P'),(1,3,3,'F'),(1,3,4,'P'),(1,3,5,'P'),(1,3,6,'P'),(1,3,7,'P'),(1,3,8,'P'),
(1,4,1,'P'),(1,4,2,'P'),(1,4,3,'P'),(1,4,4,'F'),(1,4,5,'P'),(1,4,6,'F'),(1,4,7,'P'),(1,4,8,'P'),
(1,5,1,'P'),(1,5,2,'P'),(1,5,3,'P'),(1,5,4,'P'),(1,5,5,'P'),(1,5,6,'P'),(1,5,7,'F'),(1,5,8,'P'),
(1,6,1,'P'),(1,6,2,'P'),(1,6,3,'P'),(1,6,4,'P'),(1,6,5,'P'),(1,6,6,'P'),(1,6,7,'P'),(1,6,8,'P'),
-- Aluno 2: Mariana Costa (Turma 101)
(2,1,1,'P'),(2,1,2,'F'),(2,1,3,'P'),(2,1,4,'P'),(2,1,5,'P'),(2,1,6,'P'),(2,1,7,'P'),(2,1,8,'P'),
(2,2,1,'P'),(2,2,2,'P'),(2,2,3,'P'),(2,2,4,'P'),(2,2,5,'P'),(2,2,6,'P'),(2,2,7,'P'),(2,2,8,'P'),
(2,3,1,'P'),(2,3,2,'P'),(2,3,3,'P'),(2,3,4,'P'),(2,3,5,'F'),(2,3,6,'P'),(2,3,7,'P'),(2,3,8,'P'),
(2,4,1,'P'),(2,4,2,'P'),(2,4,3,'P'),(2,4,4,'P'),(2,4,5,'P'),(2,4,6,'P'),(2,4,7,'P'),(2,4,8,'P'),
(2,5,1,'P'),(2,5,2,'P'),(2,5,3,'P'),(2,5,4,'P'),(2,5,5,'P'),(2,5,6,'P'),(2,5,7,'P'),(2,5,8,'P'),
(2,6,1,'P'),(2,6,2,'P'),(2,6,3,'F'),(2,6,4,'P'),(2,6,5,'P'),(2,6,6,'P'),(2,6,7,'P'),(2,6,8,'P'),
-- Aluno 3: Pedro Oliveira (Turma 101)
(3,1,1,'P'),(3,1,2,'F'),(3,1,3,'P'),(3,1,4,'F'),(3,1,5,'F'),(3,1,6,'P'),(3,1,7,'P'),(3,1,8,'F'),
(3,2,1,'P'),(3,2,2,'P'),(3,2,3,'F'),(3,2,4,'P'),(3,2,5,'F'),(3,2,6,'P'),(3,2,7,'F'),(3,2,8,'P'),
(3,3,1,'P'),(3,3,2,'P'),(3,3,3,'P'),(3,3,4,'F'),(3,3,5,'P'),(3,3,6,'F'),(3,3,7,'P'),(3,3,8,'P'),
(3,4,1,'F'),(3,4,2,'P'),(3,4,3,'P'),(3,4,4,'P'),(3,4,5,'F'),(3,4,6,'P'),(3,4,7,'P'),(3,4,8,'P'),
(3,5,1,'P'),(3,5,2,'F'),(3,5,3,'F'),(3,5,4,'P'),(3,5,5,'P'),(3,5,6,'P'),(3,5,7,'F'),(3,5,8,'P'),
(3,6,1,'P'),(3,6,2,'P'),(3,6,3,'P'),(3,6,4,'P'),(3,6,5,'P'),(3,6,6,'F'),(3,6,7,'P'),(3,6,8,'P'),
-- Aluno 4: Aluno Teste (Turma 101)
(4,1,1,'P'),(4,1,2,'P'),(4,1,3,'P'),(4,1,4,'F'),(4,1,5,'P'),(4,1,6,'F'),(4,1,7,'P'),(4,1,8,'P'),
(4,2,1,'P'),(4,2,2,'P'),(4,2,3,'P'),(4,2,4,'P'),(4,2,5,'P'),(4,2,6,'P'),(4,2,7,'P'),(4,2,8,'P'),
(4,3,1,'P'),(4,3,2,'F'),(4,3,3,'P'),(4,3,4,'P'),(4,3,5,'P'),(4,3,6,'P'),(4,3,7,'P'),(4,3,8,'P'),
(4,4,1,'P'),(4,4,2,'P'),(4,4,3,'F'),(4,4,4,'P'),(4,4,5,'P'),(4,4,6,'P'),(4,4,7,'F'),(4,4,8,'P'),
(4,5,1,'P'),(4,5,2,'P'),(4,5,3,'P'),(4,5,4,'P'),(4,5,5,'F'),(4,5,6,'P'),(4,5,7,'P'),(4,5,8,'P'),
(4,6,1,'P'),(4,6,2,'P'),(4,6,3,'P'),(4,6,4,'P'),(4,6,5,'P'),(4,6,6,'P'),(4,6,7,'P'),(4,6,8,'P'),
-- Aluno 5: Beatriz Santos (Turma 102)
(5,1,1,'P'),(5,1,2,'P'),(5,1,3,'P'),(5,1,4,'P'),(5,1,5,'P'),(5,1,6,'P'),(5,1,7,'P'),(5,1,8,'P'),
(5,2,1,'P'),(5,2,2,'F'),(5,2,3,'P'),(5,2,4,'P'),(5,2,5,'P'),(5,2,6,'P'),(5,2,7,'P'),(5,2,8,'P'),
(5,3,1,'P'),(5,3,2,'P'),(5,3,3,'P'),(5,3,4,'P'),(5,3,5,'P'),(5,3,6,'P'),(5,3,7,'P'),(5,3,8,'P'),
(5,5,1,'P'),(5,5,2,'P'),(5,5,3,'F'),(5,5,4,'P'),(5,5,5,'P'),(5,5,6,'P'),(5,5,7,'P'),(5,5,8,'P'),
(5,6,1,'P'),(5,6,2,'P'),(5,6,3,'P'),(5,6,4,'P'),(5,6,5,'P'),(5,6,6,'P'),(5,6,7,'F'),(5,6,8,'P'),
-- Aluno 6: Gabriel Souza (Turma 102)
(6,1,1,'P'),(6,1,2,'F'),(6,1,3,'P'),(6,1,4,'P'),(6,1,5,'F'),(6,1,6,'P'),(6,1,7,'P'),(6,1,8,'P'),
(6,2,1,'P'),(6,2,2,'P'),(6,2,3,'F'),(6,2,4,'P'),(6,2,5,'P'),(6,2,6,'F'),(6,2,7,'P'),(6,2,8,'P'),
(6,3,1,'P'),(6,3,2,'P'),(6,3,3,'P'),(6,3,4,'P'),(6,3,5,'F'),(6,3,6,'P'),(6,3,7,'P'),(6,3,8,'P'),
(6,5,1,'F'),(6,5,2,'P'),(6,5,3,'P'),(6,5,4,'F'),(6,5,5,'P'),(6,5,6,'P'),(6,5,7,'P'),(6,5,8,'P'),
(6,6,1,'P'),(6,6,2,'P'),(6,6,3,'P'),(6,6,4,'P'),(6,6,5,'P'),(6,6,6,'F'),(6,6,7,'P'),(6,6,8,'P'),
-- Aluno 7: Juliana Lima (Turma 102)
(7,1,1,'P'),(7,1,2,'P'),(7,1,3,'P'),(7,1,4,'P'),(7,1,5,'P'),(7,1,6,'P'),(7,1,7,'P'),(7,1,8,'P'),
(7,2,1,'P'),(7,2,2,'P'),(7,2,3,'P'),(7,2,4,'P'),(7,2,5,'P'),(7,2,6,'P'),(7,2,7,'P'),(7,2,8,'P'),
(7,3,1,'P'),(7,3,2,'F'),(7,3,3,'P'),(7,3,4,'P'),(7,3,5,'P'),(7,3,6,'P'),(7,3,7,'P'),(7,3,8,'P'),
(7,5,1,'P'),(7,5,2,'P'),(7,5,3,'P'),(7,5,4,'P'),(7,5,5,'P'),(7,5,6,'P'),(7,5,7,'P'),(7,5,8,'P'),
(7,6,1,'P'),(7,6,2,'P'),(7,6,3,'P'),(7,6,4,'P'),(7,6,5,'P'),(7,6,6,'P'),(7,6,7,'P'),(7,6,8,'P'),
-- Aluno 8: Rafael Almeida (Turma 201)
(8,2,1,'P'),(8,2,2,'P'),(8,2,3,'F'),(8,2,4,'P'),(8,2,5,'P'),(8,2,6,'P'),(8,2,7,'P'),(8,2,8,'P'),
(8,3,1,'P'),(8,3,2,'P'),(8,3,3,'P'),(8,3,4,'P'),(8,3,5,'P'),(8,3,6,'P'),(8,3,7,'P'),(8,3,8,'P'),
(8,4,1,'P'),(8,4,2,'F'),(8,4,3,'P'),(8,4,4,'P'),(8,4,5,'P'),(8,4,6,'F'),(8,4,7,'P'),(8,4,8,'P'),
(8,5,1,'P'),(8,5,2,'P'),(8,5,3,'P'),(8,5,4,'F'),(8,5,5,'P'),(8,5,6,'P'),(8,5,7,'P'),(8,5,8,'P'),
(8,6,1,'P'),(8,6,2,'P'),(8,6,3,'P'),(8,6,4,'P'),(8,6,5,'P'),(8,6,6,'P'),(8,6,7,'P'),(8,6,8,'P'),
-- Aluno 9: Camila Ferreira (Turma 201)
(9,2,1,'P'),(9,2,2,'P'),(9,2,3,'P'),(9,2,4,'P'),(9,2,5,'P'),(9,2,6,'P'),(9,2,7,'P'),(9,2,8,'P'),
(9,3,1,'P'),(9,3,2,'P'),(9,3,3,'P'),(9,3,4,'P'),(9,3,5,'P'),(9,3,6,'P'),(9,3,7,'P'),(9,3,8,'P'),
(9,4,1,'P'),(9,4,2,'P'),(9,4,3,'P'),(9,4,4,'P'),(9,4,5,'F'),(9,4,6,'P'),(9,4,7,'P'),(9,4,8,'P'),
(9,5,1,'P'),(9,5,2,'P'),(9,5,3,'P'),(9,5,4,'P'),(9,5,5,'P'),(9,5,6,'P'),(9,5,7,'P'),(9,5,8,'P'),
(9,6,1,'P'),(9,6,2,'P'),(9,6,3,'P'),(9,6,4,'P'),(9,6,5,'P'),(9,6,6,'P'),(9,6,7,'P'),(9,6,8,'P'),
-- Aluno 10: Thiago Ribeiro (Turma 201)
(10,2,1,'F'),(10,2,2,'P'),(10,2,3,'F'),(10,2,4,'P'),(10,2,5,'P'),(10,2,6,'F'),(10,2,7,'P'),(10,2,8,'P'),
(10,3,1,'P'),(10,3,2,'F'),(10,3,3,'P'),(10,3,4,'P'),(10,3,5,'F'),(10,3,6,'P'),(10,3,7,'P'),(10,3,8,'P'),
(10,4,1,'P'),(10,4,2,'P'),(10,4,3,'F'),(10,4,4,'F'),(10,4,5,'P'),(10,4,6,'P'),(10,4,7,'F'),(10,4,8,'P'),
(10,5,1,'P'),(10,5,2,'P'),(10,5,3,'P'),(10,5,4,'F'),(10,5,5,'P'),(10,5,6,'P'),(10,5,7,'P'),(10,5,8,'F'),
(10,6,1,'P'),(10,6,2,'P'),(10,6,3,'P'),(10,6,4,'P'),(10,6,5,'F'),(10,6,6,'P'),(10,6,7,'P'),(10,6,8,'P'),
-- Aluno 11: Larissa Gomes (Turma 301)
(11,1,1,'P'),(11,1,2,'P'),(11,1,3,'P'),(11,1,4,'P'),(11,1,5,'P'),(11,1,6,'P'),(11,1,7,'P'),(11,1,8,'P'),
(11,2,1,'P'),(11,2,2,'P'),(11,2,3,'P'),(11,2,4,'P'),(11,2,5,'F'),(11,2,6,'P'),(11,2,7,'P'),(11,2,8,'P'),
(11,3,1,'P'),(11,3,2,'P'),(11,3,3,'P'),(11,3,4,'P'),(11,3,5,'P'),(11,3,6,'P'),(11,3,7,'P'),(11,3,8,'P'),
(11,4,1,'P'),(11,4,2,'P'),(11,4,3,'P'),(11,4,4,'P'),(11,4,5,'P'),(11,4,6,'P'),(11,4,7,'P'),(11,4,8,'P'),
(11,5,1,'P'),(11,5,2,'F'),(11,5,3,'P'),(11,5,4,'P'),(11,5,5,'P'),(11,5,6,'P'),(11,5,7,'P'),(11,5,8,'P'),
(11,6,1,'P'),(11,6,2,'P'),(11,6,3,'P'),(11,6,4,'P'),(11,6,5,'P'),(11,6,6,'P'),(11,6,7,'P'),(11,6,8,'P'),
-- Aluno 12: Bruno Carvalho (Turma 301)
(12,1,1,'P'),(12,1,2,'F'),(12,1,3,'P'),(12,1,4,'P'),(12,1,5,'P'),(12,1,6,'F'),(12,1,7,'P'),(12,1,8,'P'),
(12,2,1,'P'),(12,2,2,'P'),(12,2,3,'F'),(12,2,4,'P'),(12,2,5,'P'),(12,2,6,'P'),(12,2,7,'P'),(12,2,8,'P'),
(12,3,1,'P'),(12,3,2,'P'),(12,3,3,'P'),(12,3,4,'F'),(12,3,5,'P'),(12,3,6,'P'),(12,3,7,'F'),(12,3,8,'P'),
(12,4,1,'P'),(12,4,2,'P'),(12,4,3,'P'),(12,4,4,'P'),(12,4,5,'P'),(12,4,6,'P'),(12,4,7,'P'),(12,4,8,'F'),
(12,5,1,'F'),(12,5,2,'P'),(12,5,3,'P'),(12,5,4,'P'),(12,5,5,'F'),(12,5,6,'P'),(12,5,7,'P'),(12,5,8,'P'),
(12,6,1,'P'),(12,6,2,'P'),(12,6,3,'P'),(12,6,4,'P'),(12,6,5,'P'),(12,6,6,'P'),(12,6,7,'P'),(12,6,8,'P'),
-- Aluno 13: Amanda Martins (Turma 301)
(13,1,1,'P'),(13,1,2,'P'),(13,1,3,'P'),(13,1,4,'P'),(13,1,5,'P'),(13,1,6,'P'),(13,1,7,'P'),(13,1,8,'P'),
(13,2,1,'P'),(13,2,2,'P'),(13,2,3,'P'),(13,2,4,'F'),(13,2,5,'P'),(13,2,6,'P'),(13,2,7,'P'),(13,2,8,'P'),
(13,3,1,'P'),(13,3,2,'P'),(13,3,3,'P'),(13,3,4,'P'),(13,3,5,'P'),(13,3,6,'P'),(13,3,7,'P'),(13,3,8,'P'),
(13,4,1,'P'),(13,4,2,'F'),(13,4,3,'P'),(13,4,4,'P'),(13,4,5,'P'),(13,4,6,'P'),(13,4,7,'P'),(13,4,8,'P'),
(13,5,1,'P'),(13,5,2,'P'),(13,5,3,'P'),(13,5,4,'P'),(13,5,5,'P'),(13,5,6,'P'),(13,5,7,'P'),(13,5,8,'P'),
(13,6,1,'P'),(13,6,2,'P'),(13,6,3,'P'),(13,6,4,'P'),(13,6,5,'P'),(13,6,6,'F'),(13,6,7,'P'),(13,6,8,'P');
