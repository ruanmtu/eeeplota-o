<?php
/* v160 · Portal do aluno: correção de redação (um chat por aluno, guardado no banco) */
require __DIR__ . '/../includes/app.php';
$a = exigir_aluno();
$cfg = redacao_cfg();
$hist = redacao_historico((int)$a['id'], 120);
$restam = max(0, $cfg['cota'] - redacao_uso_hoje((int)$a['id']));
$pronto = $cfg['ativa'] && $cfg['chave'] !== '';
$quando = function (string $d): string {
    $t = strtotime($d);
    return date('Y-m-d', $t) === date('Y-m-d') ? 'hoje, ' . date('H:i', $t) : (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day')) ? 'ontem, ' . date('H:i', $t) : date('d/m/Y H:i', $t));
};
aluno_topo($a, 'Correção de redação', 'redacao');
?>
<div class="rd">
    <header class="rd-cab">
        <div>
            <h1><i class="bi bi-pencil-square"></i>Correção de redação</h1>
            <p>Cole a sua redação abaixo. A correção fica guardada aqui, e você pode tirar dúvidas sobre ela.</p>
        </div>
        <span class="rd-cota" id="rdCota" title="Correções que você ainda pode pedir hoje"><i class="bi bi-lightning-charge-fill"></i><b><?= $restam ?></b> de <?= $cfg['cota'] ?> hoje</span>
    </header>

    <div class="rd-chat" id="rdChat" aria-live="polite">
        <?php if (!$hist): ?>
        <div class="rd-vazio" id="rdVazio">
            <span class="al-ic"><i class="bi bi-journal-text"></i></span>
            <h2>Sua primeira correção</h2>
            <ol>
                <li>Escreva o <b>tema</b> da redação (opcional, mas ajuda muito).</li>
                <li>Cole o <b>texto completo</b>, com o título se tiver.</li>
                <li>Toque em <b>Corrigir</b> e espere alguns segundos.</li>
            </ol>
            <p>Depois, você pode perguntar sobre a correção aqui mesmo, como numa conversa.</p>
        </div>
        <?php endif; ?>
        <?php foreach ($hist as $m): $eu = $m['papel'] === 'aluno'; ?>
        <div class="rd-msg <?= $eu ? 'eu' : 'ia' ?><?= $m['situacao'] === 'erro' ? ' falhou' : '' ?>">
            <?php if (!$eu): ?><span class="rd-av"><i class="bi bi-stars"></i></span><?php endif; ?>
            <div class="rd-bolha">
                <?php if ($eu && $m['tema']): ?><span class="rd-tema"><i class="bi bi-bookmark-fill"></i><?= e($m['tema']) ?></span><?php endif; ?>
                <div class="rd-tx<?= $eu && mb_strlen($m['conteudo']) > 700 ? ' longo' : '' ?>"><?= $eu ? nl2br(e($m['conteudo'])) : md_simples($m['conteudo']) ?></div>
                <?php if ($eu && mb_strlen($m['conteudo']) > 700): ?><button type="button" class="rd-abrir">Ver texto completo</button><?php endif; ?>
                <span class="rd-hora"><?= e($quando((string)$m['criado_em'])) ?><?= $m['situacao'] === 'erro' ? ' · não corrigida' : '' ?></span>
            </div>
        </div>
        <?php if ($eu && in_array($m['situacao'], ['processando', 'continuar'], true)): ?>
        <div class="rd-msg ia" data-pendente="<?= (int)$m['id'] ?>"><span class="rd-av"><i class="bi bi-stars"></i></span><div class="rd-bolha"><div class="rd-pensando"><span></span><span></span><span></span><em>Corrigindo a sua redação… pode levar alguns minutos.</em></div></div></div>
        <?php elseif ($eu && $m['situacao'] === 'erro' && !empty($m['erro'])): ?>
        <div class="rd-msg ia erro"><span class="rd-av"><i class="bi bi-stars"></i></span><div class="rd-bolha"><div class="rd-tx"><i class="bi bi-exclamation-triangle-fill"></i> <?= e($m['erro']) ?></div></div></div>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <?php if (!$pronto): ?>
    <div class="al-aviso atencao"><i class="bi bi-pause-circle-fill"></i><?= $cfg['ativa'] ? 'A correção de redação ainda está sendo preparada pela escola. Volte em breve!' : 'A correção de redação está pausada pela escola no momento.' ?></div>
    <?php else: ?>
    <form class="rd-envio" id="rdForm">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <div class="rd-tema-campo" id="rdTemaCampo"<?= $hist ? ' hidden' : '' ?>><i class="bi bi-bookmark"></i><input type="text" name="tema" id="rdTema" maxlength="200" placeholder="Tema da redação (opcional)"></div>
        <div class="rd-caixa">
            <textarea name="texto" id="rdTexto" rows="3" maxlength="12000" placeholder="<?= $hist ? 'Cole uma nova redação ou pergunte sobre a correção…' : 'Cole aqui o texto da sua redação…' ?>"></textarea>
            <div class="rd-acoes">
                <button type="button" class="rd-bt-tema" id="rdBtTema" title="Informar o tema"<?= $hist ? '' : ' hidden' ?>><i class="bi bi-bookmark-plus"></i><span>Tema</span></button>
                <span class="rd-cont" id="rdCont">0 palavras</span>
                <button type="submit" class="al-bt" id="rdEnviar"><i class="bi bi-send-fill"></i><span>Corrigir</span></button>
            </div>
        </div>
        <p class="rd-nota"><i class="bi bi-info-circle"></i>A correção é feita por inteligência artificial com as orientações dos professores da escola. Ela pode errar: na dúvida, fale com o seu professor.</p>
    </form>
    <?php endif; ?>
</div>
<?php ob_start(); ?>
<script>
(function () {
    const chat = document.getElementById("rdChat"), f = document.getElementById("rdForm");
    const fim = () => { const alvo = document.getElementById("rdForm") || chat.lastElementChild; if (alvo) alvo.scrollIntoView({ block: "end" }); };
    chat.addEventListener("click", e => { const b = e.target.closest(".rd-abrir"); if (!b) return; const t = b.previousElementSibling; t.classList.toggle("longo"); b.textContent = t.classList.contains("longo") ? "Ver texto completo" : "Recolher texto"; });
    fim();
    if (!f) return;
    const tx = document.getElementById("rdTexto"), bt = document.getElementById("rdEnviar"), cont = document.getElementById("rdCont");
    const tema = document.getElementById("rdTema"), temaC = document.getElementById("rdTemaCampo"), btT = document.getElementById("rdBtTema");
    const esc = s => s.replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
    const ajusta = () => { tx.style.height = "auto"; tx.style.height = Math.min(tx.scrollHeight, innerHeight * .45) + "px"; const n = (tx.value.trim().match(/\S+/g) || []).length; cont.textContent = n + (n === 1 ? " palavra" : " palavras"); };
    tx.addEventListener("input", ajusta);
    if (btT) btT.addEventListener("click", () => { temaC.hidden = !temaC.hidden; if (!temaC.hidden) tema.focus(); });
    tx.addEventListener("keydown", e => { if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) { e.preventDefault(); f.requestSubmit(); } });
    const msg = (cls, html) => { const v = document.getElementById("rdVazio"); if (v) v.remove(); const d = document.createElement("div"); d.className = "rd-msg " + cls; d.innerHTML = html; chat.appendChild(d); fim(); return d; };
    const espera = ms => new Promise(r => setTimeout(r, ms));
    const acompanhar = async (id, bolha) => {   // consulta o andamento até a IA terminar
        for (let i = 0; i < 300; i++) {
            await espera(i < 5 ? 2000 : 3000);
            try {
                const j = await (await fetch("redacao_api.php?ver=" + id, { credentials: "same-origin", cache: "no-store" })).json();
                if (j.estado === "processando") {   // v166: mostra a correção enquanto a IA escreve
                    if (bolha) {
                        const b = bolha.querySelector(".rd-bolha"), min = Math.floor((j.seg || 0) / 60), s = (j.seg || 0) % 60, t = min ? min + " min " + s + " s" : s + " s";
                        if (j.html) b.innerHTML = '<div class="rd-tx">' + j.html + '</div><span class="rd-hora rd-escrevendo"><span class="rd-pensando mini"><span></span><span></span><span></span></span>escrevendo… ' + t + '</span>';
                        else { const em = b.querySelector(".rd-pensando em"); if (em) em.textContent = (j.pensando ? "Analisando a sua redação… " : "Corrigindo a sua redação… ") + t; }
                    }
                    continue;
                }
                return j.estado === "ok" ? { ok: true, html: j.html, hora: j.hora, restam: j.restam } : { ok: false, texto: j.texto };
            } catch (err) { /* sem internet por um instante: tenta de novo */ }
        }
        return { ok: false, texto: "A correção está demorando muito. Recarregue a página daqui a pouco para ver se ela chegou." };
    };
    const mostrar = (pensa, j) => {
        if (j.ok) {
            pensa.classList.remove("erro"); pensa.querySelector(".rd-bolha").innerHTML = '<div class="rd-tx">' + j.html + '</div><span class="rd-hora">hoje, ' + j.hora + '</span>';
            if (j.restam !== null && j.restam !== undefined) document.querySelector("#rdCota b").textContent = j.restam;
        } else { pensa.classList.add("erro"); pensa.querySelector(".rd-bolha").innerHTML = '<div class="rd-tx"><i class="bi bi-exclamation-triangle-fill"></i> ' + esc(j.texto || "Não deu certo.") + '</div>'; }
        fim();
    };
    const travar = s => { bt.disabled = s; tx.disabled = s; bt.querySelector("span").textContent = s ? "Corrigindo…" : "Corrigir"; };
    // correção que ainda estava em andamento quando a página foi aberta
    document.querySelectorAll("[data-pendente]").forEach(async p => { travar(true); mostrar(p, await acompanhar(p.dataset.pendente, p)); travar(false); });
    f.addEventListener("submit", async e => {
        e.preventDefault();
        const t = tx.value.trim(); if (!t) { tx.focus(); return; }
        const tm = tema ? tema.value.trim() : "", longo = t.length > 700;
        msg("eu", '<div class="rd-bolha">' + (tm ? '<span class="rd-tema"><i class="bi bi-bookmark-fill"></i>' + esc(tm) + '</span>' : "") + '<div class="rd-tx' + (longo ? " longo" : "") + '">' + esc(t).replace(/\n/g, "<br>") + '</div>' + (longo ? '<button type="button" class="rd-abrir">Ver texto completo</button>' : "") + '<span class="rd-hora">agora</span></div>');
        const pensa = msg("ia", '<span class="rd-av"><i class="bi bi-stars"></i></span><div class="rd-bolha"><div class="rd-pensando"><span></span><span></span><span></span><em>Corrigindo a sua redação… pode levar alguns minutos. Pode deixar esta página aberta.</em></div></div>');
        travar(true);
        const fd = new FormData(f); fd.set("texto", t);
        try {
            const r = await fetch("redacao_api.php", { method: "POST", body: fd, credentials: "same-origin" });
            let j = await r.json();
            if (j.ok && j.pendente) j = await acompanhar(j.id, pensa);
            mostrar(pensa, j);
            if (j.ok) {
                tx.value = ""; if (tema) { tema.value = ""; } temaC.hidden = true; if (btT) btT.hidden = false;
                tx.placeholder = "Cole uma nova redação ou pergunte sobre a correção…";
            } else if (r.status === 401) setTimeout(() => location.href = "../login.php", 2500);
        } catch (err) {
            pensa.classList.add("erro"); pensa.querySelector(".rd-bolha").innerHTML = '<div class="rd-tx"><i class="bi bi-wifi-off"></i> Sem conexão com a escola. Seu texto continua na caixa: tente de novo.</div>';
            tx.value = t;
        }
        travar(false); ajusta(); fim();
    });
    ajusta();
})();
</script>
<?php aluno_rodape(ob_get_clean());
