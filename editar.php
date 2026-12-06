<?php

require_once __DIR__ . '/includes/auth.php';

$usuarioAdmin = sigaa_exigir_admin('admin.php');

function sigaa_normalizar_entidade_edicao(string $valor): string
{
    $mapa = [
        'aluno' => 'aluno',
        'alunos' => 'aluno',
        'servidor' => 'servidor',
        'servidores' => 'servidor',
        'turma' => 'turma',
        'turmas' => 'turma',
        'materia' => 'materia',
        'materias' => 'materia',
    ];
    $chave = strtolower(trim($valor));
    return $mapa[$chave] ?? '';
}

function sigaa_validar_origem_edicao(string $origem, string $entidade): string
{
    $limpa = trim($origem);
    if ($limpa !== '' && preg_match('/^(admin|listar)\.php(\?[a-zA-Z0-9_=&%-]*)?(#[a-zA-Z0-9_-]+)?$/', $limpa)) {
        return $limpa;
    }

    $plural = [
        'aluno' => 'alunos',
        'servidor' => 'servidores',
        'turma' => 'turmas',
        'materia' => 'materias',
    ];
    return 'listar.php?entidade=' . ($plural[$entidade] ?? 'todas');
}

function sigaa_ids_unicos_edicao($lista): array
{
    if (!is_array($lista)) {
        return [];
    }
    $saida = [];
    foreach ($lista as $item) {
        $num = (int)$item;
        if ($num > 0) {
            $saida[$num] = $num;
        }
    }
    return array_values($saida);
}

function sigaa_sincronizar_diario_turma(mysqli $conn, int $turmaId, ?int $apenasAlunoId = null): void
{
    $materiasIds = [];
    $stmtMat = $conn->prepare('SELECT materia_id FROM turma_materias WHERE turma_id = ?');
    if (!$stmtMat) {
        return;
    }
    $stmtMat->bind_param('i', $turmaId);
    $stmtMat->execute();
    $resM = $stmtMat->get_result();
    while ($row = $resM->fetch_assoc()) {
        $materiasIds[] = (int)$row['materia_id'];
    }
    $stmtMat->close();

    if (empty($materiasIds)) {
        return;
    }

    $alunosIds = [];
    if ($apenasAlunoId !== null && $apenasAlunoId > 0) {
        $alunosIds[] = $apenasAlunoId;
    } else {
        $stmtAl = $conn->prepare('SELECT id FROM alunos WHERE turma_id = ?');
        if ($stmtAl) {
            $stmtAl->bind_param('i', $turmaId);
            $stmtAl->execute();
            $resA = $stmtAl->get_result();
            while ($row = $resA->fetch_assoc()) {
                $alunosIds[] = (int)$row['id'];
            }
            $stmtAl->close();
        }
    }

    if (empty($alunosIds)) {
        return;
    }

    $stmtNota = $conn->prepare(
        'INSERT IGNORE INTO notas (aluno_id, materia_id, nota1, nota2, media) VALUES (?, ?, NULL, NULL, NULL)'
    );
    $stmtPres = $conn->prepare(
        "INSERT IGNORE INTO presencas (aluno_id, materia_id, aula_num, status) VALUES (?, ?, ?, 'P')"
    );

    foreach ($alunosIds as $alunoId) {
        foreach ($materiasIds as $materiaId) {
            if ($stmtNota) {
                $stmtNota->bind_param('ii', $alunoId, $materiaId);
                $stmtNota->execute();
            }
            if ($stmtPres) {
                for ($aula = 1; $aula <= 8; $aula++) {
                    $stmtPres->bind_param('iii', $alunoId, $materiaId, $aula);
                    $stmtPres->execute();
                }
            }
        }
    }

    if ($stmtNota) {
        $stmtNota->close();
    }
    if ($stmtPres) {
        $stmtPres->close();
    }
}

$entidade = sigaa_normalizar_entidade_edicao((string)($_REQUEST['entidade'] ?? ''));
$registroId = (int)($_REQUEST['id'] ?? 0);
$origemRetorno = sigaa_validar_origem_edicao((string)($_REQUEST['origem'] ?? ''), $entidade);

