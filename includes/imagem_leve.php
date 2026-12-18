<?php
/* =====================================================================
 *  v122 · Entrega leve das fotos públicas do site.
 *  A página da equipe pede dezenas de fotos ao mesmo tempo. Carregar o
 *  sistema inteiro (sessão, banco, migrações) em cada uma esgotava os
 *  limites da hospedagem e parte das fotos falhava. Aqui não há sessão e,
 *  quase sempre, nem banco: o "id → arquivo" fica num mapa em dados/cache.
 * ===================================================================== */
require_once __DIR__ . '/carregar_config.php';
const DADOS_LEVE = __DIR__ . '/../dados';

function leve_pdo(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
                       [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    } catch (Throwable $e) { $pdo = null; }
    return $pdo;
}

/** Mapa id => arquivo, refeito a cada 10 minutos (ou quando pedem uma foto que mudou) */
function leve_mapa(string $nome, string $sql, bool $refazer = false): array
{
    $arq = DADOS_LEVE . '/cache/' . $nome . '.json';
    $ler = fn() => is_file($arq) && is_array($m = json_decode((string)@file_get_contents($arq), true)) ? $m : null;
    if (!$refazer && is_file($arq) && filemtime($arq) > time() - 600 && ($m = $ler()) !== null) return $m;
    $pdo = leve_pdo();
    if (!$pdo) return $ler() ?? [];   // banco ocupado: usa o mapa que já existe
    try {
        $m = [];
        foreach ($pdo->query($sql) as $r) $m[(string)$r['id']] = (string)$r['foto'];
    } catch (Throwable $e) { return $ler() ?? []; }
    if (!is_dir(dirname($arq))) @mkdir(dirname($arq), 0755, true);
    $tmp = $arq . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode($m)) !== false) @rename($tmp, $arq);
    return $m;
}

/** Entrega a foto ?id=…&v=… (v = 8 primeiros caracteres do md5 do caminho) */
function leve_foto(string $nome, string $sql, string $padrao): void
{
    $id = (string)(int)($_GET['id'] ?? 0);
    $v = (string)($_GET['v'] ?? '');
    $m = leve_mapa($nome, $sql);
    $f = $m[$id] ?? null;
    if (!$f || ($v !== '' && substr(md5($f), 0, 8) !== $v)) { $f = leve_mapa($nome, $sql, true)[$id] ?? null; }
    if (!$f || !preg_match($padrao, $f) || !is_file(DADOS_LEVE . '/' . $f)) { http_response_code(404); exit; }
    leve_enviar(DADOS_LEVE . '/' . $f, 'image/jpeg', $v !== '');
}

/** Envia o arquivo com cache longo; o navegador que já tem a foto recebe só "304, nada mudou" */
function leve_enviar(string $caminho, string $mime, bool $imutavel = true): void
{
    $etag = '"' . md5(filemtime($caminho) . '-' . filesize($caminho)) . '"';
    header('Cache-Control: public, max-age=' . ($imutavel ? '2592000, immutable' : '86400'));
    header('ETag: ' . $etag);
    header('X-Content-Type-Options: nosniff');
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($caminho));
    readfile($caminho);
    exit;
}
