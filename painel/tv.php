<?php
/* v107 · Painel da TV (sala dos professores)
 * Tela cheia, feita para ficar aberta num notebook ligado à TV: mostra em tempo real
 * as ocorrências, as faltas e as liberações (autorizações) de hoje.
 * Atualiza sozinha a cada 30 segundos, sem recarregar a página (e isso mantém a sessão ativa). */
require __DIR__ . '/../includes/app.php';

$json = isset($_GET['dados']);
if ($json && !usuario()) { http_response_code(401); header('Content-Type: application/json'); exit('{"sair":1}'); }
exigir('tv');   // v108: permissão própria (Usuários › Perfis e permissões, ou liberação individual na ficha do usuário)
if ($json && !pode('tv')) { http_response_code(401); exit; }
/* quem tem o Painel da TV vê as três listas (é uma tela coletiva, definida pela gestão) */
$ver_oc = $ver_fa = $ver_li = true;

function tv_turma(array $r): string { return !empty($r['serie']) ? $r['serie'] . 'º ' . $r['letra'] . (!empty($r['curso']) ? ' · ' . $r['curso'] : '') : 'Sem turma'; }
function tv_nome(string $n): string { $p = preg_split('/\s+/', nome_proprio($n)); return count($p) > 2 ? $p[0] . ' ' . end($p) : implode(' ', $p); }