if ($entidade === '' || $registroId <= 0) {
    $_SESSION['flash_admin'] = [
        'tipo' => 'erro',
        'mensagem' => 'Selecione um registro valido para editar.',
    ];
    header('Location: listar.php');
    exit;
}

$mensagemErro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($entidade === 'aluno') {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $matricula = trim((string)($_POST['matricula'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $turmaId = (int)($_POST['turma_id'] ?? 0);
        $novaSenha = trim((string)($_POST['nova_senha'] ?? ''));

        if ($nome === '' || mb_strlen($nome, 'UTF-8') < 2) {
            $mensagemErro = 'Informe um nome valido para o aluno (minimo de 2 caracteres).';
        } elseif ($turmaId <= 0) {
            $mensagemErro = 'Selecione uma turma valida para o aluno.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $mensagemErro = 'O endereco de e-mail informado e invalido.';
        } else {

            $stmtChkT = $conn->prepare('SELECT id FROM turmas WHERE id = ? LIMIT 1');
            $turmaValida = false;
            if ($stmtChkT) {
                $stmtChkT->bind_param('i', $turmaId);
                $stmtChkT->execute();
                $resT = $stmtChkT->get_result();
                $turmaValida = ($resT && $resT->num_rows > 0);
                $stmtChkT->close();
            }

            if (!$turmaValida) {
                $mensagemErro = 'A turma selecionada nao foi encontrada.';
            }
        }

        if ($mensagemErro === '' && $matricula !== '') {
            $stmtDup = $conn->prepare('SELECT id FROM alunos WHERE LOWER(matricula) = LOWER(?) AND id <> ? LIMIT 1');
            if ($stmtDup) {
                $stmtDup->bind_param('si', $matricula, $registroId);
                $stmtDup->execute();
                $resDup = $stmtDup->get_result();
                if ($resDup && $resDup->num_rows > 0) {
                    $mensagemErro = 'Ja existe outro aluno cadastrado com a matricula "' . $matricula . '".';
                }
                $stmtDup->close();
            }
        }

        if ($mensagemErro === '') {
            $matriculaBanco = ($matricula !== '') ? $matricula : null;
            $emailBanco = ($email !== '') ? $email : null;

            if ($novaSenha !== '') {
                $senhaHash = sigaa_hash_senha($novaSenha);
                $stmtUpd = $conn->prepare(
                    'UPDATE alunos SET nome = ?, matricula = ?, email = ?, turma_id = ?, senha = ? WHERE id = ?'
                );
                if ($stmtUpd) {
                    $stmtUpd->bind_param('sssisi', $nome, $matriculaBanco, $emailBanco, $turmaId, $senhaHash, $registroId);
                }
            } else {
                $stmtUpd = $conn->prepare(
                    'UPDATE alunos SET nome = ?, matricula = ?, email = ?, turma_id = ? WHERE id = ?'
                );
                if ($stmtUpd) {
                    $stmtUpd->bind_param('sssii', $nome, $matriculaBanco, $emailBanco, $turmaId, $registroId);
                }
            }

            if (!$stmtUpd || !$stmtUpd->execute()) {
                $erroDb = $stmtUpd ? $stmtUpd->error : 'Falha interna';
                if ($stmtUpd) {
                    $stmtUpd->close();
                }
                $mensagemErro = 'Erro ao atualizar aluno: ' . $erroDb;
            } else {
                $stmtUpd->close();
                sigaa_sincronizar_diario_turma($conn, $turmaId, $registroId);
                $_SESSION['flash_admin'] = [
                    'tipo' => 'sucesso',
                    'mensagem' => 'Dados do aluno "' . $nome . '" atualizados com sucesso.',
                ];
                header('Location: ' . $origemRetorno);
                exit;
            }
        }
    }

    elseif ($entidade === 'servidor') {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $siape = trim((string)($_POST['siape'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $isAdmin = !empty($_POST['is_admin']) ? 1 : 0;
        $novaSenha = trim((string)($_POST['nova_senha'] ?? ''));
        $turmasSelecionadas = sigaa_ids_unicos_edicao($_POST['turmas'] ?? []);

        if ($nome === '' || mb_strlen($nome, 'UTF-8') < 2) {
            $mensagemErro = 'Informe um nome valido para o servidor (minimo de 2 caracteres).';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $mensagemErro = 'O endereco de e-mail informado e invalido.';
        }

        if ($mensagemErro === '' && $siape !== '') {
            $stmtDup = $conn->prepare('SELECT id FROM servidores WHERE LOWER(siape) = LOWER(?) AND id <> ? LIMIT 1');
            if ($stmtDup) {
                $stmtDup->bind_param('si', $siape, $registroId);
                $stmtDup->execute();
                $resDup = $stmtDup->get_result();
                if ($resDup && $resDup->num_rows > 0) {
                    $mensagemErro = 'Ja existe outro servidor cadastrado com o SIAPE "' . $siape . '".';
                }
                $stmtDup->close();
            }
        }

        if ($mensagemErro === '') {
            $siapeBanco = ($siape !== '') ? $siape : null;
            $emailBanco = ($email !== '') ? $email : null;

            $conn->begin_transaction();
            try {
                if ($novaSenha !== '') {
                    $senhaHash = sigaa_hash_senha($novaSenha);
                    $stmtUpd = $conn->prepare(
                        'UPDATE servidores SET nome = ?, siape = ?, email = ?, is_admin = ?, senha = ? WHERE id = ?'
                    );
                    if (!$stmtUpd) {
                        throw new RuntimeException('Erro ao preparar atualizacao do servidor.');
                    }
                    $stmtUpd->bind_param('sssisi', $nome, $siapeBanco, $emailBanco, $isAdmin, $senhaHash, $registroId);
                } else {
                    $stmtUpd = $conn->prepare(
                        'UPDATE servidores SET nome = ?, siape = ?, email = ?, is_admin = ? WHERE id = ?'
                    );
                    if (!$stmtUpd) {
                        throw new RuntimeException('Erro ao preparar atualizacao do servidor.');
                    }
                    $stmtUpd->bind_param('sssii', $nome, $siapeBanco, $emailBanco, $isAdmin, $registroId);
                }

                if (!$stmtUpd->execute()) {
                    $err = $stmtUpd->error;
                    $stmtUpd->close();
                    throw new RuntimeException('Falha ao atualizar servidor: ' . $err);
                }
                $stmtUpd->close();

                $stmtDelVinc = $conn->prepare('DELETE FROM servidor_turmas WHERE servidor_id = ?');
                if ($stmtDelVinc) {
                    $stmtDelVinc->bind_param('i', $registroId);
                    $stmtDelVinc->execute();
                    $stmtDelVinc->close();
                }

                if (!empty($turmasSelecionadas)) {
                    $stmtInsVinc = $conn->prepare(
                        'INSERT IGNORE INTO servidor_turmas (servidor_id, turma_id)
                         SELECT ?, id FROM turmas WHERE id = ?'
                    );
                    if ($stmtInsVinc) {
                        foreach ($turmasSelecionadas as $tId) {
                            $stmtInsVinc->bind_param('ii', $registroId, $tId);
                            $stmtInsVinc->execute();
                        }
                        $stmtInsVinc->close();
                    }
                }

                $conn->commit();

                if ($registroId === (int)$usuarioAdmin['id']) {
                    $_SESSION['usuario_nome'] = $nome;
                    $_SESSION['is_admin'] = $isAdmin;
                }

                $_SESSION['flash_admin'] = [
                    'tipo' => 'sucesso',
                    'mensagem' => 'Cadastro do servidor "' . $nome . '" atualizado com sucesso.',
                ];
                header('Location: ' . $origemRetorno);
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                $mensagemErro = $e->getMessage();
            }
        }
    }

    elseif ($entidade === 'turma') {
        $numeroEntrada = (string)($_POST['numero_turma'] ?? '');
        $numeroNormalizado = sigaa_normalizar_numero_turma($numeroEntrada);
        $turno = trim((string)($_POST['turno'] ?? 'Matutino'));
        $turnosValidos = ['Matutino', 'Vespertino', 'Noturno', 'Integral'];
        if (!in_array($turno, $turnosValidos, true)) {
            $turno = 'Matutino';
        }
        $anoLetivo = (int)($_POST['ano_letivo'] ?? date('Y'));
        if ($anoLetivo < 2000 || $anoLetivo > 2100) {
            $anoLetivo = (int)date('Y');
        }
        $descricao = trim((string)($_POST['descricao'] ?? ''));
        $descricaoBanco = ($descricao !== '') ? $descricao : null;
        $materiasSelecionadas = sigaa_ids_unicos_edicao($_POST['materias'] ?? []);

        if ($numeroNormalizado === '') {
            $mensagemErro = 'Informe o numero ou identificador da turma.';
        } else {
            $stmtDup = $conn->prepare('SELECT id FROM turmas WHERE LOWER(numero) = LOWER(?) AND id <> ? LIMIT 1');
            if ($stmtDup) {
                $stmtDup->bind_param('si', $numeroNormalizado, $registroId);
                $stmtDup->execute();
                $resDup = $stmtDup->get_result();
                if ($resDup && $resDup->num_rows > 0) {
                    $mensagemErro = 'Ja existe outra turma cadastrada como ' . sigaa_formatar_rotulo_turma($numeroNormalizado) . '.';
                }
                $stmtDup->close();
            }
        }

        if ($mensagemErro === '') {
            $conn->begin_transaction();
            try {
                $stmtUpd = $conn->prepare(
                    'UPDATE turmas SET numero = ?, descricao = ?, turno = ?, ano_letivo = ? WHERE id = ?'
                );
                if (!$stmtUpd) {
                    throw new RuntimeException('Erro ao preparar atualizacao da turma.');
                }
                $stmtUpd->bind_param('sssii', $numeroNormalizado, $descricaoBanco, $turno, $anoLetivo, $registroId);
                if (!$stmtUpd->execute()) {
                    $err = $stmtUpd->error;
                    $stmtUpd->close();
                    throw new RuntimeException('Falha ao atualizar turma: ' . $err);
                }
                $stmtUpd->close();

                $stmtDelMat = $conn->prepare('DELETE FROM turma_materias WHERE turma_id = ?');
                if ($stmtDelMat) {
                    $stmtDelMat->bind_param('i', $registroId);
                    $stmtDelMat->execute();
                    $stmtDelMat->close();
                }

                if (!empty($materiasSelecionadas)) {
                    $stmtInsMat = $conn->prepare(
                        'INSERT IGNORE INTO turma_materias (turma_id, materia_id)
                         SELECT ?, id FROM materias WHERE id = ?'
                    );
                    if ($stmtInsMat) {
                        foreach ($materiasSelecionadas as $mId) {
                            $stmtInsMat->bind_param('ii', $registroId, $mId);
                            $stmtInsMat->execute();
                        }
                        $stmtInsMat->close();
                    }
                }

                $conn->commit();

                sigaa_sincronizar_diario_turma($conn, $registroId, null);

                $_SESSION['flash_admin'] = [
                    'tipo' => 'sucesso',
                    'mensagem' => sigaa_formatar_rotulo_turma($numeroNormalizado) . ' atualizada com sucesso.',
                ];
                header('Location: ' . $origemRetorno);
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                $mensagemErro = $e->getMessage();
            }
        }
    }

    elseif ($entidade === 'materia') {
        $nomeMateria = trim((string)($_POST['nome_materia'] ?? ''));
        $cargaHoraria = (int)($_POST['carga_horaria'] ?? 80);
        if ($cargaHoraria < 10 || $cargaHoraria > 600) {
            $cargaHoraria = 80;
        }
        $professoresSelecionados = sigaa_ids_unicos_edicao($_POST['professores'] ?? []);

        if ($nomeMateria === '' || mb_strlen($nomeMateria, 'UTF-8') < 2) {
            $mensagemErro = 'Informe um nome valido para a materia (minimo de 2 caracteres).';
        } else {
            $stmtDup = $conn->prepare('SELECT id FROM materias WHERE LOWER(nome) = LOWER(?) AND id <> ? LIMIT 1');
            if ($stmtDup) {
                $stmtDup->bind_param('si', $nomeMateria, $registroId);
                $stmtDup->execute();
                $resDup = $stmtDup->get_result();
                if ($resDup && $resDup->num_rows > 0) {
                    $mensagemErro = 'Ja existe outra materia cadastrada com o nome "' . $nomeMateria . '".';
                }
                $stmtDup->close();
            }
        }

        if ($mensagemErro === '') {
            $conn->begin_transaction();
            try {
                $stmtUpd = $conn->prepare('UPDATE materias SET nome = ?, carga_horaria = ? WHERE id = ?');
                if (!$stmtUpd) {
                    throw new RuntimeException('Erro ao preparar atualizacao da materia.');
                }
                $stmtUpd->bind_param('sii', $nomeMateria, $cargaHoraria, $registroId);
                if (!$stmtUpd->execute()) {
                    $err = $stmtUpd->error;
                    $stmtUpd->close();
                    throw new RuntimeException('Falha ao atualizar materia: ' . $err);
                }
                $stmtUpd->close();

                $stmtDelProf = $conn->prepare('DELETE FROM materia_professores WHERE materia_id = ?');
                if ($stmtDelProf) {
                    $stmtDelProf->bind_param('i', $registroId);
                    $stmtDelProf->execute();
                    $stmtDelProf->close();
                }

                if (!empty($professoresSelecionados)) {
                    $stmtInsProf = $conn->prepare(
                        'INSERT IGNORE INTO materia_professores (materia_id, servidor_id)
                         SELECT ?, id FROM servidores WHERE id = ?'
                    );
                    if ($stmtInsProf) {
                        foreach ($professoresSelecionados as $profId) {
                            $stmtInsProf->bind_param('ii', $registroId, $profId);
                            $stmtInsProf->execute();
                        }
                        $stmtInsProf->close();
                    }
                }

                $conn->commit();

                $_SESSION['flash_admin'] = [
                    'tipo' => 'sucesso',
                    'mensagem' => 'Matéria "' . $nomeMateria . '" atualizada com sucesso.',
                ];
                header('Location: ' . $origemRetorno);
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                $mensagemErro = $e->getMessage();
            }
        }
    }
}

$registroAtual = null;
$vinculosAtuaisIds = [];

if ($entidade === 'aluno') {
    $stmt = $conn->prepare('SELECT id, nome, matricula, email, turma_id FROM alunos WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $registroId);
        $stmt->execute();
        $res = $stmt->get_result();
        $registroAtual = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
} elseif ($entidade === 'servidor') {
    $stmt = $conn->prepare('SELECT id, nome, siape, email, is_admin FROM servidores WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $registroId);
        $stmt->execute();
        $res = $stmt->get_result();
        $registroAtual = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    if ($registroAtual) {
        $stmtV = $conn->prepare('SELECT turma_id FROM servidor_turmas WHERE servidor_id = ?');
        if ($stmtV) {
            $stmtV->bind_param('i', $registroId);
            $stmtV->execute();
            $resV = $stmtV->get_result();
            while ($row = $resV->fetch_assoc()) {
                $vinculosAtuaisIds[] = (int)$row['turma_id'];
            }
            $stmtV->close();
        }
    }
} elseif ($entidade === 'turma') {
    $stmt = $conn->prepare('SELECT id, numero, descricao, turno, ano_letivo FROM turmas WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $registroId);
        $stmt->execute();
        $res = $stmt->get_result();
        $registroAtual = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    if ($registroAtual) {
        $stmtV = $conn->prepare('SELECT materia_id FROM turma_materias WHERE turma_id = ?');
        if ($stmtV) {
            $stmtV->bind_param('i', $registroId);
            $stmtV->execute();
            $resV = $stmtV->get_result();
            while ($row = $resV->fetch_assoc()) {
                $vinculosAtuaisIds[] = (int)$row['materia_id'];
            }
            $stmtV->close();
        }
    }
} elseif ($entidade === 'materia') {
    $stmt = $conn->prepare('SELECT id, nome, carga_horaria FROM materias WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $registroId);
        $stmt->execute();
        $res = $stmt->get_result();
        $registroAtual = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    if ($registroAtual) {
        $stmtV = $conn->prepare('SELECT servidor_id FROM materia_professores WHERE materia_id = ?');
        if ($stmtV) {
            $stmtV->bind_param('i', $registroId);
            $stmtV->execute();
            $resV = $stmtV->get_result();
            while ($row = $resV->fetch_assoc()) {
                $vinculosAtuaisIds[] = (int)$row['servidor_id'];
            }
            $stmtV->close();
        }
    }
}

if (!$registroAtual) {
    $_SESSION['flash_admin'] = [
        'tipo' => 'erro',
        'mensagem' => 'O registro solicitado para edicao nao foi encontrado no banco de dados.',
    ];
    header('Location: ' . $origemRetorno);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($entidade === 'aluno') {
        $registroAtual['nome'] = (string)($_POST['nome'] ?? '');
        $registroAtual['matricula'] = (string)($_POST['matricula'] ?? '');
        $registroAtual['email'] = (string)($_POST['email'] ?? '');
        $registroAtual['turma_id'] = (int)($_POST['turma_id'] ?? 0);
    } elseif ($entidade === 'servidor') {
        $registroAtual['nome'] = (string)($_POST['nome'] ?? '');
        $registroAtual['siape'] = (string)($_POST['siape'] ?? '');
        $registroAtual['email'] = (string)($_POST['email'] ?? '');
        $registroAtual['is_admin'] = !empty($_POST['is_admin']) ? 1 : 0;
        $vinculosAtuaisIds = sigaa_ids_unicos_edicao($_POST['turmas'] ?? []);
    } elseif ($entidade === 'turma') {
        $registroAtual['numero'] = (string)($_POST['numero_turma'] ?? '');
        $registroAtual['turno'] = (string)($_POST['turno'] ?? 'Matutino');
        $registroAtual['ano_letivo'] = (int)($_POST['ano_letivo'] ?? date('Y'));
        $registroAtual['descricao'] = (string)($_POST['descricao'] ?? '');
        $vinculosAtuaisIds = sigaa_ids_unicos_edicao($_POST['materias'] ?? []);
    } elseif ($entidade === 'materia') {
        $registroAtual['nome'] = (string)($_POST['nome_materia'] ?? '');
        $registroAtual['carga_horaria'] = (int)($_POST['carga_horaria'] ?? 80);
        $vinculosAtuaisIds = sigaa_ids_unicos_edicao($_POST['professores'] ?? []);
    }
}

$todasTurmas = [];
$resTAll = $conn->query('SELECT id, numero FROM turmas ORDER BY numero ASC');
if ($resTAll instanceof mysqli_result) {
    while ($row = $resTAll->fetch_assoc()) {
        $todasTurmas[] = $row;
    }
    $resTAll->free();
}

$todasMaterias = [];
$resMAll = $conn->query('SELECT id, nome FROM materias ORDER BY nome ASC');
if ($resMAll instanceof mysqli_result) {
    while ($row = $resMAll->fetch_assoc()) {
        $todasMaterias[] = $row;
    }
    $resMAll->free();
}

$todosServidores = [];
$resSAll = $conn->query("SELECT id, nome FROM servidores ORDER BY (LOWER(nome) = 'admin') ASC, nome ASC");
if ($resSAll instanceof mysqli_result) {
    while ($row = $resSAll->fetch_assoc()) {
        $todosServidores[] = $row;
    }
    $resSAll->free();
}

$titulosEntidade = [
    'aluno' => 'Editar Aluno',
    'servidor' => 'Editar Servidor',
    'turma' => 'Editar Turma',
    'materia' => 'Editar Matéria',
];
$tituloFormulario = $titulosEntidade[$entidade] ?? 'Editar Registro';

$paginaTitulo = 'SIGAA - ' . $tituloFormulario;
$cabecalhoTitulo = 'Página Administrativa';
$tituloExtenso = false;
$exibirBotaoSair = true;
$linksCabecalho = [
    ['href' => $origemRetorno, 'rotulo' => 'Voltar à Lista', 'titulo' => 'Retornar a listagem de registros'],
    ['href' => 'admin.php', 'rotulo' => 'Painel Admin', 'titulo' => 'Ir para a Pagina Administrativa'],
];
$barraAuxiliarLinks = [
    ['href' => 'admin.php', 'rotulo' => 'Página Administrativa', 'ativo' => false],
    ['href' => 'listar.php', 'rotulo' => 'Pesquisa e Listagem', 'ativo' => false],
    ['href' => '#', 'rotulo' => $tituloFormulario . ' #' . $registroId, 'ativo' => true],
];
$barraAuxiliarExtra = 'Editando registro ID #' . $registroId;

require_once __DIR__ . '/includes/cabecalho.php';
?>

<div class="barra-scroll-verde" aria-hidden="true"></div>

<?php if ($mensagemErro !== ''): ?>
    <div class="alerta alerta-erro" role="alert">
        <span><?= sigaa_h($mensagemErro) ?></span>
        <button type="button" class="btn-fechar-alerta" aria-label="Fechar alerta">x</button>
    </div>
<?php endif; ?>

<section id="painel-admin" class="painel-card" aria-labelledby="titulo-card-edicao">
    <h2 id="titulo-card-edicao" class="titulo-card"><?= sigaa_h($tituloFormulario) ?></h2>

    <form method="POST" action="editar.php" id="form-editar-registro" data-validar="sigaa" novalidate>
        <input type="hidden" name="entidade" value="<?= sigaa_h($entidade) ?>">
        <input type="hidden" name="id" value="<?= (int)$registroId ?>">
        <input type="hidden" name="origem" value="<?= sigaa_h($origemRetorno) ?>">

        <?php if ($entidade === 'aluno'): ?>
            <div class="grupo-campo">
                <label class="label-campo" for="ed-aluno-nome">Nome do Aluno</label>
                <input
                    type="text"
                    id="ed-aluno-nome"
                    name="nome"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['nome']) ?>"
                    maxlength="120"
                    required
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-aluno-matricula">Matrícula</label>
                <input
                    type="text"
                    id="ed-aluno-matricula"
                    name="matricula"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['matricula'] ?? '') ?>"
                    maxlength="30"
                    placeholder="Matrícula"
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-aluno-email">E-mail Institucional</label>
                <input
                    type="email"
                    id="ed-aluno-email"
                    name="email"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['email'] ?? '') ?>"
                    maxlength="120"
                    placeholder="E-mail (opcional)"
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-aluno-turma">Turma</label>
                <select id="ed-aluno-turma" name="turma_id" class="campo-texto" required>
                    <option value="">Selecione a Turma</option>
                    <?php foreach ($todasTurmas as $t): ?>
                        <option
                            value="<?= (int)$t['id'] ?>"
                            <?= (int)$registroAtual['turma_id'] === (int)$t['id'] ? 'selected' : '' ?>
                        >
                            <?= sigaa_h(sigaa_formatar_rotulo_turma((string)$t['numero'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-aluno-senha">Redefinir Senha (deixe em branco para manter a atual)</label>
                <input
                    type="password"
                    id="ed-aluno-senha"
                    name="nova_senha"
                    class="campo-texto"
                    placeholder="Nova senha opcional"
                    autocomplete="new-password"
                >
            </div>

        <?php elseif ($entidade === 'servidor'): ?>
            <div class="grupo-campo">
                <label class="label-campo" for="ed-srv-nome">Nome do Servidor</label>
                <input
                    type="text"
                    id="ed-srv-nome"
                    name="nome"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['nome']) ?>"
                    maxlength="120"
                    required
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-srv-siape">Código SIAPE</label>
                <input
                    type="text"
                    id="ed-srv-siape"
                    name="siape"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['siape'] ?? '') ?>"
                    maxlength="30"
                    placeholder="SIAPE"
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-srv-email">E-mail Institucional</label>
                <input
                    type="email"
                    id="ed-srv-email"
                    name="email"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['email'] ?? '') ?>"
                    maxlength="120"
                    placeholder="E-mail (opcional)"
                >
            </div>

            <div class="grupo-campo">
                <label class="checkbox-circular">
                    <input
                        type="checkbox"
                        name="is_admin"
                        value="1"
                        class="input-checkbox-sigaa"
                        <?= !empty($registroAtual['is_admin']) ? 'checked' : '' ?>
                    >
                    <span>Perfil Administrador (acesso irrestrito)</span>
                </label>
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-srv-senha">Redefinir Senha (deixe em branco para manter a atual)</label>
                <input
                    type="password"
                    id="ed-srv-senha"
                    name="nova_senha"
                    class="campo-texto"
                    placeholder="Nova senha opcional"
                    autocomplete="new-password"
                >
            </div>

            <span class="subtitulo-secao">Turmas</span>

            <div class="caixa-selecao-multipla" role="group" aria-label="Turmas atribuidas ao Servidor">
                <?php foreach ($todasTurmas as $t): ?>
                    <?php $marcado = in_array((int)$t['id'], $vinculosAtuaisIds, true); ?>
                    <label class="checkbox-circular">
                        <input
                            type="checkbox"
                            name="turmas[]"
                            value="<?= (int)$t['id'] ?>"
                            class="input-checkbox-sigaa"
                            <?= $marcado ? 'checked' : '' ?>
                        >
                        <span><?= sigaa_h(sigaa_formatar_rotulo_turma((string)$t['numero'])) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

        <?php elseif ($entidade === 'turma'): ?>
            <div class="grupo-campo">
                <label class="label-campo" for="ed-turma-num">Número da Turma</label>
                <input
                    type="text"
                    id="ed-turma-num"
                    name="numero_turma"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['numero']) ?>"
                    maxlength="50"
                    required
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-turma-turno">Turno</label>
                <select id="ed-turma-turno" name="turno" class="campo-texto">
                    <?php foreach (['Matutino', 'Vespertino', 'Noturno', 'Integral'] as $opTurno): ?>
                        <option
                            value="<?= sigaa_h($opTurno) ?>"
                            <?= ($registroAtual['turno'] ?? '') === $opTurno ? 'selected' : '' ?>
                        ><?= sigaa_h($opTurno) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-turma-ano">Ano Letivo</label>
                <input
                    type="number"
                    id="ed-turma-ano"
                    name="ano_letivo"
                    class="campo-texto"
                    value="<?= (int)($registroAtual['ano_letivo'] ?? date('Y')) ?>"
                    min="2000"
                    max="2100"
                    required
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-turma-desc">Descrição</label>
                <input
                    type="text"
                    id="ed-turma-desc"
                    name="descricao"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['descricao'] ?? '') ?>"
                    maxlength="150"
                    placeholder="Descrição do curso ou série (opcional)"
                >
            </div>

            <span class="subtitulo-secao">Matérias</span>

            <div class="caixa-selecao-multipla" role="group" aria-label="Materias vinculadas a Turma">
                <?php foreach ($todasMaterias as $m): ?>
                    <?php $marcado = in_array((int)$m['id'], $vinculosAtuaisIds, true); ?>
                    <label class="checkbox-circular">
                        <input
                            type="checkbox"
                            name="materias[]"
                            value="<?= (int)$m['id'] ?>"
                            class="input-checkbox-sigaa"
                            <?= $marcado ? 'checked' : '' ?>
                        >
                        <span><?= sigaa_h($m['nome']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

        <?php elseif ($entidade === 'materia'): ?>
            <div class="grupo-campo">
                <label class="label-campo" for="ed-mat-nome">Nome da Matéria</label>
                <input
                    type="text"
                    id="ed-mat-nome"
                    name="nome_materia"
                    class="campo-texto"
                    value="<?= sigaa_h($registroAtual['nome']) ?>"
                    maxlength="100"
                    required
                >
            </div>

            <div class="grupo-campo">
                <label class="label-campo" for="ed-mat-ch">Carga Horária (horas)</label>
                <input
                    type="number"
                    id="ed-mat-ch"
                    name="carga_horaria"
                    class="campo-texto"
                    value="<?= (int)($registroAtual['carga_horaria'] ?? 80) ?>"
                    min="10"
                    max="600"
                    step="10"
                    required
                >
            </div>

            <span class="subtitulo-secao">Professores</span>

            <div class="caixa-selecao-multipla" role="group" aria-label="Professores vinculados a Materia">
                <?php foreach ($todosServidores as $srv): ?>
                    <?php $marcado = in_array((int)$srv['id'], $vinculosAtuaisIds, true); ?>
                    <label class="checkbox-circular">
                        <input
                            type="checkbox"
                            name="professores[]"
                            value="<?= (int)$srv['id'] ?>"
                            class="input-checkbox-sigaa"
                            <?= $marcado ? 'checked' : '' ?>
                        >
                        <span><?= sigaa_h($srv['nome']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="container-botao-centro">
            <button type="submit" class="btn-verde">Salvar Alterações</button>
            <a href="<?= sigaa_h($origemRetorno) ?>" class="btn-secundario">Cancelar</a>
        </div>
    </form>
</section>

<?php
require_once __DIR__ . '/includes/rodape.php';
