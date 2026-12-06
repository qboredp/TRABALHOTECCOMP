<?php

require_once __DIR__ . '/includes/auth.php';

$usuarioAdmin = sigaa_exigir_admin('admin.php');

function sigaa_normalizar_entidade_exclusao(string $valor): string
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

function sigaa_validar_origem_exclusao(string $origem, string $entidade): string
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

function sigaa_carregar_resumo_exclusao(mysqli $conn, string $entidade, int $id): ?array
{
    if ($entidade === 'aluno') {
        $stmt = $conn->prepare(
            'SELECT a.id, a.nome AS rotulo, t.numero AS extra
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.id = ? LIMIT 1'
        );
    } elseif ($entidade === 'servidor') {
        $stmt = $conn->prepare('SELECT id, nome AS rotulo, siape AS extra FROM servidores WHERE id = ? LIMIT 1');
    } elseif ($entidade === 'turma') {
        $stmt = $conn->prepare(
            'SELECT t.id, t.numero AS rotulo, COUNT(a.id) AS extra
             FROM turmas t
             LEFT JOIN alunos a ON a.turma_id = t.id
             WHERE t.id = ?
             GROUP BY t.id
             LIMIT 1'
        );
    } elseif ($entidade === 'materia') {
        $stmt = $conn->prepare('SELECT id, nome AS rotulo, carga_horaria AS extra FROM materias WHERE id = ? LIMIT 1');
    } else {
        return null;
    }

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $dados = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return $dados ?: null;
}

$entidade = sigaa_normalizar_entidade_exclusao((string)($_REQUEST['entidade'] ?? ''));
$registroId = (int)($_REQUEST['id'] ?? 0);
$origemRetorno = sigaa_validar_origem_exclusao((string)($_REQUEST['origem'] ?? ''), $entidade);

if ($entidade === '' || $registroId <= 0) {
    $_SESSION['flash_admin'] = [
        'tipo' => 'erro',
        'mensagem' => 'Parametros invalidos para exclusao do registro.',
    ];
    header('Location: listar.php');
    exit;
}

if ($entidade === 'servidor' && $registroId === (int)$usuarioAdmin['id']) {
    $_SESSION['flash_admin'] = [
        'tipo' => 'erro',
        'mensagem' => 'Operacao bloqueada: voce nao pode excluir a sua propria conta de servidor enquanto estiver conectado.',
    ];
    header('Location: ' . $origemRetorno);
    exit;
}

$resumoRegistro = sigaa_carregar_resumo_exclusao($conn, $entidade, $registroId);
if (!$resumoRegistro) {
    $_SESSION['flash_admin'] = [
        'tipo' => 'erro',
        'mensagem' => 'O registro solicitado nao foi encontrado ou ja foi removido anteriormente.',
    ];
    header('Location: ' . $origemRetorno);
    exit;
}

$confirmadoParaExcluir = (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    || (isset($_GET['confirmar']) && (string)$_GET['confirmar'] === '1')
);

if ($confirmadoParaExcluir) {
    $tabelasMapa = [
        'aluno' => 'alunos',
        'servidor' => 'servidores',
        'turma' => 'turmas',
        'materia' => 'materias',
    ];
    $tabelaAlvo = $tabelasMapa[$entidade];

    $stmtDel = $conn->prepare("DELETE FROM {$tabelaAlvo} WHERE id = ? LIMIT 1");
    if (!$stmtDel) {
        $_SESSION['flash_admin'] = [
            'tipo' => 'erro',
            'mensagem' => 'Erro interno ao preparar exclusao no banco de dados.',
        ];
        header('Location: ' . $origemRetorno);
        exit;
    }

    $stmtDel->bind_param('i', $registroId);
    $ok = $stmtDel->execute();
    $afetados = $stmtDel->affected_rows;
    $erroSql = $stmtDel->error;
    $stmtDel->close();

    if (!$ok || $afetados <= 0) {
        $_SESSION['flash_admin'] = [
            'tipo' => 'erro',
            'mensagem' => 'Nao foi possivel concluir a exclusao: ' . ($erroSql ?: 'nenhuma linha afetada.'),
        ];
        header('Location: ' . $origemRetorno);
        exit;
    }

    $rotuloExcluido = (string)$resumoRegistro['rotulo'];
    if ($entidade === 'turma') {
        $rotuloExcluido = sigaa_formatar_rotulo_turma($rotuloExcluido);
    }

    $nomesEntidade = [
        'aluno' => 'Aluno',
        'servidor' => 'Servidor',
        'turma' => 'Turma',
        'materia' => 'Matéria',
    ];

    $_SESSION['flash_admin'] = [
        'tipo' => 'sucesso',
        'mensagem' => sprintf(
            '%s "%s" excluído(a) com sucesso do banco de dados.',
            $nomesEntidade[$entidade] ?? 'Registro',
            $rotuloExcluido
        ),
    ];
    header('Location: ' . $origemRetorno);
    exit;
}

