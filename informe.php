<?php
/* Página pública de um informe */
require __DIR__ . '/includes/app.php';
if (!function_exists('h')) { function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }
$id = (int)($_GET['id'] ?? 0);
$inf = null; try { $inf = q_um('SELECT i.*, u.nome AS autor_nome, u.nome_exibicao AS autor_exib, u.cargo AS autor_cargo, u.perfil AS autor_perfil FROM site_informes i LEFT JOIN usuarios u ON u.id = i.criado_por WHERE i.id = ? AND ((i.publicado = 1 AND i.data_publicacao <= ?) OR ? = 1)', [$id, date('Y-m-d'), usuario() ? 1 : 0]); } catch (Throwable $e) {}
$anexos = $inf ? informe_anexos((int)$inf['id']) : [];
if (!$inf) { header('Location: index.php#informes'); exit; }
[$crot, $cic] = CATEGORIAS_INFORME[$inf['categoria']] ?? CATEGORIAS_INFORME['aviso'];
$mais = array_values(array_filter(site_informes(true, 6), fn($x) => (int)$x['id'] !== $id));
$pagina_titulo = $inf['titulo'] . ' · ' . $ESCOLA['nome'];
$pagina_classe = 'pagina-interna inicio-galeria';
$prefixo = 'index.php';
$cabeca_extra = '<link href="assets/css/inicio.css?v=' . @filemtime(__DIR__ . '/assets/css/inicio.css') . '" rel="stylesheet">'
              . '<link href="assets/css/noticia.css?v=' . @filemtime(__DIR__ . '/assets/css/noticia.css') . '" rel="stylesheet">'; /* v139: acabamento */
