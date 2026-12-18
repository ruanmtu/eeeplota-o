<?php
/* Site da escola: central com tudo o que aparece na página pública */
require __DIR__ . '/../includes/app.php';
exigir('site.publicar');

/* v79: link do site do interclasse (aparece no menu do site enquanto estiver preenchido) */
if (eh_post() && ($_POST['acao'] ?? '') === 'links') {
    csrf_verificar();
    $u = trim((string)($_POST['interclasse_url'] ?? ''));
    if ($u !== '' && !preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
    if ($u !== '' && !filter_var($u, FILTER_VALIDATE_URL)) { flash('danger', 'O endereço do site do interclasse não parece válido.'); redirecionar('site.php'); }
    config_gravar('interclasse_url', mb_substr($u, 0, 255));
    flash('success', $u ? 'Link do interclasse salvo. Ele aparece no atalho da página inicial.' : 'Link do interclasse retirado do site.');
    redirecionar('site.php');
}

$conta = function (string $sql, array $p = []) { try { return (int)q_valor($sql, $p); } catch (PDOException $e) { return 0; } };
$hoje = date('Y-m-d');
$n_banners = $conta('SELECT COUNT(*) FROM site_banners WHERE ativo = 1 AND (inicio IS NULL OR inicio <= ?) AND (fim IS NULL OR fim >= ?)', [$hoje, $hoje]);
$n_noticias = $conta('SELECT COUNT(*) FROM site_informes WHERE publicado = 1');
$n_rasc = $conta('SELECT COUNT(*) FROM site_informes WHERE publicado = 0');
$n_eventos = $conta('SELECT COUNT(*) FROM eventos WHERE publico = 1 AND COALESCE(data_fim, data_inicio) >= ?', [$hoje]);
$n_gestao = $conta("SELECT COUNT(*) FROM equipe_site WHERE grupo = 'gestao' AND ativo = 1");
$n_equipe = $conta('SELECT COUNT(*) FROM equipe_site WHERE ativo = 1');
$ultima = null; try { $ultima = q_um('SELECT id, titulo, data_publicacao FROM site_informes ORDER BY id DESC LIMIT 1'); } catch (PDOException $e) {}
/* v82: números de cada seção (aparecem como uma etiqueta pequena na lista) */
$pl = fn(int $n, string $um, string $varios) => $n . ' ' . ($n === 1 ? $um : $varios);
$num = [
    'conteudo_site.php' => $pl(count(site_escola_fotos()), 'foto', 'fotos'), 'ambientes_site.php' => $pl(count(ambientes_lista()), 'ambiente', 'ambientes'),
    'banners_site.php' => $n_banners . ' no ar', 'informes_site.php' => $pl($n_noticias, 'publicada', 'publicadas') . ($n_rasc ? ' · ' . $pl($n_rasc, 'rascunho', 'rascunhos') : ''),
    'agenda_site.php' => $pl($n_eventos, 'próximo', 'próximos'), 'gestao_site.php' => min(4, $n_gestao ?: 4) . ' cartões', 'equipe.php' => $pl($n_equipe, 'pessoa', 'pessoas'),
    'arquivos_site.php' => $pl(count(site_arquivos()), 'arquivo', 'arquivos'), 'editais_site.php' => $pl(count(editais_lista()), 'edital', 'editais'), 'gremio_site.php' => $pl(count(gremio_lista()), 'membro', 'membros'),
    'estudantes_site.php' => $pl(count(site_estudantes($ESTUDANTES ?? [])), 'foto', 'fotos'),
];
if (pode('ia.config')) $num['assistente_ia.php'] = ia_ativa() ? 'Ativa' : 'Sem chave';
if (pode('usuarios')) $num['login_google.php'] = google_cfg()['ativo'] ? 'Ativo' : 'Desligado';
if (pode('usuarios')) $num['email_sistema.php'] = email_cfg()['smtp_host'] !== '' ? 'SMTP' : 'Hospedagem';
$acoes = [
    ['informes_site.php', 'newspaper', 'Publicar uma notícia', 'laranja'],
    ['banners_site.php', 'card-image', 'Trocar um banner', 'verde'],
    ['editais_site.php', 'megaphone', 'Publicar um edital', 'azul'],
    ['agenda_site.php', 'calendar-plus', 'Adicionar um evento', 'roxo'],
];

$titulo = 'Site';
$subtitulo = 'Escolha o que quer mudar na página da escola. Tudo o que você salvar aparece no site na hora.';
$menu = 'site';
require __DIR__ . '/../includes/layout_topo.php';
require __DIR__ . '/../includes/site_abas.php';
?>
<div class="st-ola">
    <div class="st-ola-txt"><span>Página pública da escola</span><b>O que você quer mudar no site hoje?</b>
        <small><?= $ultima ? 'Última notícia: ' . e(mb_strimwidth($ultima['titulo'], 0, 60, '…')) . ' · ' . data_curta($ultima['data_publicacao']) : 'Nenhuma notícia publicada ainda.' ?></small></div>
    <a class="st-ola-ver" href="<?= RAIZ ?>index.php" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i>Ver o site</a>
    <div class="st-ola-nums">
        <a href="informes_site.php"><b><?= $n_noticias ?></b><span>notícia<?= $n_noticias === 1 ? '' : 's' ?> no ar</span></a>
        <a href="informes_site.php?ver=rascunho"><b><?= $n_rasc ?></b><span>rascunho<?= $n_rasc === 1 ? '' : 's' ?></span></a>
        <a href="agenda_site.php"><b><?= $n_eventos ?></b><span>próximo<?= $n_eventos === 1 ? '' : 's' ?> evento<?= $n_eventos === 1 ? '' : 's' ?></span></a>
        <a href="banners_site.php"><b><?= $n_banners ?></b><span>banner<?= $n_banners === 1 ? '' : 's' ?> no ar</span></a>
    </div>
</div>
<section class="st-grupo">
    <h2>Atalhos</h2>
    <div class="st-acoes">
        <?php foreach ($acoes as [$h, $ic, $rot, $cor]): ?><a class="st-acao <?= $cor ?>" href="<?= $h ?>"><i class="bi bi-<?= $ic ?>"></i><span><?= e($rot) ?></span><i class="bi bi-plus-lg st-acao-mais"></i></a><?php endforeach; ?>
    </div>
</section>
<?php foreach (site_secoes_painel() as $gi => $g): ?>
<section class="st-grupo">
    <h2><?= e($g['titulo']) ?></h2>
    <div class="st-tiles">
        <?php foreach ($g['itens'] as [$h, $ic, $rot, $txt]): ?>
        <a class="st-tile" href="<?= $h ?>">
            <span class="st-tile-ic"><i class="bi bi-<?= $ic ?>"></i></span>
            <span class="st-tile-t"><b><?= e($rot) ?></b><small><?= e($txt) ?></small></span>
            <span class="st-tile-pe"><?php if (isset($num[$h])): ?><span class="st-tile-n"><?= e($num[$h]) ?></span><?php endif; ?><span class="st-tile-ir">Abrir<i class="bi bi-arrow-right"></i></span></span>
        </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
<form method="post" class="st-grupo st-links"><?= csrf_campo() ?><input type="hidden" name="acao" value="links">
    <h2>Links externos</h2>
    <div class="st-links-caixa">
        <span class="st-tile-ic"><i class="bi bi-trophy"></i></span>
        <div class="flex-grow-1 min-w-0">
        <label class="form-label" for="icUrl">Site do interclasse</label>
        <div class="input-group"><input class="form-control" id="icUrl" name="interclasse_url" type="text" inputmode="url" autocomplete="url" maxlength="255" placeholder="https://…" value="<?= e(config_ler('interclasse_url') ?: '') ?>"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Salvar</button></div>
        <div class="form-text">Com o endereço preenchido, o atalho “Eventos” da página inicial vira “Interclasse”, abrindo o site do interclasse. Deixe vazio para tirar o link.</div>
        </div>
    </div>
</form>
<?php require __DIR__ . '/../includes/layout_rodape.php'; ?>
