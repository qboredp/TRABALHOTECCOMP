<?php

require_once __DIR__ . '/includes/auth.php';

$usuarioAdmin = sigaa_exigir_admin('admin.php');

function sigaa_definir_flash_admin(string $tipo, string $mensagem): void
{
    $_SESSION['flash_admin'] = [
        'tipo' => $tipo,
        'mensagem' => $mensagem,
    ];
}

function sigaa_validar_destino_interno(string $destinoInformado, string $padrao = 'admin.php'): string
{
    $destino = trim($destinoInformado);
    if ($destino === '') {
        return $padrao;
    }

    if (preg_match('/^(admin|cadastro|listar|servidor)\.php(\?[a-zA-Z0-9_=&%-]*)?(#[a-zA-Z0-9_-]+)?$/', $destino)) {
        return $destino;
    }

    return $padrao;
}

function sigaa_gerar_matricula_unica(mysqli $conn, string $numeroTurma): string
{
    $ano = date('Y');
    $prefixoTurma = preg_replace('/[^0-9A-Za-z]/', '', $numeroTurma);
    if ($prefixoTurma === '') {
        $prefixoTurma = '100';
    }

    $sequencial = 1;
    $resTotal = $conn->query('SELECT COALESCE(MAX(id), 0) + 1 AS proximo FROM alunos');
    if ($resTotal instanceof mysqli_result) {
        $rowTotal = $resTotal->fetch_assoc();
        $sequencial = max(1, (int)($rowTotal['proximo'] ?? 1));
        $resTotal->free();
    }

    for ($tentativa = 0; $tentativa < 200; $tentativa++) {
        $candidata = sprintf('%s%s%02d', $ano, substr($prefixoTurma, 0, 6), $sequencial + $tentativa);
        $candidata = substr($candidata, 0, 30);

        $stmt = $conn->prepare('SELECT id FROM alunos WHERE matricula = ? LIMIT 1');
        if (!$stmt) {
            return $candidata;
        }
        $stmt->bind_param('s', $candidata);
        $stmt->execute();
        $res = $stmt->get_result();
        $existe = ($res && $res->num_rows > 0);
        $stmt->close();

        if (!$existe) {
            return $candidata;
        }
    }

    return substr($ano . time(), 0, 30);
}

function sigaa_gerar_siape_unico(mysqli $conn): string
{
    $base = 2100000;
    $resMax = $conn->query('SELECT COALESCE(MAX(id), 0) + 1 AS proximo FROM servidores');
    if ($resMax instanceof mysqli_result) {
        $rowMax = $resMax->fetch_assoc();
        $base += (int)($rowMax['proximo'] ?? 1) * 13;
        $resMax->free();
    }

    for ($tentativa = 0; $tentativa < 200; $tentativa++) {
        $candidato = (string)($base + $tentativa);
        $stmt = $conn->prepare('SELECT id FROM servidores WHERE siape = ? LIMIT 1');
        if (!$stmt) {
            return $candidato;
        }
        $stmt->bind_param('s', $candidato);
        $stmt->execute();
        $res = $stmt->get_result();
        $existe = ($res && $res->num_rows > 0);
        $stmt->close();

        if (!$existe) {
            return $candidato;
        }
    }

    return substr((string)time(), -7);
}

