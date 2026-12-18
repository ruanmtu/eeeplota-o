<?php
/* Núcleo do sistema de lotação: configuração, bancos, sessão e login.
 * A configuração (senhas) fica FORA da pasta pública, em ~/lotacao_config.php. */
declare(strict_types=1);

$arquivoConfig = dirname(__DIR__, 4) . '/lotacao_config.php';
if (!is_file($arquivoConfig)) {
    http_response_code(503);
    exit('Falta o arquivo de configuração do servidor (lotacao_config.php).');
}
$CFG = require $arquivoConfig;

ini_set('display_errors', $CFG['exibir_erros'] ? '1' : '0');
error_reporting(E_ALL);

session_name('LOTACAO_SESS');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

/** Perfis do sistema da escola que podem entrar na lotação */
const PERFIS_ACESSO = ['diretor', 'coordenacao'];

/** Conexão com o banco: 'lot' = banco da lotação (leitura e gravação); 'esc' = cadastro da escola (só leitura) */
function db(string $qual): PDO
{
    static $conexoes = [];
    global $CFG;
    if (!isset($conexoes[$qual])) {
        $d = $CFG[$qual];
        $conexoes[$qual] = new PDO("mysql:host={$d['host']};dbname={$d['nome']};charset=utf8mb4", $d['usuario'], $d['senha'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $conexoes[$qual];
}

function q(string $qual, string $sql, array $params = []): PDOStatement
{
    $st = db($qual)->prepare($sql);
    $st->execute($params);
    return $st;
}

function e($valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_valido(string $token): bool
{
    return isset($_SESSION['csrf']) && $token !== '' && hash_equals($_SESSION['csrf'], $token);
}

function usuario_logado(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function exigir_login(): array
{
    $u = usuario_logado();
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

function redirecionar(string $destino): void
{
    header('Location: ' . $destino);
    exit;
}

function nome_perfil(string $perfil): string
{
    return ['diretor' => 'Diretor(a)', 'coordenacao' => 'Coordenação', 'secretaria' => 'Secretaria', 'professor' => 'Professor(a)'][$perfil] ?? ucfirst($perfil);
}

function primeiro_nome(array $u): string
{
    $nome = trim((string)($u['nome_exibicao'] ?: $u['nome']));
    return explode(' ', $nome)[0] ?: $nome;
}