$rotuloExibicao = (string)$resumoRegistro['rotulo'];
if ($entidade === 'turma') {
    $rotuloExibicao = sigaa_formatar_rotulo_turma($rotuloExibicao);
}

$impactosEntidade = [
    'aluno' => 'As notas e registros de frequência vinculados a este aluno também serão removidos.',
    'servidor' => 'Os vínculos deste servidor com turmas e matérias serão desfeitos.',
    'turma' => 'Atenção: os alunos matriculados exclusivamente nesta turma (' . (int)($resumoRegistro['extra'] ?? 0) . ' aluno(s)) e os vínculos curriculares da turma serão removidos em cascata.',
    'materia' => 'As notas, registros de presença e vínculos com turmas e professores referentes a esta matéria serão removidos.',
];

$paginaTitulo = 'SIGAA - Confirmar Exclusão';
$cabecalhoTitulo = 'Página Administrativa';
$tituloExtenso = false;
$exibirBotaoSair = true;
$linksCabecalho = [
    ['href' => $origemRetorno, 'rotulo' => 'Cancelar e Voltar', 'titulo' => 'Retornar sem excluir'],
];
$barraAuxiliarLinks = [
    ['href' => 'admin.php', 'rotulo' => 'Página Administrativa', 'ativo' => false],
    ['href' => 'listar.php', 'rotulo' => 'Pesquisa e Listagem', 'ativo' => false],
    ['href' => '#', 'rotulo' => 'Confirmar Exclusão', 'ativo' => true],
];
$barraAuxiliarExtra = 'Confirmação de exclusão permanente';

require_once __DIR__ . '/includes/cabecalho.php';
?>

<section id="painel-admin" class="painel-card" aria-labelledby="titulo-confirmar-exclusao">
    <h2 id="titulo-confirmar-exclusao" class="titulo-card">Confirmar Exclusão</h2>

    <div class="alerta alerta-erro" role="alert">
        <span>
            Você está prestes a excluir permanentemente: <strong><?= sigaa_h($rotuloExibicao) ?></strong> (ID #<?= (int)$registroId ?>).
        </span>
    </div>

    <p class="texto-centro mb-16">
        <?= sigaa_h($impactosEntidade[$entidade] ?? 'Esta ação não poderá ser desfeita.') ?>
    </p>

    <form method="POST" action="excluir.php">
        <input type="hidden" name="entidade" value="<?= sigaa_h($entidade) ?>">
        <input type="hidden" name="id" value="<?= (int)$registroId ?>">
        <input type="hidden" name="origem" value="<?= sigaa_h($origemRetorno) ?>">

        <div class="container-botao-centro mt-24">
            <button type="submit" class="btn-excluir" data-exclusao-liberada="true" style="min-height:52px; padding:12px 28px; font-size:1.25rem;">
                Confirmar Exclusão
            </button>
            <a href="<?= sigaa_h($origemRetorno) ?>" class="btn-secundario" style="min-height:52px; padding:12px 28px;">
                Cancelar
            </a>
        </div>
    </form>
</section>

<?php
require_once __DIR__ . '/includes/rodape.php';
