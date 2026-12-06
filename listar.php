<?php

require_once __DIR__ . '/includes/auth.php';

$usuarioAdmin = sigaa_exigir_admin('admin.php');

$entidadeFiltro = strtolower(trim((string)($_GET['entidade'] ?? 'todas')));
$mapaEntidades = [
    'aluno' => 'alunos',
    'alunos' => 'alunos',
    'servidor' => 'servidores',
    'servidores' => 'servidores',
    'turma' => 'turmas',
    'turmas' => 'turmas',
    'materia' => 'materias',
    'materias' => 'materias',
    'todas' => 'todas',
];
$entidadeFiltro = $mapaEntidades[$entidadeFiltro] ?? 'todas';

$busca = trim((string)($_GET['busca'] ?? ''));
$turmaFiltro = (int)($_GET['turma_filtro'] ?? 0);

$flashAdmin = $_SESSION['flash_admin'] ?? null;
unset($_SESSION['flash_admin']);

if (!$flashAdmin && !empty($_GET['sucesso'])) {
    $flashAdmin = [
        'tipo' => 'sucesso',
        'mensagem' => trim((string)$_GET['sucesso']),
    ];
} elseif (!$flashAdmin && !empty($_GET['erro'])) {
    $flashAdmin = [
        'tipo' => 'erro',
        'mensagem' => trim((string)$_GET['erro']),
    ];
}

$opcoesTurmas = [];
$resOpTurmas = $conn->query('SELECT id, numero FROM turmas ORDER BY numero ASC');
if ($resOpTurmas instanceof mysqli_result) {
    while ($row = $resOpTurmas->fetch_assoc()) {
        $opcoesTurmas[] = $row;
    }
    $resOpTurmas->free();
}

$buscaLike = '%' . $busca . '%';

$registrosAlunos = [];
if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'alunos') {
    $sqlAlunos = "SELECT a.id, a.nome, a.matricula, a.email, a.turma_id, t.numero AS turma_numero,
                         ROUND(AVG(n.media), 2) AS media_geral
                  FROM alunos a
                  INNER JOIN turmas t ON t.id = a.turma_id
                  LEFT JOIN notas n ON n.aluno_id = a.id
                  WHERE (? = '' OR a.nome LIKE ? OR COALESCE(a.matricula, '') LIKE ? OR COALESCE(a.email, '') LIKE ? OR CONCAT('Turma ', t.numero) LIKE ? OR t.numero LIKE ?)
                    AND (? = 0 OR a.turma_id = ?)
                  GROUP BY a.id
                  ORDER BY t.numero ASC, a.nome ASC";
    $stmtAlunos = $conn->prepare($sqlAlunos);
    if ($stmtAlunos) {
        $stmtAlunos->bind_param(
            'ssssssii',
            $busca,
            $buscaLike,
            $buscaLike,
            $buscaLike,
            $buscaLike,
            $buscaLike,
            $turmaFiltro,
            $turmaFiltro
        );
        $stmtAlunos->execute();
        $resAl = $stmtAlunos->get_result();
        while ($row = $resAl->fetch_assoc()) {
            $registrosAlunos[] = $row;
        }
        $stmtAlunos->close();
    }
}

