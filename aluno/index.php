<?php
/* v160/v165 · Portal do aluno: início (boas-vindas no estilo do painel, 2 atalhos e avisos da escola) */
require __DIR__ . '/../includes/app.php';
$a = exigir_aluno();
$cfg = redacao_cfg();
$restam = max(0, $cfg['cota'] - redacao_uso_hoje((int)$a['id']));
$total = (int)q_valor("SELECT COUNT(*) FROM redacao_mensagens WHERE aluno_id = ? AND papel = 'aluno' AND situacao = 'ok'", [$a['id']]);
$avisos = site_informes(true, 6);
$per = periodo_atual();
$h = (int)date('G'); $saud = $h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite');
$nome = nome_proprio($a['nome']); $primeiro = explode(' ', $nome)[0];
$turma = trim(($a['serie'] ? $a['serie'] . 'º ano ' . $a['letra'] : '') . ($a['curso'] ? ' · ' . $a['curso'] : '')) ?: 'Estudante';
aluno_topo($a, 'Início', 'inicio');
?>
<section class="p2-topo al-topo mb-3">
    <div class="p2-boas">
        <span class="p2-pts" aria-hidden="true"></span>
        <span class="p2-foto"><span class="avatar avatar-xl" aria-hidden="true"><?= e(iniciais($nome)) ?></span></span>
        <div class="min-w-0">
            <span class="p2-data"><i class="bi bi-calendar3"></i><?= e(dia_semana(date('Y-m-d'))) ?>, <?= (int)date('j') ?> de <?= e(mb_strtolower(MESES[(int)date('n')])) ?> · <i class="bi bi-clock"></i><b><?= date('H:i') ?></b></span>
            <h2><?= $saud ?>, <span><?= e($primeiro) ?>!</span></h2>
            <div class="p2-chips">
                <span><i class="bi bi-mortarboard-fill"></i><?= e($turma) ?></span>
                <?php if ($per['bimestre'] || $per['proximo']): ?><span><i class="bi bi-flag-fill"></i><?= e($per['rotulo']) ?></span><?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($per['bimestre'] || $per['proximo']): ?>
    <div class="p2-periodo">
        <div class="p2-per-topo">
            <div><b><?= e($per['rotulo']) ?></b><small><?php if ($per['bimestre']): ?><?= date('d/m', strtotime($per['inicio'])) ?> a <?= date('d/m', strtotime($per['fim'])) ?><?php else: ?><?= $per['proximo'] ?>º período começa em breve<?php endif; ?></small></div>
            <div class="p2-dias"><b><?= (int)$per['dias_restantes'] ?></b><small>dias<?= $per['bimestre'] ? ' restantes' : '' ?></small></div>
        </div>
        <div class="p2-barra"><i style="width:<?= (int)$per['progresso'] ?>%"></i></div>
        <small class="p2-pct"><?= (int)$per['progresso'] ?>% do período concluído</small>
    </div>
    <?php endif; ?>
</section>

<nav class="p2-acoes al-atalhos mb-3" aria-label="Atalhos">
    <a class="p2-ac laranja" href="redacao.php"><span><i class="bi bi-pencil-square"></i></span><div><b>Correção de redação</b><small><?= $restam ?> de <?= $cfg['cota'] ?> correções hoje · <?= $total ?> enviada<?= $total === 1 ? '' : 's' ?></small></div><i class="bi bi-arrow-right al-seta"></i></a>
    <a class="p2-ac" href="#avisos"><span><i class="bi bi-megaphone"></i></span><div><b>Avisos da escola</b><small><?= count($avisos) ? count($avisos) . ' aviso' . (count($avisos) === 1 ? '' : 's') . ' recente' . (count($avisos) === 1 ? '' : 's') : 'Nenhum aviso agora' ?></small></div><i class="bi bi-arrow-down al-seta"></i></a>
</nav>

<section class="card al-avisos mb-4" id="avisos">
    <div class="card-header d-flex align-items-center"><h2 class="me-auto"><i class="bi bi-megaphone me-1"></i>Avisos da escola</h2><a class="small" href="../informes.php" target="_blank" rel="noopener">Ver todos <i class="bi bi-box-arrow-up-right"></i></a></div>
    <?php if (!$avisos): ?>
    <div class="card-body text-secondary">Nenhum aviso publicado agora.</div>
    <?php else: ?>
    <div class="list-group list-group-flush">
        <?php foreach ($avisos as $i): ?>
        <a class="list-group-item list-group-item-action al-aviso-item" href="../informe.php?id=<?= (int)$i['id'] ?>" target="_blank" rel="noopener">
            <span class="al-av-data"><?= e(data_curta((string)$i['data_publicacao'])) ?><?= !empty($i['fixado']) ? ' · <i class="bi bi-pin-angle-fill"></i> fixado' : '' ?></span>
            <b><?= e($i['titulo']) ?></b>
            <small><?= e(informe_resumo($i, 140)) ?></small>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<?php aluno_rodape();
