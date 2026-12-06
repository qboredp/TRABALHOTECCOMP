<?php

require_once __DIR__ . '/includes/auth.php';

$sessaoAluno = sigaa_exigir_aluno('index.php?msg=login_necessario');
$alunoId = (int)$sessaoAluno['id'];

$sqlAluno = "SELECT a.id, a.nome, a.matricula, a.email, a.turma_id,
                    t.numero AS turma_numero, t.descricao AS turma_descricao,
                    t.turno AS turma_turno, t.ano_letivo AS turma_ano
             FROM alunos a
             INNER JOIN turmas t ON t.id = a.turma_id
             WHERE a.id = ?
             LIMIT 1";
$stmtAluno = $conn->prepare($sqlAluno);
if (!$stmtAluno) {
    die('Erro ao consultar dados do aluno.');
}
$stmtAluno->bind_param('i', $alunoId);
$stmtAluno->execute();
$resAluno = $stmtAluno->get_result();
$alunoAtual = $resAluno->fetch_assoc();
$stmtAluno->close();

if (!$alunoAtual) {
    sigaa_logout();
    header('Location: index.php?msg=login_necessario');
    exit;
}

$_SESSION['usuario_nome'] = (string)$alunoAtual['nome'];
$_SESSION['turma_id'] = (int)$alunoAtual['turma_id'];
$_SESSION['turma_numero'] = (string)$alunoAtual['turma_numero'];

$turmaId = (int)$alunoAtual['turma_id'];
$turmaNumeroLimpo = sigaa_normalizar_numero_turma((string)$alunoAtual['turma_numero']);
$turmaRotulo = sigaa_formatar_rotulo_turma((string)$alunoAtual['turma_numero']);

$abasValidas = ['turma', 'notas', 'presenca'];
$abaAtiva = isset($_GET['aba']) ? strtolower(trim((string)$_GET['aba'])) : 'turma';
if (!in_array($abaAtiva, $abasValidas, true)) {
    $abaAtiva = 'turma';
}

$materiaDestaqueId = isset($_GET['materia_id']) ? (int)$_GET['materia_id'] : 0;

$colegasTurma = [];
$sqlColegas = "SELECT id, nome, matricula, email
               FROM alunos
               WHERE turma_id = ?
               ORDER BY nome ASC";
$stmtColegas = $conn->prepare($sqlColegas);
if ($stmtColegas) {
    $stmtColegas->bind_param('i', $turmaId);
    $stmtColegas->execute();
    $resColegas = $stmtColegas->get_result();
    while ($rowColega = $resColegas->fetch_assoc()) {
        $colegasTurma[] = $rowColega;
    }
    $stmtColegas->close();
}

$materiasTurma = [];
$sqlMaterias = "SELECT m.id,
                       m.nome,
                       m.carga_horaria,
                       n.nota1,
                       n.nota2,
                       n.media,
                       GROUP_CONCAT(DISTINCT s.nome ORDER BY s.nome SEPARATOR ', ') AS professores
                FROM turma_materias tm
                INNER JOIN materias m ON m.id = tm.materia_id
                LEFT JOIN notas n ON n.materia_id = m.id AND n.aluno_id = ?
                LEFT JOIN materia_professores mp ON mp.materia_id = m.id AND mp.servidor_id <> 1
                LEFT JOIN servidores s ON s.id = mp.servidor_id
                WHERE tm.turma_id = ?
                GROUP BY m.id, m.nome, m.carga_horaria, n.nota1, n.nota2, n.media
                ORDER BY m.id ASC";
$stmtMaterias = $conn->prepare($sqlMaterias);
if ($stmtMaterias) {
    $stmtMaterias->bind_param('ii', $alunoId, $turmaId);
    $stmtMaterias->execute();
    $resMaterias = $stmtMaterias->get_result();
    while ($rowMat = $resMaterias->fetch_assoc()) {
        $materiasTurma[] = $rowMat;
    }
    $stmtMaterias->close();
}

$materiaSelecionadaInfo = null;
foreach ($materiasTurma as $matItem) {
    if ((int)$matItem['id'] === $materiaDestaqueId) {
        $materiaSelecionadaInfo = $matItem;
        break;
    }
}
if (!$materiaSelecionadaInfo) {
    $materiaDestaqueId = 0;
}

