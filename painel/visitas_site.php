<?php
/* v102 · Visitas ao site: quantas pessoas abriram o site, em que dias e horários, quais páginas e de onde vieram */
require __DIR__ . '/../includes/app.php';
exigir('site.publicar');
visitas_migrar();

/* importar o histórico (access log da hospedagem) */
if (eh_post() && ($_POST['acao'] ?? '') === 'importar') {
    csrf_verificar();
    $f = $_FILES['log'] ?? null;
    try {
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Escolha o arquivo de acesso (access log) baixado da hospedagem.');
        if ($f['size'] > 60 * 1024 * 1024) throw new RuntimeException('Arquivo grande demais (máximo de 60 MB). Envie um mês por vez.');
        $bruto = (string)file_get_contents($f['tmp_name']);
        if (str_starts_with($bruto, "\x1f\x8b")) { $bruto = @gzdecode($bruto); if ($bruto === false) throw new RuntimeException('Não consegui abrir o arquivo .gz.'); }
        [$ok, $ign] = visitas_importar_log($bruto, (string)($_SERVER['HTTP_HOST'] ?? ''));
        registrar_log('visitas_importadas', $ok . ' visitas de ' . $f['name']);
        flash($ok ? 'success' : 'warning', $ok ? number_format($ok, 0, ',', '.') . ' visitas antigas importadas de ' . $f['name'] . '.'
            : 'Nenhuma visita nova nesse arquivo (linhas de robôs, imagens e dias já importados ficam de fora).');
    } catch (Throwable $e) { flash('warning', $e->getMessage()); }
    redirecionar('visitas_site.php');
}

