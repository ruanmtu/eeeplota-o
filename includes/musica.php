<?php
/* ======================================================================
 *  Música da escola: letra + áudio, com banner no carrossel, um bloco
 *  com a letra na página inicial e a página musica.php para ouvir.
 *  Editável em Site › Banners e alunos destaque (card "Música da escola").
 *  O áudio fica em dados/musica/ e é entregue por musica_audio.php.
 * ====================================================================== */

const MUSICA_EXTENSOES = ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav'];

function musica_cfg(): array
{
    $c = json_decode((string)config_ler('site_musica'), true);
    $padrao = ['ativo' => 0, 'titulo' => 'Música da escola', 'autoria' => '', 'letra' => '', 'audio' => '', 'audio_nome' => ''];
    if (!is_array($c)) $c = [];
    $c += $padrao;
    return $c;
}

/** Aparece no site quando está ligada e tem letra ou áudio para mostrar */
function musica_publicada(): bool
{
    $c = musica_cfg();
    return !empty($c['ativo']) && (trim((string)$c['letra']) !== '' || (string)$c['audio'] !== '');
}

/** Grava o áudio enviado em dados/musica e devolve [caminho relativo, nome original] */
function musica_salvar_audio(array $f): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException(erro_upload((int)($f['error'] ?? 4)));
    $ext = arquivo_extensao((string)$f['name']);
    if (!isset(MUSICA_EXTENSOES[$ext])) throw new RuntimeException('Envie o áudio em MP3, M4A, OGG ou WAV.');
    if (function_exists('finfo_open')) {
        $tipo = (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!str_starts_with($tipo, 'audio/') && !in_array($tipo, ['video/mp4', 'application/ogg', 'video/ogg'], true)) throw new RuntimeException('O arquivo não parece ser um áudio válido.');
    }
    $pasta = pasta_dados('musica');
    $nome = 'musica_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$pasta/$nome")) throw new RuntimeException('Não foi possível salvar o áudio no servidor.');
    $original = preg_replace('/[^\pL\pN ._()-]+/u', '_', basename((string)$f['name']));
    return ['musica/' . $nome, mb_substr($original, 0, 200)];
}

function musica_apagar_audio(?string $rel): void
{
    if ($rel && preg_match('#^musica/[\w.-]+$#', $rel) && is_file(PASTA_DADOS . '/' . $rel)) @unlink(PASTA_DADOS . '/' . $rel);
}

/** A letra em estrofes: linha em branco separa as estrofes */
function musica_letra_html(string $letra): string
{
    $h = ''; $aberto = false;
    foreach (preg_split('/\R/', trim($letra)) as $linha) {
        $linha = trim($linha);
        if ($linha === '') { if ($aberto) { $h .= '</p>'; $aberto = false; } continue; }
        if (!$aberto) { $h .= '<p class="mu-estrofe">'; $aberto = true; } else $h .= '<br>';
        $h .= e($linha);
    }
    return $h . ($aberto ? '</p>' : '');
}

/** Card do carrossel (mesmo padrão animado dos cards do edital e do novo curso) */
function musica_slide(array $c, int $i, int $total): string
{
    $primeiras = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$c['letra'])), fn($x) => $x !== ''));
    $h = '<div class="sg-bn sg-bn-ia sg-bn-mu" aria-roledescription="slide" aria-label="' . ($i + 1) . ' de ' . $total . ': ' . e($c['titulo']) . '">'
       . '<div class="dq2-fundo" aria-hidden="true"><i class="dq2-bolha b1"></i><i class="dq2-bolha b2"></i><i class="dq2-bolha b3"></i><span class="ia-grade"></span>' . banner_enfeites() . '</div>'
       . '<div class="bn-logos ed-logos">' . banner_logos() . '</div>'
       . '<div class="ia-texto">'
       . '<p class="ia-selo"><i class="bi bi-music-note-beamed"></i>Nossa música</p>'
       . '<h3 class="ia-tit"><span>' . e($c['titulo']) . '</span><em>Ouça agora</em></h3>'
       . ($c['autoria'] ? '<p class="ed-sub">' . e($c['autoria']) . '</p>' : '')
       . '<a class="ia-aviso ed-bt" href="musica.php"><i class="bi bi-play-circle-fill"></i>Ouvir a música<i class="bi bi-arrow-right"></i></a>'
       . '</div>'
       . '<div class="ed-lado mu-lado" aria-hidden="true"><span class="mu-disco"><i class="bi bi-vinyl-fill"></i></span>';
    if ($primeiras) $h .= '<p class="mu-previa">' . e(implode(' · ', array_slice($primeiras, 0, 2))) . '</p>';
    return $h . '</div></div>';
}

/** Bloco da página inicial: a letra inteira e o botão para ouvir */
function musica_secao(): string
{
    $c = musica_cfg();
    $h = '<section class="sg-secao mu-secao" id="musica">'
       . '<div class="largura">'
       . '<div class="sg-cab"><div><span class="sg-sobre">Nossa música</span><h2>' . e($c['titulo']) . '</h2>'
       . ($c['autoria'] ? '<p class="dc-sub">' . e($c['autoria']) . '</p>' : '') . '</div>'
       . '<a class="sg-mais" href="musica.php">Ouvir <i class="bi bi-arrow-right"></i></a></div>'
       . '<div class="mu-corpo">';
    $h .= $c['letra'] !== '' ? '<div class="mu-letra">' . musica_letra_html((string)$c['letra']) . '</div>' : '';
    $h .= '<aside class="mu-lado-s"><span class="mu-disco"><i class="bi bi-vinyl-fill"></i></span>'
       . ((string)$c['audio'] !== '' ? '<p>Ouça a música com o áudio da escola.</p>' : '<p>Confira a letra e cante junto.</p>')
       . '<a class="sg-bt laranja" href="musica.php"><i class="bi bi-play-fill"></i>Ouvir a música</a></aside>';
    return $h . '</div></div></section>';
}
