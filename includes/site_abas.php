<?php
/* Cabeçalho das páginas do "Site" no painel (incluir logo depois do layout_topo).
 * v82: em vez de uma faixa com 14 abas, um cabeçalho simples: voltar, onde estou, "Ir para…" e "Ver no site".
 * v127: cabeçalho em cartão (ícone, nome da seção e a explicação da página) e "Ir para…" em grade. */
$_st_atual = basename($_SERVER['SCRIPT_NAME'] ?? '');
$_st_grupos = site_secoes_painel();
$_st_aqui = null;
foreach ($_st_grupos as $_g) foreach ($_g['itens'] as $_x) if ($_x[0] === $_st_atual) $_st_aqui = $_x;
if (!$_st_aqui && $_st_atual === 'galeria_site.php') $_st_aqui = ['galeria_site.php', 'images', 'Galeria de fotos', ''];
?>
<?php if ($_st_atual !== 'site.php'): ?>
<nav class="st-nav" aria-label="Gerenciar o site">
    <div class="st-nav-trilha">
        <a class="st-nav-voltar" href="site.php"><i class="bi bi-arrow-left"></i><span>Site</span></a>
        <i class="bi bi-chevron-right st-nav-sep" aria-hidden="true"></i>
        <span class="st-nav-onde"><?= e($_st_aqui[2] ?? ($titulo ?? '')) ?></span>
    </div>
    <div class="st-nav-cab">
        <span class="st-nav-ic"><i class="bi bi-<?= e($_st_aqui[1] ?? 'globe2') ?>"></i></span>
        <div class="st-nav-tx">
            <h2><?= e($_st_aqui[2] ?? ($titulo ?? 'Site')) ?></h2>
            <?php $_st_sub = $subtitulo ?? ($_st_aqui[3] ?? ''); if ($_st_sub): ?><p><?= e($_st_sub) ?></p><?php endif; ?>
        </div>
        <div class="st-nav-dir">
            <?= $st_acoes ?? '' /* botões da própria página (ex.: "Novo banner"), na mesma linha */ ?>
            <div class="dropdown">
                <button class="btn st-nav-ir" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Ir para outra parte do site"><i class="bi bi-grid-3x3-gap"></i><span>Ir para…</span></button>
                <div class="dropdown-menu dropdown-menu-end shadow st-nav-menu">
                    <?php foreach ($_st_grupos as $_g): ?>
                    <div class="st-nav-grupo">
                        <h6><?= e($_g['titulo']) ?></h6>
                        <?php foreach ($_g['itens'] as [$_h, $_i, $_r]): ?><a class="dropdown-item<?= $_st_atual === $_h ? ' active' : '' ?>" href="<?= $_h ?>"><i class="bi bi-<?= $_i ?>"></i><?= e($_r) ?></a><?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <a class="btn st-nav-ver" href="<?= RAIZ ?>index.php" target="_blank" rel="noopener" title="Abrir o site em outra aba"><i class="bi bi-box-arrow-up-right"></i><span>Ver no site</span></a>
        </div>
    </div>
</nav>
<?php endif; ?>
