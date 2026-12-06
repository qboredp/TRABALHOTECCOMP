<?php

require_once __DIR__ . '/includes/auth.php';

$mensagemErro = '';
$mensagemSucesso = '';
$perfilSelecionado = 'aluno';
$nomeDigitado = '';

if (isset($_GET['perfil']) && in_array($_GET['perfil'], ['aluno', 'servidor'], true)) {
    $perfilSelecionado = (string)$_GET['perfil'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $perfilSelecionado = isset($_POST['perfil']) ? strtolower(trim((string)$_POST['perfil'])) : 'aluno';
    if (!in_array($perfilSelecionado, ['aluno', 'servidor'], true)) {
        $perfilSelecionado = 'aluno';
    }
    $nomeDigitado = isset($_POST['nome']) ? trim((string)$_POST['nome']) : '';
    $senhaDigitada = isset($_POST['senha']) ? (string)$_POST['senha'] : '';

    $resultadoAuth = sigaa_autenticar($conn, $perfilSelecionado, $nomeDigitado, $senhaDigitada);
    if (!empty($resultadoAuth['sucesso'])) {
        $destino = $resultadoAuth['destino'] ?? ($perfilSelecionado === 'aluno' ? 'aluno.php' : 'servidor.php');
        header('Location: ' . $destino);
        exit;
    }

    $mensagemErro = (string)($resultadoAuth['erro'] ?? 'Não foi possível realizar o login.');
}

if (!empty($_GET['logout']) || (isset($_GET['msg']) && $_GET['msg'] === 'saiu')) {
    $mensagemSucesso = 'Sessão encerrada com sucesso.';
} elseif (isset($_GET['msg']) && $_GET['msg'] === 'login_necessario') {
    $mensagemErro = 'Faça login para acessar a área restrita.';
}

$usuarioAtivo = sigaa_usuario_logado();
$destinoPainelUsuario = 'index.php';
if ($usuarioAtivo) {
    if ($usuarioAtivo['tipo'] === 'aluno') {
        $destinoPainelUsuario = 'aluno.php';
    } elseif (mb_strtolower($usuarioAtivo['nome'], 'UTF-8') === 'admin') {
        $destinoPainelUsuario = 'admin.php';
    } else {
        $destinoPainelUsuario = 'servidor.php';
    }
}

$resumoBanco = [
    'turmas' => 0,
    'materias' => 0,
    'alunos' => 0,
    'servidores' => 0,
];
foreach (array_keys($resumoBanco) as $tabelaContagem) {
    $resCount = @$conn->query("SELECT COUNT(*) AS total FROM {$tabelaContagem}");
    if ($resCount instanceof mysqli_result) {
        $linhaCount = $resCount->fetch_assoc();
        $resumoBanco[$tabelaContagem] = (int)($linhaCount['total'] ?? 0);
        $resCount->free();
    }
}

$paginaTitulo = 'SIGAA - Sistema Integrado de Gestão de Atividades Acadêmicas';
$cabecalhoTitulo = 'Sistema Integrado de Gestão de Atividades Acadêmicas';
$tituloExtenso = true;
$exibirBotaoSair = false;
$linksCabecalho = [];
$barraAuxiliarLinks = [
    ['href' => 'index.php', 'rotulo' => 'Início / Login', 'ativo' => true],
    ['href' => 'admin.php', 'rotulo' => 'Página Administrativa', 'ativo' => false],
];
$barraAuxiliarExtra = sprintf(
    'IFRJ | %d turmas, %d matérias, %d alunos e %d servidores cadastrados',
    $resumoBanco['turmas'],
    $resumoBanco['materias'],
    $resumoBanco['alunos'],
    $resumoBanco['servidores']
);

require_once __DIR__ . '/includes/cabecalho.php';
?>

<?php if ($usuarioAtivo): ?>
    <div class="alerta alerta-aviso" role="status">
        <span>
            Você já está conectado como <strong><?= sigaa_h($usuarioAtivo['nome']) ?></strong>
            (perfil: <?= sigaa_h(ucfirst($usuarioAtivo['tipo'])) ?>).
        </span>
        <div class="acoes-tabela">
            <a href="<?= sigaa_h($destinoPainelUsuario) ?>" class="btn-editar">Ir para meu painel</a>
            <a href="logout.php" class="btn-secundario">Trocar de conta</a>
        </div>
    </div>
<?php endif; ?>

<?php if ($mensagemSucesso !== ''): ?>
    <div class="alerta alerta-sucesso" role="status">
        <span><?= sigaa_h($mensagemSucesso) ?></span>
        <button type="button" class="btn-fechar-alerta" aria-label="Fechar aviso" onclick="this.parentElement.remove()">x</button>
    </div>
<?php endif; ?>

<?php if ($mensagemErro !== ''): ?>
    <div class="alerta alerta-erro" role="alert">
        <span><?= sigaa_h($mensagemErro) ?></span>
        <button type="button" class="btn-fechar-alerta" aria-label="Fechar alerta" onclick="this.parentElement.remove()">x</button>
    </div>
<?php endif; ?>

<section id="painel-login" class="painel-card" aria-label="Formulário de autenticação do SIGAA">
    <form method="POST" action="index.php" id="form-login" novalidate>
        <div class="grupo-radios" role="radiogroup" aria-label="Selecione seu perfil de acesso">
            <label class="radio-custom" for="perfil-aluno">
                <input
                    type="radio"
                    id="perfil-aluno"
                    name="perfil"
                    value="aluno"
                    class="input-radio-sigaa"
                    <?= $perfilSelecionado === 'aluno' ? 'checked' : '' ?>
                >
                <span>Aluno</span>
            </label>

            <label class="radio-custom" for="perfil-servidor">
                <input
                    type="radio"
                    id="perfil-servidor"
                    name="perfil"
                    value="servidor"
                    class="input-radio-sigaa"
                    <?= $perfilSelecionado === 'servidor' ? 'checked' : '' ?>
                >
                <span>Servidor</span>
            </label>
        </div>

        <div class="grupo-campo">
            <input
                type="text"
                id="login-nome"
                name="nome"
                class="campo-texto"
                placeholder="Nome"
                value="<?= sigaa_h($nomeDigitado) ?>"
                autocomplete="username"
                aria-label="Nome, matrícula, SIAPE ou e-mail"
                required
            >
        </div>

        <div class="grupo-campo">
            <input
                type="password"
                id="login-senha"
                name="senha"
                class="campo-texto"
                placeholder="Senha"
                autocomplete="current-password"
                aria-label="Senha de acesso"
                required
            >
        </div>

        <div class="container-botao-centro">
            <button type="submit" class="btn-verde btn-login">Login</button>
        </div>
    </form>
</section>

<?php
require_once __DIR__ . '/includes/rodape.php';
