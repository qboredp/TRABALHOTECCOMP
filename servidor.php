<?php

require_once __DIR__ . '/includes/auth.php';

$sessaoServidor = sigaa_exigir_servidor('index.php?msg=login_necessario');
$servidorId = (int)$sessaoServidor['id'];

$sqlServidor = "SELECT id, nome, siape, email, is_admin
                FROM servidores
                WHERE id = ?
                LIMIT 1";
$stmtServidor = $conn->prepare($sqlServidor);
if (!$stmtServidor) {
    die('Erro ao consultar dados do servidor.');
}
$stmtServidor->bind_param('i', $servidorId);
$stmtServidor->execute();
$resServidor = $stmtServidor->get_result();
$servidorAtual = $resServidor->fetch_assoc();
$stmtServidor->close();

if (!$servidorAtual) {
    sigaa_logout();
    header('Location: index.php?msg=login_necessario');
    exit;
}

$_SESSION['usuario_nome'] = (string)$servidorAtual['nome'];
$_SESSION['is_admin'] = (int)$servidorAtual['is_admin'];
$isAdmin = ((int)$servidorAtual['is_admin'] === 1);

function sigaa_interpretar_nota($entrada, bool &$valido): ?float
{
    $valido = true;
    if ($entrada === null) {
        return null;
    }
    $limpo = str_replace(',', '.', trim((string)$entrada));
    if ($limpo === '') {
        return null;
    }
    if (!is_numeric($limpo)) {
        $valido = false;
        return null;
    }
    $valor = (float)$limpo;
    if ($valor < 0.0 || $valor > 10.0) {
        $valido = false;
        return null;
    }
    return round($valor, 2);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acaoPost = isset($_POST['acao']) ? trim((string)$_POST['acao']) : '';
    $turmaIdPost = isset($_POST['turma_id']) ? (int)$_POST['turma_id'] : 0;
    $materiaIdPost = isset($_POST['materia_id']) ? (int)$_POST['materia_id'] : 0;
    $verTodasPost = !empty($_POST['ver_todas']) ? 1 : 0;

    $vinculoValido = false;
    if ($turmaIdPost > 0 && $materiaIdPost > 0) {
        $stmtCheck = $conn->prepare("SELECT 1 FROM turma_materias WHERE turma_id = ? AND materia_id = ? LIMIT 1");
        if ($stmtCheck) {
            $stmtCheck->bind_param('ii', $turmaIdPost, $materiaIdPost);
            $stmtCheck->execute();
            $resCheck = $stmtCheck->get_result();
            $vinculoValido = ($resCheck && $resCheck->num_rows > 0);
            $stmtCheck->close();
        }
    }

    $alunosPermitidos = [];
    if ($turmaIdPost > 0) {
        $stmtAlunosVal = $conn->prepare("SELECT id FROM alunos WHERE turma_id = ?");
        if ($stmtAlunosVal) {
            $stmtAlunosVal->bind_param('i', $turmaIdPost);
            $stmtAlunosVal->execute();
            $resAlunosVal = $stmtAlunosVal->get_result();
            while ($rowAl = $resAlunosVal->fetch_assoc()) {
                $alunosPermitidos[(int)$rowAl['id']] = true;
            }
            $stmtAlunosVal->close();
        }
    }

    $professorGerenciaTurma = $isAdmin;
    if (!$professorGerenciaTurma && $turmaIdPost > 0) {
        $stmtProfTurma = $conn->prepare("SELECT 1 FROM servidor_turmas WHERE servidor_id = ? AND turma_id = ? LIMIT 1");
        if ($stmtProfTurma) {
            $stmtProfTurma->bind_param('ii', $servidorId, $turmaIdPost);
            $stmtProfTurma->execute();
            $resProfTurma = $stmtProfTurma->get_result();
            $professorGerenciaTurma = ($resProfTurma && $resProfTurma->num_rows > 0);
            $stmtProfTurma->close();
        }
    }

    $professorLecionaMateria = $isAdmin;
    if (!$professorLecionaMateria && $materiaIdPost > 0) {
        $stmtProfMat = $conn->prepare("SELECT 1 FROM materia_professores WHERE materia_id = ? AND servidor_id = ? LIMIT 1");
        if ($stmtProfMat) {
            $stmtProfMat->bind_param('ii', $materiaIdPost, $servidorId);
            $stmtProfMat->execute();
            $resProfMat = $stmtProfMat->get_result();
            $professorLecionaMateria = ($resProfMat && $resProfMat->num_rows > 0);
            $stmtProfMat->close();
        }
    }

    if ($acaoPost === 'salvar_notas') {
        $abaRedirect = 'notas';

        if (!$vinculoValido) {
            $_SESSION['flash_servidor'] = [
                'tipo' => 'erro',
                'texto' => 'Selecione uma turma e uma matéria válidas antes de salvar as notas.',
            ];
        } elseif (!$professorGerenciaTurma) {
            $_SESSION['flash_servidor'] = [
                'tipo' => 'erro',
                'texto' => 'Acesso negado: você não gerencia esta turma para alterar notas.',
            ];
        } elseif (!$professorLecionaMateria) {
            $_SESSION['flash_servidor'] = [
                'tipo' => 'erro',
                'texto' => 'Acesso negado: somente professores vinculados a esta matéria podem alterar suas notas.',
            ];
        } else {
            $notas1Recebidas = isset($_POST['nota1']) && is_array($_POST['nota1']) ? $_POST['nota1'] : [];
            $notas2Recebidas = isset($_POST['nota2']) && is_array($_POST['nota2']) ? $_POST['nota2'] : [];

            $possuiErroValidacao = false;
            $registrosParaSalvar = [];

            foreach (array_keys($alunosPermitidos) as $idAlunoTurma) {
                $ok1 = true;
                $ok2 = true;
                $n1 = sigaa_interpretar_nota($notas1Recebidas[$idAlunoTurma] ?? null, $ok1);
                $n2 = sigaa_interpretar_nota($notas2Recebidas[$idAlunoTurma] ?? null, $ok2);

                if (!$ok1 || !$ok2) {
                    $possuiErroValidacao = true;
                    break;
                }

                if ($n1 !== null && $n2 !== null) {
                    $mediaCalc = round(($n1 + $n2) / 2.0, 2);
                } elseif ($n1 !== null) {
                    $mediaCalc = round($n1 / 2.0, 2);
                } elseif ($n2 !== null) {
                    $mediaCalc = round($n2 / 2.0, 2);
                } else {
                    $mediaCalc = null;
                }

                $registrosParaSalvar[$idAlunoTurma] = [
                    'nota1' => $n1,
                    'nota2' => $n2,
                    'media' => $mediaCalc,
                ];
            }

            if ($possuiErroValidacao) {
                $_SESSION['flash_servidor'] = [
                    'tipo' => 'erro',
                    'texto' => 'Informe apenas notas numéricas válidas no intervalo de 0,0 a 10,0.',
                ];
            } else {
                $sqlUpsertNota = "INSERT INTO notas (aluno_id, materia_id, nota1, nota2, media)
                                  VALUES (?, ?, ?, ?, ?)
                                  ON DUPLICATE KEY UPDATE
                                      nota1 = VALUES(nota1),
                                      nota2 = VALUES(nota2),
                                      media = VALUES(media)";
                $stmtNota = $conn->prepare($sqlUpsertNota);
                $sqlDeleteNota = "DELETE FROM notas WHERE aluno_id = ? AND materia_id = ?";
                $stmtDelNota = $conn->prepare($sqlDeleteNota);

                if ($stmtNota && $stmtDelNota) {
                    $conn->begin_transaction();
                    $sucessoTransacao = true;

                    foreach ($registrosParaSalvar as $idAl => $dadosNota) {
                        if ($dadosNota['nota1'] === null && $dadosNota['nota2'] === null && $dadosNota['media'] === null) {
                            $stmtDelNota->bind_param('ii', $idAl, $materiaIdPost);
                            if (!$stmtDelNota->execute()) {
                                $sucessoTransacao = false;
                                break;
                            }
                        } else {
                            $vN1 = $dadosNota['nota1'];
                            $vN2 = $dadosNota['nota2'];
                            $vMed = $dadosNota['media'];
                            $stmtNota->bind_param('iiddd', $idAl, $materiaIdPost, $vN1, $vN2, $vMed);
                            if (!$stmtNota->execute()) {
                                $sucessoTransacao = false;
                                break;
                            }
                        }
                    }

                    if ($sucessoTransacao) {
                        $conn->commit();
                        $_SESSION['flash_servidor'] = [
                            'tipo' => 'sucesso',
                            'texto' => 'Notas atualizadas e médias recalculadas com sucesso.',
                        ];
                    } else {
                        $conn->rollback();
                        $_SESSION['flash_servidor'] = [
                            'tipo' => 'erro',
                            'texto' => 'Ocorreu um erro ao gravar as notas no banco de dados.',
                        ];
                    }
                    $stmtNota->close();
                    $stmtDelNota->close();
                }
            }
        }

        $queryRedirect = http_build_query([
            'aba' => $abaRedirect,
            'turma_id' => $turmaIdPost,
            'materia_id' => $materiaIdPost,
            'ver_todas' => $verTodasPost ?: null,
        ]);
        header('Location: servidor.php?' . $queryRedirect);
        exit;
    }

    if ($acaoPost === 'salvar_presencas') {
        $abaRedirect = 'presenca';

        if (!$vinculoValido) {
            $_SESSION['flash_servidor'] = [
                'tipo' => 'erro',
                'texto' => 'Selecione uma turma e uma matéria válidas antes de salvar as presenças.',
            ];
        } elseif (!$professorGerenciaTurma) {
            $_SESSION['flash_servidor'] = [
                'tipo' => 'erro',
                'texto' => 'Acesso negado: você não gerencia esta turma para alterar presenças.',
            ];
        } elseif (!$professorLecionaMateria) {
            $_SESSION['flash_servidor'] = [
                'tipo' => 'erro',
                'texto' => 'Acesso negado: somente professores vinculados a esta matéria podem alterar suas presenças.',
            ];
        } else {
            $presencasPost = isset($_POST['presenca']) && is_array($_POST['presenca']) ? $_POST['presenca'] : [];

            $sqlUpsertPres = "INSERT INTO presencas (aluno_id, materia_id, aula_num, status)
                              VALUES (?, ?, ?, ?)
                              ON DUPLICATE KEY UPDATE status = VALUES(status)";
            $stmtPres = $conn->prepare($sqlUpsertPres);

            if ($stmtPres) {
                $conn->begin_transaction();
                $sucessoPres = true;

                foreach (array_keys($alunosPermitidos) as $idAl) {
                    for ($aulaNum = 1; $aulaNum <= 8; $aulaNum++) {
                        $valorBruto = isset($presencasPost[$idAl][$aulaNum])
                            ? strtoupper(trim((string)$presencasPost[$idAl][$aulaNum]))
                            : 'P';
                        $statusFinal = ($valorBruto === 'F') ? 'F' : 'P';

                        $stmtPres->bind_param('iiis', $idAl, $materiaIdPost, $aulaNum, $statusFinal);
                        if (!$stmtPres->execute()) {
                            $sucessoPres = false;
                            break 2;
                        }
                    }
                }

                if ($sucessoPres) {
                    $conn->commit();
                    $_SESSION['flash_servidor'] = [
                        'tipo' => 'sucesso',
                        'texto' => 'Grade de presenças salva com sucesso.',
                    ];
                } else {
                    $conn->rollback();
                    $_SESSION['flash_servidor'] = [
                        'tipo' => 'erro',
                        'texto' => 'Erro ao gravar a grade de presenças no banco de dados.',
                    ];
                }
                $stmtPres->close();
            }
        }

        $queryRedirect = http_build_query([
            'aba' => $abaRedirect,
            'turma_id' => $turmaIdPost,
            'materia_id' => $materiaIdPost,
            'ver_todas' => $verTodasPost ?: null,
        ]);
        header('Location: servidor.php?' . $queryRedirect);
        exit;
    }
}