$mapaPresencas = [];
$sqlPresencas = "SELECT materia_id, aula_num, status
                 FROM presencas
                 WHERE aluno_id = ? AND aula_num BETWEEN 1 AND 8";
$stmtPresencas = $conn->prepare($sqlPresencas);
if ($stmtPresencas) {
    $stmtPresencas->bind_param('i', $alunoId);
    $stmtPresencas->execute();
    $resPresencas = $stmtPresencas->get_result();
    while ($rowPres = $resPresencas->fetch_assoc()) {
        $mId = (int)$rowPres['materia_id'];
        $aNum = (int)$rowPres['aula_num'];
        $mapaPresencas[$mId][$aNum] = ($rowPres['status'] === 'F') ? 'F' : 'P';
    }
    $stmtPresencas->close();
}

$dadosFrequencia = [];
$totalAulasGlobal = 0;
$totalPresencasGlobal = 0;

foreach ($materiasTurma as $matItem) {
    $mId = (int)$matItem['id'];
    $totalAulasMateria = 8;
    $presencasMateria = 0;

    for ($aula = 1; $aula <= $totalAulasMateria; $aula++) {
        $statusAula = $mapaPresencas[$mId][$aula] ?? 'P';
        if ($statusAula === 'P') {
            $presencasMateria++;
        }
    }

    $percentualMateria = ($totalAulasMateria > 0)
        ? ($presencasMateria / $totalAulasMateria) * 100
        : 100.0;

    $dadosFrequencia[$mId] = [
        'presencas' => $presencasMateria,
        'total_aulas' => $totalAulasMateria,
        'percentual' => $percentualMateria,
    ];

    $totalAulasGlobal += $totalAulasMateria;
    $totalPresencasGlobal += $presencasMateria;
}

$percentualGlobalPresenca = ($totalAulasGlobal > 0)
    ? ($totalPresencasGlobal / $totalAulasGlobal) * 100
    : 100.0;

function sigaa_formatar_decimal_br($valor, int $casasMax = 2): string
{
    if ($valor === null || $valor === '') {
        return '-';
    }
    $num = (float)$valor;
    $formatado = number_format($num, $casasMax, ',', '.');
    if ($casasMax === 2 && substr($formatado, -1) === '0') {
        $formatado = substr($formatado, 0, -1);
    }
    return $formatado;
}

$paginaTitulo = 'Portal do Aluno - SIGAA IFRJ';
$cabecalhoTitulo = 'Olá, ' . $alunoAtual['nome'] . '!';
$tituloExtenso = false;
$exibirBotaoSair = true;
$linksCabecalho = [];
$barraAuxiliarLinks = [];
$barraAuxiliarExtra = '';

require_once __DIR__ . '/includes/cabecalho.php';
?>

