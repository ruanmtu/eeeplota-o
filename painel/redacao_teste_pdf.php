<?php
/* v163 · Exporta em PDF (imprimir › salvar como PDF) o último teste da correção de redação: A4 retrato, cabeçalho oficial */
require __DIR__ . '/../includes/app.php';
exigir('ia.config');
$t = json_decode((string)config_ler('redacao_teste_u' . uid(), ''), true) ?: null;   // v164: último teste guardado
if (!$t || ($t['estado'] ?? '') !== 'ok') $t = null;
if (!$t) { http_response_code(404); exit('Nenhum teste para exportar. Volte, faça um teste de correção e clique em Exportar PDF.'); }
$com_texto = !isset($_GET['sem_texto']);
$pal = count(preg_split('/\s+/u', trim($t['texto']), -1, PREG_SPLIT_NO_EMPTY));
$paragrafos = array_values(array_filter(array_map('trim', preg_split("/\n+/", str_replace("\r\n", "\n", $t['texto'])))));
registrar_log('impressao', 'PDF do teste da correção de redação');
?>
<!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="../assets/img/favicon.png" type="image/png">
<title>Correção de redação<?= $t['tema'] !== '' ? ' · ' . e(mb_strimwidth($t['tema'], 0, 60, '…')) : '' ?> · <?= e(date('d-m-Y', strtotime($t['quando']))) ?></title>
<style>
@page { size: A4 portrait; margin: 10mm 15mm 12mm 15mm; }
* { box-sizing: border-box; }
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { margin: 0; background: #525659; font-family: Arial, "Liberation Sans", Helvetica, sans-serif; color: #000; }
.folha { width: 210mm; min-height: 297mm; margin: 18px auto; padding: 10mm 15mm 12mm; background: #fff; box-shadow: 0 4px 18px rgba(0,0,0,.45); }
.botoes { text-align: center; padding: 16px 0 0; }
.botoes button, .botoes a { font: 700 14px Arial, sans-serif; padding: 10px 18px; border-radius: 8px; border: 0; background: #fff; color: #111; cursor: pointer; text-decoration: none; margin: 0 4px; display: inline-block; }
.botoes button { background: #13692a; color: #fff; }
.cab-of { text-align: center; font-size: 10pt; line-height: 1.15; margin-bottom: 10pt; }
.cab-of img { height: 15mm; width: auto; display: block; margin: 0 auto 6pt; }
.cab-of p { margin: 0; } .cab-of u { text-underline-offset: 1px; }
.faixa { background: #bebebe; text-align: center; height: 20pt; line-height: 20pt; margin: 0; }
.faixa span { font-size: 15pt; font-weight: 700; }
.tema { text-align: center; font-size: 12pt; font-weight: 700; margin: 9pt 0 0; }
.info { display: flex; justify-content: center; flex-wrap: wrap; gap: 4pt 16pt; margin: 6pt 0 10pt; font-size: 9pt; color: #333; }
h2.sec { font-size: 11pt; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1pt solid #000; padding-bottom: 2pt; margin: 12pt 0 6pt; break-after: avoid; }
.redacao { font: 11pt/1.55 "Times New Roman", Times, serif; text-align: justify; }
.redacao p { margin: 0 0 4pt; text-indent: 12mm; }
.correcao { font-size: 10.5pt; line-height: 1.45; }
.correcao p { margin: 0 0 5pt; }
.correcao h4 { font-size: 11.5pt; margin: 10pt 0 4pt; padding: 2pt 6pt; background: #e6e6e6; break-after: avoid; }
.correcao h4:first-child { margin-top: 0; }
.correcao ul, .correcao ol { margin: 0 0 6pt; padding-left: 16pt; }
.correcao li { margin: 2pt 0; break-inside: avoid; }
.correcao hr { border: 0; border-top: .5pt solid #999; margin: 8pt 0; }
.correcao code { font-family: inherit; background: #f0f0f0; padding: 0 2pt; }
.aviso { font-size: 8pt; color: #555; margin-top: 12pt; font-style: italic; }
.local { text-align: right; font-size: 10pt; margin: 14pt 0 0; }
.rod { margin-top: 10pt; padding-top: 4pt; border-top: .5pt solid #999; font-size: 7.5pt; color: #555; text-align: center; }
@media print { body { background: #fff; } .botoes { display: none; } .folha { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; } }
</style>
</head>
<body>
<div class="botoes">
    <button type="button" onclick="print()">Salvar em PDF / Imprimir</button>
    <a href="?<?= $com_texto ? 'sem_texto=1' : '' ?>"><?= $com_texto ? 'Tirar o texto da redação' : 'Incluir o texto da redação' ?></a>
    <a href="redacao_ia.php">Voltar</a>
</div>
<main class="folha">
    <?= doc_oficial_cabecalho() ?>
    <h1 class="faixa"><span>CORREÇÃO DE REDAÇÃO</span></h1>
    <?php if ($t['tema'] !== ''): ?><p class="tema">Tema: <?= e($t['tema']) ?></p><?php endif; ?>
    <div class="info">
        <span>Corrigida em <?= e(date('d/m/Y \à\s H:i', strtotime($t['quando']))) ?></span>
        <span><?= $pal ?> palavras</span>
        <span>Modelo de IA: <?= e($t['modelo']) ?></span>
    </div>
    <?php if ($com_texto): ?>
    <h2 class="sec">Redação</h2>
    <div class="redacao"><?php foreach ($paragrafos as $p): ?><p><?= e($p) ?></p><?php endforeach; ?></div>
    <?php endif; ?>
    <h2 class="sec">Correção</h2>
    <div class="correcao"><?= md_simples($t['resposta']) ?></div>
    <p class="aviso">Correção feita por inteligência artificial com as instruções de correção da escola. Pode conter erros: na dúvida, consulte o professor.</p>
    <p class="local"><?= e(doc_oficial_dados()['cidade']) ?>, <?= e(data_extenso_doc($t['quando'])) ?>.</p>
    <div class="rod"><?= e(impresso_por()) ?></div>
</main>
<script>addEventListener("load", () => { if (!location.search) setTimeout(() => print(), 400); });</script>
</body>
</html>