$flashServidor = $_SESSION['flash_servidor'] ?? null;
unset($_SESSION['flash_servidor']);

$abaAtiva = isset($_GET['aba']) ? strtolower(trim((string)$_GET['aba'])) : 'notas';
if (!in_array($abaAtiva, ['notas', 'presenca'], true)) {
    $abaAtiva = 'notas';
}

$verTodasTurmas = !empty($_GET['ver_todas']);

$turmasVinculadas = [];
$sqlTurmasServidor = "SELECT t.id, t.numero, t.descricao, t.turno, t.ano_letivo
                      FROM turmas t
                      INNER JOIN servidor_turmas st ON st.turma_id = t.id
                      WHERE st.servidor_id = ?
                      ORDER BY t.numero ASC";
$stmtTurmasServ = $conn->prepare($sqlTurmasServidor);
if ($stmtTurmasServ) {
    $stmtTurmasServ->bind_param('i', $servidorId);
    $stmtTurmasServ->execute();
    $resTurmasServ = $stmtTurmasServ->get_result();
    while ($rowT = $resTurmasServ->fetch_assoc()) {
        $turmasVinculadas[] = $rowT;
    }
    $stmtTurmasServ->close();
}

$todasAsTurmasSistema = [];
$resTodasTurmas = $conn->query("SELECT id, numero, descricao, turno, ano_letivo FROM turmas ORDER BY numero ASC");
if ($resTodasTurmas instanceof mysqli_result) {
    while ($rowAllT = $resTodasTurmas->fetch_assoc()) {
        $todasAsTurmasSistema[] = $rowAllT;
    }
    $resTodasTurmas->free();
}