$registrosServidores = [];
if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'servidores') {
    $sqlServidores = "SELECT s.id, s.nome, s.siape, s.email, s.is_admin,
                             GROUP_CONCAT(DISTINCT CONCAT('Turma ', t.numero) ORDER BY t.numero SEPARATOR ', ') AS turmas_vinculadas,
                             GROUP_CONCAT(DISTINCT m.nome ORDER BY m.nome SEPARATOR ', ') AS materias_lecionadas
                      FROM servidores s
                      LEFT JOIN servidor_turmas st ON st.servidor_id = s.id
                      LEFT JOIN turmas t ON t.id = st.turma_id
                      LEFT JOIN materia_professores mp ON mp.servidor_id = s.id
                      LEFT JOIN materias m ON m.id = mp.materia_id
                      WHERE (? = 0 OR EXISTS (
                          SELECT 1 FROM servidor_turmas stf WHERE stf.servidor_id = s.id AND stf.turma_id = ?
                      ))
                      GROUP BY s.id
                      HAVING (? = ''
                              OR s.nome LIKE ?
                              OR COALESCE(s.siape, '') LIKE ?
                              OR COALESCE(s.email, '') LIKE ?
                              OR COALESCE(turmas_vinculadas, '') LIKE ?
                              OR COALESCE(materias_lecionadas, '') LIKE ?)
                      ORDER BY (LOWER(s.nome) = 'admin') ASC, s.nome ASC";
    $stmtSrv = $conn->prepare($sqlServidores);
    if ($stmtSrv) {
        $stmtSrv->bind_param(
            'iissssss',
            $turmaFiltro,
            $turmaFiltro,
            $busca,
            $buscaLike,
            $buscaLike,
            $buscaLike,
            $buscaLike,
            $buscaLike
        );
        $stmtSrv->execute();
        $resSv = $stmtSrv->get_result();
        while ($row = $resSv->fetch_assoc()) {
            $registrosServidores[] = $row;
        }
        $stmtSrv->close();
    }
}

$registrosTurmas = [];
if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'turmas') {
    $sqlTurmas = "SELECT t.id, t.numero, t.descricao, t.turno, t.ano_letivo,
                         COUNT(DISTINCT a.id) AS total_alunos,
                         COUNT(DISTINCT tm.materia_id) AS total_materias,
                         GROUP_CONCAT(DISTINCT m.nome ORDER BY m.nome SEPARATOR ', ') AS materias_vinculadas
                  FROM turmas t
                  LEFT JOIN alunos a ON a.turma_id = t.id
                  LEFT JOIN turma_materias tm ON tm.turma_id = t.id
                  LEFT JOIN materias m ON m.id = tm.materia_id
                  WHERE (? = 0 OR t.id = ?)
                  GROUP BY t.id
                  HAVING (? = ''
                          OR t.numero LIKE ?
                          OR CONCAT('Turma ', t.numero) LIKE ?
                          OR COALESCE(t.descricao, '') LIKE ?
                          OR t.turno LIKE ?
                          OR COALESCE(materias_vinculadas, '') LIKE ?)
                  ORDER BY t.numero ASC";
    $stmtTur = $conn->prepare($sqlTurmas);
    if ($stmtTur) {
        $stmtTur->bind_param(
            'iissssss',
            $turmaFiltro,
            $turmaFiltro,
            $busca,
            $buscaLike,
            $buscaLike,
            $buscaLike,
            $buscaLike,
            $buscaLike
        );
        $stmtTur->execute();
        $resTu = $stmtTur->get_result();
        while ($row = $resTu->fetch_assoc()) {
            $registrosTurmas[] = $row;
        }
        $stmtTur->close();
    }
}

$registrosMaterias = [];
if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'materias') {
    $sqlMaterias = "SELECT m.id, m.nome, m.carga_horaria,
                           COUNT(DISTINCT tm.turma_id) AS total_turmas,
                           GROUP_CONCAT(DISTINCT CONCAT('Turma ', t.numero) ORDER BY t.numero SEPARATOR ', ') AS turmas_ofertadas,
                           GROUP_CONCAT(DISTINCT s.nome ORDER BY s.nome SEPARATOR ', ') AS professores_vinculados
                    FROM materias m
                    LEFT JOIN turma_materias tm ON tm.materia_id = m.id
                    LEFT JOIN turmas t ON t.id = tm.turma_id
                    LEFT JOIN materia_professores mp ON mp.materia_id = m.id
                    LEFT JOIN servidores s ON s.id = mp.servidor_id
                    WHERE (? = 0 OR EXISTS (
                        SELECT 1 FROM turma_materias tmf WHERE tmf.materia_id = m.id AND tmf.turma_id = ?
                    ))
                    GROUP BY m.id
                    HAVING (? = ''
                            OR m.nome LIKE ?
                            OR COALESCE(turmas_ofertadas, '') LIKE ?
                            OR COALESCE(professores_vinculados, '') LIKE ?)
                    ORDER BY m.nome ASC";
    $stmtMat = $conn->prepare($sqlMaterias);
    if ($stmtMat) {
        $stmtMat->bind_param(
            'iissss',
            $turmaFiltro,
            $turmaFiltro,
            $busca,
            $buscaLike,
            $buscaLike,
            $buscaLike
        );
        $stmtMat->execute();
        $resMa = $stmtMat->get_result();
        while ($row = $resMa->fetch_assoc()) {
            $registrosMaterias[] = $row;
        }
        $stmtMat->close();
    }
}