/** Tudo o que a TV mostra, já pronto (nomes curtos, sem descrição das ocorrências) */
function tv_dados(bool $oc, bool $fa, bool $li): array
{
    $hoje = date('Y-m-d');
    $tj = 'LEFT JOIN turmas t ON t.id = a.turma_id LEFT JOIN cursos c ON c.id = t.curso_id';
    $r = ['hoje' => $hoje, 'agora' => date('H:i:s'), 'oc' => null, 'fa' => null, 'li' => null];
    if ($oc) {
        $r['oc'] = [];
        foreach (q_todos("SELECT o.id, o.hora, o.categoria, o.gravidade, o.tipo, o.local, a.nome, t.serie, t.letra, c.nome AS curso FROM ocorrencias o JOIN alunos a ON a.id = o.aluno_id $tj
                          WHERE o.data_ocorrencia = ? ORDER BY o.hora DESC, o.id DESC LIMIT 80", [$hoje]) as $o) {
            [$rot, , $ic] = CATEGORIAS_OCORRENCIA[$o['categoria']] ?? CATEGORIAS_OCORRENCIA['outro'];
            $r['oc'][] = ['id' => (int)$o['id'], 'h' => $o['hora'] ? substr($o['hora'], 0, 5) : '', 'n' => tv_nome($o['nome']), 't' => tv_turma($o),
                          'c' => $o['tipo'] === 'elogio' ? 'Elogio' : $rot, 'i' => $o['tipo'] === 'elogio' ? 'star-fill' : $ic, 'g' => $o['tipo'] === 'elogio' ? 'elogio' : $o['gravidade'], 'l' => (string)$o['local']];
        }
    }
    if ($fa) {
        $turmas = [];
        foreach (q_todos("SELECT f.id, f.justificada, a.nome, a.turma_id, t.serie, t.letra, c.nome AS curso FROM faltas f JOIN alunos a ON a.id = f.aluno_id $tj
                          WHERE f.data_falta = ? ORDER BY t.serie, t.letra, a.nome", [$hoje]) as $f) {
            $k = (int)$f['turma_id'];
            $turmas[$k] ??= ['t' => tv_turma($f), 'n' => 0, 'al' => []];
            $turmas[$k]['n']++; $turmas[$k]['al'][] = tv_nome($f['nome']) . ($f['justificada'] ? ' ✓' : '');
        }
        $r['fa'] = ['total' => array_sum(array_column($turmas, 'n')), 'turmas' => array_values($turmas),
                    'chamadas' => (int)q_valor('SELECT COUNT(DISTINCT turma_id) FROM chamadas_aula WHERE data = ?', [$hoje]),
                    'n_turmas' => (int)q_valor('SELECT COUNT(*) FROM turmas WHERE ativo = 1 AND ano_letivo = ?', [(int)ANO_VER])];
    }
    if ($li) {
        $r['li'] = [];
        foreach (autorizacoes_lista('s.data_hora BETWEEN ? AND ?', [$hoje . ' 00:00:00', $hoje . ' 23:59:59'], 120) as $s) {
            $tp = $s['tipo'] ?: 'saida';
            $r['li'][] = ['id' => (int)$s['id'], 'h' => substr((string)$s['data_hora'], 11, 5), 'n' => tv_nome($s['nome']), 't' => tv_turma($s), 'k' => $tp,
                          'r' => TIPOS_AUTORIZACAO[$tp][0] ?? 'Autorização', 'i' => TIPOS_AUTORIZACAO[$tp][1] ?? 'patch-check',
                          'm' => $tp === 'saida' ? (string)$s['motivo'] : (trim(($s['titulo'] ?: '') . ($s['local'] ? ' · ' . $s['local'] : ''), ' ·') ?: (string)$s['motivo']),
                          'p' => (string)($s['autorizado_nome'] ?? '')];
        }
    }
    return $r;
}

if ($json) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    try { echo json_encode(tv_dados($ver_oc, $ver_fa, $ver_li), JSON_UNESCAPED_UNICODE); }
    catch (Throwable $e) { http_response_code(500); echo '{"erro":1}'; }
    exit;
}
$ini = tv_dados($ver_oc, $ver_fa, $ver_li);
$logo = $GLOBALS['ESCOLA']['logo_branca'] ?? 'assets/img/logo-branca.png';
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Painel da TV · <?= e($GLOBALS['ESCOLA']['nome_curto'] ?? 'EEEP') ?></title>
<link href="<?= RAIZ ?>assets/css/fontes.css?v=3" rel="stylesheet">
<link href="<?= RAIZ ?>assets/vendor/icons/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root { --verde: #0b4a20; --verde2: #13692a; --ouro: #ffd36b; --laranja: #f07c12; --vermelho: #e5484d; --txt: #eaf5ee; --suave: #a8c7b2; --card: rgba(255,255,255,.07); --borda: rgba(255,255,255,.12); }
* { box-sizing: border-box; margin: 0; }
html, body { height: 100%; }
body { font-family: "Plus Jakarta Sans", system-ui, sans-serif; color: var(--txt); background: radial-gradient(90% 70% at 100% 0, #13692a55, transparent 60%), radial-gradient(70% 60% at 0 100%, #f07c1222, transparent 60%), linear-gradient(160deg, #062a14, #041d0e); overflow: hidden; font-size: clamp(13px, 1.05vw, 26px); }
body.ocioso { cursor: none; }
.tv { height: 100vh; display: grid; grid-template-rows: auto auto minmax(0, 1fr); gap: 1.4vh; padding: 2vh 1.6vw; }
header { display: flex; align-items: center; gap: 1.4vw; }
header img { height: 6.4vh; }
header h1 { font-family: "Bricolage Grotesque", sans-serif; font-weight: 800; font-size: 2.3em; letter-spacing: -.02em; line-height: 1; }
header h1 small { display: block; font-family: inherit; font-weight: 600; font-size: .42em; letter-spacing: .14em; text-transform: uppercase; color: var(--ouro); margin-bottom: .35em; }
.relogio { margin-left: auto; text-align: right; }
.relogio b { display: block; font-family: "Bricolage Grotesque", sans-serif; font-size: 3.2em; font-weight: 800; line-height: .95; letter-spacing: -.02em; }
.relogio span { color: var(--suave); font-size: .95em; }
.vivo { display: inline-flex; align-items: center; gap: .45em; padding: .35em .8em; border-radius: 99px; background: var(--card); border: 1px solid var(--borda); font-size: .8em; color: var(--suave); }
.vivo i { width: .6em; height: .6em; border-radius: 50%; background: #3ddc58; box-shadow: 0 0 0 0 #3ddc58aa; animation: pulso 2s infinite; }
.vivo.erro i { background: var(--vermelho); animation: none; }
@keyframes pulso { 70% { box-shadow: 0 0 0 .6em transparent; } }
.btn-tela { background: var(--card); border: 1px solid var(--borda); color: var(--txt); border-radius: 12px; padding: .45em .7em; font-size: .9em; cursor: pointer; }
.kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1vw; }
.kpi { display: flex; align-items: center; gap: .9em; padding: 1.4vh 1.2vw; border-radius: 18px; background: var(--card); border: 1px solid var(--borda); }
.kpi > i { width: 2.6em; height: 2.6em; border-radius: 14px; display: grid; place-items: center; font-size: 1.25em; flex: none; }
.kpi b { display: block; font-family: "Bricolage Grotesque", sans-serif; font-size: 2.5em; font-weight: 800; line-height: 1; }
.kpi span { color: var(--suave); font-size: .9em; }
.k-oc > i { background: #e5484d33; color: #ff8a8d; } .k-fa > i { background: #f07c1233; color: #ffb36b; } .k-sa > i { background: #3ddc5833; color: #7be38f; } .k-in > i { background: #6b9bff33; color: #9fbcff; }
.colunas { display: grid; grid-template-columns: 1.1fr 1fr 1.1fr; gap: 1vw; min-height: 0; }
.col { display: flex; flex-direction: column; min-height: 0; border-radius: 20px; background: var(--card); border: 1px solid var(--borda); overflow: hidden; }
.col h2 { display: flex; align-items: center; gap: .55em; padding: 1.4vh 1.1vw; font-size: 1.15em; font-weight: 800; border-bottom: 1px solid var(--borda); background: rgba(0,0,0,.12); }
.col h2 em { margin-left: auto; font-style: normal; font-size: .85em; padding: .15em .7em; border-radius: 99px; background: rgba(255,255,255,.1); }
.rolo { flex: 1; min-height: 0; overflow: hidden; position: relative; -webkit-mask-image: linear-gradient(#000 92%, transparent); mask-image: linear-gradient(#000 92%, transparent); }
.lista { display: flex; flex-direction: column; gap: .9vh; padding: 1.2vh .9vw 3vh; will-change: transform; }
.item { display: grid; grid-template-columns: auto 1fr; gap: .2em .8em; align-items: center; padding: 1vh .9vw; border-radius: 14px; background: rgba(255,255,255,.05); border-left: 4px solid var(--c, #8fb09a); }
.item.novo { animation: novo 2.4s ease-out; }
@keyframes novo { 0% { background: rgba(255,211,107,.35); transform: scale(1.02); } 100% { background: rgba(255,255,255,.05); } }
.item .hr { grid-row: span 2; font-family: "Bricolage Grotesque", sans-serif; font-weight: 800; font-size: 1.15em; color: var(--ouro); min-width: 3.2em; }
.item .nm { font-weight: 800; font-size: 1.08em; line-height: 1.15; }
.item .nm small { font-weight: 500; color: var(--suave); margin-left: .4em; font-size: .82em; }
.item .ds { display: flex; align-items: center; gap: .45em; color: #d5e8db; font-size: .92em; line-height: 1.2; }
.g-leve { --c: #f2c94c; } .g-media { --c: #f07c12; } .g-grave { --c: #e5484d; } .g-elogio { --c: #3ddc58; }
.t-saida { --c: #3ddc58; } .t-outra { --c: #6b9bff; } .t-tablet { --c: #b38cff; }
.turma { padding: 1vh .9vw; border-radius: 14px; background: rgba(255,255,255,.05); }
.turma header { display: flex; align-items: center; gap: .6em; margin-bottom: .5vh; }
.turma header b { font-weight: 800; }
.turma header em { margin-left: auto; font-style: normal; font-family: "Bricolage Grotesque", sans-serif; font-weight: 800; color: #ffb36b; font-size: 1.2em; }
.turma p { color: #d5e8db; font-size: .9em; line-height: 1.45; }
.vazio { margin: auto; text-align: center; color: var(--suave); padding: 3vh 1vw; }
.vazio i { display: block; font-size: 2.6em; margin-bottom: .3em; opacity: .7; }
.aviso { position: fixed; inset: 0; display: none; place-items: center; background: #041d0ef2; z-index: 9; text-align: center; font-size: 1.3em; }
.aviso.on { display: grid; }
.aviso a { color: var(--ouro); }
</style>
</head>
<body>
<div class="tv">
    <header>
        <img src="<?= RAIZ . e($logo) ?>" alt="">
        <h1><small>Sala dos professores · ao vivo</small>Painel do dia</h1>
        <span class="vivo" id="vivo"><i></i><span>Atualizado agora</span></span>
        <div class="relogio"><b id="hora">--:--</b><span id="data"></span></div>
        <button class="btn-tela" id="cheia" title="Tela cheia (F11)"><i class="bi bi-arrows-fullscreen"></i></button>
    </header>
    <section class="kpis">
        <?php if ($ver_oc): ?><div class="kpi k-oc"><i class="bi bi-shield-exclamation"></i><div><b id="kOc">0</b><span>Ocorrências hoje</span></div></div><?php endif; ?>
        <?php if ($ver_fa): ?><div class="kpi k-fa"><i class="bi bi-person-x"></i><div><b id="kFa">0</b><span id="kFaTx">Faltas hoje</span></div></div><?php endif; ?>
        <?php if ($ver_li): ?><div class="kpi k-sa"><i class="bi bi-box-arrow-right"></i><div><b id="kSa">0</b><span>Saídas da escola</span></div></div>
        <div class="kpi k-in"><i class="bi bi-door-open"></i><div><b id="kIn">0</b><span>Autorizações internas e tablet</span></div></div><?php endif; ?>
    </section>
    <section class="colunas" style="grid-template-columns:<?= implode(' ', array_filter([$ver_oc ? '1.1fr' : '', $ver_fa ? '1fr' : '', $ver_li ? '1.1fr' : ''])) ?>">
        <?php if ($ver_oc): ?><div class="col"><h2><i class="bi bi-shield-exclamation"></i>Ocorrências de hoje<em id="cOc">0</em></h2><div class="rolo"><div class="lista" id="lOc"></div></div></div><?php endif; ?>
        <?php if ($ver_fa): ?><div class="col"><h2><i class="bi bi-calendar2-x"></i>Faltas de hoje<em id="cFa">0</em></h2><div class="rolo"><div class="lista" id="lFa"></div></div></div><?php endif; ?>
        <?php if ($ver_li): ?><div class="col"><h2><i class="bi bi-patch-check"></i>Liberações de hoje<em id="cLi">0</em></h2><div class="rolo"><div class="lista" id="lLi"></div></div></div><?php endif; ?>
    </section>
</div>
<div class="aviso" id="aviso"><div><i class="bi bi-lock" style="font-size:2em"></i><p>A sessão expirou.</p><p><a href="<?= RAIZ ?>login.php">Entrar de novo</a> e voltar para o Painel da TV.</p></div></div>
<script>
const INI = <?= json_encode($ini, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
const $ = id => document.getElementById(id);
const esc = s => String(s ?? "").replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
const vistos = { oc: null, li: null };
let ultimo = Date.now();

function relogio() {
  const d = new Date();
  $("hora").textContent = d.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" });
  const t = d.toLocaleDateString("pt-BR", { weekday: "long", day: "numeric", month: "long" });
  $("data").textContent = t.charAt(0).toUpperCase() + t.slice(1);
  const s = Math.round((Date.now() - ultimo) / 1000);
  const v = $("vivo"); if (!v.classList.contains("erro")) v.querySelector("span").textContent = s < 10 ? "Atualizado agora" : "Atualizado há " + (s < 60 ? s + " s" : Math.floor(s / 60) + " min");
}
function vazio(ic, tx) { return `<div class="vazio"><i class="bi bi-${ic}"></i>${tx}</div>`; }
function novos(chave, itens) {   // destaca o que chegou desde a última atualização
  const ids = new Set(itens.map(x => x.id)), antes = vistos[chave];
  vistos[chave] = ids; return antes ? id => !antes.has(id) : () => false;
}
function desenhar(d) {
  if (d.oc && $("lOc")) {
    const n = novos("oc", d.oc);
    $("kOc").textContent = $("cOc").textContent = d.oc.length;
    $("lOc").innerHTML = d.oc.length ? d.oc.map(o => `<div class="item g-${o.g}${n(o.id) ? " novo" : ""}"><span class="hr">${esc(o.h || "—")}</span>
      <span class="nm">${esc(o.n)}<small>${esc(o.t)}</small></span><span class="ds"><i class="bi bi-${esc(o.i)}"></i>${esc(o.c)}${o.l ? " · " + esc(o.l) : ""}</span></div>`).join("")
      : vazio("emoji-smile", "Nenhuma ocorrência hoje");
  }
  if (d.fa && $("lFa")) {
    $("kFa").textContent = $("cFa").textContent = d.fa.total;
    $("kFaTx").textContent = "Faltas hoje" + (d.fa.n_turmas ? " · chamada em " + d.fa.chamadas + "/" + d.fa.n_turmas + " turmas" : "");
    $("lFa").innerHTML = d.fa.turmas.length ? d.fa.turmas.map(t => `<div class="turma"><header><i class="bi bi-people"></i><b>${esc(t.t)}</b><em>${t.n}</em></header><p>${t.al.map(esc).join(" · ")}</p></div>`).join("")
      : vazio("calendar-check", "Nenhuma falta lançada hoje");
  }
  if (d.li && $("lLi")) {
    const n = novos("li", d.li);
    $("kSa").textContent = d.li.filter(x => x.k === "saida").length;
    $("kIn").textContent = d.li.filter(x => x.k !== "saida").length;
    $("cLi").textContent = d.li.length;
    $("lLi").innerHTML = d.li.length ? d.li.map(s => `<div class="item t-${esc(s.k)}${n(s.id) ? " novo" : ""}"><span class="hr">${esc(s.h)}</span>
      <span class="nm">${esc(s.n)}<small>${esc(s.t)}</small></span><span class="ds"><i class="bi bi-${esc(s.i)}"></i>${esc(s.r)}${s.m ? " · " + esc(s.m) : ""}</span></div>`).join("")
      : vazio("door-closed", "Nenhuma liberação hoje");
  }
}
async function atualizar() {
  try {
    const r = await fetch("tv.php?dados=1", { cache: "no-store", credentials: "same-origin" });
    if (r.status === 401 || r.redirected) { $("aviso").classList.add("on"); return; }
    const d = await r.json(); if (d.erro) throw 0;
    desenhar(d); ultimo = Date.now(); $("vivo").classList.remove("erro");
    if (d.hoje !== INI.hoje) location.reload();   // virou o dia
  } catch (e) { const v = $("vivo"); v.classList.add("erro"); v.querySelector("span").textContent = "Sem conexão: tentando de novo"; }
}
/* rolagem automática e lenta das listas que não cabem na tela */
const rolos = [...document.querySelectorAll(".rolo")].map(el => ({ el, y: 0, pausa: 160 }));
function rolar() {
  for (const r of rolos) {
    const l = r.el.firstElementChild, max = l.scrollHeight - r.el.clientHeight;
    if (max <= 4) { r.y = 0; l.style.transform = ""; continue; }
    if (r.pausa > 0) { r.pausa--; continue; }
    r.y += 0.45;
    if (r.y >= max) { r.y = max; r.pausa = 180; setTimeout(() => { r.y = 0; r.pausa = 160; }, 3000); }
    l.style.transform = `translateY(${-r.y}px)`;
  }
  requestAnimationFrame(rolar);
}
$("cheia").onclick = () => document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen();
let ocio; document.addEventListener("mousemove", () => { document.body.classList.remove("ocioso"); clearTimeout(ocio); ocio = setTimeout(() => document.body.classList.add("ocioso"), 3000); });
/* impede a tela do notebook de apagar enquanto o painel está aberto (quando o navegador permite) */
async function acordado() { try { await navigator.wakeLock?.request("screen"); } catch (e) {} }
document.addEventListener("visibilitychange", () => { if (document.visibilityState === "visible") acordado(); });
desenhar(INI); relogio(); acordado(); requestAnimationFrame(rolar);
setInterval(relogio, 1000); setInterval(atualizar, 30000);
</script>
</body>
</html>