$turmasExibidas = $isAdmin ? $todasAsTurmasSistema : $turmasVinculadas;
$verTodasTurmas = false;
$temMaisTurmasNoSistema = false;

$turmaSelecionadaId = isset($_GET['turma_id']) ? (int)$_GET['turma_id'] : 0;
$turmaAtual = null;
foreach ($turmasExibidas as $itemTurma) {
    if ((int)$itemTurma['id'] === $turmaSelecionadaId) {
        $turmaAtual = $itemTurma;
        break;
    }
}
if (!$turmaAtual && !empty($turmasExibidas)) {
    $turmaAtual = $turmasExibidas[0];
    $turmaSelecionadaId = (int)$turmaAtual['id'];
}

$materiasDaTurma = [];
if ($turmaAtual) {
    $sqlMatTurma = "SELECT m.id,
                           m.nome,
                           m.carga_horaria,
                           CASE WHEN mp.servidor_id IS NOT NULL THEN 1 ELSE 0 END AS leciona_servidor
                    FROM turma_materias tm
                    INNER JOIN materias m ON m.id = tm.materia_id
                    LEFT JOIN materia_professores mp
                           ON mp.materia_id = m.id AND mp.servidor_id = ?
                    WHERE tm.turma_id = ?
                    ORDER BY leciona_servidor DESC, m.id ASC";
    $stmtMatTurma = $conn->prepare($sqlMatTurma);
    if ($stmtMatTurma) {
        $stmtMatTurma->bind_param('ii', $servidorId, $turmaSelecionadaId);
        $stmtMatTurma->execute();
        $resMatTurma = $stmtMatTurma->get_result();
        while ($rowM = $resMatTurma->fetch_assoc()) {
            $materiasDaTurma[] = $rowM;
        }
        $stmtMatTurma->close();
    }
}