$parametrosAtuais = ['entidade' => $entidadeFiltro];
if ($busca !== '') {
    $parametrosAtuais['busca'] = $busca;
}
if ($turmaFiltro > 0) {
    $parametrosAtuais['turma_filtro'] = $turmaFiltro;
}
$origemRetorno = 'listar.php?' . http_build_query($parametrosAtuais);

$paginaTitulo = 'SIGAA - Gerenciar e Pesquisar Registros';
$cabecalhoTitulo = 'Página Administrativa';
$tituloExtenso = false;
$exibirBotaoSair = true;
$linksCabecalho = [
    ['href' => 'admin.php', 'rotulo' => 'Painel Admin', 'titulo' => 'Voltar para os cards de cadastro da Pagina Administrativa'],
    ['href' => 'servidor.php', 'rotulo' => 'Portal do Servidor', 'titulo' => 'Ir para o Portal do Servidor'],
];
$barraAuxiliarLinks = [
    ['href' => 'admin.php', 'rotulo' => 'Cadastrar (Página Administrativa)', 'ativo' => false],
    ['href' => 'listar.php', 'rotulo' => 'Pesquisa e Listagem Completa', 'ativo' => true],
    ['href' => 'cadastro.php', 'rotulo' => 'Formulário de Cadastro', 'ativo' => false],
    ['href' => 'servidor.php', 'rotulo' => 'Portal do Servidor', 'ativo' => false],
];
$barraAuxiliarExtra = 'Pesquisa e Gerenciamento CRUD | Servidor: ' . $usuarioAdmin['nome'];

require_once __DIR__ . '/includes/cabecalho.php';
?>

<div class="barra-scroll-verde" aria-hidden="true"></div>

<nav class="abas-admin-topo" aria-label="Filtro rapido por entidade">
    <a
        href="listar.php?entidade=todas<?= $busca !== '' ? '&amp;busca=' . urlencode($busca) : '' ?><?= $turmaFiltro > 0 ? '&amp;turma_filtro=' . $turmaFiltro : '' ?>"
        class="aba-admin-link <?= $entidadeFiltro === 'todas' ? 'ativo' : '' ?>"
    >Todas</a>
    <a
        href="listar.php?entidade=alunos<?= $busca !== '' ? '&amp;busca=' . urlencode($busca) : '' ?><?= $turmaFiltro > 0 ? '&amp;turma_filtro=' . $turmaFiltro : '' ?>"
        class="aba-admin-link <?= $entidadeFiltro === 'alunos' ? 'ativo' : '' ?>"
    >Alunos</a>
    <a
        href="listar.php?entidade=servidores<?= $busca !== '' ? '&amp;busca=' . urlencode($busca) : '' ?><?= $turmaFiltro > 0 ? '&amp;turma_filtro=' . $turmaFiltro : '' ?>"
        class="aba-admin-link <?= $entidadeFiltro === 'servidores' ? 'ativo' : '' ?>"
    >Servidores</a>
    <a
        href="listar.php?entidade=turmas<?= $busca !== '' ? '&amp;busca=' . urlencode($busca) : '' ?><?= $turmaFiltro > 0 ? '&amp;turma_filtro=' . $turmaFiltro : '' ?>"
        class="aba-admin-link <?= $entidadeFiltro === 'turmas' ? 'ativo' : '' ?>"
    >Turmas</a>
    <a
        href="listar.php?entidade=materias<?= $busca !== '' ? '&amp;busca=' . urlencode($busca) : '' ?><?= $turmaFiltro > 0 ? '&amp;turma_filtro=' . $turmaFiltro : '' ?>"
        class="aba-admin-link <?= $entidadeFiltro === 'materias' ? 'ativo' : '' ?>"
    >Matérias</a>
    <a href="admin.php" class="aba-admin-link">+ Novo Cadastro</a>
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

