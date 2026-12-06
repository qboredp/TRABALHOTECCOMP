<?php

require_once __DIR__ . '/includes/auth.php';

$abaAtiva = strtolower(trim((string)($_GET['aba'] ?? 'cadastrar')));
if (!in_array($abaAtiva, ['cadastrar', 'gerenciar'], true)) {
    $abaAtiva = 'cadastrar';
}

$tipoAtivo = strtolower(trim((string)($_GET['tipo'] ?? 'aluno')));
if ($tipoAtivo === 'turma') {
    $tipoAtivo = 'turmas';
}
if (!in_array($tipoAtivo, ['aluno', 'servidor', 'turmas'], true)) {
    $tipoAtivo = 'aluno';
}

$erroLoginAdmin = '';
$identificadorDigitado = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao_auth_admin'] ?? '') === 'login_admin') {
    $identificadorDigitado = trim((string)($_POST['identificador'] ?? ''));
    $senhaDigitada = (string)($_POST['senha'] ?? '');

    $resultadoAuth = sigaa_autenticar($conn, 'servidor', $identificadorDigitado, $senhaDigitada);
    if (!empty($resultadoAuth['sucesso'])) {
        if (empty($_SESSION['is_admin'])) {
            $erroLoginAdmin = 'Acesso negado: esta conta de docente não possui permissão administrativa.';
        } else {
            $_SESSION['flash_admin'] = [
                'tipo' => 'sucesso',
                'mensagem' => 'Acesso administrativo liberado para ' . (string)($_SESSION['usuario_nome'] ?? 'Administrador') . '.',
            ];
            $queryRetorno = [];
            if ($abaAtiva !== 'cadastrar') {
                $queryRetorno['aba'] = $abaAtiva;
            }
            if ($tipoAtivo !== 'aluno') {
                $queryRetorno['tipo'] = $tipoAtivo;
            }
            $urlDestino = 'admin.php' . (!empty($queryRetorno) ? '?' . http_build_query($queryRetorno) : '');
            header('Location: ' . $urlDestino);
            exit;
        }
    } else {
        $erroLoginAdmin = (string)($resultadoAuth['erro'] ?? 'Credenciais administrativas invalidas.');
    }
}

$usuarioAtual = sigaa_usuario_logado();
$acessoServidorLiberado = ($usuarioAtual !== null && $usuarioAtual['tipo'] === 'servidor' && !empty($usuarioAtual['is_admin']));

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

