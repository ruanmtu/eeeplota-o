<?php
/* v153 · Média conceitual da turma para imprimir/salvar em PDF: A4 retrato, cabeçalho oficial (igual ao da seleção),
   cada aluno numa linha só: nº, nome completo, média conceitual em destaque e as notas de cada disciplina */
require __DIR__ . '/../includes/app.php';
exigir('nota_conceitual');

$per = periodo_atual();
$bim = (int)($_GET['bimestre'] ?? 0);
if ($bim < 1 || $bim > 4) $bim = (int)($per['bimestre'] ?? 0) ?: max(1, min(4, (int)(($per['proximo'] ?? 5) - 1)));
$turma_id = (int)($_GET['turma'] ?? 0);
$turma = null;
foreach (nc_turmas() as $t) if ((int)$t['id'] === $turma_id) $turma = $t;
if (!$turma) { http_response_code(404); exit('Turma não encontrada ou sem acesso.'); }

$sit = nc_situacao($turma_id, $bim);
$disc = $sit['disciplinas'];
$nd = count($disc);
$mt = array_filter($sit['medias'], fn($v) => $v !== null);
$media_turma = $mt ? array_sum($mt) / count($mt) : null;
$abaixo = count(array_filter($mt, fn($v) => $v < 6));
registrar_log('impressao', 'Média conceitual · ' . turma_nome($turma) . ' · ' . $bim . 'º bimestre');

/* larguras (mm) para caber em A4 retrato (183 mm úteis): nº, nome, média e as disciplinas dividem o resto */
$w_num = 7; $w_med = 19;
$w_disc = $nd ? max(6.4, min(11, (183 - $w_num - $w_med - 66) / $nd)) : 0;
$w_nome = 183 - $w_num - $w_med - $w_disc * $nd;
$fs = $nd > 12 ? 8 : 8.5;   // fonte das notas

