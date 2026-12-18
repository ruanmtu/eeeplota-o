<?php
/* v160 · Portal do aluno: trocar a senha (obrigatório no primeiro acesso) */
require __DIR__ . '/../includes/app.php';
$a = exigir_aluno(true);
$primeira = (int)$a['trocar_senha'] && empty($_SESSION['aluno_google']);
$erro = '';
if (eh_post()) {
    csrf_verificar();
    $atual = (string)($_POST['atual'] ?? ''); $nova = (string)($_POST['nova'] ?? ''); $conf = (string)($_POST['conf'] ?? '');
    if (!$primeira && !password_verify($atual, (string)$a['senha_hash'])) $erro = 'A senha atual não confere.';
    elseif (mb_strlen($nova) < 6) $erro = 'A nova senha precisa ter pelo menos 6 caracteres.';
    elseif ($nova !== $conf) $erro = 'As duas senhas novas não são iguais.';
    elseif (!empty($a['senha_hash']) && password_verify($nova, (string)$a['senha_hash'])) $erro = 'Escolha uma senha diferente da senha provisória.';
    else {
        q('UPDATE alunos SET senha_hash = ?, trocar_senha = 0 WHERE id = ?', [password_hash($nova, PASSWORD_DEFAULT), $a['id']]);
        registrar_log('aluno_senha', 'Aluno trocou a senha do portal', (int)$a['id']);
        $_SESSION['al_ok'] = 'Senha alterada com sucesso!';
        redirecionar('index.php');
    }
}
aluno_topo($a, 'Trocar senha');
?>
<section class="al-senha al-cartao">
    <span class="al-ic"><i class="bi bi-key"></i></span>
    <h1><?= $primeira ? 'Crie a sua senha' : 'Trocar senha' ?></h1>
    <p class="al-sub"><?= $primeira ? 'Este é o seu primeiro acesso. Troque a senha provisória por uma senha só sua, que você vai usar nas próximas vezes.' : 'Digite a senha atual e escolha uma nova.' ?></p>
    <?php if ($erro): ?><div class="al-aviso erro"><i class="bi bi-exclamation-octagon-fill"></i><?= e($erro) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
        <?= csrf_campo() ?>
        <input type="email" name="u" value="<?= e($a['email']) ?>" autocomplete="username" hidden>
        <?php if (!$primeira): ?><label>Senha atual<input type="password" name="atual" autocomplete="current-password" required></label><?php endif; ?>
        <label>Nova senha<input type="password" name="nova" minlength="6" autocomplete="new-password" required></label>
        <label>Repita a nova senha<input type="password" name="conf" minlength="6" autocomplete="new-password" required></label>
        <button class="al-bt" type="submit"><i class="bi bi-check2"></i>Salvar senha</button>
        <?php if (!$primeira): ?><a class="al-bt sec" href="index.php">Cancelar</a><?php endif; ?>
    </form>
</section>
<?php aluno_rodape();