if (!$acessoServidorLiberado) {
    $paginaTitulo = 'SIGAA - Página Administrativa (Acesso Restrito)';
    $cabecalhoTitulo = 'Página Administrativa';
    $tituloExtenso = false;
    $exibirBotaoSair = ($usuarioAtual !== null);
    $linksCabecalho = [
        [
            'href' => ($usuarioAtual && $usuarioAtual['tipo'] === 'aluno')
                ? 'aluno.php'
                : (($usuarioAtual && $usuarioAtual['tipo'] === 'servidor') ? 'servidor.php' : 'index.php'),
            'rotulo' => ($usuarioAtual && $usuarioAtual['tipo'] === 'aluno')
                ? 'Portal do Aluno'
                : (($usuarioAtual && $usuarioAtual['tipo'] === 'servidor') ? 'Portal do Servidor' : 'Portal Principal'),
            'titulo' => 'Voltar ao seu portal do SIGAA',
        ],
    ];
    $barraAuxiliarLinks = [
        ['href' => 'index.php', 'rotulo' => 'Início / Login Geral', 'ativo' => false],
        ['href' => 'admin.php', 'rotulo' => 'Página Administrativa', 'ativo' => true],
    ];
    $barraAuxiliarExtra = 'Acesso restrito a Administradores';

    require_once __DIR__ . '/includes/cabecalho.php';
    ?>

    <?php if ($usuarioAtual && $usuarioAtual['tipo'] === 'aluno'): ?>
        <div class="alerta alerta-aviso" role="status">
            <span>
                Você está conectado como discente (<strong><?= sigaa_h($usuarioAtual['nome']) ?></strong>).
                A Página Administrativa é exclusiva para Administradores. Autentique-se abaixo ou retorne ao seu portal.
            </span>
            <a href="aluno.php" class="btn-secundario">Voltar ao Portal do Aluno</a>
        </div>
    <?php elseif ($usuarioAtual && $usuarioAtual['tipo'] === 'servidor' && empty($usuarioAtual['is_admin'])): ?>
        <div class="alerta alerta-aviso" role="status">
            <span>
                Você está conectado como docente (<strong><?= sigaa_h($usuarioAtual['nome']) ?></strong>).
                A Página Administrativa é exclusiva para Administradores. Autentique-se com uma conta administrativa abaixo ou retorne ao seu portal.
            </span>
            <a href="servidor.php" class="btn-secundario">Voltar ao Portal do Servidor</a>
        </div>
    <?php endif; ?>

    <?php if ($erroLoginAdmin !== ''): ?>
        <div class="alerta alerta-erro" role="alert">
            <span><?= sigaa_h($erroLoginAdmin) ?></span>
            <button type="button" class="btn-fechar-alerta" aria-label="Fechar alerta">x</button>
        </div>
    <?php endif; ?>

    <section id="painel-login" class="painel-card" aria-labelledby="titulo-login-admin">
        <h2 id="titulo-login-admin" class="titulo-card">Acesso Administrativo</h2>

        <p class="texto-centro mb-16">
            Identifique-se com uma conta de Servidor ou Administrador para gerenciar registros do SIGAA.
        </p>

        <form method="POST" action="admin.php<?= $tipoAtivo !== 'aluno' ? '?tipo=' . sigaa_h($tipoAtivo) : '' ?>" id="form-login-admin" data-validar="sigaa" novalidate>
            <input type="hidden" name="acao_auth_admin" value="login_admin">

            <div class="grupo-campo">
                <input
                    type="text"
                    id="admin-identificador"
                    name="identificador"
                    class="campo-texto"
                    placeholder="Servidor ou SIAPE (ex: admin)"
                    value="<?= sigaa_h($identificadorDigitado) ?>"
                    autocomplete="username"
                    aria-label="Nome, SIAPE ou e-mail do servidor"
                    required
                >
            </div>

            <div class="grupo-campo">
                <input
                    type="password"
                    id="admin-senha"
                    name="senha"
                    class="campo-texto"
                    placeholder="Senha"
                    autocomplete="current-password"
                    aria-label="Senha administrativa"
                    required
                >
            </div>

            <div class="container-botao-centro">
                <button type="submit" class="btn-verde btn-login">Entrar</button>
            </div>
        </form>

        <p class="texto-centro mt-24">
            Credencial padrão para avaliação: usuário <strong>admin</strong> / senha <strong>admin</strong> ou <strong>1234</strong>.
        </p>
    </section>

    <?php
    require_once __DIR__ . '/includes/rodape.php';
    exit;
}

$listaTurmas = [];
$resTurmas = $conn->query(
    'SELECT t.id, t.numero, t.descricao, t.turno, t.ano_letivo,
            COUNT(DISTINCT a.id) AS total_alunos,
            GROUP_CONCAT(DISTINCT m.nome ORDER BY m.nome SEPARATOR ", ") AS materias_nomes
     FROM turmas t
     LEFT JOIN alunos a ON a.turma_id = t.id
     LEFT JOIN turma_materias tm ON tm.turma_id = t.id
     LEFT JOIN materias m ON m.id = tm.materia_id
     GROUP BY t.id
     ORDER BY t.numero ASC'
);
if ($resTurmas instanceof mysqli_result) {
    while ($row = $resTurmas->fetch_assoc()) {
        $listaTurmas[] = $row;
    }
    $resTurmas->free();
}

