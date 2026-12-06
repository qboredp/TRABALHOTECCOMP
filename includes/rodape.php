<?php

if (!function_exists('sigaa_h')) {
    require_once __DIR__ . '/auth.php';
}
$anoAtualRodape = date('Y');
?>
    </main>

    <footer id="rodape-sistema">
        <p>
            <strong>SIGAA - IFRJ</strong> | Sistema Integrado de Gestão de Atividades Acadêmicas &copy; <?= sigaa_h($anoAtualRodape) ?> - Instituto Federal de Educação, Ciência e Tecnologia do Rio de Janeiro
        </p>
    </footer>
</body>
</html>