$materiaSelecionadaId = isset($_GET['materia_id']) ? (int)$_GET['materia_id'] : 0;
$materiaAtual = null;
foreach ($materiasDaTurma as $itemMat) {
    if ((int)$itemMat['id'] === $materiaSelecionadaId) {
        $materiaAtual = $itemMat;
        break;
    }
}
if (!$materiaAtual && !empty($materiasDaTurma)) {
    $materiaAtual = $materiasDaTurma[0];
    $materiaSelecionadaId = (int)$materiaAtual['id'];
}

$alunosTurma = [];
$notasPorAluno = [];
$presencasPorAluno = [];

if ($turmaAtual) {
    $stmtAlunos = $conn->prepare("SELECT id, nome, matricula FROM alunos WHERE turma_id = ? ORDER BY nome ASC");
    if ($stmtAlunos) {
        $stmtAlunos->bind_param('i', $turmaSelecionadaId);
        $stmtAlunos->execute();
        $resAlunos = $stmtAlunos->get_result();
        while ($rowA = $resAlunos->fetch_assoc()) {
            $alunosTurma[] = $rowA;
        }
        $stmtAlunos->close();
    }

    if ($materiaAtual && !empty($alunosTurma)) {

        $sqlNotasTurma = "SELECT n.aluno_id, n.nota1, n.nota2, n.media
                          FROM notas n
                          INNER JOIN alunos a ON a.id = n.aluno_id
                          WHERE a.turma_id = ? AND n.materia_id = ?";
        $stmtNotasT = $conn->prepare($sqlNotasTurma);
        if ($stmtNotasT) {
            $stmtNotasT->bind_param('ii', $turmaSelecionadaId, $materiaSelecionadaId);
            $stmtNotasT->execute();
            $resNotasT = $stmtNotasT->get_result();
            while ($rowN = $resNotasT->fetch_assoc()) {
                $notasPorAluno[(int)$rowN['aluno_id']] = $rowN;
            }
            $stmtNotasT->close();
        }

        $sqlPresTurma = "SELECT p.aluno_id, p.aula_num, p.status
                         FROM presencas p
                         INNER JOIN alunos a ON a.id = p.aluno_id
                         WHERE a.turma_id = ? AND p.materia_id = ? AND p.aula_num BETWEEN 1 AND 8";
        $stmtPresT = $conn->prepare($sqlPresTurma);
        if ($stmtPresT) {
            $stmtPresT->bind_param('ii', $turmaSelecionadaId, $materiaSelecionadaId);
            $stmtPresT->execute();
            $resPresT = $stmtPresT->get_result();
            while ($rowP = $resPresT->fetch_assoc()) {
                $presencasPorAluno[(int)$rowP['aluno_id']][(int)$rowP['aula_num']] = ($rowP['status'] === 'F') ? 'F' : 'P';
            }
            $stmtPresT->close();
        }
    }
}