$listaMaterias = [];
$resMaterias = $conn->query(
    'SELECT m.id, m.nome, m.carga_horaria,
            COUNT(DISTINCT tm.turma_id) AS total_turmas,
            GROUP_CONCAT(DISTINCT s.nome ORDER BY s.nome SEPARATOR ", ") AS professores_nomes
     FROM materias m
     LEFT JOIN turma_materias tm ON tm.materia_id = m.id
     LEFT JOIN materia_professores mp ON mp.materia_id = m.id
     LEFT JOIN servidores s ON s.id = mp.servidor_id
     GROUP BY m.id
     ORDER BY m.nome ASC'
);
if ($resMaterias instanceof mysqli_result) {
    while ($row = $resMaterias->fetch_assoc()) {
        $listaMaterias[] = $row;
    }
    $resMaterias->free();
}

$listaServidores = [];
$resServidores = $conn->query(
    "SELECT s.id, s.nome, s.siape, s.email, s.is_admin,
            GROUP_CONCAT(DISTINCT CONCAT('Turma ', t.numero) ORDER BY t.numero SEPARATOR ', ') AS turmas_nomes,
            GROUP_CONCAT(DISTINCT m.nome ORDER BY m.nome SEPARATOR ', ') AS materias_nomes
     FROM servidores s
     LEFT JOIN servidor_turmas st ON st.servidor_id = s.id
     LEFT JOIN turmas t ON t.id = st.turma_id
     LEFT JOIN materia_professores mp ON mp.servidor_id = s.id
     LEFT JOIN materias m ON m.id = mp.materia_id
     GROUP BY s.id
     ORDER BY (LOWER(s.nome) = 'admin') ASC, s.nome ASC"
);
if ($resServidores instanceof mysqli_result) {
    while ($row = $resServidores->fetch_assoc()) {
        $listaServidores[] = $row;
    }
    $resServidores->free();
}

$listaAlunos = [];
$resAlunos = $conn->query(
    'SELECT a.id, a.nome, a.matricula, a.email, a.turma_id, t.numero AS turma_numero
     FROM alunos a
     INNER JOIN turmas t ON t.id = a.turma_id
     ORDER BY t.numero ASC, a.nome ASC'
);
if ($resAlunos instanceof mysqli_result) {
    while ($row = $resAlunos->fetch_assoc()) {
        $listaAlunos[] = $row;
    }
    $resAlunos->free();
}

$paginaTitulo = 'SIGAA - Página Administrativa';
$cabecalhoTitulo = 'Página Administrativa';
$tituloExtenso = false;
$exibirBotaoSair = true;
$linksCabecalho = [
    [
        'href' => 'servidor.php',
        'rotulo' => 'Portal do Servidor',
        'titulo' => 'Voltar ao Portal do Servidor (Notas e Presencas)',
    ],
    [
        'href' => 'listar.php',
        'rotulo' => 'Gerenciar CRUD',
        'titulo' => 'Abrir pagina completa de pesquisa, edicao e exclusao',
    ],
];
$barraAuxiliarLinks = [
    ['href' => 'admin.php?aba=cadastrar', 'rotulo' => 'Cadastrar (Página Administrativa)', 'ativo' => ($abaAtiva === 'cadastrar')],
    ['href' => 'admin.php?aba=gerenciar', 'rotulo' => 'Gerenciar Registros', 'ativo' => ($abaAtiva === 'gerenciar')],
    ['href' => 'listar.php', 'rotulo' => 'Pesquisa e Listagem Completa', 'ativo' => false],
    ['href' => 'servidor.php', 'rotulo' => 'Portal do Servidor', 'ativo' => false],
];
$barraAuxiliarExtra = sprintf(
    'Servidor autenticado: %s | %d alunos, %d servidores, %d turmas, %d matérias',
    $usuarioAtual['nome'],
    count($listaAlunos),
    count($listaServidores),
    count($listaTurmas),
    count($listaMaterias)
);

