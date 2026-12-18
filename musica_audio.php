<?php
/* Áudio da música da escola. Com "Range", o celular e o computador conseguem avançar e voltar a faixa. */
define('SESSAO_SO_LEITURA', true);
require __DIR__ . '/includes/app.php';

$c = musica_cfg();
$rel = (string)$c['audio'];
$visivel = !empty($c['ativo']) || usuario();   // antes de publicar, só quem está logado no painel ouve
$caminho = PASTA_DADOS . '/' . $rel;
if (!$visivel || $rel === '' || !preg_match('#^musica/[\w.-]+$#', $rel) || !is_file($caminho)) { http_response_code(404); exit('Áudio não encontrado.'); }

$mime = MUSICA_EXTENSOES[strtolower(pathinfo($caminho, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
$tam = filesize($caminho);
$ini = 0; $fim = $tam - 1; $parcial = false;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $r)) {
    if ($r[1] === '') { $ini = max(0, $tam - (int)$r[2]); }
    else { $ini = (int)$r[1]; if ($r[2] !== '') $fim = min((int)$r[2], $tam - 1); }
    if ($ini > $fim || $ini >= $tam) { http_response_code(416); header('Content-Range: bytes */' . $tam); exit; }
    $parcial = true;
}

while (ob_get_level()) ob_end_clean();
http_response_code($parcial ? 206 : 200);
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Content-Length: ' . ($fim - $ini + 1));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
if ($parcial) header("Content-Range: bytes $ini-$fim/$tam");

$fp = fopen($caminho, 'rb');
fseek($fp, $ini);
$resto = $fim - $ini + 1;
while ($resto > 0 && !feof($fp)) {
    $bloco = fread($fp, min(65536, $resto));
    if ($bloco === false || $bloco === '') break;
    echo $bloco;
    $resto -= strlen($bloco);
}
fclose($fp);
exit;