<div id="portal-grid" class="layout-portal">

    <nav class="menu-abas-lateral" aria-label="Menu do Portal do Aluno">
        <a
            href="aluno.php?aba=turma<?= $materiaDestaqueId > 0 ? '&amp;materia_id=' . $materiaDestaqueId : '' ?>"
            data-aba-alvo="turma"
            class="aba-item <?= $abaAtiva === 'turma' ? 'ativo' : '' ?>"
        >Minha<br>Turma</a>

        <a
            href="aluno.php?aba=notas<?= $materiaDestaqueId > 0 ? '&amp;materia_id=' . $materiaDestaqueId : '' ?>"
            data-aba-alvo="notas"
            class="aba-item <?= $abaAtiva === 'notas' ? 'ativo' : '' ?>"
        >Minhas<br>Notas</a>

        <a
            href="aluno.php?aba=presenca<?= $materiaDestaqueId > 0 ? '&amp;materia_id=' . $materiaDestaqueId : '' ?>"
            data-aba-alvo="presenca"
            class="aba-item <?= $abaAtiva === 'presenca' ? 'ativo' : '' ?>"
        >Minha<br>Presença</a>
    </nav>

    <div class="painel-central">
        <?php if ($materiaSelecionadaInfo): ?>
            <div class="alerta alerta-sucesso mb-16" id="detalhe-materia-aluno">
                <div>
                    <strong><?= sigaa_h($materiaSelecionadaInfo['nome']) ?></strong>
                    | Carga horária: <?= (int)$materiaSelecionadaInfo['carga_horaria'] ?>h
                    <?php if (!empty($materiaSelecionadaInfo['professores'])): ?>
                        | Docente(s): <?= sigaa_h($materiaSelecionadaInfo['professores']) ?>
                    <?php endif; ?>
                </div>
                <a href="aluno.php?aba=<?= sigaa_h($abaAtiva) ?>" class="btn-secundario">Mostrar todas</a>
            </div>
        <?php endif; ?>

        <section
            id="secao-aba-turma"
            data-secao-aba="turma"
            class="<?= $abaAtiva === 'turma' ? '' : 'oculto' ?>"
            aria-labelledby="titulo-aba-turma"
        >
            <h2 id="titulo-aba-turma" class="titulo-painel-central"><?= sigaa_h($turmaRotulo) ?></h2>

            <div class="mb-16">
                <input
                    type="search"
                    id="filtro-alunos-turma"
                    placeholder="Filtrar colegas da <?= sigaa_h($turmaRotulo) ?>..."
                    aria-label="Filtrar alunos da turma"
                    style="width: 100%; min-height: 40px; padding: 6px 12px; background-color: var(--cor-superficie); border: 1px solid var(--cor-painel-borda); font-size: 0.98rem;"
                >
            </div>

            <?php if (empty($colegasTurma)): ?>
                <p class="texto-centro">Nenhum aluno matriculado nesta turma até o momento.</p>
            <?php else: ?>
                <ul class="lista-alunos-turma" id="lista-colegas">
                    <?php foreach ($colegasTurma as $colega): ?>
                        <?php
                        $ehProprioAluno = ((int)$colega['id'] === $alunoId);
                        $tituloHover = !empty($colega['matricula'])
                            ? 'Matrícula: ' . $colega['matricula']
                            : 'Estudante da ' . $turmaRotulo;
                        ?>
                        <li
                            data-nome-filtro="<?= sigaa_h(mb_strtolower($colega['nome'] . ' ' . ($colega['matricula'] ?? ''), 'UTF-8')) ?>"
                            title="<?= sigaa_h($tituloHover) ?>"
                        >
                            <span class="<?= $ehProprioAluno ? 'texto-verde' : '' ?>">
                                <?= sigaa_h($colega['nome']) ?>
                            </span>
                            <?php if ($ehProprioAluno): ?>
                                <span class="badge-sigaa badge-verde">Você</span>
                            <?php elseif (!empty($colega['matricula'])): ?>
                                <small style="font-size: 0.9rem; color: var(--cor-texto-secundario);">
                                    <?= sigaa_h($colega['matricula']) ?>
                                </small>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section
            id="secao-aba-notas"
            data-secao-aba="notas"
            class="<?= $abaAtiva === 'notas' ? '' : 'oculto' ?>"
            aria-labelledby="titulo-aba-notas"
        >
            <h2 id="titulo-aba-notas" class="titulo-painel-central">Minhas Notas</h2>

            <?php if (empty($materiasTurma)): ?>
                <p class="texto-centro">Nenhuma matéria vinculada à sua turma.</p>
            <?php else: ?>
                <div class="lista-pares-portal">
                    <?php foreach ($materiasTurma as $mat): ?>
                        <?php
                        $mId = (int)$mat['id'];
                        $destacada = ($materiaDestaqueId === $mId);
                        $temMedia = ($mat['media'] !== null && $mat['media'] !== '');
                        $mediaFloat = $temMedia ? (float)$mat['media'] : null;
                        $mediaTexto = $temMedia ? sigaa_formatar_decimal_br($mediaFloat, 2) : 'Sem nota';
                        $detalheNotas = '';
                        if ($mat['nota1'] !== null || $mat['nota2'] !== null) {
                            $detalheNotas = sprintf(
                                'N1: %s | N2: %s',
                                sigaa_formatar_decimal_br($mat['nota1'], 1),
                                sigaa_formatar_decimal_br($mat['nota2'], 1)
                            );
                        }
                        $classeSituacaoNota = '';
                        if ($mediaFloat !== null) {
                            $classeSituacaoNota = ($mediaFloat >= 6.0) ? 'media-aprovado' : 'media-reprovado';
                        }
                        ?>
                        <div
                            class="linha-par-portal linha-nota-aluno"
                            data-materia-id="<?= $mId ?>"
                            <?php if ($destacada): ?>
                                style="background-color: var(--cor-verde-suave); padding-left: 12px; padding-right: 12px;"
                            <?php endif; ?>
                        >
                            <span class="rotulo-item materia-nome"><?= sigaa_h($mat['nome']) ?></span>
                            <span class="valor-item nota-valor">
                                <strong class="<?= sigaa_h($classeSituacaoNota) ?>"><?= sigaa_h($mediaTexto) ?></strong>
                                <?php if ($detalheNotas !== ''): ?>
                                    <small style="display: block; font-size: 0.85rem; color: var(--cor-texto-secundario);">
                                        <?= sigaa_h($detalheNotas) ?>
                                    </small>
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section
            id="secao-aba-presenca"
            data-secao-aba="presenca"
            class="<?= $abaAtiva === 'presenca' ? '' : 'oculto' ?>"
            aria-labelledby="titulo-aba-presenca"
        >
            <h2 id="titulo-aba-presenca" class="titulo-painel-central">Minha Presença</h2>

            <?php if (empty($materiasTurma)): ?>
                <p class="texto-centro">Nenhuma matéria vinculada à sua turma.</p>
            <?php else: ?>
                <div class="lista-pares-portal">
                    <?php foreach ($materiasTurma as $mat): ?>
                        <?php
                        $mId = (int)$mat['id'];
                        $destacada = ($materiaDestaqueId === $mId);
                        $freq = $dadosFrequencia[$mId] ?? ['presencas' => 8, 'total_aulas' => 8, 'percentual' => 100.0];
                        $textoFreq = sprintf(
                            '%d/%d (%s%%)',
                            $freq['presencas'],
                            $freq['total_aulas'],
                            number_format($freq['percentual'], 1, ',', '.')
                        );
                        ?>
                        <div
                            class="linha-par-portal linha-presenca-aluno"
                            data-materia-id="<?= $mId ?>"
                            <?php if ($destacada): ?>
                                style="background-color: var(--cor-verde-suave); padding-left: 12px; padding-right: 12px;"
                            <?php endif; ?>
                        >
                            <span class="rotulo-item materia-nome"><?= sigaa_h($mat['nome']) ?></span>
                            <span class="valor-item presenca-valor"><?= sigaa_h($textoFreq) ?></span>
                        </div>
                    <?php endforeach; ?>

                    <div class="linha-par-portal linha-total-presenca">
                        <span class="rotulo-item">Total</span>
                        <span class="valor-item"><?= sigaa_h(number_format($percentualGlobalPresenca, 1, ',', '.') . '%') ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="painel-direito" aria-label="Matérias da turma">
        <div class="painel-direito-conteudo">
            <h3 class="titulo-painel-direito">Matérias</h3>

            <?php if (empty($materiasTurma)): ?>
                <p>Sem matérias cadastradas.</p>
            <?php else: ?>
                <ul class="lista-lateral-direita lista-materias-lateral">
                    <?php foreach ($materiasTurma as $mat): ?>
                        <?php
                        $mId = (int)$mat['id'];
                        $estaAtiva = ($materiaDestaqueId === $mId);
                        $abaLinkMateria = ($abaAtiva === 'turma') ? 'notas' : $abaAtiva;
                        $hrefMateria = $estaAtiva
                            ? 'aluno.php?aba=' . urlencode($abaAtiva)
                            : 'aluno.php?aba=' . urlencode($abaLinkMateria) . '&materia_id=' . $mId;
                        $tituloMateria = !empty($mat['professores'])
                            ? 'Docente(s): ' . $mat['professores'] . ' (' . (int)$mat['carga_horaria'] . 'h)'
                            : 'Carga horária: ' . (int)$mat['carga_horaria'] . 'h';
                        ?>
                        <li class="item-lateral-direito <?= $estaAtiva ? 'ativo' : '' ?>">
                            <a
                                href="<?= sigaa_h($hrefMateria) ?>"
                                class="<?= $estaAtiva ? 'ativo' : '' ?>"
                                data-materia-filtro="<?= $mId ?>"
                                title="<?= sigaa_h($tituloMateria) ?>"
                            ><?= sigaa_h($mat['nome']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php
require_once __DIR__ . '/includes/rodape.php';