require_once __DIR__ . '/includes/cabecalho.php';
?>

<div class="barra-scroll-verde" aria-hidden="true"></div>

<nav class="abas-admin-topo" aria-label="Secoes da Pagina Administrativa">
    <a
        href="admin.php?aba=cadastrar&amp;tipo=<?= sigaa_h($tipoAtivo) ?>"
        class="aba-admin-link <?= $abaAtiva === 'cadastrar' ? 'ativo' : '' ?>"
    >Cadastrar</a>
    <a
        href="admin.php?aba=gerenciar"
        class="aba-admin-link <?= $abaAtiva === 'gerenciar' ? 'ativo' : '' ?>"
    >Gerenciar Registros</a>
    <a
        href="listar.php"
        class="aba-admin-link"
    >Pesquisar / Filtrar (CRUD)</a>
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
        <button type="button" class="btn-fechar-alerta" aria-label="Fechar aviso">x</button>
    </div>
<?php endif; ?>

<?php if ($abaAtiva === 'cadastrar'): ?>

    <section id="painel-admin" class="painel-card" aria-label="Cadastro Administrativo Principal">
        <div class="grupo-radios seletor-tipo-admin" role="radiogroup" aria-label="Selecione a categoria para adicionar">
            <label class="radio-custom" for="admin-radio-aluno">
                <input
                    type="radio"
                    id="admin-radio-aluno"
                    name="tipo_cadastro_admin"
                    value="aluno"
                    class="input-radio-sigaa"
                    <?= $tipoAtivo === 'aluno' ? 'checked' : '' ?>
                >
                <span>Aluno</span>
            </label>

            <label class="radio-custom" for="admin-radio-servidor">
                <input
                    type="radio"
                    id="admin-radio-servidor"
                    name="tipo_cadastro_admin"
                    value="servidor"
                    class="input-radio-sigaa"
                    <?= $tipoAtivo === 'servidor' ? 'checked' : '' ?>
                >
                <span>Servidor</span>
            </label>

            <label class="radio-custom" for="admin-radio-turmas">
                <input
                    type="radio"
                    id="admin-radio-turmas"
                    name="tipo_cadastro_admin"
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
            id="form-admin-aluno"
            class="form-admin-dinamico <?= $tipoAtivo === 'aluno' ? '' : 'oculto' ?>"
            data-painel-tipo="aluno"
            data-validar="sigaa"
            novalidate
        >
            <input type="hidden" name="entidade" value="aluno">
            <input type="hidden" name="destino_retorno" value="admin.php?tipo=aluno">

            <div class="grupo-campo">
                <input
                    type="text"
                    name="nome"
                    class="campo-texto campo-obrigatorio-js"
                    placeholder="Nome"
                    maxlength="120"
                    aria-label="Nome do Aluno"
                    required
                >
            </div>

            <div class="grupo-campo">
                <select
                    name="turma_id"
                    class="campo-texto campo-obrigatorio-js"
                    aria-label="Turma"
                    required
                >
                    <option value="">Turma</option>
                    <?php foreach ($listaTurmas as $turma): ?>
                        <option value="<?= (int)$turma['id'] ?>">
                            <?= sigaa_h(sigaa_formatar_rotulo_turma((string)$turma['numero'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <details class="mb-16">
                <summary class="label-campo" style="cursor: pointer;">Opções adicionais (Matrícula, E-mail e Senha - padrão: 1234)</summary>
                <div class="mt-16">
                    <div class="grupo-campo">
                        <input
                            type="text"
                            name="matricula"
                            class="campo-texto"
                            placeholder="Matrícula (gerada automaticamente se vazia)"
                            maxlength="30"
                            aria-label="Matricula opcional do Aluno"
                        >
                    </div>
                    <div class="grupo-campo">
                        <input
                            type="email"
                            name="email"
                            class="campo-texto"
                            placeholder="E-mail institucional (opcional)"
                            maxlength="120"
                            aria-label="E-mail opcional do Aluno"
                        >
                    </div>
                    <div class="grupo-campo">
                        <input
                            type="password"
                            name="senha"
                            class="campo-texto"
                            placeholder="Senha de acesso (padrão: 1234)"
                            aria-label="Senha de acesso do Aluno"
                        >
                    </div>
                </div>
            </details>

            <div class="container-botao-centro">
                <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
            </div>
        </form>

        <form
            method="POST"
            action="cadastro.php"
            id="form-admin-servidor"
            class="form-admin-dinamico <?= $tipoAtivo === 'servidor' ? '' : 'oculto' ?>"
            data-painel-tipo="servidor"
            data-validar="sigaa"
            novalidate
        >
            <input type="hidden" name="entidade" value="servidor">
            <input type="hidden" name="destino_retorno" value="admin.php?tipo=servidor">

            <div class="grupo-campo">
                <input
                    type="text"
                    name="nome"
                    class="campo-texto campo-obrigatorio-js"
                    placeholder="Nome"
                    maxlength="120"
                    aria-label="Nome do Servidor"
                    required
                >
            </div>

            <span class="subtitulo-secao">Turmas</span>

            <div class="caixa-selecao-multipla" role="group" aria-label="Selecione as turmas do Servidor">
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

            <details class="mb-16">
                <summary class="label-campo" style="cursor: pointer;">Opções adicionais (Senha - padrão: 1234, SIAPE e Perfil Admin)</summary>
                <div class="mt-16">
                    <div class="grupo-campo">
                        <input
                            type="password"
                            name="senha"
                            class="campo-texto"
                            placeholder="Senha de acesso (padrão: 1234)"
                            aria-label="Senha de acesso do Servidor"
                        >
                    </div>
                    <div class="grupo-campo">
                        <input
                            type="text"
                            name="siape"
                            class="campo-texto"
                            placeholder="SIAPE (gerado automaticamente se vazio)"
                            maxlength="30"
                            aria-label="SIAPE do Servidor"
                        >
                    </div>
                    <div class="grupo-campo">
                        <input
                            type="email"
                            name="email"
                            class="campo-texto"
                            placeholder="E-mail institucional (opcional)"
                            maxlength="120"
                            aria-label="E-mail do Servidor"
                        >
                    </div>
                    <div class="grupo-campo">
                        <label class="checkbox-circular">
                            <input type="checkbox" name="is_admin" value="1" class="input-checkbox-sigaa">
                            <span>Conceder perfil Administrador</span>
                        </label>
                    </div>
                </div>
            </details>

            <div class="container-botao-centro">
                <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
            </div>
        </form>

        <form
            method="POST"
            action="cadastro.php"
            id="form-admin-turmas"
            class="form-admin-dinamico <?= $tipoAtivo === 'turmas' ? '' : 'oculto' ?>"
            data-painel-tipo="turmas"
            data-validar="sigaa"
            novalidate
        >
            <input type="hidden" name="entidade" value="turmas">
            <input type="hidden" name="destino_retorno" value="admin.php?tipo=turmas">

            <div class="grupo-campo">
                <input
                    type="text"
                    name="numero_turma"
                    class="campo-texto campo-obrigatorio-js"
                    placeholder="Número da Turma"
                    maxlength="50"
                    aria-label="Numero da Turma"
                    required
                >
            </div>

            <span class="subtitulo-secao">Matérias</span>

            <div class="caixa-selecao-multipla" role="group" aria-label="Selecione as materias da Turma">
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

            <details class="mb-16">
                <summary class="label-campo" style="cursor: pointer;">Opções adicionais (Turno, Ano Letivo e Descrição)</summary>
                <div class="mt-16">
                    <div class="grupo-campo">
                        <select name="turno" class="campo-texto" aria-label="Turno da Turma">
                            <option value="Matutino">Turno: Matutino</option>
                            <option value="Vespertino">Turno: Vespertino</option>
                            <option value="Noturno">Turno: Noturno</option>
                            <option value="Integral">Turno: Integral</option>
                        </select>
                    </div>
                    <div class="grupo-campo">
                        <input
                            type="number"
                            name="ano_letivo"
                            class="campo-texto"
                            value="<?= (int)date('Y') ?>"
                            min="2000"
                            max="2100"
                            placeholder="Ano Letivo"
                            aria-label="Ano Letivo"
                        >
                    </div>
                    <div class="grupo-campo">
                        <input
                            type="text"
                            name="descricao"
                            class="campo-texto"
                            placeholder="Descrição do curso/série (opcional)"
                            maxlength="150"
                            aria-label="Descricao da Turma"
                        >
                    </div>
                </div>
            </details>

            <div class="container-botao-centro">
                <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
            </div>
        </form>
    </section>

    <section id="painel-materias" class="painel-card" aria-labelledby="titulo-card-materias">
        <h2 id="titulo-card-materias" class="titulo-card">Matérias</h2>

        <form method="POST" action="cadastro.php" id="form-admin-materia" novalidate>
            <input type="hidden" name="entidade" value="materia">
            <input type="hidden" name="destino_retorno" value="admin.php#painel-materias">

            <div class="grupo-campo">
                <input
                    type="text"
                    name="nome_materia"
                    class="campo-texto campo-obrigatorio-js"
                    placeholder="Nome da Matéria"
                    maxlength="100"
                    aria-label="Nome da Materia"
                    required
                >
            </div>

            <span class="subtitulo-secao">Professores</span>

            <div class="caixa-selecao-multipla" role="group" aria-label="Selecione os professores da Materia">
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

            <details class="mb-16">
                <summary class="label-campo" style="cursor: pointer;">Opções adicionais (Carga Horária - padrão: 80h)</summary>
                <div class="mt-16">
                    <div class="grupo-campo">
                        <input
                            type="number"
                            name="carga_horaria"
                            class="campo-texto"
                            value="80"
                            min="10"
                            max="600"
                            step="10"
                            placeholder="Carga Horária (horas)"
                            aria-label="Carga Horaria da Materia"
                        >
                    </div>
                </div>
            </details>

            <div class="container-botao-centro">
                <button type="submit" class="btn-verde btn-adicionar">Adicionar</button>
            </div>
        </form>
    </section>

    <section class="secao-gerenciamento" aria-labelledby="titulo-atalhos-crud">
        <h3 id="titulo-atalhos-crud">CRUD</h3>
        <div class="grade-cards-info">
            <article class="card-info">
                <h3>Alunos (<?= count($listaAlunos) ?>)</h3>
                <p>Consulte matrículas, filtre por turma, atualize dados cadastrais ou remova registros de discentes.</p>
                <div class="acoes-tabela mt-16">
                    <a href="listar.php?entidade=alunos" class="btn-editar">Listar / Editar Alunos</a>
                </div>
            </article>

            <article class="card-info">
                <h3>Servidores (<?= count($listaServidores) ?>)</h3>
                <p>Gerencie docentes e administradores, SIAPE e vínculos de turmas atribuídas a cada servidor.</p>
                <div class="acoes-tabela mt-16">
                    <a href="listar.php?entidade=servidores" class="btn-editar">Listar / Editar Servidores</a>
                </div>
            </article>

            <article class="card-info">
                <h3>Turmas (<?= count($listaTurmas) ?>)</h3>
                <p>Edite números de turma, turnos, anos letivos e a grade curricular de matérias ofertadas.</p>
                <div class="acoes-tabela mt-16">
                    <a href="listar.php?entidade=turmas" class="btn-editar">Listar / Editar Turmas</a>
                </div>
            </article>

            <article class="card-info">
                <h3>Matérias (<?= count($listaMaterias) ?>)</h3>
                <p>Atualize disciplinas, cargas horárias e os professores responsáveis por ministrar cada matéria.</p>
                <div class="acoes-tabela mt-16">
                    <a href="listar.php?entidade=materias" class="btn-editar">Listar / Editar Matérias</a>
                </div>
            </article>
        </div>
    </section>

<?php else: ?>

    <form method="GET" action="listar.php" class="barra-busca-filtro" role="search" aria-label="Pesquisar registros no banco">
        <input
            type="search"
            id="filtro-rapido-admin"
            name="busca"
            data-filtro-tabela="table.tabela-sigaa"
            placeholder="Digite para filtrar nesta tela ou pesquisar em listar.php (nome, matrícula, SIAPE, turma ou matéria)..."
            aria-label="Termo de busca"
        >
        <select name="entidade" aria-label="Filtrar categoria">
            <option value="todas">Todas as entidades</option>
            <option value="alunos">Alunos</option>
            <option value="servidores">Servidores</option>
            <option value="turmas">Turmas</option>
            <option value="materias">Matérias</option>
        </select>
        <button type="submit" class="btn-verde btn-compacto">Abrir Pesquisa Avançada</button>
        <a href="cadastro.php" class="btn-secundario">Novo Cadastro</a>
    </form>

    <section class="secao-gerenciamento" aria-labelledby="sec-admin-alunos">
        <h3 id="sec-admin-alunos">Alunos Cadastrados (<?= count($listaAlunos) ?>)</h3>
        <div class="tabela-responsiva tabela-rolagem-3">
            <table class="tabela-sigaa tabela-filtravel-js">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>Matrícula</th>
                        <th>Turma</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listaAlunos)): ?>
                        <tr>
                            <td colspan="5" class="texto-centro">Nenhum aluno cadastrado.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($listaAlunos as $aluno): ?>
                            <tr>
                                <td><?= (int)$aluno['id'] ?></td>
                                <td><strong><?= sigaa_h($aluno['nome']) ?></strong></td>
                                <td><code><?= sigaa_h($aluno['matricula'] ?? '-') ?></code></td>
                                <td>
                                    <span class="badge-sigaa badge-verde">
                                        <?= sigaa_h(sigaa_formatar_rotulo_turma((string)$aluno['turma_numero'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a href="editar.php?entidade=aluno&amp;id=<?= (int)$aluno['id'] ?>" class="btn-editar">Editar</a>
                                        <form
                                            method="POST"
                                            action="excluir.php"
                                            style="display:inline;"
                                        >
                                            <input type="hidden" name="entidade" value="aluno">
                                            <input type="hidden" name="id" value="<?= (int)$aluno['id'] ?>">
                                            <input type="hidden" name="origem" value="admin.php?aba=gerenciar">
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

    <section class="secao-gerenciamento" aria-labelledby="sec-admin-servidores">
        <h3 id="sec-admin-servidores">Servidores Cadastrados (<?= count($listaServidores) ?>)</h3>
        <div class="tabela-responsiva tabela-rolagem-3">
            <table class="tabela-sigaa tabela-filtravel-js">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>SIAPE</th>
                        <th>Perfil</th>
                        <th>Turmas Vinculadas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listaServidores)): ?>
                        <tr>
                            <td colspan="6" class="texto-centro">Nenhum servidor cadastrado.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($listaServidores as $srv): ?>
                            <?php $ehProprioUsuario = ((int)$srv['id'] === (int)$usuarioAtual['id']); ?>
                            <tr>
                                <td><?= (int)$srv['id'] ?></td>
                                <td>
                                    <strong><?= sigaa_h($srv['nome']) ?></strong>
                                    <?php if ($ehProprioUsuario): ?>
                                        <span class="badge-sigaa">(Sessão Atual)</span>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= sigaa_h($srv['siape'] ?? '-') ?></code></td>
                                <td>
                                    <?php if (!empty($srv['is_admin'])): ?>
                                        <span class="badge-sigaa badge-verde">Administrador</span>
                                    <?php else: ?>
                                        <span class="badge-sigaa">Docente</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= sigaa_h($srv['turmas_nomes'] ?: 'Nenhuma turma vinculada') ?></td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a href="editar.php?entidade=servidor&amp;id=<?= (int)$srv['id'] ?>" class="btn-editar">Editar</a>
                                        <?php if (!$ehProprioUsuario): ?>
                                            <form
                                                method="POST"
                                                action="excluir.php"
                                                style="display:inline;"
                                            >
                                                <input type="hidden" name="entidade" value="servidor">
                                                <input type="hidden" name="id" value="<?= (int)$srv['id'] ?>">
                                                <input type="hidden" name="origem" value="admin.php?aba=gerenciar">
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

    <section class="secao-gerenciamento" aria-labelledby="sec-admin-turmas">
        <h3 id="sec-admin-turmas">Turmas Cadastradas (<?= count($listaTurmas) ?>)</h3>
        <div class="tabela-responsiva tabela-rolagem-3">
            <table class="tabela-sigaa tabela-filtravel-js">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Turma</th>
                        <th>Turno / Ano</th>
                        <th>Alunos</th>
                        <th>Matérias Vinculadas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listaTurmas)): ?>
                        <tr>
                            <td colspan="6" class="texto-centro">Nenhuma turma cadastrada.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($listaTurmas as $turma): ?>
                            <?php $rotuloTurma = sigaa_formatar_rotulo_turma((string)$turma['numero']); ?>
                            <tr>
                                <td><?= (int)$turma['id'] ?></td>
                                <td><strong><?= sigaa_h($rotuloTurma) ?></strong></td>
                                <td><?= sigaa_h($turma['turno'] . ' / ' . $turma['ano_letivo']) ?></td>
                                <td><?= (int)$turma['total_alunos'] ?></td>
                                <td><?= sigaa_h($turma['materias_nomes'] ?: 'Nenhuma matéria vinculada') ?></td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a href="editar.php?entidade=turma&amp;id=<?= (int)$turma['id'] ?>" class="btn-editar">Editar</a>
                                        <form
                                            method="POST"
                                            action="excluir.php"
                                            style="display:inline;"
                                        >
                                            <input type="hidden" name="entidade" value="turma">
                                            <input type="hidden" name="id" value="<?= (int)$turma['id'] ?>">
                                            <input type="hidden" name="origem" value="admin.php?aba=gerenciar">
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

    <section class="secao-gerenciamento" aria-labelledby="sec-admin-materias">
        <h3 id="sec-admin-materias">Matérias Cadastradas (<?= count($listaMaterias) ?>)</h3>
        <div class="tabela-responsiva tabela-rolagem-3">
            <table class="tabela-sigaa tabela-filtravel-js">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Matéria</th>
                        <th>Carga Horária</th>
                        <th>Turmas</th>
                        <th>Professores Vinculados</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listaMaterias)): ?>
                        <tr>
                            <td colspan="6" class="texto-centro">Nenhuma matéria cadastrada.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($listaMaterias as $mat): ?>
                            <tr>
                                <td><?= (int)$mat['id'] ?></td>
                                <td><strong><?= sigaa_h($mat['nome']) ?></strong></td>
                                <td><?= (int)$mat['carga_horaria'] ?>h</td>
                                <td><?= (int)$mat['total_turmas'] ?></td>
                                <td><?= sigaa_h($mat['professores_nomes'] ?: 'Nenhum professor vinculado') ?></td>
                                <td>
                                    <div class="acoes-tabela">
                                        <a href="editar.php?entidade=materia&amp;id=<?= (int)$mat['id'] ?>" class="btn-editar">Editar</a>
                                        <form
                                            method="POST"
                                            action="excluir.php"
                                            style="display:inline;"
                                        >
                                            <input type="hidden" name="entidade" value="materia">
                                            <input type="hidden" name="id" value="<?= (int)$mat['id'] ?>">
                                            <input type="hidden" name="origem" value="admin.php?aba=gerenciar">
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