<form method="GET" action="listar.php" class="barra-busca-filtro" role="search" aria-label="Pesquisar e filtrar registros cadastrados">
    <input
        type="search"
        id="campo-busca-listar"
        name="busca"
        data-filtro-tabela="table.tabela-sigaa"
        value="<?= sigaa_h($busca) ?>"
        placeholder="Pesquisar por nome, matrícula, SIAPE, e-mail, turma ou matéria..."
        aria-label="Pesquisar registros"
    >

    <select name="entidade" aria-label="Selecionar entidade">
        <option value="todas" <?= $entidadeFiltro === 'todas' ? 'selected' : '' ?>>Todas as Entidades</option>
        <option value="alunos" <?= $entidadeFiltro === 'alunos' ? 'selected' : '' ?>>Alunos</option>
        <option value="servidores" <?= $entidadeFiltro === 'servidores' ? 'selected' : '' ?>>Servidores</option>
        <option value="turmas" <?= $entidadeFiltro === 'turmas' ? 'selected' : '' ?>>Turmas</option>
        <option value="materias" <?= $entidadeFiltro === 'materias' ? 'selected' : '' ?>>Matérias</option>
    </select>

    <select name="turma_filtro" aria-label="Filtrar por turma">
        <option value="0">Todas as Turmas</option>
        <?php foreach ($opcoesTurmas as $turmaOp): ?>
            <option value="<?= (int)$turmaOp['id'] ?>" <?= $turmaFiltro === (int)$turmaOp['id'] ? 'selected' : '' ?>>
                <?= sigaa_h(sigaa_formatar_rotulo_turma((string)$turmaOp['numero'])) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <button type="submit" class="btn-verde btn-compacto">Pesquisar</button>

    <?php if ($busca !== '' || $turmaFiltro > 0 || $entidadeFiltro !== 'todas'): ?>
        <a href="listar.php" class="btn-secundario">Limpar Filtros</a>
    <?php endif; ?>
</form>