function sigaa_formatar_input_nota($valor): string
{
    if ($valor === null || $valor === '') {
        return '';
    }
    $num = (float)$valor;
    $str = number_format($num, 2, '.', '');
    $str = rtrim($str, '0');
    if (substr($str, -1) === '.') {
        $str .= '0';
    }
    return $str;
}

function sigaa_formatar_media_painel($valor): string
{
    if ($valor === null || $valor === '') {
        return '-';
    }
    $num = (float)$valor;
    $str = number_format($num, 2, ',', '.');
    if (substr($str, -1) === '0') {
        $str = substr($str, 0, -1);
    }
    return $str;
}

$rotuloTurmaAtiva = $turmaAtual
    ? sigaa_formatar_rotulo_turma((string)$turmaAtual['numero'])
    : 'Sem Turma';

$paramsComuns = [
    'turma_id' => $turmaSelecionadaId ?: null,
    'materia_id' => $materiaSelecionadaId ?: null,
    'ver_todas' => $verTodasTurmas ? 1 : null,
];

$hrefAbaNotas = 'servidor.php?' . http_build_query(array_merge(['aba' => 'notas'], array_filter($paramsComuns, static fn($v) => $v !== null)));
$hrefAbaPresenca = 'servidor.php?' . http_build_query(array_merge(['aba' => 'presenca'], array_filter($paramsComuns, static fn($v) => $v !== null)));

$paginaTitulo = 'Portal do Servidor - SIGAA IFRJ';
$cabecalhoTitulo = 'Olá, ' . $servidorAtual['nome'] . '!';
$tituloExtenso = false;
$exibirBotaoSair = true;
$linksCabecalho = [];
if ($isAdmin) {
    $linksCabecalho[] = [
        'href' => 'admin.php',
        'rotulo' => 'Painel Admin',
        'titulo' => 'Acessar Página Administrativa',
    ];
}
$barraAuxiliarLinks = [];
$barraAuxiliarExtra = '';

require_once __DIR__ . '/includes/cabecalho.php';
?>

<?php if (is_array($flashServidor) && !empty($flashServidor['texto'])): ?>
    <div class="alerta <?= ($flashServidor['tipo'] ?? '') === 'erro' ? 'alerta-erro' : 'alerta-sucesso' ?>" role="status">
        <span><?= sigaa_h($flashServidor['texto']) ?></span>
        <button type="button" class="btn-fechar-alerta" aria-label="Fechar mensagem" onclick="this.parentElement.remove()">x</button>
    </div>
<?php endif; ?>

