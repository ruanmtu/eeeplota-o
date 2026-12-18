<?php
/* Página pública da música da escola: o áudio para ouvir e a letra */
require __DIR__ . '/includes/app.php';
if (!function_exists('h')) { function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

$c = musica_cfg();
$pode_ver = musica_publicada() || (usuario() && ($c['letra'] !== '' || $c['audio'] !== ''));   // quem está no painel vê a prévia
if (!$pode_ver) { header('Location: index.php'); exit; }
$tem_audio = (string)$c['audio'] !== '';
$versao_audio = $tem_audio ? substr(md5((string)$c['audio'] . (string)@filemtime(PASTA_DADOS . '/' . $c['audio'])), 0, 8) : '';

$pagina_titulo = $c['titulo'] . ' · ' . $ESCOLA['nome'];
$pagina_classe = 'pagina-interna inicio-galeria';
$prefixo = 'index.php';
$cabeca_extra = '<link href="assets/css/inicio.css?v=' . (@filemtime(__DIR__ . '/assets/css/inicio.css') ?: 47) . '" rel="stylesheet">';
require __DIR__ . '/includes/site_topo.php';
?>
<main id="conteudo" class="sg-pagina mu-pagina">
    <section class="mu-hero">
        <div class="largura">
            <nav class="sg-migalha"><a href="index.php#musica"><i class="bi bi-arrow-left"></i>Início</a></nav>
            <span class="sg-sobre">Nossa música</span>
            <h1><?= h($c['titulo']) ?></h1>
            <?php if ($c['autoria'] !== ''): ?><p><?= h($c['autoria']) ?></p><?php endif; ?>
        </div>
    </section>
    <div class="largura">
        <div class="mu-pagina-corpo">
            <section class="mu-player-cartao" aria-label="Ouvir a música">
                <span class="mu-disco grande"><i class="bi bi-vinyl-fill"></i></span>
                <h2><?= h($c['titulo']) ?></h2>
                <?php if ($tem_audio): ?>
                <audio class="mu-audio" controls preload="metadata" src="musica_audio.php?v=<?= h($versao_audio) ?>">
                    Seu navegador não consegue tocar este áudio. <a href="musica_audio.php?v=<?= h($versao_audio) ?>">Baixar a música</a>.
                </audio>
                <p class="small text-secondary mb-0"><i class="bi bi-info-circle me-1"></i>Use os controles para tocar, pausar e voltar a faixa.</p>
                <?php else: ?>
                <p class="mu-semaudio"><i class="bi bi-hourglass-split"></i>O áudio da música será publicado em breve.</p>
                <?php endif; ?>
            </section>
            <?php if ($c['letra'] !== ''): ?>
            <section class="mu-letra-pagina" aria-label="Letra da música">
                <h2><i class="bi bi-file-earmark-music"></i>Letra</h2>
                <div class="mu-letra"><?= musica_letra_html((string)$c['letra']) ?></div>
            </section>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php $rodape_extra = '<script src="assets/js/inicio.js?v=9" defer></script>'; require __DIR__ . '/includes/site_rodape.php'; ?>
