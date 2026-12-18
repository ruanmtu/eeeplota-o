<?php
/* v79 · Todos os editais de seleção publicados no site · v169: aba "Resultados preliminares" (um arquivo por curso) */
require __DIR__ . '/includes/app.php';
$editais = editais_lista();
$prelim = resultados_sel_lista();
$aba = (($_GET['aba'] ?? '') === 'preliminares' && $prelim) ? 'preliminares' : 'editais';
$pagina_titulo = 'Editais · ' . $ESCOLA['nome'];
$pagina_classe = 'pagina-interna inicio-galeria';
$prefixo = 'index.php';
$cabeca_extra = '<link href="assets/css/inicio.css?v=' . (@filemtime(__DIR__ . '/assets/css/inicio.css') ?: 47) . '" rel="stylesheet">';
require __DIR__ . '/includes/site_topo.php';
?>
<main id="conteudo" class="sg-pagina nl-pagina">
    <section class="nl-hero">
        <div class="largura">
            <nav class="sg-migalha"><a href="index.php#documentos"><i class="bi bi-arrow-left"></i>Início</a></nav>
            <span class="sg-sobre">Seleção</span>
            <h1>Editais</h1>
            <p>Editais de seleção da EEEP Venceslau Vieira Batista: prazos, inscrição e resultados.</p>
            <span class="nl-total"><i class="bi bi-megaphone"></i><?= count($editais) ?> <?= count($editais) === 1 ? 'edital' : 'editais' ?></span>
        </div>
    </section>
    <div class="largura">
        <section class="dc2 ed2-pagina">
            <?php if ($prelim): ?>
            <div class="ed2-abas" role="tablist" aria-label="Editais e resultados">
                <button type="button" role="tab" id="abaEditais" aria-controls="painelEditais" aria-selected="<?= $aba === 'editais' ? 'true' : 'false' ?>" data-aba="editais"><i class="bi bi-megaphone"></i>Editais<small><?= count($editais) ?></small></button>
                <button type="button" role="tab" id="abaPrelim" aria-controls="painelPrelim" aria-selected="<?= $aba === 'preliminares' ? 'true' : 'false' ?>" data-aba="preliminares"><i class="bi bi-list-check"></i><span class="ed2-abas-l">Resultados preliminares</span><span class="ed2-abas-c">Preliminares</span><small><?= count($prelim) ?></small></button>
            </div>
            <?php endif; ?>
            <div id="painelEditais" role="tabpanel" aria-labelledby="abaEditais"<?= $aba === 'editais' ? '' : ' hidden' ?>>
            <?php if (!$editais): ?><div class="sg-vazio"><i class="bi bi-megaphone"></i>Nenhum edital publicado no momento.</div><?php endif; ?>
            <div class="ed2-grade"><?php foreach ($editais as $x) echo edital_cartao($x); ?></div>
            </div>
            <?php if ($prelim): ?>
            <div id="painelPrelim" role="tabpanel" aria-labelledby="abaPrelim"<?= $aba === 'preliminares' ? '' : ' hidden' ?>>
                <p class="rpl-aviso"><i class="bi bi-info-circle-fill"></i><span>Resultado <strong>preliminar</strong>, um arquivo por curso. Ainda pode mudar depois do prazo de recursos previsto no edital.</span></p>
                <div class="ed2-grade"><?php foreach ($prelim as $r) echo resultado_sel_cartao($r); ?></div>
            </div>
            <script>
            (function () {
                const bs = document.querySelectorAll('.ed2-abas [data-aba]');
                const ir = (nome, hist) => {
                    bs.forEach(b => b.setAttribute('aria-selected', b.dataset.aba === nome ? 'true' : 'false'));
                    document.getElementById('painelEditais').hidden = nome !== 'editais';
                    document.getElementById('painelPrelim').hidden = nome !== 'preliminares';
                    if (hist) try { history.replaceState(null, '', nome === 'preliminares' ? '?aba=preliminares' : location.pathname); } catch (e) {}
                };
                bs.forEach(b => b.addEventListener('click', () => ir(b.dataset.aba, true)));
                if (location.hash === '#preliminares') ir('preliminares', false);
            })();
            </script>
            <?php endif; ?>
            <div class="dcv" id="dcVisor" hidden role="dialog" aria-modal="true" aria-labelledby="dcvTit">
                <div class="dcv-caixa">
                    <header class="dcv-cab">
                        <button type="button" class="dcv-x" data-fechar aria-label="Fechar"><i class="bi bi-arrow-left"></i></button>
                        <span class="dc-doc" id="dcvDoc"><i class="bi"></i><b></b></span>
                        <div class="dcv-txt"><b id="dcvTit"></b><small id="dcvMeta"></small></div>
                        <a class="dcv-baixar" id="dcvBaixar" href="#"><i class="bi bi-download"></i><span>Baixar</span></a>
                        <button type="button" class="dcv-x dcv-x2" data-fechar aria-label="Fechar"><i class="bi bi-x-lg"></i></button>
                    </header>
                    <div class="dcv-corpo" id="dcvCorpo"></div>
                </div>
            </div>
        </section>
    </div>
</main>
<?php require __DIR__ . '/includes/site_rodape.php'; ?>
