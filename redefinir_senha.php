<?php
/* v144: página do link enviado por e-mail ("Esqueci minha senha"): cria a nova senha */
require __DIR__ . '/includes/app.php';
if (!function_exists('h')) { function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$u = senha_reset_buscar($token);
$erro = '';
if ($u && eh_post()) {
    csrf_verificar();
    $nova = (string)($_POST['nova'] ?? ''); $conf = (string)($_POST['confirmacao'] ?? '');
    if (mb_strlen($nova) < 8) $erro = 'A nova senha precisa ter pelo menos 8 caracteres.';
    elseif (!preg_match('/[A-Za-z]/', $nova) || !preg_match('/\d/', $nova)) $erro = 'Use letras e números na nova senha.';
    elseif ($nova !== $conf) $erro = 'As duas senhas não são iguais.';
    else {
        q('UPDATE usuarios SET senha_hash = ?, trocar_senha = 0 WHERE id = ?', [password_hash($nova, PASSWORD_DEFAULT), $u['id']]);
        q('UPDATE senha_reset SET usado_em = ? WHERE usuario_id = ? AND usado_em IS NULL', [date('Y-m-d H:i:s'), $u['id']]);
        try { q('INSERT INTO log_atividades (usuario_id, acao, detalhe, ip) VALUES (?, ?, ?, ?)', [$u['id'], 'senha_reset', 'Nova senha criada pelo link do e-mail', $_SERVER['REMOTE_ADDR'] ?? null]); } catch (Throwable $e) {}
        $_SESSION['flash'][] = ['success', 'Senha alterada! Entre com o seu e-mail e a nova senha.'];
        redirecionar('login.php');
    }
}
?>
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Nova senha · <?= h($ESCOLA['nome']) ?></title>
    <meta name="theme-color" content="#062a14">
    <meta name="robots" content="noindex">
    <link rel="icon" href="assets/img/favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
    <link href="assets/css/fontes.css?v=3" rel="stylesheet">
    <link href="assets/vendor/icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/login.css?v=17" rel="stylesheet">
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
            <p>Entre na sua conta para fazer a chamada, lançar notas, corrigir avaliações e acompanhar cada aluno.</p>
            <ul class="lx-recursos">
                <li><span><i class="bi bi-calendar2-check"></i></span><div><b>Coleta de faltas</b><small>Chamada rápida pelo celular</small></div></li>
                <li><span><i class="bi bi-ui-checks-grid"></i></span><div><b>Correção de provas</b><small>Gabarito lido pela câmera</small></div></li>
                <li><span><i class="bi bi-person-vcard"></i></span><div><b>Ficha do aluno</b><small>Notas, frequência e ocorrências</small></div></li>
            </ul>
        </div>
    </section>

    <section class="lx-form">
        <a class="lx-marca-cel" href="index.php"><img src="<?= h($ESCOLA['logo_branca'] ?? 'assets/img/logo-branca.png') ?>" alt="<?= h($ESCOLA['nome']) ?>" width="1400" height="451"></a>
        <div class="lx-caixa" id="telaNova">
            <span class="lx-icone"><i class="bi bi-<?= $u ? 'shield-lock-fill' : 'hourglass-bottom' ?>"></i></span>
            <?php if (!$u): ?>
            <h2>Link inválido ou vencido</h2>
            <p class="lx-sub">Este link já foi usado ou passou de 1 hora. Peça um novo na tela de login, em <strong>Esqueceu sua senha?</strong></p>
            <a class="lx-entrar" href="login.php#esqueci" style="text-decoration:none"><i class="bi bi-envelope"></i><span>Pedir um novo link</span></a>
            <a class="lx-secundario" href="login.php" style="text-decoration:none"><i class="bi bi-arrow-left"></i>Voltar para o login</a>
            <?php else: ?>
            <h2>Criar nova senha</h2>
            <p class="lx-sub">Para <strong><?= h($u['email']) ?></strong>. Escolha uma senha que só você saiba.</p>
            <?php if ($erro): ?><div class="lx-aviso erro" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span><?= h($erro) ?></span></div><?php endif; ?>
            <form method="post" novalidate id="formNova">
                <?= csrf_campo() ?>
                <input type="hidden" name="t" value="<?= h($token) ?>">
                <label for="nova">Nova senha</label>
                <div class="lx-campo"><i class="bi bi-lock"></i><input type="password" id="nova" name="nova" autocomplete="new-password" placeholder="Pelo menos 8 caracteres" required>
                    <button type="button" class="lx-ver" data-ver="nova" aria-label="Mostrar senha"><i class="bi bi-eye-fill"></i></button></div>
                <ul class="lx-dicas" id="dicas"><li data-r="tam"><i class="bi bi-circle"></i>Pelo menos 8 caracteres</li><li data-r="mix"><i class="bi bi-circle"></i>Letras e números</li></ul>
                <label for="confirmacao">Repita a nova senha</label>
                <div class="lx-campo"><i class="bi bi-lock"></i><input type="password" id="confirmacao" name="confirmacao" autocomplete="new-password" placeholder="Digite de novo" required>
                    <button type="button" class="lx-ver" data-ver="confirmacao" aria-label="Mostrar senha"><i class="bi bi-eye-fill"></i></button></div>
                <button class="lx-entrar" type="submit"><i class="bi bi-check2-circle"></i><span>Salvar nova senha</span></button>
            </form>
            <a class="lx-secundario" href="login.php" style="text-decoration:none"><i class="bi bi-arrow-left"></i>Voltar para o login</a>
            <?php endif; ?>
        </div>
    </section>
</main>
<script>
document.querySelectorAll("[data-ver]").forEach(b => b.addEventListener("click", () => {
    const c = document.getElementById(b.dataset.ver), m = c.type === "password";
    c.type = m ? "text" : "password"; b.innerHTML = m ? '<i class="bi bi-eye-slash-fill"></i>' : '<i class="bi bi-eye-fill"></i>';
}));
const nv = document.getElementById("nova");
if (nv) nv.addEventListener("input", () => {
    const r = { tam: nv.value.length >= 8, mix: /[A-Za-z]/.test(nv.value) && /\d/.test(nv.value) };
    document.querySelectorAll("#dicas li").forEach(li => { const ok = r[li.dataset.r]; li.classList.toggle("ok", ok); li.querySelector("i").className = "bi bi-" + (ok ? "check-circle-fill" : "circle"); });
});
</script>
</body>
</html>