function sigaa_inicializar_diario_aluno(mysqli $conn, int $alunoId, int $turmaId): void
{
    $stmtMat = $conn->prepare('SELECT materia_id FROM turma_materias WHERE turma_id = ?');
    if (!$stmtMat) {
        return;
    }
    $stmtMat->bind_param('i', $turmaId);
    $stmtMat->execute();
    $resMat = $stmtMat->get_result();
    $materiasTurma = [];
    while ($row = $resMat->fetch_assoc()) {
        $materiasTurma[] = (int)$row['materia_id'];
    }
    $stmtMat->close();

    if (empty($materiasTurma)) {
        return;
    }

    $stmtNota = $conn->prepare(
        'INSERT IGNORE INTO notas (aluno_id, materia_id, nota1, nota2, media) VALUES (?, ?, NULL, NULL, NULL)'
    );
    $stmtPresenca = $conn->prepare(
        "INSERT IGNORE INTO presencas (aluno_id, materia_id, aula_num, status) VALUES (?, ?, ?, 'P')"
    );

    foreach ($materiasTurma as $materiaId) {
        if ($stmtNota) {
            $stmtNota->bind_param('ii', $alunoId, $materiaId);
            $stmtNota->execute();
        }
        if ($stmtPresenca) {
            for ($aula = 1; $aula <= 8; $aula++) {
                $stmtPresenca->bind_param('iii', $alunoId, $materiaId, $aula);
                $stmtPresenca->execute();
            }
        }
    }

    if ($stmtNota) {
        $stmtNota->close();
    }
    if ($stmtPresenca) {
        $stmtPresenca->close();
    }
}