require __DIR__ . '/includes/site_topo.php';
?>
<main id="conteudo" class="sg-pagina nm-pagina">
    <div class="largura">
        <nav class="sg-migalha"><a href="informes.php"><i class="bi bi-arrow-left"></i>Notícias</a></nav>
        <?php [$an, $ac, $ai] = informe_autor($inf); ?>
        <div class="nm c-<?= h($inf['categoria']) ?>">
            <aside class="nm-lado">
                <div class="nm-cartao">
                    <?php if ($inf['imagem']): ?>
                    <figure class="nm-foto"><img src="<?= h(site_img_url('i', (int)$inf['id'], $inf['imagem'])) ?>" alt="" style="<?= h(informe_foco($inf)) ?>"></figure>
                    <?php else: ?>
                    <figure class="nm-foto sem"><img src="assets/img/brasao-128.png" alt=""></figure>
                    <?php endif; ?>
                    <div class="nm-info">
                        <span class="nm-cat"><i class="bi bi-<?= h($cic) ?>"></i><?= h($crot) ?></span>
                        <h1><?= h($inf['titulo']) ?></h1>
                        <?php if (!empty($inf['subtitulo'])): ?><p class="nm-sub"><?= h($inf['subtitulo']) ?></p><?php endif; ?>
                        <?php /* v83: "Enviado por" e "Publicado em" saíram daqui: já estão no rodapé da matéria */ if (!empty($inf['data_evento']) || $inf['categoria'] === 'evento' || $anexos): ?>
                        <ul class="nm-dados">
                            <?php if (!empty($inf['data_evento']) || $inf['categoria'] === 'evento'): ?><li><i class="bi bi-calendar-event"></i><span><small>Quando acontece</small><?= !empty($inf['data_evento']) ? h(data_curta($inf['data_evento'])) : 'Data a confirmar' ?></span></li><?php endif; ?>
                            <?php if ($anexos): ?><li><i class="bi bi-paperclip"></i><span><small>Documentos</small><a href="#documentos"><?= count($anexos) ?> PDF<?= count($anexos) > 1 ? 's' : '' ?> anexado<?= count($anexos) > 1 ? 's' : '' ?></a></span></li><?php endif; ?>
                        </ul>
                        <?php endif; ?>
                        <button type="button" class="sg-bt claro nm-comp" id="compartilhar"><i class="bi bi-share"></i>Compartilhar</button>
                        <?php /* v142: compartilhar direto nas redes sociais */
                        $_url = (isset($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] : '') . ($_SERVER['REQUEST_URI'] ?? '');
                        $_u = rawurlencode($_url); $_t = rawurlencode($inf['titulo']); ?>
                        <div class="nm-redes" aria-label="Compartilhar nas redes sociais">
                            <a class="r-zap" href="https://wa.me/?text=<?= $_t ?>%20<?= $_u ?>" target="_blank" rel="noopener" title="WhatsApp"><i class="bi bi-whatsapp"></i></a>
                            <a class="r-face" href="https://www.facebook.com/sharer/sharer.php?u=<?= $_u ?>" target="_blank" rel="noopener" title="Facebook"><i class="bi bi-facebook"></i></a>
                            <button type="button" class="r-insta" data-insta title="Instagram (copia o link e abre o Instagram)"><i class="bi bi-instagram"></i></button>
                            <a class="r-x" href="https://twitter.com/intent/tweet?text=<?= $_t ?>&amp;url=<?= $_u ?>" target="_blank" rel="noopener" title="X (Twitter)"><i class="bi bi-twitter-x"></i></a>
                            <a class="r-tele" href="https://t.me/share/url?url=<?= $_u ?>&amp;text=<?= $_t ?>" target="_blank" rel="noopener" title="Telegram"><i class="bi bi-telegram"></i></a>
                            <a class="r-link" href="https://www.linkedin.com/sharing/share-offsite/?url=<?= $_u ?>" target="_blank" rel="noopener" title="LinkedIn"><i class="bi bi-linkedin"></i></a>
                            <a class="r-mail" href="mailto:?subject=<?= $_t ?>&amp;body=<?= $_u ?>" title="E-mail"><i class="bi bi-envelope"></i></a>
                            <button type="button" class="r-copia" data-copiar title="Copiar o link"><i class="bi bi-link-45deg"></i></button>
                        </div>
                        <small class="nm-redes-aviso" id="redesAviso" hidden></small>
                    </div>
                </div>
            </aside>

            <article class="nm-materia">
                <div class="nm-texto"><?= informe_materia((string)$inf['texto']) ?></div>
                <?php if ($anexos): ?>
                <section class="ni-anexos" id="documentos" aria-label="Documentos anexados">
                    <h2><i class="bi bi-paperclip"></i>Documentos</h2>
                    <?php foreach ($anexos as $a): ?>
                    <div class="ni-anexo">
                        <span class="ni-pdf"><i class="bi bi-file-earmark-pdf-fill"></i><small>PDF</small></span>
                        <div class="ni-anexo-txt"><b><?= h($a['titulo']) ?></b><small><?= $a['tamanho'] >= 1048576 ? number_format($a['tamanho'] / 1048576, 1, ',', '.') . ' MB' : max(1, (int)round($a['tamanho'] / 1024)) . ' KB' ?> · PDF</small></div>
                        <div class="ni-anexo-bt">
                            <a class="sg-bt claro" href="anexo_site.php?id=<?= (int)$a['id'] ?>" target="_blank" rel="noopener"><i class="bi bi-eye"></i>Abrir PDF</a>
                            <a class="sg-bt laranja" href="anexo_site.php?id=<?= (int)$a['id'] ?>&amp;baixar=1"><i class="bi bi-download"></i>Baixar</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </section>
                <?php endif; ?>
                <?php $enviado = strtotime((string)($inf['criado_em'] ?? $inf['data_publicacao'])); $pub = strtotime((string)$inf['data_publicacao']); ?>
                <footer class="nm-rodape2">
                    <span><i class="bi bi-calendar3"></i>Publicada em <?= date('d/m/Y', $pub) ?> às <?= date('H:i', $enviado) ?></span>
                    <span><i class="bi bi-person"></i>Por <?= h($an) ?></span>
                    <span><i class="bi bi-tag"></i><?= h($crot) ?></span>
                </footer>
            </article>
        </div>
        <?php if ($mais): ?>
        <h2 class="sg-sub">Outras notícias <a class="nt-todas-link" href="informes.php">ver todas <i class="bi bi-arrow-right"></i></a></h2>
        <div class="nd2-grade nm-outras"><?php /* v140: mesmos cards da página inicial */ ?>
            <?php foreach (array_slice($mais, 0, 4) as $x): ?>
            <a class="nd2-card" href="informe.php?id=<?= $x['id'] ?>" aria-label="<?= h($x['titulo']) ?>">
                    <div class="nd2-capa"><?php if ($x['imagem']): ?><img src="<?= h(site_img_url('i', (int)$x['id'], $x['imagem'], true)) ?>" alt="" loading="lazy" style="<?= h(informe_foco($x)) ?>"><?php else: ?><span class="nb-semfoto"><img src="assets/img/brasao-128.png" alt=""></span><?php endif; ?></div>
                    <div class="nd2-corpo">
                        <small class="nd2-cat"><?= h(CATEGORIAS_INFORME[$x['categoria'] ?? ''][0] ?? 'Notícia') ?></small>
                        <h3><?= h($x['titulo']) ?></h3>
                        <time><i class="bi bi-calendar3"></i><?= h(data_extenso_curta((string)$x['data_publicacao'])) ?></time>
                    </div>
                    <span class="nd2-seta" aria-hidden="true"><i class="bi bi-arrow-up-right"></i></span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</main>
<script>
(function () {
    var aviso = document.getElementById('redesAviso');
    function diz(t) { if (!aviso) return; aviso.textContent = t; aviso.hidden = false; clearTimeout(diz.t); diz.t = setTimeout(function () { aviso.hidden = true; }, 3500); }
    function copia() { return navigator.clipboard ? navigator.clipboard.writeText(location.href) : Promise.reject(); }
    document.querySelectorAll('[data-copiar]').forEach(function (b) { b.addEventListener('click', function () {
        copia().then(function () { diz('Link copiado!'); }, function () { prompt('Copie o link:', location.href); });
    }); });
    document.querySelectorAll('[data-insta]').forEach(function (b) { b.addEventListener('click', function () {
        /* o Instagram não tem link de compartilhar: no celular abre o menu do aparelho; no computador copia o link e abre o Instagram */
        if (navigator.share && matchMedia('(pointer: coarse)').matches) { navigator.share({ title: document.title, url: location.href }).catch(function () {}); return; }
        copia().then(function () { diz('Link copiado! Cole no Instagram (story, direct ou bio).'); }, function () {});
        window.open('https://www.instagram.com/', '_blank', 'noopener');
    }); });
})();
</script>
<?php $rodape_extra = '<script src="assets/js/inicio.js?v=8" defer></script>'; require __DIR__ . '/includes/site_rodape.php'; ?>
