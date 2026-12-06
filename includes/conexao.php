<?php

mysqli_report(MYSQLI_REPORT_OFF);

if (!defined('SIGAA_DB_HOST')) {
    define('SIGAA_DB_HOST', '127.0.0.1');
}
if (!defined('SIGAA_DB_PORT')) {
    define('SIGAA_DB_PORT', 3306);
}
if (!defined('SIGAA_DB_USER')) {
    define('SIGAA_DB_USER', 'root');
}
if (!defined('SIGAA_DB_NAME')) {
    define('SIGAA_DB_NAME', 'sigaa_escolar');
}

function sigaa_conectar_banco(): mysqli
{
    $hosts = [SIGAA_DB_HOST, 'localhost'];
    $senhas = ['', '123456'];
    $servidorConn = null;
    $hostConectado = SIGAA_DB_HOST;
    $senhaConectada = '';
    $ultimoErro = '';

    foreach ($hosts as $hostTeste) {
        foreach ($senhas as $senhaTeste) {
            $tentativa = @new mysqli($hostTeste, SIGAA_DB_USER, $senhaTeste, '', SIGAA_DB_PORT);
            if (!$tentativa->connect_errno) {
                $servidorConn = $tentativa;
                $hostConectado = $hostTeste;
                $senhaConectada = $senhaTeste;
                break 2;
            }
            $ultimoErro = $tentativa->connect_error;
        }
    }

    if (!$servidorConn) {
        die('Erro ao conectar ao servidor MySQL: ' . htmlspecialchars($ultimoErro, ENT_QUOTES, 'UTF-8'));
    }

    $servidorConn->set_charset('utf8mb4');

    $bancoSelecionado = @$servidorConn->select_db(SIGAA_DB_NAME);
    $precisaImportar = !$bancoSelecionado;

    if ($bancoSelecionado) {
        $checkTabela = @$servidorConn->query("SHOW TABLES LIKE 'turmas'");
        if (!$checkTabela || $checkTabela->num_rows === 0) {
            $precisaImportar = true;
        }
        if ($checkTabela instanceof mysqli_result) {
            $checkTabela->free();
        }
    }

    if ($precisaImportar) {
        $caminhoSql = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'banco' . DIRECTORY_SEPARATOR . 'banco.sql';
        if (is_file($caminhoSql) && is_readable($caminhoSql)) {
            $sqlConteudo = file_get_contents($caminhoSql);
            if ($sqlConteudo !== false && trim($sqlConteudo) !== '') {
                if ($servidorConn->multi_query($sqlConteudo)) {
                    do {
                        if ($resultado = $servidorConn->store_result()) {
                            $resultado->free();
                        }
                    } while ($servidorConn->more_results() && $servidorConn->next_result());
                }
            }
        }
        if (!@$servidorConn->select_db(SIGAA_DB_NAME)) {
            die('Erro: Banco de dados "' . SIGAA_DB_NAME . '" nao encontrado e nao pode ser importado automaticamente.');
        }
    }

    $servidorConn->set_charset('utf8mb4');

    if (!defined('SIGAA_DB_ACTIVE_HOST')) {
        define('SIGAA_DB_ACTIVE_HOST', $hostConectado);
    }
    if (!defined('SIGAA_DB_ACTIVE_PASS')) {
        define('SIGAA_DB_ACTIVE_PASS', $senhaConectada);
    }

    return $servidorConn;
}

function sigaa_obter_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!defined('SIGAA_DB_ACTIVE_HOST')) {
        sigaa_conectar_banco();
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        SIGAA_DB_ACTIVE_HOST,
        SIGAA_DB_PORT,
        SIGAA_DB_NAME
    );

    $pdo = new PDO($dsn, SIGAA_DB_USER, SIGAA_DB_ACTIVE_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function sigaa_normalizar_numero_turma(string $entrada): string
{
    $limpo = trim($entrada);
    $limpo = preg_replace('/^turma\s+/i', '', $limpo);
    return trim((string)$limpo);
}

function sigaa_formatar_rotulo_turma(string $numero): string
{
    $norm = sigaa_normalizar_numero_turma($numero);
    return $norm === '' ? 'Turma' : 'Turma ' . $norm;
}

$conn = sigaa_conectar_banco();
$conexao = $conn;
$mysqli = $conn;
