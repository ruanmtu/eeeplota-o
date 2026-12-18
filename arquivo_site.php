<?php
/* Arquivo público do site (regimento, matriz curricular…): ?id=ID (abrir) ou ?id=ID&baixar=1 — não precisa de login */
require __DIR__ . '/includes/app.php';
/* v79: PDF do edital (?edital=ID) ou do resultado (?edital=ID&r=1) */
if (isset($_GET['edital'])) {
    $ed = null;
    try { $ed = q_um('SELECT * FROM site_editais WHERE id = ? AND (ativo = 1 OR ? = 1)', [(int)$_GET['edital'], usuario() ? 1 : 0]); } catch (PDOException $e) {}
    $c = !empty($_GET['r']) ? 'resultado' : 'arquivo';
    $ext = (string)($ed[$c === 'resultado' ? 'resultado_ext' : 'arquivo_ext'] ?? '');
    if (!$ed || empty($ed[$c]) || !isset(ARQ_SITE_TIPOS[$ext]) || !preg_match('#^site/arquivos/[\w.-]+$#', (string)$ed[$c])) { http_response_code(404); exit('Arquivo não encontrado.'); }
    $nome = trim(preg_replace('/[^\pL\pN ._()-]+/u', '_', ($c === 'resultado' ? 'Resultado - ' : '') . $ed['titulo']), ' ._') ?: 'edital';
    $orig = (string)($ed[$c === 'resultado' ? 'resultado_nome' : 'arquivo_nome'] ?? '');   // v104: o mesmo nome do arquivo enviado
    arquivo_enviar((string)$ed[$c], ARQ_SITE_TIPOS[$ext][0], $orig !== '' ? $orig : $nome . '.' . $ext, !empty($_GET['baixar']) || !in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true));
    exit;
}
/* v169: resultado preliminar de um curso (?resultado=ID) */
if (isset($_GET['resultado'])) {
    $r = null;
    try { $r = q_um('SELECT * FROM site_resultados WHERE id = ? AND (ativo = 1 OR ? = 1)', [(int)$_GET['resultado'], usuario() ? 1 : 0]); } catch (PDOException $e) {}
    if (!$r || !isset(ARQ_SITE_TIPOS[$r['ext']]) || !preg_match('#^site/arquivos/[\w.-]+$#', (string)$r['arquivo'])) { http_response_code(404); exit('Arquivo não encontrado.'); }
    $nome = trim(preg_replace('/[^\pL\pN ._()-]+/u', '_', 'Resultado preliminar - ' . $r['curso']), ' ._') ?: 'resultado';
    arquivo_enviar((string)$r['arquivo'], ARQ_SITE_TIPOS[$r['ext']][0], !empty($r['nome_original']) ? (string)$r['nome_original'] : $nome . '.' . $r['ext'],
                   !empty($_GET['baixar']) || !in_array($r['ext'], ['pdf', 'jpg', 'jpeg', 'png'], true));
    exit;
}
$a = null;
try { $a = q_um('SELECT * FROM site_arquivos WHERE id = ? AND (ativo = 1 OR ? = 1)', [(int)($_GET['id'] ?? 0), usuario() ? 1 : 0]); } catch (PDOException $e) {}
$tipo = ARQ_SITE_TIPOS[$a['extensao'] ?? ''] ?? null;
if (!$a || !$tipo || !preg_match('#^site/arquivos/[\w.-]+$#', (string)$a['arquivo'])) { http_response_code(404); exit('Arquivo não encontrado.'); }
$nome = trim(preg_replace('/[^\pL\pN ._()-]+/u', '_', (string)$a['titulo']), ' ._') ?: 'documento';
/* PDF e imagem abrem no navegador; os demais sempre baixam */
$abre = in_array($a['extensao'], ['pdf', 'jpg', 'jpeg', 'png'], true);
arquivo_enviar((string)$a['arquivo'], $tipo[0], !empty($a['nome_original']) ? (string)$a['nome_original'] : $nome . '.' . $a['extensao'],   // v104: nome do arquivo enviado
               !empty($_GET['baixar']) || !$abre);
