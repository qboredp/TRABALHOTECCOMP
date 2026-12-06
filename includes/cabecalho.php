<?php

if (!function_exists('sigaa_h')) {
    require_once __DIR__ . '/auth.php';
}

$paginaTitulo = isset($paginaTitulo) && $paginaTitulo !== ''
    ? (string)$paginaTitulo
    : 'SIGAA - Sistema Integrado de Gestao de Atividades Academicas';

$cabecalhoTitulo = isset($cabecalhoTitulo) && $cabecalhoTitulo !== ''
    ? (string)$cabecalhoTitulo
    : 'Sistema Integrado de Gestão de Atividades Acadêmicas';

$tituloExtenso = !empty($tituloExtenso);
$exibirBotaoSair = !empty($exibirBotaoSair);
$linksCabecalho = isset($linksCabecalho) && is_array($linksCabecalho) ? $linksCabecalho : [];
$barraAuxiliarLinks = isset($barraAuxiliarLinks) && is_array($barraAuxiliarLinks) ? $barraAuxiliarLinks : [];
$barraAuxiliarExtra = isset($barraAuxiliarExtra) ? (string)$barraAuxiliarExtra : '';

$classesTitulo = 'titulo-cabecalho' . ($tituloExtenso ? ' titulo-extenso' : '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="SIGAA - Sistema Integrado de Gestão de Atividades Acadêmicas do Instituto Federal do Rio de Janeiro (IFRJ)">
    <title><?= sigaa_h($paginaTitulo) ?></title>
    <link rel="icon" type="image/svg+xml" href="imagens/logo-ifrj.svg">
    <link rel="stylesheet" href="css/estilo.css">
    <script src="js/script.js" defer></script>
</head>
<body>
    <header id="cabecalho-principal">
        <a href="index.php?ver_inicio=1" class="cabecalho-marca" title="Página Inicial do SIGAA">
            <img src="imagens/logo-ifrj.svg" alt="Logotipo do Instituto Federal do Rio de Janeiro" class="logo-ifrj">
            <span class="sigla-sistema">SIGAA</span>
        </a>

        <h1 id="titulo-cabecalho" class="<?= sigaa_h($classesTitulo) ?>">
            <?= sigaa_h($cabecalhoTitulo) ?>
        </h1>

        <div class="cabecalho-acoes">
            <?php foreach ($linksCabecalho as $itemLink): ?>
                <a
                    href="<?= sigaa_h($itemLink['href'] ?? '#') ?>"
                    class="link-cabecalho"
                    <?php if (!empty($itemLink['titulo'])): ?>
                        title="<?= sigaa_h($itemLink['titulo']) ?>"
                    <?php endif; ?>
                ><?= sigaa_h($itemLink['rotulo'] ?? '') ?></a>
            <?php endforeach; ?>

            <button type="button" id="btn-tema" class="btn-tema" aria-label="Alternar modo de cores">Modo Escuro</button>

            <?php if ($exibirBotaoSair): ?>
                <a href="logout.php" id="btn-sair" class="btn-sair">SAIR</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if (!empty($barraAuxiliarLinks) || $barraAuxiliarExtra !== ''): ?>
        <div class="barra-navegacao-aux">
            <?php if (!empty($barraAuxiliarLinks)): ?>
                <nav aria-label="Navegação complementar">
                    <?php foreach ($barraAuxiliarLinks as $navLink): ?>
                        <a
                            href="<?= sigaa_h($navLink['href'] ?? '#') ?>"
                            class="<?= !empty($navLink['ativo']) ? 'ativo' : '' ?>"
                        ><?= sigaa_h($navLink['rotulo'] ?? '') ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php if ($barraAuxiliarExtra !== ''): ?>
                <span><?= sigaa_h($barraAuxiliarExtra) ?></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <main id="conteudo-sistema">
