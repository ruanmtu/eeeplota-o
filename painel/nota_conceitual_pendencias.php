<?php
/* v149/v150 · Relatório de pendências da nota conceitual (timbrado no padrão do site, para imprimir ou salvar em PDF) */
require __DIR__ . '/../includes/app.php';
exigir('nota_conceitual');
if (!pode('nota_conceitual.gerir')) { http_response_code(403); exit('Sem permissão.'); }

$per = periodo_atual();
$bim = (int)($_GET['bimestre'] ?? 0);
if ($bim < 1 || $bim > 4) $bim = (int)($per['bimestre'] ?? 0) ?: max(1, min(4, (int)(($per['proximo'] ?? 5) - 1)));

$pend = nc_pendencias_escola($bim);
$por_prof = nc_pendencias_por_professor($pend);
$tot_turmas = count($pend);
$completas = count(array_filter($pend, fn($t) => $t['fechada']));
$tot_itens = array_sum(array_map(fn($t) => count($t['itens']), $pend));
$nao_comecou = array_sum(array_map(fn($t) => count(array_filter($t['itens'], fn($i) => !$i['comecou'])), $pend));
$series = [];
foreach ($pend as $t) $series[(int)$t['turma']['serie']][] = $t;
$sig = fn(array $t) => $t['turma']['serie'] . 'º ' . $t['turma']['letra'];
registrar_log('impressao', 'Pendências da nota conceitual · ' . $bim . 'º bimestre');
?>
<!doctype html>
<html lang="pt-br">
<head>
<link rel="icon" href="../assets/img/favicon.png" type="image/png"><link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pendências da nota conceitual · <?= $bim ?>º bimestre <?= ANO_VER ?></title>
<link href="../assets/css/fontes.css?v=3" rel="stylesheet">
<link href="../assets/css/impressao.css?v=3" rel="stylesheet">
<style>
:root { --vn: #062a14; --ve: #0b4a20; --v: #13692a; --vv: #1f9a3a; --vc: #e7f4ea; --la: #f07c12; --lc: #fff1e3; --vm: #c0261b; --vmc: #fdecea; --t: #0e1a12; --t2: #4a5a4f; --li: #dfe5e0; --li2: #f3f6f4; }
* { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.folha { padding: 0 0 30px; overflow: hidden; max-width: 860px; }
.corpo { padding: 0 40px; }

/* Timbrado (padrão do site) */
.tb { position: relative; background: radial-gradient(700px 260px at 95% -40%, rgba(240,124,18,.28), transparent 60%), linear-gradient(120deg, var(--vn), var(--ve) 55%, var(--v)); color: #fff; padding: 22px 40px 20px; display: flex; align-items: center; gap: 22px; }
.tb-logos { display: flex; align-items: center; gap: 16px; flex-shrink: 0; }
.tb-logos img { height: 52px; width: auto; display: block; }
.tb-logos img.crede { height: 40px; }
.tb-logos i { width: 1px; height: 40px; background: rgba(255,255,255,.35); }
.tb-dir { margin-left: auto; text-align: right; font-size: 10.5px; line-height: 1.55; color: rgba(255,255,255,.85); }
.tb-dir b { display: block; color: #fff; font-size: 11.5px; font-weight: 700; }
.tb-onda { height: 5px; background: linear-gradient(90deg, #1f9a3a 0%, #5cbf3f 30%, #f3b22c 55%, #f07c12 78%, #e8650c 100%); }

/* Título */
.tit { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; margin: 26px 0 18px; }
.tit small { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: var(--la); }
.tit h1 { margin: 2px 0 4px; font-size: 24px; letter-spacing: -.02em; }
.tit p { margin: 0; color: var(--t2); font-size: 12px; }
.tit .bim { flex-shrink: 0; text-align: center; background: var(--vc); color: var(--v); border-radius: 12px; padding: 8px 16px; line-height: 1.1; }
.tit .bim b { display: block; font-size: 22px; }
.tit .bim span { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }

/* Números */
.kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 14px; }
.kpis div { border: 1px solid var(--li); border-radius: 12px; padding: 10px 12px; border-top: 4px solid var(--vv); }
.kpis div.al { border-top-color: var(--la); } .kpis div.rd { border-top-color: var(--vm); }
.kpis small { display: block; font-size: 9.5px; font-weight: 800; color: var(--t2); text-transform: uppercase; letter-spacing: .05em; }
.kpis b { font-size: 22px; letter-spacing: -.02em; }
.leg { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; font-size: 10.5px; color: var(--t2); padding: 8px 12px; background: var(--li2); border-radius: 10px; margin-bottom: 6px; }
.leg strong { color: var(--t); }

/* Seções */
.sec { display: flex; align-items: center; gap: 10px; margin: 26px 0 12px; break-after: avoid; }
.sec h2 { margin: 0; font-size: 15px; white-space: nowrap; }
.sec span { font-size: 10.5px; color: var(--t2); white-space: nowrap; }
.sec::after { content: ""; flex: 1; height: 2px; background: linear-gradient(90deg, var(--li), transparent); }
.serie { display: flex; align-items: center; gap: 8px; margin: 18px 0 8px; font-size: 11px; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; color: var(--v); break-after: avoid; }
.serie::after { content: ""; flex: 1; height: 1px; background: var(--li); }

/* Bloco de turma */
.turma { border: 1px solid var(--li); border-radius: 12px; overflow: hidden; margin-bottom: 10px; break-inside: avoid; }
.turma-cab { display: flex; align-items: center; gap: 12px; padding: 9px 14px; background: var(--li2); border-left: 5px solid var(--la); }
.turma.ok .turma-cab { border-left-color: var(--vv); }
.turma.sp .turma-cab { border-left-color: #b8c2bb; }
.sel { width: 40px; height: 40px; border-radius: 10px; background: var(--ve); color: #fff; display: grid; place-items: center; align-content: center; line-height: 1; flex-shrink: 0; }
.sel small { font-size: 9px; font-weight: 700; opacity: .8; } .sel b { font-size: 16px; }
.turma.ok .sel { background: var(--vv); } .turma.sp .sel { background: #8a978e; }
.turma-cab h3 { margin: 0; font-size: 13px; }
.turma-cab p { margin: 1px 0 0; font-size: 10.5px; color: var(--t2); }
.turma-cab .st { margin-left: auto; }
.turma.ok, .turma.sp { margin-bottom: 6px; }
.turma.ok .turma-cab, .turma.sp .turma-cab { padding: 6px 14px; }
.turma.ok .sel, .turma.sp .sel { width: 32px; height: 32px; border-radius: 8px; } .turma.ok .sel b, .turma.sp .sel b { font-size: 13px; }

.tg { display: inline-block; padding: 2px 9px; border-radius: 99px; font-size: 10px; font-weight: 800; white-space: nowrap; }
.tg.nc { background: var(--vmc); color: var(--vm); }
.tg.fa { background: var(--lc); color: #a85a00; }
.tg.ok { background: var(--vc); color: var(--v); }
.tg.sp { background: #eef1ef; color: var(--t2); }

.pt { width: 100%; border-collapse: collapse; font-size: 11px; table-layout: fixed; }
.pt th { text-align: left; font-size: 9px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--t2); padding: 6px 14px; border-bottom: 1px solid var(--li); }
.pt td { padding: 7px 14px; border-bottom: 1px solid var(--li2); vertical-align: top; }
.pt tr:last-child td { border-bottom: 0; }
.pt tr:nth-child(even) td { background: #fbfcfb; }
.pt td.pf { font-weight: 700; }
.pt td.al { color: var(--t2); font-size: 10.5px; }
.ali { display: block; padding: 1px 0; color: var(--t); }
.ali + .ali { border-top: 1px dotted var(--li); }

/* Resumo por professor */
.profs { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.pc { border: 1px solid var(--li); border-radius: 12px; padding: 10px 12px; break-inside: avoid; }
.pc-cab { display: flex; align-items: center; gap: 9px; margin-bottom: 6px; }
.av { width: 28px; height: 28px; border-radius: 50%; background: var(--ve); color: #fff; display: grid; place-items: center; font-size: 11px; font-weight: 800; flex-shrink: 0; }
.pc-cab b { font-size: 12px; flex: 1; }
.pc-cab .n { font-size: 10px; font-weight: 800; color: #a85a00; background: var(--lc); border-radius: 99px; padding: 2px 8px; white-space: nowrap; }
.pc ul { list-style: none; margin: 0; padding: 0; }
.pc li { display: grid; grid-template-columns: 34px 1fr auto; gap: 8px; align-items: center; font-size: 10.5px; padding: 4px 0; border-top: 1px dashed var(--li); }
.pc li em { font-style: normal; font-weight: 800; color: var(--ve); }

.fim { margin-top: 22px; padding: 10px 14px; border-radius: 10px; background: var(--vc); font-size: 10.5px; color: var(--ve); }
.rodape-doc { margin: 18px 40px 0; }
.vazio { text-align: center; padding: 26px; border: 1px dashed var(--li); border-radius: 12px; color: var(--t2); }

@media print {
  body { background: #fff; }
  .folha { padding: 0; }
  .tb { margin: 0; padding: 16px 20px; border-radius: 10px 10px 0 0; gap: 14px; }
  .tb-logos img { height: 44px; } .tb-logos img.crede { height: 34px; }
  .tb-dir { font-size: 9px; } .tb-dir b { font-size: 10px; }
  .tb-onda { border-radius: 0 0 4px 4px; }
  .corpo { padding: 0 2px; }
  .rodape-doc { margin: 18px 2px 0; }
}
@media (max-width: 680px) {
  .tb { flex-direction: column; align-items: flex-start; padding: 18px 18px; } .tb-dir { margin: 0; text-align: left; }
  .corpo { padding: 0 16px; } .rodape-doc { margin: 18px 16px 0; }
  .kpis, .profs { grid-template-columns: 1fr 1fr; } .profs { grid-template-columns: 1fr; }
  .pt th:nth-child(4), .pt td:nth-child(4) { display: none; }
}
</style>
</head>
<body>
<div class="botoes"><button onclick="window.print()">Imprimir ou salvar em PDF</button><a href="nota_conceitual.php?aba=pendencias&amp;bimestre=<?= $bim ?>">Voltar ao painel</a></div>
<main class="folha">
    <header class="tb">
        <div class="tb-logos">
            <img src="../<?= e($ESCOLA['logo_branca']) ?>" alt="<?= e($ESCOLA['nome']) ?>">
            <i></i>
            <img class="crede" src="../logo_crede.php?v=4" alt="CREDE 12">
        </div>
        <div class="tb-dir">
            <b><?= e($ESCOLA['nome_oficial']) ?></b>
            <?= e($ESCOLA['endereco']) ?> · <?= e($ESCOLA['cidade']) ?><br>
            <?= e(implode(' · ', array_filter([$ESCOLA['telefone'] ?? '', $ESCOLA['email'] ?? '', !empty($ESCOLA['instagram']) ? '@' . $ESCOLA['instagram'] : '']))) ?>
        </div>
    </header>
    <div class="tb-onda"></div>

    <div class="corpo">
        <div class="tit">
            <div>
                <small>Relatório · Nota conceitual</small>
                <h1>Pendências de lançamento</h1>
                <p>Situação em <?= date('d/m/Y') ?> às <?= date('H\hi') ?>. Confira se o seu nome aparece abaixo e conclua o lançamento no sistema.</p>
            </div>
            <div class="bim"><b><?= $bim ?>º</b><span>bimestre <?= ANO_VER ?></span></div>
        </div>

        <div class="kpis">
            <div><small>Turmas completas</small><b><?= $completas ?>/<?= $tot_turmas ?></b></div>
            <div class="al"><small>Professores com pendência</small><b><?= count($por_prof) ?></b></div>
            <div class="al"><small>Disciplinas pendentes</small><b><?= $tot_itens ?></b></div>
            <div class="rd"><small>Ainda não começaram</small><b><?= $nao_comecou ?></b></div>
        </div>
        <div class="leg"><strong>Legenda:</strong>
            <span><span class="tg nc">Não começou</span> nenhum aluno avaliado</span>
            <span><span class="tg fa">Faltam N alunos</span> lançamento incompleto</span>
            <span><span class="tg ok">Completa</span> tudo lançado</span>
        </div>

        <?php if (!$pend): ?>
            <div class="vazio" style="margin-top:20px">Nenhuma turma ativa em <?= ANO_VER ?>.</div>
        <?php else: ?>
        <div class="sec"><h2>Pendências por turma</h2><span>em ordem de série e turma</span></div>
        <?php foreach ($series as $s => $lista): ?>
            <div class="serie"><?= $s ?>º ano</div>
            <?php foreach ($lista as $t): $n = count($t['itens']); $cl = !$t['disciplinas'] ? 'sp' : ($n ? '' : 'ok'); ?>
            <section class="turma <?= $cl ?>">
                <div class="turma-cab">
                    <span class="sel"><small><?= e($t['turma']['serie']) ?>º</small><b><?= e($t['turma']['letra']) ?></b></span>
                    <div><h3><?= e(turma_nome($t['turma'])) ?></h3>
                        <?php if ($n): ?><p><?= $t['alunos'] ?> alunos · <?= $t['completas'] ?> de <?= $t['disciplinas'] ?> disciplinas completas</p><?php endif; ?></div>
                    <span class="st"><?php if ($cl === 'sp'): ?><span class="tg sp">Sem professores atribuídos</span>
                        <?php elseif ($cl === 'ok'): ?><span class="tg ok">Completa · <?= $t['disciplinas'] ?> disciplina<?= $t['disciplinas'] > 1 ? 's' : '' ?></span>
                        <?php else: ?><span class="tg fa"><?= $n ?> pendência<?= $n > 1 ? 's' : '' ?></span><?php endif; ?></span>
                </div>
                <?php if ($n): ?>
                <table class="pt">
                    <thead><tr><th style="width:27%">Professor(a)</th><th style="width:26%">Disciplina</th><th style="width:17%">Situação</th><th>Alunos que faltam</th></tr></thead>
                    <tbody>
                    <?php foreach ($t['itens'] as $i): ?>
                        <tr>
                            <td class="pf"><?= e(implode(', ', $i['professores']) ?: '(sem professor)') ?></td>
                            <td><?= e($i['disciplina']) ?></td>
                            <td><span class="tg <?= $i['comecou'] ? 'fa' : 'nc' ?>"><?= e(nc_pend_rotulo($i)) ?></span></td>
                            <td class="al"><?= $i['comecou'] ? implode('', array_map(fn($x) => '<span class="ali">' . e($x) . '</span>', $i['nomes'])) : 'Todos os ' . $t['alunos'] . ' alunos' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </section>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <div class="sec"><h2>Resumo por professor</h2><span>em ordem alfabética</span></div>
        <?php if (!$por_prof): ?>
            <div class="vazio">Nenhum professor com pendência neste bimestre.</div>
        <?php else: ?>
        <div class="profs">
            <?php foreach ($por_prof as $p => $lst): ?>
            <div class="pc">
                <div class="pc-cab"><span class="av"><?= e(mb_strtoupper(mb_substr($p, 0, 1))) ?></span><b><?= e($p) ?></b><span class="n"><?= count($lst) ?> pendência<?= count($lst) > 1 ? 's' : '' ?></span></div>
                <ul>
                    <?php foreach ($lst as $x): ?>
                    <li><em><?= e(preg_replace('/ Ano /u', ' ', preg_replace('/ ·.*$/u', '', $x['turma']))) ?></em><span><?= e($x['disciplina']) ?></span><span class="tg <?= $x['comecou'] ? 'fa' : 'nc' ?>"><?= e(nc_pend_rotulo($x)) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <div class="fim">Para conferir ou lançar as notas, acesse <strong>Painel › Nota conceitual</strong>. Este relatório é gerado automaticamente a partir dos lançamentos feitos no sistema.</div>
    </div>
    <footer class="rodape-doc"><?= e(impresso_por()) ?> · Sistema escolar <?= e($ESCOLA['nome']) ?></footer>
</main>
</body>
</html>