/* ---------------- período ---------------- */
$hoje = date('Y-m-d');
$primeiro = (string)(q_valor('SELECT MIN(dia) FROM site_visitas') ?: $hoje);
$inicio_contador = (string)(q_valor("SELECT MIN(dia) FROM site_visitas WHERE fonte = 'site'") ?: $hoje);
$atalhos = ['hoje' => ['Hoje', $hoje, $hoje], 'ontem' => ['Ontem', date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
            '7' => ['7 dias', date('Y-m-d', strtotime('-6 days')), $hoje], '30' => ['30 dias', date('Y-m-d', strtotime('-29 days')), $hoje],
            'mes' => ['Este mês', date('Y-m-01'), $hoje], 'ano' => ['Este ano', date('Y-01-01'), $hoje], 'tudo' => ['Desde o início', $primeiro, $hoje]];
$data_ok = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : null;
$at = (string)($_GET['p'] ?? '');
if (isset($atalhos[$at])) { [, $de, $ate] = $atalhos[$at]; }
else {
    $de = $data_ok($_GET['de'] ?? '') ?? $data_ok($_GET['dia'] ?? '') ?? date('Y-m-d', strtotime('-29 days'));
    $ate = $data_ok($_GET['ate'] ?? '') ?? $data_ok($_GET['dia'] ?? '') ?? $hoje;
    if (!isset($_GET['de']) && !isset($_GET['dia'])) $at = '30';
}
if ($ate < $de) [$de, $ate] = [$ate, $de];
$equipe = !empty($_GET['equipe']);
$w = 'dia BETWEEN ? AND ?' . ($equipe ? '' : ' AND equipe = 0'); $p = [$de, $ate];
$um_dia = $de === $ate;
$n_dias = (int)round((strtotime($ate) - strtotime($de)) / 86400) + 1;

/* ---------------- números ---------------- */
$tot = q_um("SELECT COUNT(*) AS visitas, COUNT(DISTINCT visitante) AS pessoas, SUM(dispositivo = 'celular') AS cel, SUM(novo) AS novos FROM site_visitas WHERE $w", $p);
$visitas = (int)$tot['visitas']; $pessoas = (int)$tot['pessoas'];
$pico = q_um("SELECT dia, COUNT(*) AS n FROM site_visitas WHERE $w GROUP BY dia ORDER BY n DESC, dia DESC LIMIT 1", $p);
$geral = (int)q_valor('SELECT COUNT(*) FROM site_visitas' . ($equipe ? '' : ' WHERE equipe = 0'));
$hoje_n = (int)q_valor('SELECT COUNT(*) FROM site_visitas WHERE dia = ?' . ($equipe ? '' : ' AND equipe = 0'), [$hoje]);
/* v129: comparação com o período anterior, do mesmo tamanho */
$ant_de = date('Y-m-d', strtotime($de . ' -' . $n_dias . ' days')); $ant_ate = date('Y-m-d', strtotime($de . ' -1 day'));
$ant = q_um("SELECT COUNT(*) AS visitas, COUNT(DISTINCT visitante) AS pessoas FROM site_visitas WHERE $w", [$ant_de, $ant_ate]);
$tem_ant = $ant_ate >= $primeiro;
$variacao = fn(int $agora, int $antes) => $antes > 0 ? (int)round(($agora - $antes) * 100 / $antes) : null;

/* gráfico: por hora (um dia), por dia (até ~4 meses) ou por mês */
$rot = []; $val = []; $pes = [];
if ($um_dia) {
    $por = []; foreach (q_todos("SELECT hora, COUNT(*) AS n, COUNT(DISTINCT visitante) AS v FROM site_visitas WHERE $w GROUP BY hora", $p) as $r) $por[(int)$r['hora']] = $r;
    for ($h = 0; $h < 24; $h++) { $rot[] = sprintf('%02dh', $h); $val[] = (int)($por[$h]['n'] ?? 0); $pes[] = (int)($por[$h]['v'] ?? 0); }
    $graf_tit = 'Visitas por hora';
} elseif ($n_dias <= 124) {
    $por = []; foreach (q_todos("SELECT dia, COUNT(*) AS n, COUNT(DISTINCT visitante) AS v FROM site_visitas WHERE $w GROUP BY dia", $p) as $r) $por[$r['dia']] = $r;
    for ($t = strtotime($de); $t <= strtotime($ate); $t += 86400) { $d = date('Y-m-d', $t); $rot[] = date('d/m', $t); $val[] = (int)($por[$d]['n'] ?? 0); $pes[] = (int)($por[$d]['v'] ?? 0); }
    $graf_tit = 'Visitas por dia';
} else {
    $mysql = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $ym = $mysql ? "DATE_FORMAT(dia, '%Y-%m')" : "strftime('%Y-%m', dia)";
    $por = []; foreach (q_todos("SELECT $ym AS m, COUNT(*) AS n, COUNT(DISTINCT visitante) AS v FROM site_visitas WHERE $w GROUP BY m", $p) as $r) $por[$r['m']] = $r;
    for ($t = strtotime(substr($de, 0, 7) . '-01'); $t <= strtotime($ate); $t = strtotime('+1 month', $t)) { $m = date('Y-m', $t); $rot[] = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'][(int)date('n', $t)] . '/' . date('y', $t); $val[] = (int)($por[$m]['n'] ?? 0); $pes[] = (int)($por[$m]['v'] ?? 0); }
    $graf_tit = 'Visitas por mês';
}

$paginas = q_todos("SELECT pagina, MAX(titulo) AS titulo, COUNT(*) AS n, COUNT(DISTINCT visitante) AS v FROM site_visitas WHERE $w GROUP BY pagina ORDER BY n DESC LIMIT 12", $p);
$origens = q_todos("SELECT origem, COUNT(*) AS n FROM site_visitas WHERE $w AND origem <> 'Navegação no site' GROUP BY origem ORDER BY n DESC", $p);
$disp = array_column(q_todos("SELECT dispositivo, COUNT(*) AS n FROM site_visitas WHERE $w GROUP BY dispositivo", $p), 'n', 'dispositivo');
$naveg = q_todos("SELECT navegador, COUNT(*) AS n FROM site_visitas WHERE $w GROUP BY navegador ORDER BY n DESC LIMIT 6", $p);
$horas = array_column(q_todos("SELECT hora, COUNT(*) AS n FROM site_visitas WHERE $w GROUP BY hora", $p), 'n', 'hora');
$ultimas = q_todos("SELECT * FROM site_visitas WHERE $w ORDER BY criado_em DESC, id DESC LIMIT 150", $p);

$fmt = fn($n) => number_format((int)$n, 0, ',', '.');
$dbr = fn($d) => date('d/m/Y', strtotime($d));
$pct = fn($n, $t) => $t ? (int)round($n * 100 / $t) : 0;
$qs = fn(array $x) => '?' . http_build_query(array_filter($x + ['equipe' => $equipe ? 1 : null], fn($v) => $v !== null && $v !== ''));

$titulo = 'Visitas ao site';
$subtitulo = 'Quantas pessoas abriram o site, quando e de onde vieram';
$menu = 'site';
require __DIR__ . '/../includes/layout_topo.php';
require __DIR__ . '/../includes/site_abas.php';
?>

<?php
$ic_origem = ['Google' => 'google', 'Instagram' => 'instagram', 'Facebook' => 'facebook', 'WhatsApp' => 'whatsapp', 'YouTube' => 'youtube', 'Direto' => 'link-45deg', 'X (Twitter)' => 'twitter-x', 'TikTok' => 'tiktok', 'LinkedIn' => 'linkedin'];
$cor_origem = ['Google' => '#4285f4', 'Instagram' => '#d62976', 'Facebook' => '#1877f2', 'WhatsApp' => '#25a244', 'YouTube' => '#e62117', 'Direto' => '#0b4a20', 'X (Twitter)' => '#111', 'TikTok' => '#111', 'LinkedIn' => '#0a66c2'];
$selo = function (?int $v) { if ($v === null) return ''; $c = $v > 0 ? 'sobe' : ($v < 0 ? 'desce' : 'igual');
    return '<span class="vz-var ' . $c . '" title="Comparado com o período anterior do mesmo tamanho"><i class="bi bi-' . ($v > 0 ? 'arrow-up-right' : ($v < 0 ? 'arrow-down-right' : 'dash')) . '"></i>' . abs($v) . '%</span>'; };
$hora_pico = $horas ? array_search(max($horas), $horas) : null;
$mostrar = 25;
?>
<form class="vz-filtro" method="get">
    <div class="vz-periodos" role="group" aria-label="Período">
        <?php foreach ($atalhos as $k => [$r]): ?><a class="<?= $at === (string)$k ? 'ativo' : '' ?>" href="<?= e($qs(['p' => $k])) ?>"><?= e($r) ?></a><?php endforeach; ?>
        <button type="button" class="vz-pers<?= $at === '' ? ' ativo' : '' ?>" data-bs-toggle="collapse" data-bs-target="#vzDatas" aria-expanded="<?= $at === '' ? 'true' : 'false' ?>"><i class="bi bi-calendar-range"></i>Escolher datas</button>
    </div>
    <label class="vz-equipe form-check form-switch" title="Conta também as visitas de quem está logado no painel"><input class="form-check-input" type="checkbox" name="equipe" value="1"<?= $equipe ? ' checked' : '' ?> onchange="this.form.submit()"><span>Contar a equipe</span></label>
    <div class="collapse<?= $at === '' ? ' show' : '' ?> vz-datas-caixa" id="vzDatas">
        <div class="vz-datas">
            <label><span>Um dia</span><input class="form-control" type="date" name="dia" value="<?= $um_dia ? e($de) : '' ?>" max="<?= $hoje ?>" onchange="this.form.de.value='';this.form.ate.value='';this.form.submit()"></label>
            <span class="vz-ou">ou</span>
            <label><span>De</span><input class="form-control" type="date" name="de" value="<?= e($de) ?>" max="<?= $hoje ?>"></label>
            <label><span>Até</span><input class="form-control" type="date" name="ate" value="<?= e($ate) ?>" max="<?= $hoje ?>"></label>
            <button class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Ver período</button>
        </div>
    </div>
</form>

<div class="vz-periodo"><i class="bi bi-calendar3"></i><?= $um_dia ? 'Dia ' . $dbr($de) . ($de === $hoje ? ' (hoje)' : '') : $dbr($de) . ' a ' . $dbr($ate) . ' <small>· ' . $n_dias . ' dias</small>' ?><?php if ($tem_ant && !$um_dia): ?><span>comparado com <?= $dbr($ant_de) ?> a <?= $dbr($ant_ate) ?></span><?php endif; ?></div>

<section class="vz-kpis">
    <div class="vz-kpi destaque">
        <span class="vz-kpi-ic"><i class="bi bi-eye-fill"></i></span>
        <div class="vz-kpi-n"><strong><?= $fmt($visitas) ?></strong><?= $tem_ant ? $selo($variacao($visitas, (int)$ant['visitas'])) : '' ?></div>
        <b>Visitas</b><small>páginas abertas no período</small>
    </div>
    <div class="vz-kpi azul">
        <span class="vz-kpi-ic"><i class="bi bi-people-fill"></i></span>
        <div class="vz-kpi-n"><strong><?= $fmt($pessoas) ?></strong><?= $tem_ant ? $selo($variacao($pessoas, (int)$ant['pessoas'])) : '' ?></div>
        <b>Visitantes</b><small>pessoas diferentes (aprox.)<?= (int)$tot['novos'] ? ' · ' . $fmt($tot['novos']) . ' novas' : '' ?></small>
    </div>
    <div class="vz-kpi laranja">
        <span class="vz-kpi-ic"><i class="bi bi-graph-up-arrow"></i></span>
        <div class="vz-kpi-n"><strong><?= $um_dia ? num($pessoas ? $visitas / $pessoas : 0, 1) : num($n_dias ? $visitas / $n_dias : 0, 1) ?></strong></div>
        <b><?= $um_dia ? 'Páginas por visitante' : 'Média por dia' ?></b><small><?= $pico && !$um_dia ? 'melhor dia: ' . date('d/m', strtotime($pico['dia'])) . ' (' . $fmt($pico['n']) . ')' : '&nbsp;' ?></small>
    </div>
    <div class="vz-kpi roxo">
        <span class="vz-kpi-ic"><i class="bi bi-phone-fill"></i></span>
        <div class="vz-kpi-n"><strong><?= $pct((int)$tot['cel'], $visitas) ?>%</strong></div>
        <b>Pelo celular</b><small><?= $fmt($disp['computador'] ?? 0) ?> pelo computador</small>
    </div>
    <div class="vz-kpi cinza">
        <span class="vz-kpi-ic"><i class="bi bi-infinity"></i></span>
        <div class="vz-kpi-n"><strong><?= $fmt($geral) ?></strong></div>
        <b>Desde o início</b><small>desde <?= $dbr($primeiro) ?> · hoje: <?= $fmt($hoje_n) ?></small>
    </div>
</section>

<section class="vz-card vz-grafico">
    <header><span class="vz-card-ic"><i class="bi bi-bar-chart-line"></i></span><h2><?= e($graf_tit) ?></h2>
        <span class="vz-legenda"><span><i class="v"></i>Visitas</span><span><i class="p"></i>Visitantes</span></span></header>
    <?php if ($visitas): ?><div class="vz-graf"><canvas id="gVisitas" aria-label="<?= e($graf_tit) ?>"></canvas></div>
    <?php else: ?><div class="vz-vazio"><i class="bi bi-bar-chart"></i><strong>Nenhuma visita neste período</strong>Escolha outro dia ou período.</div><?php endif; ?>
</section>

<div class="vz-grade">
    <section class="vz-card">
        <header><span class="vz-card-ic"><i class="bi bi-trophy"></i></span><h2>Páginas mais vistas</h2></header>
        <?php if ($paginas): $mx = max(array_column($paginas, 'n')); ?>
        <ol class="vz-rank">
        <?php foreach ($paginas as $k => $r): ?>
            <li><span class="vz-pos<?= $k < 3 ? ' top' : '' ?>"><?= $k + 1 ?></span>
                <div class="vz-rank-tx"><div><b><?= e(visita_nome_pagina($r['pagina'], $r['titulo'])) ?></b><span><?= $fmt($r['n']) ?></span></div>
                    <div class="vz-barra"><i style="width:<?= max(2, $pct($r['n'], $mx)) ?>%"></i></div>
                    <small><?= e($r['pagina']) ?> · <?= $fmt($r['v']) ?> visitante<?= (int)$r['v'] === 1 ? '' : 's' ?></small></div></li>
        <?php endforeach; ?>
        </ol>
        <?php else: ?><div class="vz-vazio"><i class="bi bi-file-earmark"></i><strong>Nenhuma página vista neste período</strong></div><?php endif; ?>
    </section>

    <div class="vz-coluna">
        <section class="vz-card">
            <header><span class="vz-card-ic"><i class="bi bi-signpost-split"></i></span><h2>De onde vieram</h2></header>
            <?php if ($origens): $to = array_sum(array_column($origens, 'n')); ?>
            <ul class="vz-origens">
            <?php foreach ($origens as $r): $c = $cor_origem[$r['origem']] ?? '#6a786f'; ?>
                <li style="--c:<?= $c ?>"><span class="vz-or-ic"><i class="bi bi-<?= $ic_origem[$r['origem']] ?? 'globe2' ?>"></i></span>
                    <div><div class="vz-or-tx"><b><?= e($r['origem'] === 'Direto' ? 'Direto' : $r['origem']) ?></b><?php if ($r['origem'] === 'Direto'): ?><small>digitou o endereço ou usou favorito</small><?php endif; ?><span><?= $pct($r['n'], $to) ?>%</span></div>
                    <div class="vz-barra"><i style="width:<?= max(2, $pct($r['n'], $to)) ?>%"></i></div></div></li>
            <?php endforeach; ?>
            </ul>
            <?php else: ?><div class="vz-vazio pequeno"><strong>Sem dados neste período</strong></div><?php endif; ?>
        </section>

        <section class="vz-card">
            <header><span class="vz-card-ic"><i class="bi bi-display"></i></span><h2>Aparelhos e navegadores</h2></header>
            <div class="vz-aparelhos">
                <div class="vz-rosca"><canvas id="gAparelhos" aria-label="Aparelhos"></canvas><span><b><?= $fmt($visitas) ?></b>visitas</span></div>
                <ul class="vz-disp">
                <?php foreach (['celular' => ['phone', '#6b3fa0'], 'computador' => ['laptop', '#13692a'], 'tablet' => ['tablet', '#f07c12']] as $k => [$ic, $c]): ?>
                    <li style="--c:<?= $c ?>"><i class="bi bi-<?= $ic ?>"></i><span><?= ucfirst($k) ?></span><b><?= $pct($disp[$k] ?? 0, $visitas) ?>%</b></li>
                <?php endforeach; ?>
                </ul>
            </div>
            <?php if ($naveg): ?><div class="vz-naveg"><?php foreach ($naveg as $r): ?><span><?= e($r['navegador'] ?: 'Outro') ?><b><?= $pct($r['n'], $visitas) ?>%</b></span><?php endforeach; ?></div><?php endif; ?>
        </section>

        <?php if (!$um_dia): ?>
        <section class="vz-card">
            <header><span class="vz-card-ic"><i class="bi bi-clock"></i></span><h2>Horários de mais acesso</h2><?php if ($hora_pico !== null): ?><span class="vz-pico">pico às <?= sprintf('%02dh', $hora_pico) ?></span><?php endif; ?></header>
            <div class="vz-horas"><?php $mh = max($horas ?: [1]); for ($h = 0; $h < 24; $h++): $n = (int)($horas[$h] ?? 0); ?><i title="<?= sprintf('%02dh', $h) ?>: <?= $fmt($n) ?> visita(s)" style="--a:<?= $mh ? round($n / $mh, 2) : 0 ?>"<?= $h === $hora_pico ? ' class="pico"' : '' ?>></i><?php endfor; ?></div>
            <div class="vz-horas-rot"><span>0h</span><span>6h</span><span>12h</span><span>18h</span><span>23h</span></div>
        </section>
        <?php endif; ?>
    </div>
</div>

<section class="vz-card">
    <header><span class="vz-card-ic"><i class="bi bi-list-ul"></i></span><h2><?= $um_dia ? 'Todas as visitas do dia' : 'Últimas visitas do período' ?></h2>
        <span class="vz-cont"><?= count($ultimas) < $visitas ? 'as ' . count($ultimas) . ' mais recentes' : $fmt($visitas) . ' visita' . ($visitas === 1 ? '' : 's') ?></span></header>
    <?php if ($ultimas): ?>
    <div class="table-responsive"><table class="table align-middle vz-tabela" id="vzTabela">
        <thead><tr><th>Quando</th><th>Página</th><th>Origem</th><th>Aparelho</th><th>Visitante</th></tr></thead>
        <tbody><?php foreach ($ultimas as $i => $r): ?>
            <tr<?= $i >= $mostrar ? ' class="vz-mais" hidden' : '' ?>><td class="text-nowrap"><span class="vz-quando"><?= date($um_dia ? 'H:i' : 'd/m', strtotime($r['criado_em'])) ?><?php if (!$um_dia): ?><small><?= date('H:i', strtotime($r['criado_em'])) ?></small><?php endif; ?></span></td>
                <td><span class="vz-pag"><?= e(visita_nome_pagina($r['pagina'], $r['titulo'])) ?></span></td>
                <td class="text-nowrap"><span class="vz-or-mini" style="--c:<?= $cor_origem[$r['origem']] ?? '#6a786f' ?>"><i class="bi bi-<?= $ic_origem[$r['origem']] ?? ($r['origem'] === 'Navegação no site' ? 'arrow-return-right' : 'globe2') ?>"></i><?= e($r['origem']) ?></span><?= $r['ref_host'] && $r['origem'] === 'Outros sites' ? ' <small class="text-secondary">' . e($r['ref_host']) . '</small>' : '' ?></td>
                <td class="text-nowrap vz-ap"><i class="bi bi-<?= ['celular' => 'phone', 'tablet' => 'tablet'][$r['dispositivo']] ?? 'laptop' ?>"></i><?= e(trim(($r['sistema'] ?: '') . ' · ' . ($r['navegador'] ?: ''), ' ·')) ?></td>
                <td class="text-nowrap"><span class="vz-av" style="--h:<?= hexdec(substr($r['visitante'], 0, 3)) % 360 ?>" title="Mesma cor = mesma pessoa"></span><?= $r['novo'] ? '<span class="vz-tag verde">novo</span>' : '' ?><?= $r['equipe'] ? '<span class="vz-tag">equipe</span>' : '' ?><?= $r['fonte'] === 'log' ? '<span class="vz-tag">histórico</span>' : '' ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php if (count($ultimas) > $mostrar): ?><button type="button" class="vz-ver-mais" id="vzVerMais"><i class="bi bi-chevron-down"></i>Mostrar mais <?= count($ultimas) - $mostrar ?> visitas</button><?php endif; ?>
    <?php else: ?><div class="vz-vazio"><i class="bi bi-calendar-x"></i><strong>Nenhuma visita neste período</strong>Escolha outro dia ou período.</div><?php endif; ?>
</section>

<details class="vz-card vz-historico" id="historico">
    <summary><span class="vz-card-ic"><i class="bi bi-clock-history"></i></span><h2>Visitas de antes do contador</h2><small>importar o histórico da hospedagem</small><i class="bi bi-chevron-down vz-seta"></i></summary>
    <div class="vz-hist-corpo">
        <p>O contador do site começou em <b><?= $dbr($inicio_contador) ?></b>. Antes disso o site não guardava as visitas, então elas não estão no banco.
            O histórico antigo só existe nos <b>arquivos de acesso (access logs)</b> da hospedagem. Se você baixar esses arquivos no painel da Hostinger, envie aqui:
            o sistema lê as visitas de pessoas (ignora robôs, imagens e o painel) e junta tudo ao gráfico.</p>
        <form method="post" enctype="multipart/form-data" class="vz-hist-form">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="importar">
            <input class="form-control" type="file" name="log" accept=".log,.txt,.gz,text/plain,application/gzip" required>
            <button class="btn btn-light"><i class="bi bi-upload me-1"></i>Importar histórico</button>
        </form>
        <small class="text-secondary">Arquivos .log ou .gz · dias que já têm histórico não são importados duas vezes</small>
    </div>
</details>

<?php
$usa_graficos = true;   // v129: sem isso a biblioteca de gráficos não carregava e o gráfico ficava em branco
$script_pagina = '<script>
configurarGraficos();
(function () {
  const c = document.getElementById("gVisitas");
  if (c) { const ctx = c.getContext("2d"), gr = ctx.createLinearGradient(0, 0, 0, 300); gr.addColorStop(0, "#1f9a43"); gr.addColorStop(1, "#0b4a20");
    const ar = ctx.createLinearGradient(0, 0, 0, 300); ar.addColorStop(0, "rgba(240,124,18,.22)"); ar.addColorStop(1, "rgba(240,124,18,0)");
    new Chart(c, { type: "bar",
      data: { labels: ' . json_encode($rot) . ', datasets: [
        { label: "Visitas", data: ' . json_encode($val) . ', backgroundColor: gr, hoverBackgroundColor: "#f07c12", borderRadius: 6, borderSkipped: false, maxBarThickness: 28, order: 2 },
        { label: "Visitantes", data: ' . json_encode($pes) . ', type: "line", borderColor: "#f07c12", backgroundColor: ar, fill: true, borderWidth: 2.5, tension: .35, cubicInterpolationMode: "monotone", pointRadius: ' . (count($rot) > 45 ? 0 : 3) . ', pointBackgroundColor: "#fff", pointBorderWidth: 2, order: 1 } ] },
      options: { maintainAspectRatio: false, interaction: { mode: "index", intersect: false },
        plugins: { legend: { display: false }, tooltip: { backgroundColor: "#0f1f14", padding: 12, cornerRadius: 12, titleFont: { weight: "800" }, boxPadding: 4 } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0, color: "#8a968e" }, grid: { color: "#eef2ef" }, border: { display: false } },
                  x: { grid: { display: false }, ticks: { autoSkip: true, maxRotation: 0, color: "#8a968e" }, border: { display: false } } } } }); }
  const r = document.getElementById("gAparelhos");
  if (r) new Chart(r, { type: "doughnut",
    data: { labels: ["Celular", "Computador", "Tablet"], datasets: [{ data: ' . json_encode([(int)($disp['celular'] ?? 0), (int)($disp['computador'] ?? 0), (int)($disp['tablet'] ?? 0)]) . ', backgroundColor: ["#6b3fa0", "#13692a", "#f07c12"], borderWidth: 3, borderColor: "#fff", hoverOffset: 4 }] },
    options: { cutout: "72%", maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { backgroundColor: "#0f1f14", cornerRadius: 10 } } } });
  const b = document.getElementById("vzVerMais");
  if (b) b.addEventListener("click", () => { document.querySelectorAll("#vzTabela .vz-mais").forEach(t => t.hidden = false); b.remove(); });
})();
</script>';
require __DIR__ . '/../includes/layout_rodape.php';
