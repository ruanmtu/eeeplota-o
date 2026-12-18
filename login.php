<?php
/* Entrada no sistema: usa os usuários e as senhas do sistema da escola (somente leitura). */
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';

if (usuario_logado()) redirecionar('index.php');

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido((string)($_POST['csrf'] ?? ''))) {
        $erro = 'A sessão expirou. Atualize a página e tente de novo.';
    } else {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $senha = (string)($_POST['senha'] ?? '');
        $u = $email !== '' ? q('esc', 'SELECT id, nome, nome_exibicao, email, senha_hash, perfil, ativo FROM usuarios WHERE email = ? LIMIT 1', [$email])->fetch() : false;
        if (!$u || !(int)$u['ativo'] || !password_verify($senha, (string)$u['senha_hash'])) {
            $erro = 'E-mail ou senha incorretos.';
        } elseif (!in_array($u['perfil'], PERFIS_ACESSO, true)) {
            $erro = 'Seu perfil não tem acesso à lotação. Procure a direção.';
        } else {
            session_regenerate_id(true);
            $_SESSION['usuario'] = ['id' => (int)$u['id'], 'nome' => $u['nome'], 'nome_exibicao' => $u['nome_exibicao'], 'email' => $u['email'], 'perfil' => $u['perfil']];
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            redirecionar('index.php');
        }
    }
}

cabecalho('Entrar');
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-4">
        <section class="lt-card mt-3">
            <h2 class="lt-titulo-pagina mb-1">Entrar</h2>
            <p class="lt-obs mb-3">Use o e-mail e a senha do sistema da escola.</p>
            <?php if ($erro): ?><div class="lt-aviso lt-alerta mb-3"><?= e($erro) ?></div><?php endif; ?>
            <form method="post" action="login.php" autocomplete="on">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <label class="form-label" for="email">E-mail</label>
                <input class="form-control mb-3" type="email" id="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>">
                <label class="form-label" for="senha">Senha</label>
                <input class="form-control mb-3" type="password" id="senha" name="senha" required>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-box-arrow-in-right me-1"></i>Entrar</button>
            </form>
        </section>
    </div>
</div>
<?php rodape(); ?>