$curso = (string)($turma['curso'] ?? '');
$cs = mb_strtoupper(strtr($curso, ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ç'=>'C']));
$cor = str_contains($cs, 'INFORMATICA') ? '#fc4e4e' : (str_contains($cs, 'ADMINISTRA') ? '#5aa9ff' : (str_contains($cs, 'ENFERMAGEM') ? '#4fd16b' : (str_contains($cs, 'INTELIGENCIA') ? '#b48cff' : '#ffd84d')));
?>
<!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="../assets/img/favicon.png" type="image/png">
<title>Média conceitual · <?= e(turma_nome($turma)) ?> · <?= $bim ?>º bimestre <?= ANO_VER ?></title>
<style>
@page { size: A4 portrait; margin: 8mm 12mm 11mm 13mm; }
* { box-sizing: border-box; }
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { margin: 0; background: #525659; font-family: Arial, "Liberation Sans", Helvetica, sans-serif; color: #000; }
.folha { width: 210mm; min-height: 297mm; margin: 18px auto; padding: 8mm 12mm 11mm 13mm; background: #fff; box-shadow: 0 4px 18px rgba(0,0,0,.45); }
.botoes { text-align: center; padding: 16px 0 0; }
.botoes button, .botoes a { font: 700 14px Arial, sans-serif; padding: 10px 18px; border-radius: 8px; border: 0; background: #fff; color: #111; cursor: pointer; text-decoration: none; margin: 0 4px; display: inline-block; }
.botoes button { background: #13692a; color: #fff; }
/* cabeçalho oficial (mesmo modelo dos documentos da seleção) */
.cab-of { text-align: center; font-size: 10pt; line-height: 1.15; margin-bottom: 10pt; }
.cab-of img { height: 15mm; width: auto; display: block; margin: 0 auto 6pt; }
.cab-of p { margin: 0; } .cab-of u { text-underline-offset: 1px; }
.faixa { background: #bebebe; text-align: center; height: 20pt; line-height: 20pt; margin: 0; }
.faixa span { font-size: 15pt; font-weight: 700; }
.subtitulo { text-align: center; margin: 9pt 0 0; line-height: 1; }
.subtitulo span { font-size: 13pt; font-weight: 700; padding: 1pt 3pt; background: <?= $cor ?>; }
.info { display: flex; justify-content: center; gap: 18pt; margin: 8pt 0 9pt; font-size: 9.5pt; }
.info b { font-size: 10.5pt; }
/* tabela */
table.q { width: 100%; border-collapse: collapse; table-layout: fixed; }
table.q th, table.q td { border: .5pt solid #000; }
table.q thead { display: table-header-group; }
table.q tr { break-inside: avoid; page-break-inside: avoid; }
table.q th { font: 700 8pt/1.1 Arial, sans-serif; text-align: center; vertical-align: bottom; padding: 2pt 1pt; background: #e6e6e6; }
table.q th.al { text-align: left; vertical-align: middle; padding-left: 4pt; font-size: 9pt; }
table.q th.nn { vertical-align: middle; }
table.q th.md { background: #bdbdbd; font-size: 7.5pt; vertical-align: middle; letter-spacing: -.01em; }
table.q th.dc { height: 31mm; padding: 2pt 0; }
table.q th.dc span { writing-mode: vertical-rl; transform: rotate(180deg); display: inline-block; max-height: 30mm; text-align: left; font-size: 7.5pt; line-height: 1.05; white-space: normal; }
table.q td { font: <?= $fs ?>pt/1.1 Arial, sans-serif; height: 13.6pt; padding: 0 1.5pt; text-align: center; font-variant-numeric: tabular-nums; white-space: nowrap; }
table.q td.n { font-size: 8pt; color: #333; }
table.q td.nome { text-align: left; padding-left: 4pt; white-space: normal; line-height: 1.05; font-size: 9pt; }
table.q td.md { background: #d9d9d9; font-weight: 700; font-size: 10.5pt; }
table.q td.baixo { color: #c00000; font-weight: 700; }
table.q td.md.baixo { color: #c00000; }
table.q tbody tr:nth-child(even) td:not(.md) { background: #f4f4f4; }
.leg { font-size: 8pt; margin: 6pt 0 0; color: #222; }
.local { text-align: right; font-size: 10pt; margin: 14pt 0 0; }
.rod { margin-top: 10pt; padding-top: 4pt; border-top: .5pt solid #999; font-size: 7.5pt; color: #555; text-align: center; }
.vazio { text-align: center; font-size: 11pt; margin: 30pt 0; }
@media print { body { background: #fff; } .botoes { display: none; } .folha { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; } }
@media screen and (max-width: 840px) { .folha { width: auto; margin: 8px; padding: 5mm; overflow-x: auto; } }
</style>
</head>
<body>
<div class="botoes"><button onclick="window.print()">Imprimir ou salvar em PDF</button><a href="nota_conceitual.php?aba=ver&amp;turma=<?= $turma_id ?>&amp;bimestre=<?= $bim ?>">Voltar ao painel</a></div>
<main class="folha">
    <?= doc_oficial_cabecalho() ?>
    <h1 class="faixa"><span>MÉDIA CONCEITUAL · <?= $bim ?>º BIMESTRE <?= ANO_VER ?></span></h1>
    <p class="subtitulo"><span><?= e(mb_strtoupper($turma['serie'] . 'º ANO ' . $turma['letra'] . ($curso !== '' ? ' – ' . $curso : ''))) ?></span></p>

    <?php if (!$sit['fechada']): ?>
        <p class="vazio">A média conceitual desta turma ainda não está completa: <?= count($sit['pendentes']) ?> disciplina(s) com lançamento pendente.<br>Veja em Painel › Nota conceitual › Pendências.</p>
    <?php else: ?>
    <div class="info"><span>Alunos: <b><?= count($sit['alunos']) ?></b></span><span>Disciplinas: <b><?= $nd ?></b></span><span>Média da turma: <b><?= nc_num($media_turma) ?></b></span><span>Média abaixo de 6,0: <b><?= $abaixo ?></b></span></div>
    <table class="q">
        <colgroup><col style="width:<?= $w_num ?>mm"><col style="width:<?= round($w_nome, 1) ?>mm"><col style="width:<?= $w_med ?>mm"><?php foreach ($disc as $d): ?><col style="width:<?= round($w_disc, 2) ?>mm"><?php endforeach; ?></colgroup>
        <thead><tr><th class="nn">Nº</th><th class="al">ALUNO(A)</th><th class="md">MÉDIA<br>CONCEITUAL</th>
            <?php foreach ($disc as $d): ?><th class="dc"><span><?= e($d['nome']) ?></span></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($sit['alunos'] as $k => $a): $m = $sit['medias'][(int)$a['id']]; ?>
            <tr><td class="n"><?= str_pad((string)($k + 1), 2, '0', STR_PAD_LEFT) ?></td>
                <td class="nome"><?= e(nome_proprio($a['nome'])) ?></td>
                <td class="md<?= $m !== null && $m < 6 ? ' baixo' : '' ?>"><?= nc_num($m) ?></td>
                <?php foreach ($disc as $d): $v = (float)$sit['notas'][(int)$a['id']][$d['id']]['total']; ?><td<?= $v < 6 ? ' class="baixo"' : '' ?>><?= nc_num($v) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="leg">Média conceitual = média das notas conceituais de todas as disciplinas da turma no bimestre. Em vermelho: notas abaixo de 6,0.</p>
    <?php endif; ?>
    <p class="local"><?= e(doc_oficial_dados()['cidade']) ?>, <?= e(data_extenso_doc()) ?>.</p>
    <p class="rod"><?= e(impresso_por()) ?> · Sistema escolar <?= e($ESCOLA['nome']) ?></p>
</main>
</body>
</html>