<?php if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'alunos'): ?>
    <section class="secao-gerenciamento" id="secao-alunos" aria-labelledby="titulo-sec-alunos">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
            <h3 id="titulo-sec-alunos" style="margin-bottom:0; border-bottom:none; padding-bottom:0;">
                Alunos Encontrados: <?= count($registrosAlunos) ?>
            </h3>
            <a href="admin.php?tipo=aluno" class="btn-verde btn-compacto">+ Adicionar Aluno</a>
        </div>
        <div class="tabela-responsiva tabela-rolagem-4">
            <table class="tabela-sigaa tabela-filtravel-listar">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>Matrícula</th>
                        <th>E-mail</th>
                        <th>Turma</th>
                        <th>Média Geral</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registrosAlunos)): ?>
                        <tr>
                            <td colspan="7" class="texto-centro">Nenhum aluno encontrado para os filtros aplicados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registrosAlunos as $aluno): ?>
                            <tr>
                                <td><?= (int)$aluno['id'] ?></td>
                                <td><strong><?= sigaa_h($aluno['nome']) ?></strong></td>
                                <td><code><?= sigaa_h($aluno['matricula'] ?: '-') ?></code></td>
                                <td><?= sigaa_h($aluno['email'] ?: '-') ?></td>
                                <td>
                                    <span class="badge-sigaa badge-verde">
                                        <?= sigaa_h(sigaa_formatar_rotulo_turma((string)$aluno['turma_numero'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($aluno['media_geral'] !== null): ?>
                                        <?= sigaa_h(number_format((float)$aluno['media_geral'], 2, ',', '.')) ?>
                                    <?php else: ?>
                                        <span>Sem notas</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a
                                            href="editar.php?entidade=aluno&amp;id=<?= (int)$aluno['id'] ?>&amp;origem=<?= urlencode($origemRetorno) ?>"
                                            class="btn-editar"
                                        >Editar</a>
                                        <form
                                            method="POST"
                                            action="excluir.php"
                                            style="display:inline;"
                                        >
                                            <input type="hidden" name="entidade" value="aluno">
                                            <input type="hidden" name="id" value="<?= (int)$aluno['id'] ?>">
                                            <input type="hidden" name="origem" value="<?= sigaa_h($origemRetorno) ?>">
                                            <button type="submit" class="btn-excluir" data-nome="<?= sigaa_h($aluno['nome']) ?>">Excluir</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'servidores'): ?>
    <section class="secao-gerenciamento" id="secao-servidores" aria-labelledby="titulo-sec-servidores">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
            <h3 id="titulo-sec-servidores" style="margin-bottom:0; border-bottom:none; padding-bottom:0;">
                Servidores Encontrados: <?= count($registrosServidores) ?>
            </h3>
            <a href="admin.php?tipo=servidor" class="btn-verde btn-compacto">+ Adicionar Servidor</a>
        </div>
        <div class="tabela-responsiva tabela-rolagem-4">
            <table class="tabela-sigaa tabela-filtravel-listar">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>SIAPE</th>
                        <th>E-mail</th>
                        <th>Perfil</th>
                        <th>Turmas Vinculadas</th>
                        <th>Matérias Lecionadas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registrosServidores)): ?>
                        <tr>
                            <td colspan="8" class="texto-centro">Nenhum servidor encontrado para os filtros aplicados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registrosServidores as $srv): ?>
                            <?php $ehSessaoAtual = ((int)$srv['id'] === (int)$usuarioAdmin['id']); ?>
                            <tr>
                                <td><?= (int)$srv['id'] ?></td>
                                <td>
                                    <strong><?= sigaa_h($srv['nome']) ?></strong>
                                    <?php if ($ehSessaoAtual): ?>
                                        <span class="badge-sigaa">(Você)</span>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= sigaa_h($srv['siape'] ?: '-') ?></code></td>
                                <td><?= sigaa_h($srv['email'] ?: '-') ?></td>
                                <td>
                                    <?php if (!empty($srv['is_admin'])): ?>
                                        <span class="badge-sigaa badge-verde">Admin</span>
                                    <?php else: ?>
                                        <span class="badge-sigaa">Docente</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= sigaa_h($srv['turmas_vinculadas'] ?: 'Nenhuma') ?></td>
                                <td><?= sigaa_h($srv['materias_lecionadas'] ?: 'Nenhuma') ?></td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a
                                            href="editar.php?entidade=servidor&amp;id=<?= (int)$srv['id'] ?>&amp;origem=<?= urlencode($origemRetorno) ?>"
                                            class="btn-editar"
                                        >Editar</a>
                                        <?php if (!$ehSessaoAtual): ?>
                                            <form
                                                method="POST"
                                                action="excluir.php"
                                                style="display:inline;"
                                            >
                                                <input type="hidden" name="entidade" value="servidor">
                                                <input type="hidden" name="id" value="<?= (int)$srv['id'] ?>">
                                                <input type="hidden" name="origem" value="<?= sigaa_h($origemRetorno) ?>">
                                                <button type="submit" class="btn-excluir" data-nome="<?= sigaa_h($srv['nome']) ?>">Excluir</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'turmas'): ?>
    <section class="secao-gerenciamento" id="secao-turmas" aria-labelledby="titulo-sec-turmas">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
            <h3 id="titulo-sec-turmas" style="margin-bottom:0; border-bottom:none; padding-bottom:0;">
                Turmas Encontradas: <?= count($registrosTurmas) ?>
            </h3>
            <a href="admin.php?tipo=turmas" class="btn-verde btn-compacto">+ Adicionar Turma</a>
        </div>
        <div class="tabela-responsiva tabela-rolagem-4">
            <table class="tabela-sigaa tabela-filtravel-listar">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Turma</th>
                        <th>Turno / Ano</th>
                        <th>Descrição</th>
                        <th>Alunos</th>
                        <th>Matérias Vinculadas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registrosTurmas)): ?>
                        <tr>
                            <td colspan="7" class="texto-centro">Nenhuma turma encontrada para os filtros aplicados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registrosTurmas as $turma): ?>
                            <?php $rotuloTurma = sigaa_formatar_rotulo_turma((string)$turma['numero']); ?>
                            <tr>
                                <td><?= (int)$turma['id'] ?></td>
                                <td><strong><?= sigaa_h($rotuloTurma) ?></strong></td>
                                <td><?= sigaa_h($turma['turno'] . ' / ' . $turma['ano_letivo']) ?></td>
                                <td><?= sigaa_h($turma['descricao'] ?: '-') ?></td>
                                <td><span class="badge-sigaa"><?= (int)$turma['total_alunos'] ?> aluno(s)</span></td>
                                <td><?= sigaa_h($turma['materias_vinculadas'] ?: 'Nenhuma matéria') ?></td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a
                                            href="editar.php?entidade=turma&amp;id=<?= (int)$turma['id'] ?>&amp;origem=<?= urlencode($origemRetorno) ?>"
                                            class="btn-editar"
                                        >Editar</a>
                                        <form
                                            method="POST"
                                            action="excluir.php"
                                            style="display:inline;"
                                        >
                                            <input type="hidden" name="entidade" value="turma">
                                            <input type="hidden" name="id" value="<?= (int)$turma['id'] ?>">
                                            <input type="hidden" name="origem" value="<?= sigaa_h($origemRetorno) ?>">
                                            <button type="submit" class="btn-excluir" data-nome="<?= sigaa_h($rotuloTurma) ?>">Excluir</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($entidadeFiltro === 'todas' || $entidadeFiltro === 'materias'): ?>
    <section class="secao-gerenciamento" id="secao-materias" aria-labelledby="titulo-sec-materias">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
            <h3 id="titulo-sec-materias" style="margin-bottom:0; border-bottom:none; padding-bottom:0;">
                Matérias Encontradas: <?= count($registrosMaterias) ?>
            </h3>
            <a href="admin.php#painel-materias" class="btn-verde btn-compacto">+ Adicionar Matéria</a>
        </div>
        <div class="tabela-responsiva tabela-rolagem-4">
            <table class="tabela-sigaa tabela-filtravel-listar">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Matéria</th>
                        <th>Carga Horária</th>
                        <th>Turmas Ofertadas</th>
                        <th>Professores Vinculados</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registrosMaterias)): ?>
                        <tr>
                            <td colspan="6" class="texto-centro">Nenhuma matéria encontrada para os filtros aplicados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registrosMaterias as $mat): ?>
                            <tr>
                                <td><?= (int)$mat['id'] ?></td>
                                <td><strong><?= sigaa_h($mat['nome']) ?></strong></td>
                                <td><?= (int)$mat['carga_horaria'] ?>h</td>
                                <td><?= sigaa_h($mat['turmas_ofertadas'] ?: 'Nenhuma turma') ?></td>
                                <td><?= sigaa_h($mat['professores_vinculados'] ?: 'Nenhum professor') ?></td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a
                                            href="editar.php?entidade=materia&amp;id=<?= (int)$mat['id'] ?>&amp;origem=<?= urlencode($origemRetorno) ?>"
                                            class="btn-editar"
                                        >Editar</a>
                                        <form
                                            method="POST"
                                            action="excluir.php"
                                            style="display:inline;"
                                        >
                                            <input type="hidden" name="entidade" value="materia">
                                            <input type="hidden" name="id" value="<?= (int)$mat['id'] ?>">
                                            <input type="hidden" name="origem" value="<?= sigaa_h($origemRetorno) ?>">
                                            <button type="submit" class="btn-excluir" data-nome="<?= sigaa_h($mat['nome']) ?>">Excluir</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php
require_once __DIR__ . '/includes/rodape.php';