function sigaa_filtrar_ids_positivos($entrada): array
{
    if (!is_array($entrada)) {
        return [];
    }
    $ids = [];
    foreach ($entrada as $valor) {
        $id = (int)$valor;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entidadeBruta = strtolower(trim((string)($_POST['entidade'] ?? '')));
    $origemPadrao = 'admin.php';
    if ($entidadeBruta === 'servidor') {
        $origemPadrao = 'admin.php?tipo=servidor';
    } elseif ($entidadeBruta === 'turma' || $entidadeBruta === 'turmas') {
        $origemPadrao = 'admin.php?tipo=turmas';
    } elseif ($entidadeBruta === 'materia' || $entidadeBruta === 'materias') {
        $origemPadrao = 'admin.php#painel-materias';
    }

    $destinoRetorno = sigaa_validar_destino_interno(
        (string)($_POST['destino_retorno'] ?? ''),
        $origemPadrao
    );

    if ($entidadeBruta === 'aluno') {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $turmaId = (int)($_POST['turma_id'] ?? 0);
        $matricula = trim((string)($_POST['matricula'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $senhaInformada = trim((string)($_POST['senha'] ?? ''));

        if ($nome === '' || mb_strlen($nome, 'UTF-8') < 2) {
            sigaa_definir_flash_admin('erro', 'Informe um nome valido para o aluno (minimo de 2 caracteres).');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        if ($turmaId <= 0) {
            sigaa_definir_flash_admin('erro', 'Selecione uma turma valida para matricular o aluno.');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        $stmtTurma = $conn->prepare('SELECT id, numero FROM turmas WHERE id = ? LIMIT 1');
        if (!$stmtTurma) {
            sigaa_definir_flash_admin('erro', 'Erro interno ao validar a turma selecionada.');
            header('Location: ' . $destinoRetorno);
            exit;
        }
        $stmtTurma->bind_param('i', $turmaId);
        $stmtTurma->execute();
        $resTurma = $stmtTurma->get_result();
        $dadosTurma = $resTurma ? $resTurma->fetch_assoc() : null;
        $stmtTurma->close();

        if (!$dadosTurma) {
            sigaa_definir_flash_admin('erro', 'A turma selecionada nao existe no banco de dados.');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        if ($matricula !== '') {
            $stmtChkMat = $conn->prepare('SELECT id FROM alunos WHERE LOWER(matricula) = LOWER(?) LIMIT 1');
            if ($stmtChkMat) {
                $stmtChkMat->bind_param('s', $matricula);
                $stmtChkMat->execute();
                $resChkMat = $stmtChkMat->get_result();
                $duplicada = ($resChkMat && $resChkMat->num_rows > 0);
                $stmtChkMat->close();

                if ($duplicada) {
                    sigaa_definir_flash_admin('erro', 'Ja existe um aluno cadastrado com a matricula "' . $matricula . '".');
                    header('Location: ' . $destinoRetorno);
                    exit;
                }
            }
        } else {
            $matricula = sigaa_gerar_matricula_unica($conn, (string)$dadosTurma['numero']);
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            sigaa_definir_flash_admin('erro', 'O endereco de e-mail informado para o aluno e invalido.');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        $emailBanco = ($email !== '') ? $email : null;
        $senhaPura = ($senhaInformada !== '') ? $senhaInformada : '1234';
        $senhaHash = sigaa_hash_senha($senhaPura);

        $stmtIns = $conn->prepare(
            'INSERT INTO alunos (nome, matricula, email, senha, turma_id) VALUES (?, ?, ?, ?, ?)'
        );
        if (!$stmtIns) {
            sigaa_definir_flash_admin('erro', 'Erro ao preparar cadastro do aluno no banco de dados.');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        $stmtIns->bind_param('ssssi', $nome, $matricula, $emailBanco, $senhaHash, $turmaId);
        $executou = $stmtIns->execute();
        $novoAlunoId = (int)$stmtIns->insert_id;
        $erroBanco = $stmtIns->error;
        $stmtIns->close();

        if (!$executou || $novoAlunoId <= 0) {
            sigaa_definir_flash_admin('erro', 'Nao foi possivel cadastrar o aluno: ' . $erroBanco);
            header('Location: ' . $destinoRetorno);
            exit;
        }

        sigaa_inicializar_diario_aluno($conn, $novoAlunoId, $turmaId);

        $rotuloTurma = sigaa_formatar_rotulo_turma((string)$dadosTurma['numero']);
        sigaa_definir_flash_admin(
            'sucesso',
            sprintf(
                'Aluno "%s" (matricula %s) adicionado com sucesso na %s.',
                $nome,
                $matricula,
                $rotuloTurma
            )
        );
        header('Location: ' . $destinoRetorno);
        exit;
    }

    if ($entidadeBruta === 'servidor') {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $siape = trim((string)($_POST['siape'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $senhaInformada = trim((string)($_POST['senha'] ?? ''));
        $isAdmin = !empty($_POST['is_admin']) ? 1 : 0;
        $turmasSelecionadas = sigaa_filtrar_ids_positivos($_POST['turmas'] ?? []);

        if ($nome === '' || mb_strlen($nome, 'UTF-8') < 2) {
            sigaa_definir_flash_admin('erro', 'Informe um nome valido para o servidor (minimo de 2 caracteres).');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        if ($siape !== '') {
            $stmtChkSiape = $conn->prepare('SELECT id FROM servidores WHERE LOWER(siape) = LOWER(?) LIMIT 1');
            if ($stmtChkSiape) {
                $stmtChkSiape->bind_param('s', $siape);
                $stmtChkSiape->execute();
                $resChkSiape = $stmtChkSiape->get_result();
                $duplicado = ($resChkSiape && $resChkSiape->num_rows > 0);
                $stmtChkSiape->close();

                if ($duplicado) {
                    sigaa_definir_flash_admin('erro', 'Ja existe um servidor cadastrado com o SIAPE "' . $siape . '".');
                    header('Location: ' . $destinoRetorno);
                    exit;
                }
            }
        } else {
            $siape = sigaa_gerar_siape_unico($conn);
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            sigaa_definir_flash_admin('erro', 'O endereco de e-mail informado para o servidor e invalido.');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        $emailBanco = ($email !== '') ? $email : null;
        $senhaPura = ($senhaInformada !== '') ? $senhaInformada : '1234';
        $senhaHash = sigaa_hash_senha($senhaPura);

        $conn->begin_transaction();
        try {
            $stmtIns = $conn->prepare(
                'INSERT INTO servidores (nome, siape, email, senha, is_admin) VALUES (?, ?, ?, ?, ?)'
            );
            if (!$stmtIns) {
                throw new RuntimeException('Falha ao preparar insercao do servidor.');
            }
            $stmtIns->bind_param('ssssi', $nome, $siape, $emailBanco, $senhaHash, $isAdmin);
            if (!$stmtIns->execute()) {
                $erroMsg = $stmtIns->error;
                $stmtIns->close();
                throw new RuntimeException('Falha ao gravar servidor: ' . $erroMsg);
            }
            $novoServidorId = (int)$stmtIns->insert_id;
            $stmtIns->close();

            $qtdTurmasVinculadas = 0;
            if (!empty($turmasSelecionadas)) {
                $stmtVinc = $conn->prepare(
                    'INSERT IGNORE INTO servidor_turmas (servidor_id, turma_id)
                     SELECT ?, id FROM turmas WHERE id = ?'
                );
                if ($stmtVinc) {
                    foreach ($turmasSelecionadas as $turmaIdVinc) {
                        $stmtVinc->bind_param('ii', $novoServidorId, $turmaIdVinc);
                        if ($stmtVinc->execute() && $stmtVinc->affected_rows > 0) {
                            $qtdTurmasVinculadas++;
                        }
                    }
                    $stmtVinc->close();
                }
            }

            $conn->commit();

            sigaa_definir_flash_admin(
                'sucesso',
                sprintf(
                    'Servidor "%s" (SIAPE %s) cadastrado com sucesso e vinculado a %d turma(s).',
                    $nome,
                    $siape,
                    $qtdTurmasVinculadas
                )
            );
        } catch (Throwable $e) {
            $conn->rollback();
            sigaa_definir_flash_admin('erro', $e->getMessage());
        }

        header('Location: ' . $destinoRetorno);
        exit;
    }

    if ($entidadeBruta === 'turma' || $entidadeBruta === 'turmas') {
        $numeroEntrada = (string)($_POST['numero_turma'] ?? ($_POST['numero'] ?? ''));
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
        $materiasSelecionadas = sigaa_filtrar_ids_positivos($_POST['materias'] ?? []);

        if ($numeroNormalizado === '') {
            sigaa_definir_flash_admin('erro', 'Informe o numero ou identificador da turma.');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        $stmtChkTurma = $conn->prepare('SELECT id FROM turmas WHERE LOWER(numero) = LOWER(?) LIMIT 1');
        if ($stmtChkTurma) {
            $stmtChkTurma->bind_param('s', $numeroNormalizado);
            $stmtChkTurma->execute();
            $resChk = $stmtChkTurma->get_result();
            $jaExiste = ($resChk && $resChk->num_rows > 0);
            $stmtChkTurma->close();

            if ($jaExiste) {
                sigaa_definir_flash_admin(
                    'erro',
                    'A ' . sigaa_formatar_rotulo_turma($numeroNormalizado) . ' ja esta cadastrada no sistema.'
                );
                header('Location: ' . $destinoRetorno);
                exit;
            }
        }

        $conn->begin_transaction();
        try {
            $stmtIns = $conn->prepare(
                'INSERT INTO turmas (numero, descricao, turno, ano_letivo) VALUES (?, ?, ?, ?)'
            );
            if (!$stmtIns) {
                throw new RuntimeException('Erro ao preparar insercao da turma.');
            }
            $stmtIns->bind_param('sssi', $numeroNormalizado, $descricaoBanco, $turno, $anoLetivo);
            if (!$stmtIns->execute()) {
                $erroMsg = $stmtIns->error;
                $stmtIns->close();
                throw new RuntimeException('Erro ao salvar turma: ' . $erroMsg);
            }
            $novaTurmaId = (int)$stmtIns->insert_id;
            $stmtIns->close();

            $qtdMateriasVinculadas = 0;
            if (!empty($materiasSelecionadas)) {
                $stmtVincMat = $conn->prepare(
                    'INSERT IGNORE INTO turma_materias (turma_id, materia_id)
                     SELECT ?, id FROM materias WHERE id = ?'
                );
                if ($stmtVincMat) {
                    foreach ($materiasSelecionadas as $materiaIdVinc) {
                        $stmtVincMat->bind_param('ii', $novaTurmaId, $materiaIdVinc);
                        if ($stmtVincMat->execute() && $stmtVincMat->affected_rows > 0) {
                            $qtdMateriasVinculadas++;
                        }
                    }
                    $stmtVincMat->close();
                }
            }

            $autorId = (int)$usuarioAdmin['id'];
            $stmtVincAdmins = $conn->prepare(
                'INSERT IGNORE INTO servidor_turmas (servidor_id, turma_id)
                 SELECT id, ? FROM servidores WHERE is_admin = 1 OR id = ?'
            );
            if ($stmtVincAdmins) {
                $stmtVincAdmins->bind_param('ii', $novaTurmaId, $autorId);
                $stmtVincAdmins->execute();
                $stmtVincAdmins->close();
            }

            $conn->commit();

            sigaa_definir_flash_admin(
                'sucesso',
                sprintf(
                    '%s cadastrada com sucesso com %d materia(s) vinculada(s).',
                    sigaa_formatar_rotulo_turma($numeroNormalizado),
                    $qtdMateriasVinculadas
                )
            );
        } catch (Throwable $e) {
            $conn->rollback();
            sigaa_definir_flash_admin('erro', $e->getMessage());
        }

        header('Location: ' . $destinoRetorno);
        exit;
    }

    if ($entidadeBruta === 'materia' || $entidadeBruta === 'materias') {
        $nomeMateria = trim((string)($_POST['nome_materia'] ?? ($_POST['nome'] ?? '')));
        $cargaHoraria = (int)($_POST['carga_horaria'] ?? 80);
        if ($cargaHoraria < 10 || $cargaHoraria > 600) {
            $cargaHoraria = 80;
        }
        $professoresSelecionados = sigaa_filtrar_ids_positivos($_POST['professores'] ?? []);

        if ($nomeMateria === '' || mb_strlen($nomeMateria, 'UTF-8') < 2) {
            sigaa_definir_flash_admin('erro', 'Informe um nome valido para a materia (minimo de 2 caracteres).');
            header('Location: ' . $destinoRetorno);
            exit;
        }

        $stmtChkMat = $conn->prepare('SELECT id FROM materias WHERE LOWER(nome) = LOWER(?) LIMIT 1');
        if ($stmtChkMat) {
            $stmtChkMat->bind_param('s', $nomeMateria);
            $stmtChkMat->execute();
            $resChk = $stmtChkMat->get_result();
            $jaExiste = ($resChk && $resChk->num_rows > 0);
            $stmtChkMat->close();

            if ($jaExiste) {
                sigaa_definir_flash_admin('erro', 'A materia "' . $nomeMateria . '" ja esta cadastrada no sistema.');
                header('Location: ' . $destinoRetorno);
                exit;
            }
        }

        $conn->begin_transaction();
        try {
            $stmtIns = $conn->prepare('INSERT INTO materias (nome, carga_horaria) VALUES (?, ?)');
            if (!$stmtIns) {
                throw new RuntimeException('Erro ao preparar insercao da materia.');
            }
            $stmtIns->bind_param('si', $nomeMateria, $cargaHoraria);
            if (!$stmtIns->execute()) {
                $erroMsg = $stmtIns->error;
                $stmtIns->close();
                throw new RuntimeException('Erro ao salvar materia: ' . $erroMsg);
            }
            $novaMateriaId = (int)$stmtIns->insert_id;
            $stmtIns->close();

            $qtdProfsVinculados = 0;
            if (!empty($professoresSelecionados)) {
                $stmtVincProf = $conn->prepare(
                    'INSERT IGNORE INTO materia_professores (materia_id, servidor_id)
                     SELECT ?, id FROM servidores WHERE id = ?'
                );
                if ($stmtVincProf) {
                    foreach ($professoresSelecionados as $servidorIdVinc) {
                        $stmtVincProf->bind_param('ii', $novaMateriaId, $servidorIdVinc);
                        if ($stmtVincProf->execute() && $stmtVincProf->affected_rows > 0) {
                            $qtdProfsVinculados++;
                        }
                    }
                    $stmtVincProf->close();
                }
            }

            $conn->commit();

            sigaa_definir_flash_admin(
                'sucesso',
                sprintf(
                    'Materia "%s" (%dh) cadastrada com sucesso com %d professor(es) vinculado(s).',
                    $nomeMateria,
                    $cargaHoraria,
                    $qtdProfsVinculados
                )
            );
        } catch (Throwable $e) {
            $conn->rollback();
            sigaa_definir_flash_admin('erro', $e->getMessage());
        }

        header('Location: ' . $destinoRetorno);
        exit;
    }

    sigaa_definir_flash_admin('erro', 'Entidade de cadastro nao reconhecida.');
    header('Location: admin.php');
    exit;
}

$tipoAtivo = strtolower(trim((string)($_GET['tipo'] ?? 'aluno')));
if ($tipoAtivo === 'turma') {
    $tipoAtivo = 'turmas';
}
if (!in_array($tipoAtivo, ['aluno', 'servidor', 'turmas'], true)) {
    $tipoAtivo = 'aluno';
}

$flashAdmin = $_SESSION['flash_admin'] ?? null;
unset($_SESSION['flash_admin']);

$listaTurmas = [];
$resTurmas = $conn->query('SELECT id, numero, turno, ano_letivo FROM turmas ORDER BY numero ASC');
if ($resTurmas instanceof mysqli_result) {
    while ($row = $resTurmas->fetch_assoc()) {
        $listaTurmas[] = $row;
    }
    $resTurmas->free();
}

$listaMaterias = [];
$resMaterias = $conn->query('SELECT id, nome, carga_horaria FROM materias ORDER BY nome ASC');
if ($resMaterias instanceof mysqli_result) {
    while ($row = $resMaterias->fetch_assoc()) {
        $listaMaterias[] = $row;
    }
    $resMaterias->free();
}

$listaServidores = [];
$resServidores = $conn->query(
    "SELECT id, nome, siape, is_admin
     FROM servidores
     ORDER BY (LOWER(nome) = 'admin') ASC, nome ASC"
);
if ($resServidores instanceof mysqli_result) {
    while ($row = $resServidores->fetch_assoc()) {
        $listaServidores[] = $row;
    }
    $resServidores->free();
}

$paginaTitulo = 'SIGAA - Cadastro Administrativo';
$cabecalhoTitulo = 'Página Administrativa';
$tituloExtenso = false;
$exibirBotaoSair = true;
$linksCabecalho = [
    ['href' => 'admin.php', 'rotulo' => 'Painel Admin', 'titulo' => 'Ir para a Pagina Administrativa principal'],
    ['href' => 'servidor.php', 'rotulo' => 'Portal do Servidor', 'titulo' => 'Voltar ao Portal do Servidor'],
];
$barraAuxiliarLinks = [
    ['href' => 'admin.php', 'rotulo' => 'Página Administrativa', 'ativo' => false],
    ['href' => 'cadastro.php', 'rotulo' => 'Novo Cadastro (CRUD)', 'ativo' => true],
    ['href' => 'listar.php', 'rotulo' => 'Gerenciar e Pesquisar Registros', 'ativo' => false],
    ['href' => 'servidor.php', 'rotulo' => 'Portal do Servidor', 'ativo' => false],
];
$barraAuxiliarExtra = 'Conectado como: ' . $usuarioAdmin['nome'];

require_once __DIR__ . '/includes/cabecalho.php';
?>

<div class="barra-scroll-verde" aria-hidden="true"></div>

<nav class="abas-admin-topo" aria-label="Navegacao da area administrativa">
    <a href="admin.php" class="aba-admin-link">Visão Principal (Rascunhos)</a>
    <a href="cadastro.php" class="aba-admin-link ativo">Cadastrar Novo Registro</a>
    <a href="listar.php" class="aba-admin-link">Listar, Pesquisar, Editar e Excluir</a>
</nav>

<?php if (is_array($flashAdmin) && !empty($flashAdmin['mensagem'])): ?>
    <?php
    $classeAlerta = 'alerta-sucesso';
    if (($flashAdmin['tipo'] ?? '') === 'erro') {
        $classeAlerta = 'alerta-erro';
    } elseif (($flashAdmin['tipo'] ?? '') === 'aviso') {
        $classeAlerta = 'alerta-aviso';
    }
    ?>
    <div class="alerta <?= sigaa_h($classeAlerta) ?>" role="alert">
        <span><?= sigaa_h($flashAdmin['mensagem']) ?></span>
        <button type="button" class="btn-fechar-alerta" aria-label="Fechar mensagem">x</button>
    </div>
<?php endif; ?>

<section id="painel-admin" class="painel-card" aria-label="Cadastro de Aluno, Servidor ou Turmas">
    <div class="grupo-radios seletor-tipo-admin" role="radiogroup" aria-label="Tipo de registro para adicionar">
        <label class="radio-custom" for="cad-radio-aluno">
            <input
                type="radio"
                id="cad-radio-aluno"
                name="seletor_tipo_cadastro"
                value="aluno"
                class="input-radio-sigaa"
                <?= $tipoAtivo === 'aluno' ? 'checked' : '' ?>
            >
            <span>Aluno</span>
        </label>

        <label class="radio-custom" for="cad-radio-servidor">
            <input
                type="radio"
                id="cad-radio-servidor"
                name="seletor_tipo_cadastro"
                value="servidor"
                class="input-radio-sigaa"
                <?= $tipoAtivo === 'servidor' ? 'checked' : '' ?>
            >
            <span>Servidor</span>
        </label>

        <label class="radio-custom" for="cad-radio-turmas">
            <input
                type="radio"
                id="cad-radio-turmas"
                name="seletor_tipo_cadastro"
                value="turmas"
                class="input-radio-sigaa"
                <?= $tipoAtivo === 'turmas' ? 'checked' : '' ?>
            >
            <span>Turmas</span>
        </label>
    </div>

    <form
        method="POST"
        action="cadastro.php"
        id="form-modo-aluno"
        class="form-modo-admin <?= $tipoAtivo === 'aluno' ? '' : 'oculto' ?>"
        data-painel-tipo="aluno"
        data-validar="sigaa"
        novalidate
    >
        <input type="hidden" name="entidade" value="aluno">
        <input type="hidden" name="destino_retorno" value="cadastro.php?tipo=aluno">

        <div class="grupo-campo">
            <input
                type="text"
                name="nome"
                class="campo-texto"
                placeholder="Nome"
                maxlength="120"
                aria-label="Nome do Aluno"
                required
            >
        </div>

        <div class="grupo-campo">
            <select name="turma_id" class="campo-texto" aria-label="Turma do Aluno" required>
                <option value="">Turma</option>
                <?php foreach ($listaTurmas as $turma): ?>
                    <option value="<?= (int)$turma['id'] ?>">
                        <?= sigaa_h(sigaa_formatar_rotulo_turma((string)$turma['numero'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="grupo-campo">
            <input
                type="text"
                name="matricula"
                class="campo-texto"
                placeholder="Matrícula (opcional - gerada automaticamente)"
                maxlength="30"
                aria-label="Matricula opcional"
            >
        </div>

        <div class="grupo-campo">
            <input
                type="password"
                name="senha"
                class="campo-texto"
                placeholder="Senha de acesso (padrão: 1234)"
                aria-label="Senha de acesso opcional"
            >
        </div>

        <div class="container-botao-centro">
            <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
        </div>
    </form>

    <form
        method="POST"
        action="cadastro.php"
        id="form-modo-servidor"
        class="form-modo-admin <?= $tipoAtivo === 'servidor' ? '' : 'oculto' ?>"
        data-painel-tipo="servidor"
        data-validar="sigaa"
        novalidate
    >
        <input type="hidden" name="entidade" value="servidor">
        <input type="hidden" name="destino_retorno" value="cadastro.php?tipo=servidor">

        <div class="grupo-campo">
            <input
                type="text"
                name="nome"
                class="campo-texto"
                placeholder="Nome"
                maxlength="120"
                aria-label="Nome do Servidor"
                required
            >
        </div>

        <div class="grupo-campo">
            <input
                type="password"
                name="senha"
                class="campo-texto"
                placeholder="Senha de acesso (padrão: 1234)"
                aria-label="Senha de acesso do Servidor"
            >
        </div>

        <span class="subtitulo-secao">Turmas</span>

        <div class="caixa-selecao-multipla" role="group" aria-label="Turmas vinculadas ao Servidor">
            <?php if (empty($listaTurmas)): ?>
                <p>Nenhuma turma cadastrada.</p>
            <?php else: ?>
                <?php foreach ($listaTurmas as $turma): ?>
                    <label class="checkbox-circular">
                        <input
                            type="checkbox"
                            name="turmas[]"
                            value="<?= (int)$turma['id'] ?>"
                            class="input-checkbox-sigaa"
                        >
                        <span><?= sigaa_h(sigaa_formatar_rotulo_turma((string)$turma['numero'])) ?></span>
                    </label>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="container-botao-centro">
            <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
        </div>
    </form>

    <form
        method="POST"
        action="cadastro.php"
        id="form-modo-turmas"
        class="form-modo-admin <?= $tipoAtivo === 'turmas' ? '' : 'oculto' ?>"
        data-painel-tipo="turmas"
        data-validar="sigaa"
        novalidate
    >
        <input type="hidden" name="entidade" value="turmas">
        <input type="hidden" name="destino_retorno" value="cadastro.php?tipo=turmas">

        <div class="grupo-campo">
            <input
                type="text"
                name="numero_turma"
                class="campo-texto"
                placeholder="Número da Turma"
                maxlength="50"
                aria-label="Numero da Turma"
                required
            >
        </div>

        <span class="subtitulo-secao">Matérias</span>

        <div class="caixa-selecao-multipla" role="group" aria-label="Materias vinculadas a Turma">
            <?php if (empty($listaMaterias)): ?>
                <p>Nenhuma matéria cadastrada.</p>
            <?php else: ?>
                <?php foreach ($listaMaterias as $materia): ?>
                    <label class="checkbox-circular">
                        <input
                            type="checkbox"
                            name="materias[]"
                            value="<?= (int)$materia['id'] ?>"
                            class="input-checkbox-sigaa"
                        >
                        <span><?= sigaa_h($materia['nome']) ?></span>
                    </label>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="container-botao-centro">
            <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
        </div>
    </form>
</section>

<section id="painel-materias" class="painel-card" aria-labelledby="titulo-card-materias-cad">
    <h2 id="titulo-card-materias-cad" class="titulo-card">Matérias</h2>

    <form method="POST" action="cadastro.php" id="form-modo-materia" data-validar="sigaa" novalidate>
        <input type="hidden" name="entidade" value="materia">
        <input type="hidden" name="destino_retorno" value="cadastro.php#painel-materias">

        <div class="grupo-campo">
            <input
                type="text"
                name="nome_materia"
                class="campo-texto"
                placeholder="Nome da Matéria"
                maxlength="100"
                aria-label="Nome da Materia"
                required
            >
        </div>

        <span class="subtitulo-secao">Professores</span>

        <div class="caixa-selecao-multipla" role="group" aria-label="Professores vinculados a Materia">
            <?php if (empty($listaServidores)): ?>
                <p>Nenhum servidor cadastrado.</p>
            <?php else: ?>
                <?php foreach ($listaServidores as $servidor): ?>
                    <label class="checkbox-circular">
                        <input
                            type="checkbox"
                            name="professores[]"
                            value="<?= (int)$servidor['id'] ?>"
                            class="input-checkbox-sigaa"
                        >
                        <span><?= sigaa_h($servidor['nome']) ?></span>
                    </label>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="container-botao-centro">
            <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
        </div>
    </form>
</section>

<?php
require_once __DIR__ . '/includes/rodape.php';