<div id="portal-grid" class="layout-portal">

    <nav class="menu-abas-lateral" aria-label="Menu do Portal do Servidor">
        <a
            href="<?= sigaa_h($hrefAbaNotas) ?>"
            data-aba-alvo="notas"
            class="aba-item <?= $abaAtiva === 'notas' ? 'ativo' : '' ?>"
        >Atribuir<br>Notas</a>

        <a
            href="<?= sigaa_h($hrefAbaPresenca) ?>"
            data-aba-alvo="presenca"
            class="aba-item <?= $abaAtiva === 'presenca' ? 'ativo' : '' ?>"
        >Atribuir<br>Presença</a>
    </nav>

    <div class="painel-central">
        <?php if (!$turmaAtual): ?>
            <h2 class="titulo-painel-central"><?= $isAdmin ? 'Nenhuma Turma Cadastrada' : 'Nenhuma Turma Vinculada' ?></h2>
            <p class="texto-centro">
                <?php if ($isAdmin): ?>
                    Ainda não há turmas cadastradas no sistema.
                    Acesse o <a href="admin.php?tipo=turmas" class="texto-verde">Painel Administrativo</a> para criar uma turma.
                <?php else: ?>
                    Nenhuma turma vinculada ao seu perfil. Solicite ao administrador a vinculação de turmas.
                <?php endif; ?>
            </p>
        <?php else: ?>

            <form method="GET" action="servidor.php" class="controles-listagem" style="margin-top: 0; margin-bottom: 22px; padding: 10px 14px; background-color: rgba(255, 255, 255, 0.45);">
                <input type="hidden" name="aba" id="input-aba-seletor-materia" value="<?= sigaa_h($abaAtiva) ?>">
                <input type="hidden" name="turma_id" value="<?= (int)$turmaSelecionadaId ?>">
                <?php if ($verTodasTurmas): ?>
                    <input type="hidden" name="ver_todas" value="1">
                <?php endif; ?>

                <label for="seletor-materia-servidor" style="font-weight: 700; font-size: 1.02rem;">
                    Disciplina:
                </label>

                <?php if (empty($materiasDaTurma)): ?>
                    <span>Nenhuma matéria vinculada a esta turma.</span>
                    <?php if ($isAdmin): ?>
                        <a href="admin.php?tipo=turmas" class="btn-editar">Vincular Matérias</a>
                    <?php endif; ?>
                <?php else: ?>
                    <select
                        id="seletor-materia-servidor"
                        name="materia_id"
                        onchange="this.form.submit()"
                        style="flex: 1 1 260px;"
                    >
                        <?php foreach ($materiasDaTurma as $opMat): ?>
                            <?php
                            $idOpMat = (int)$opMat['id'];
                            $sufixoLeciona = ((int)$opMat['leciona_servidor'] === 1 && !$isAdmin) ? ' (Sua disciplina)' : '';
                            ?>
                            <option
                                value="<?= $idOpMat ?>"
                                <?= $idOpMat === $materiaSelecionadaId ? 'selected' : '' ?>
                            ><?= sigaa_h($opMat['nome'] . $sufixoLeciona) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript>
                        <button type="submit" class="btn-verde btn-compacto">Carregar</button>
                    </noscript>
                <?php endif; ?>
            </form>

            <section
                id="secao-servidor-notas"
                data-secao-aba="notas"
                class="<?= $abaAtiva === 'notas' ? '' : 'oculto' ?>"
                aria-labelledby="titulo-servidor-notas"
            >
                <h2 id="titulo-servidor-notas" class="titulo-painel-central">
                    Atribuir Notas (<?= sigaa_h($rotuloTurmaAtiva) ?>)
                </h2>

                <?php if (!$materiaAtual): ?>
                    <p class="texto-centro">
                        <?= $isAdmin ? 'Vincule ao menos uma matéria à ' . sigaa_h($rotuloTurmaAtiva) . ' na Página Administrativa.' : 'Nenhuma matéria vinculada à ' . sigaa_h($rotuloTurmaAtiva) . '.' ?>
                    </p>
                <?php elseif (empty($alunosTurma)): ?>
                    <p class="texto-centro">
                        Não há alunos matriculados na <?= sigaa_h($rotuloTurmaAtiva) ?>.
                        <?php if ($isAdmin): ?>
                            <a href="admin.php?tipo=alunos" class="texto-verde">Cadastrar aluno</a>.
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <?php
                    $turmaAtualGerenciada = $isAdmin || in_array((int)$turmaSelecionadaId, array_map('intval', array_column($turmasVinculadas, 'id')), true);
                    $podeAlterarNotas = ($isAdmin || ($turmaAtualGerenciada && (int)$materiaAtual['leciona_servidor'] === 1));
                    ?>
                    <?php if (!$podeAlterarNotas): ?>
                        <div class="alerta alerta-aviso" role="status">
                            <span>Somente os professores vinculados a esta matéria podem alterar as notas.</span>
                        </div>
                    <?php endif; ?>
                    <form method="POST" action="servidor.php" id="form-atribuir-notas">
                        <input type="hidden" name="acao" value="salvar_notas">
                        <input type="hidden" name="turma_id" value="<?= (int)$turmaSelecionadaId ?>">
                        <input type="hidden" name="materia_id" value="<?= (int)$materiaSelecionadaId ?>">
                        <?php if ($verTodasTurmas): ?>
                            <input type="hidden" name="ver_todas" value="1">
                        <?php endif; ?>

                        <div class="lista-atribuir-notas">
                            <div class="linha-atribuir-nota cabecalho-notas" aria-hidden="true">
                                <span>Aluno</span>
                                <span class="texto-centro">Nota 1</span>
                                <span class="texto-centro">Nota 2</span>
                                <span class="texto-centro">Média</span>
                            </div>

                            <?php foreach ($alunosTurma as $al): ?>
                                <?php
                                $idAl = (int)$al['id'];
                                $regNota = $notasPorAluno[$idAl] ?? null;
                                $valNota1 = $regNota ? sigaa_formatar_input_nota($regNota['nota1']) : '';
                                $valNota2 = $regNota ? sigaa_formatar_input_nota($regNota['nota2']) : '';
                                $valMedia = $regNota ? $regNota['media'] : null;
                                $textoMedia = sigaa_formatar_media_painel($valMedia);
                                $classeCorMedia = '';
                                if ($valMedia !== null && $valMedia !== '') {
                                    $classeCorMedia = ((float)$valMedia >= 6.0) ? 'media-aprovado' : 'media-reprovado';
                                }
                                ?>
                                <div class="linha-atribuir-nota" data-linha-nota-aluno="<?= $idAl ?>">
                                    <span class="nome-aluno" title="<?= sigaa_h($al['nome'] . (!empty($al['matricula']) ? ' - Matrícula: ' . $al['matricula'] : '')) ?>">
                                        <?= sigaa_h($al['nome']) ?>
                                    </span>

                                    <input
                                        type="number"
                                        step="0.1"
                                        min="0"
                                        max="10"
                                        name="nota1[<?= $idAl ?>]"
                                        value="<?= sigaa_h($valNota1) ?>"
                                        placeholder="Nota 1"
                                        class="input-nota"
                                        data-papel-nota="n1"
                                        aria-label="Nota 1 de <?= sigaa_h($al['nome']) ?>"
                                        <?= !$podeAlterarNotas ? 'disabled' : '' ?>
                                    >

                                    <input
                                        type="number"
                                        step="0.1"
                                        min="0"
                                        max="10"
                                        name="nota2[<?= $idAl ?>]"
                                        value="<?= sigaa_h($valNota2) ?>"
                                        placeholder="Nota 2"
                                        class="input-nota"
                                        data-papel-nota="n2"
                                        aria-label="Nota 2 de <?= sigaa_h($al['nome']) ?>"
                                        <?= !$podeAlterarNotas ? 'disabled' : '' ?>
                                    >

                                    <span class="media-calculada <?= sigaa_h($classeCorMedia) ?>" data-saida-media>
                                        <?= sigaa_h($textoMedia) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($podeAlterarNotas): ?>
                            <div class="container-botao-centro mt-24">
                                <button type="submit" class="btn-verde">Salvar Notas</button>
                            </div>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </section>

            <section
                id="secao-servidor-presenca"
                data-secao-aba="presenca"
                class="<?= $abaAtiva === 'presenca' ? '' : 'oculto' ?>"
                aria-labelledby="titulo-servidor-presenca"
            >
                <h2 id="titulo-servidor-presenca" class="titulo-painel-central">
                    Presenças (<?= sigaa_h($rotuloTurmaAtiva) ?>)
                </h2>

                <?php if (!$materiaAtual): ?>
                    <p class="texto-centro">
                        <?= $isAdmin ? 'Vincule ao menos uma matéria à ' . sigaa_h($rotuloTurmaAtiva) . ' na Página Administrativa.' : 'Nenhuma matéria vinculada à ' . sigaa_h($rotuloTurmaAtiva) . '.' ?>
                    </p>
                <?php elseif (empty($alunosTurma)): ?>
                    <p class="texto-centro">
                        Não há alunos matriculados na <?= sigaa_h($rotuloTurmaAtiva) ?>.
                        <?php if ($isAdmin): ?>
                            <a href="admin.php?tipo=alunos" class="texto-verde">Cadastrar aluno</a>.
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <?php
                    $turmaAtualGerenciada = $isAdmin || in_array((int)$turmaSelecionadaId, array_map('intval', array_column($turmasVinculadas, 'id')), true);
                    $podeAlterarPresencas = ($isAdmin || ($turmaAtualGerenciada && (int)$materiaAtual['leciona_servidor'] === 1));
                    ?>
                    <?php if (!$podeAlterarPresencas): ?>
                        <div class="alerta alerta-aviso" role="status">
                            <span>Somente os professores vinculados a esta matéria podem alterar as presenças.</span>
                        </div>
                    <?php endif; ?>
                    <form method="POST" action="servidor.php" id="form-atribuir-presencas">
                        <input type="hidden" name="acao" value="salvar_presencas">
                        <input type="hidden" name="turma_id" value="<?= (int)$turmaSelecionadaId ?>">
                        <input type="hidden" name="materia_id" value="<?= (int)$materiaSelecionadaId ?>">
                        <?php if ($verTodasTurmas): ?>
                            <input type="hidden" name="ver_todas" value="1">
                        <?php endif; ?>

                        <div class="container-presencas">
                            <?php foreach ($alunosTurma as $al): ?>
                                <?php $idAl = (int)$al['id']; ?>
                                <div class="linha-presenca-servidor">
                                    <span class="nome-aluno" title="<?= sigaa_h($al['nome']) ?>">
                                        <?= sigaa_h($al['nome']) ?>
                                    </span>

                                    <div class="grade-presenca" role="group" aria-label="Presenças de <?= sigaa_h($al['nome']) ?>">
                                        <?php for ($aula = 1; $aula <= 8; $aula++): ?>
                                            <?php
                                            $statusAula = $presencasPorAluno[$idAl][$aula] ?? 'P';
                                            $classeStatus = ($statusAula === 'F') ? 'falta' : 'presente';
                                            ?>
                                            <input
                                                type="hidden"
                                                id="presenca-input-<?= $idAl ?>-<?= $aula ?>"
                                                name="presenca[<?= $idAl ?>][<?= $aula ?>]"
                                                value="<?= sigaa_h($statusAula) ?>"
                                                data-aluno-id="<?= $idAl ?>"
                                                data-aula="<?= $aula ?>"
                                            >
                                            <button
                                                type="button"
                                                class="celula-presenca <?= sigaa_h($classeStatus) ?>"
                                                data-status="<?= sigaa_h($statusAula) ?>"
                                                data-input-alvo="#presenca-input-<?= $idAl ?>-<?= $aula ?>"
                                                data-aluno-id="<?= $idAl ?>"
                                                data-aula="<?= $aula ?>"
                                                title="Aula <?= $aula ?> - Clique para alternar Presença (P) ou Falta (F)"
                                                <?= !$podeAlterarPresencas ? 'disabled' : '' ?>
                                            ><?= sigaa_h($statusAula) ?></button>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($podeAlterarPresencas): ?>
                            <div class="container-botao-centro mt-24">
                                <button type="submit" class="btn-verde">Salvar Presenças</button>
                            </div>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>

    <aside class="painel-direito" aria-label="Turmas do Servidor">
        <div class="painel-direito-conteudo">
            <h3 class="titulo-painel-direito">Turmas</h3>

            <?php if (empty($turmasExibidas)): ?>
                <p>Sem turmas disponíveis.</p>
            <?php else: ?>
                <ul class="lista-lateral-direita lista-turmas-lateral">
                    <?php foreach ($turmasExibidas as $tItem): ?>
                        <?php
                        $tId = (int)$tItem['id'];
                        $tAtiva = ($tId === $turmaSelecionadaId);
                        $paramsLinkTurma = [
                            'aba' => $abaAtiva,
                            'turma_id' => $tId,
                            'materia_id' => $materiaSelecionadaId ?: null,
                            'ver_todas' => $verTodasTurmas ? 1 : null,
                        ];
                        $hrefTurma = 'servidor.php?' . http_build_query(array_filter($paramsLinkTurma, static fn($v) => $v !== null));
                        $rotuloItemTurma = sigaa_formatar_rotulo_turma((string)$tItem['numero']);
                        ?>
                        <li class="item-lateral-direito <?= $tAtiva ? 'ativo' : '' ?>">
                            <a
                                href="<?= sigaa_h($hrefTurma) ?>"
                                class="link-turma-servidor <?= $tAtiva ? 'ativo' : '' ?>"
                                title="<?= sigaa_h(($tItem['descricao'] ?? $rotuloItemTurma) . ' - ' . ($tItem['turno'] ?? '')) ?>"
                            ><?= sigaa_h($rotuloItemTurma) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </aside>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    var linksAbas = document.querySelectorAll('.menu-abas-lateral [data-aba-alvo]');
    var inputAbaMateria = document.getElementById('input-aba-seletor-materia');
    var linksTurmas = document.querySelectorAll('.link-turma-servidor');

    linksAbas.forEach(function (link) {
        link.addEventListener('click', function () {
            var alvo = link.getAttribute('data-aba-alvo');
            if (!alvo) {
                return;
            }
            if (inputAbaMateria) {
                inputAbaMateria.value = alvo;
            }
            linksTurmas.forEach(function (linkT) {
                try {
                    var u = new URL(linkT.href, window.location.origin);
                    u.searchParams.set('aba', alvo);
                    linkT.href = u.pathname.split('/').pop() + u.search;
                } catch (e) {

                }
            });
        });
    });
});
</script>

<?php
require_once __DIR__ . '/includes/rodape.php';
