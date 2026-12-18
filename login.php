<?php
require __DIR__ . '/includes/app.php';
if (!function_exists('h')) { function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

if (usuario()) redirecionar('painel/index.php');
if (aluno_logado()) redirecionar('aluno/index.php');

$aviso = $_SESSION['login_aviso'] ?? null; unset($_SESSION['login_aviso']);
$email = '';

/* v144: "Esqueci minha senha": envia um link de nova senha para o e-mail cadastrado */
$esq = null; $esq_email = '';
if (eh_post() && ($_POST['acao'] ?? '') === 'esqueci') {
    csrf_verificar();
    $esq_email = mb_strtolower(trim((string)($_POST['email_esqueci'] ?? '')));
    $lim = $_SESSION['esqueci_lim'] ?? ['n' => 0, 't' => time()];
    if (time() - $lim['t'] > 900) $lim = ['n' => 0, 't' => time()];
    if (!filter_var($esq_email, FILTER_VALIDATE_EMAIL)) {
        $esq = ['erro', 'Digite um e-mail válido.'];
    } elseif ($lim['n'] >= 5) {
        $esq = ['erro', 'Muitos pedidos seguidos. Aguarde 15 minutos e tente de novo.'];
    } else {
        $lim['n']++; $_SESSION['esqueci_lim'] = $lim;
        usleep(300000);
        $u = q_um('SELECT * FROM usuarios WHERE LOWER(email) = ?', [$esq_email]);
        $al = $u ? null : aluno_por_email($esq_email);
        if ($al && (int)($al['acesso_ativo'] ?? 0)) {
            $esq = ['nao', 'Alunos: peça uma nova senha ao seu diretor de turma ou à secretaria da escola.'];
        } elseif (!$u) {
            $esq = ['nao', 'E-mail não encontrado. Este e-mail não está cadastrado no sistema. Confira se digitou certo ou procure a secretaria ou a coordenação.'];
        } elseif (!$u['ativo']) {
            $esq = ['nao', 'Este acesso está desativado. Procure a secretaria ou a coordenação.'];
        } else {
            email_migrar();
            $recente = q_valor('SELECT criado_em FROM senha_reset WHERE usuario_id = ? AND usado_em IS NULL ORDER BY id DESC LIMIT 1', [$u['id']]);
            if ($recente && strtotime((string)$recente) > time() - 60) {
                $esq = ['ok', 'E-mail enviado com sucesso! Acabamos de mandar o link para ' . $u['email'] . '. Confira a caixa de entrada e o spam.'];
            } else {
                $erro = senha_reset_enviar($u);
                $esq = $erro === '' ? ['ok', 'E-mail enviado com sucesso! Enviamos um link para ' . $u['email'] . ' criar uma nova senha. Confira a caixa de entrada e também o spam.']
                                    : ['erro', 'Não foi possível enviar o e-mail agora. Tente mais tarde ou procure a secretaria ou a coordenação.'];
            }
        }
    }
} elseif (eh_post()) {
    csrf_verificar();
    $email = trim((string)($_POST['email'] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');

    // trava simples contra tentativas repetidas
    $tent = $_SESSION['tentativas'] ?? ['n' => 0, 't' => time()];
    if (time() - $tent['t'] > 900) $tent = ['n' => 0, 't' => time()];

    if ($tent['n'] >= 6) {
        $aviso = ['erro', 'Muitas tentativas seguidas. Aguarde 15 minutos e tente novamente.'];
    } else {
        $u = q_um('SELECT * FROM usuarios WHERE email = ?', [$email]);
        if ($u && $u['ativo'] && password_verify($senha, $u['senha_hash'])) {
            if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
            }
            $destino = login_destino();
            login_iniciar_sessao($u, 'senha');
            redirecionar($destino);
        }
        // v160: não é da equipe? tenta como aluno (e-mail institucional da ficha do aluno)
        $al = $u ? null : aluno_por_email($email);
        if ($al && (int)$al['acesso_ativo'] && !empty($al['senha_hash']) && password_verify($senha, $al['senha_hash'])) {
            if (password_needs_rehash($al['senha_hash'], PASSWORD_DEFAULT)) q('UPDATE alunos SET senha_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $al['id']]);
            aluno_iniciar_sessao($al, 'senha');
            redirecionar((int)$al['trocar_senha'] ? 'aluno/senha.php' : 'aluno/index.php');
        }
        $tent['n']++;
        $_SESSION['tentativas'] = $tent;
        usleep(400000);
        $aviso = ['erro', (($u && !$u['ativo']) || ($al && !(int)$al['acesso_ativo'])) ? 'Este acesso está desativado. Procure a secretaria ou a coordenação.' : 'E-mail ou senha incorretos. Confira e tente de novo.'];
    }
}
$google = google_cfg();
$avisos_flash = $_SESSION['flash'] ?? []; unset($_SESSION['flash']);
$G = '<svg viewBox="0 0 48 48" width="22" height="22" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>';
?>
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Entrar · <?= h($ESCOLA['nome']) ?></title>
    <meta name="theme-color" content="#062a14">
    <meta name="robots" content="noindex">
    <link rel="icon" href="assets/img/favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
    <link href="assets/css/fontes.css?v=3" rel="stylesheet">
    <link href="assets/vendor/icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/login.css?v=22" rel="stylesheet">
<?php require __DIR__ . '/includes/imagem_retentar.php'; ?>
</head>
<body>
<main class="lx">
    <!-- lado da escola -->
    <section class="lx-lado">
        <span class="lx-canto c1"></span><span class="lx-canto c2"></span><span class="lx-canto c3"></span><span class="lx-canto c4"></span>
        <a class="lx-marca" href="index.php"><img src="<?= h($ESCOLA['logo_branca'] ?? 'assets/img/logo-branca.png') ?>" alt="<?= h($ESCOLA['nome']) ?>" width="1400" height="451"></a>
        <div class="lx-texto">
            <h1>Tudo da escola<br>em um só lugar</h1>
            <p>Entre com a sua conta.</p>
            <ul class="lx-recursos">
                <li><span><i class="bi bi-mortarboard"></i></span><div><b>Alunos</b><small>Correção de redações e avisos da escola</small></div></li>
                <li><span><i class="bi bi-easel2"></i></span><div><b>Professores</b><small>Chamada, notas e correção de provas</small></div></li>
                <li><span><i class="bi bi-buildings"></i></span><div><b>Equipe escolar</b><small>Gestão, secretaria e coordenação</small></div></li>
            </ul>
        </div>
    </section>

    <!-- formulário -->
    <section class="lx-form">
        <a class="lx-marca-cel" href="index.php"><img src="<?= h($ESCOLA['logo_branca'] ?? 'assets/img/logo-branca.png') ?>" alt="<?= h($ESCOLA['nome']) ?>" width="1400" height="451"></a>
        <div class="lx-topo-cel" aria-hidden="true">
            <span class="lx-tc-c c1"></span><span class="lx-tc-c c2"></span><span class="lx-tc-c c3"></span><span class="lx-tc-c c4"></span>
            <span class="lx-tc-marca"><img src="<?= h($ESCOLA['logo_branca'] ?? 'assets/img/logo-branca.png') ?>" alt="" width="1400" height="451"></span>
            <span class="lx-tc-selo"><i class="bi bi-shield-lock-fill"></i>Acesso ao sistema</span>
            <p class="lx-tc-tit">Tudo da escola<br>em um só lugar</p>
            <div class="lx-tc-ics"><span><i class="bi bi-mortarboard"></i>Alunos</span><span><i class="bi bi-easel2"></i>Professores</span><span><i class="bi bi-buildings"></i>Equipe</span></div>
        </div>
        <div class="lx-caixa" id="telaEntrar"<?= $esq ? ' hidden' : '' ?>>
            <img class="lx-logo" src="assets/img/logo-escola-2026.png" alt="<?= h($ESCOLA['nome']) ?>" width="1367" height="438">
            <h2>Entrar na conta</h2>
            <p class="lx-sub">Entre com o seu e-mail institucional e a sua senha.</p>
            <?php foreach ($avisos_flash as $f): $ruim = in_array($f[0], ['danger', 'warning'], true); ?><div class="lx-aviso <?= $ruim ? 'atencao' : 'ok' ?>" role="status"><i class="bi bi-<?= $ruim ? 'info-circle-fill' : 'check-circle-fill' ?>"></i><span><?= !empty($f[2]) ? $f[1] : h($f[1]) ?></span></div><?php endforeach; ?>
            <?php if ($aviso): ?><div class="lx-aviso erro" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span><?= h($aviso[1]) ?></span></div><?php endif; ?>
            <form method="post" novalidate id="formLogin">
                <?= csrf_campo() ?>
                <label for="email">E-mail</label>
                <div class="lx-campo"><i class="bi bi-envelope"></i><input type="email" id="email" name="email" value="<?= h($email) ?>" autocomplete="username" inputmode="email" placeholder="seu@email.com" required></div>
                <label for="senha">Senha</label>
                <div class="lx-campo"><i class="bi bi-lock"></i><input type="password" id="senha" name="senha" autocomplete="current-password" placeholder="Digite sua senha" required>
                    <button type="button" id="verSenha" class="lx-ver" aria-label="Mostrar senha" aria-pressed="false"><i class="bi bi-eye-fill"></i></button></div>
                <p class="lx-caps" id="avisoCaps" hidden><i class="bi bi-capslock-fill"></i>Caps Lock ligado</p>
                <div class="lx-linha"><a href="#esqueci" id="linkEsqueci">Esqueceu sua senha?</a></div>
                <button class="lx-entrar" type="submit" id="btEntrar"><i class="bi bi-box-arrow-in-right"></i><span>Entrar</span></button>
            </form>
            <div class="lx-ou"><span>ou</span></div>
            <a class="lx-google" href="google_entrar.php" id="btGoogle"><?= $G ?><span>Entrar com Google</span></a>
            <p class="lx-nota">Use a conta Google do seu e-mail institucional.</p>
            <a class="lx-voltar" href="index.php"><i class="bi bi-arrow-left"></i>Voltar para o site</a>
        </div>

        <div class="lx-caixa" id="telaEsqueci"<?= $esq ? '' : ' hidden' ?>>
            <span class="lx-icone"><i class="bi bi-key-fill"></i></span>
            <h2>Esqueceu a senha?</h2>
            <?php if ($esq && $esq[0] === 'ok'): ?>
            <div class="lx-aviso ok" role="status"><i class="bi bi-envelope-check-fill"></i><span><?= h($esq[1]) ?></span></div>
            <p class="lx-sub">Abra o e-mail e clique em <strong>Criar nova senha</strong>. O link vale por 1 hora. Se não chegar em alguns minutos, peça de novo.</p>
            <button type="button" class="lx-secundario" id="pedirNovo"><i class="bi bi-arrow-repeat"></i>Enviar para outro e-mail</button>
            <?php endif; ?>
            <form method="post" novalidate id="formEsqueci"<?= $esq && $esq[0] === 'ok' ? ' hidden' : '' ?>>
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="esqueci">
                <p class="lx-sub">Digite o e-mail cadastrado na escola. Vamos enviar um link para você criar uma nova senha.</p>
                <?php if ($esq && $esq[0] !== 'ok'): ?><div class="lx-aviso erro" role="alert"><i class="bi bi-<?= $esq[0] === 'nao' ? 'person-x-fill' : 'exclamation-octagon-fill' ?>"></i><span><?= h($esq[1]) ?></span></div><?php endif; ?>
                <label for="emailEsqueci">E-mail cadastrado</label>
                <div class="lx-campo"><i class="bi bi-envelope"></i><input type="email" id="emailEsqueci" name="email_esqueci" value="<?= h($esq_email) ?>" autocomplete="username" inputmode="email" placeholder="seu@email.com" required></div>
                <button class="lx-entrar" type="submit" id="btEsqueci"><i class="bi bi-send"></i><span>Enviar link</span></button>
            </form>
            <button type="button" class="lx-secundario" id="voltarLogin"><i class="bi bi-arrow-left"></i>Voltar para o login</button>
        </div>
    </section>
</main>
<script>
(function () {
    const s = document.getElementById("senha"), v = document.getElementById("verSenha"), em = document.getElementById("email");
    v.addEventListener("click", () => { const m = s.type === "password"; s.type = m ? "text" : "password"; v.innerHTML = m ? '<i class="bi bi-eye-slash-fill"></i>' : '<i class="bi bi-eye-fill"></i>'; v.setAttribute("aria-label", m ? "Ocultar senha" : "Mostrar senha"); v.setAttribute("aria-pressed", m); s.focus(); });
    s.addEventListener("keyup", e => { document.getElementById("avisoCaps").hidden = !(e.getModifierState && e.getModifierState("CapsLock")); });
    try { const g = localStorage.getItem("login_email"); if (g && !em.value) em.value = g; } catch (e) {}
    const f = document.getElementById("formLogin"), bt = document.getElementById("btEntrar");
    f.addEventListener("submit", e => {
        if (!em.value.trim() || !s.value) { e.preventDefault(); const c = em.value.trim() ? s : em; c.focus(); c.parentElement.classList.add("falta"); return; }
        try { localStorage.setItem("login_email", em.value); } catch (e) {}
        bt.disabled = true; bt.classList.add("enviando"); bt.querySelector("span").textContent = "Entrando…";
    });
    [em, s].forEach(c => c.addEventListener("input", () => c.parentElement.classList.remove("falta")));
    const g = document.getElementById("btGoogle"); if (g) g.addEventListener("click", () => { g.classList.add("enviando"); g.querySelector("span").textContent = "Abrindo o Google…"; });
    const tE = document.getElementById("telaEntrar"), tR = document.getElementById("telaEsqueci");
    const ee = document.getElementById("emailEsqueci"), fE = document.getElementById("formEsqueci");
    const mostrar = q => { tE.hidden = q; tR.hidden = !q; if (q && ee && !ee.value) ee.value = em.value; (q ? (fE.hidden ? document.getElementById("voltarLogin") : ee) : em).focus(); };
    fE.addEventListener("submit", e => {
        if (!/^\S+@\S+\.\S+$/.test(ee.value.trim())) { e.preventDefault(); ee.parentElement.classList.add("falta"); ee.focus(); return; }
        const b = document.getElementById("btEsqueci"); b.disabled = true; b.classList.add("enviando"); b.querySelector("span").textContent = "Enviando…";
    });
    ee.addEventListener("input", () => ee.parentElement.classList.remove("falta"));
    const pn = document.getElementById("pedirNovo"); if (pn) pn.addEventListener("click", () => { pn.hidden = true; fE.hidden = false; ee.value = ""; ee.focus(); });
    document.getElementById("linkEsqueci").addEventListener("click", e => { e.preventDefault(); mostrar(true); });
    document.getElementById("voltarLogin").addEventListener("click", () => mostrar(false));
    if (location.hash === "#esqueci") mostrar(true);
    addEventListener("pageshow", e => { if (e.persisted) { bt.disabled = false; bt.classList.remove("enviando"); bt.querySelector("span").textContent = "Entrar"; } });
})();
</script>
</body>
</html>
