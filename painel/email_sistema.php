<?php
/* v144: E-mail do sistema (usado no "Esqueci minha senha"): SMTP opcional e e-mail de teste */
require __DIR__ . '/../includes/app.php';
exigir('usuarios');

if (eh_post()) {
    csrf_verificar();
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'salvar') {
        $host = trim((string)($_POST['smtp_host'] ?? ''));
        config_gravar('smtp_host', $host !== '' ? $host : null);
        config_gravar('smtp_porta', (string)max(1, (int)($_POST['smtp_porta'] ?? 465)));
        config_gravar('smtp_usuario', trim((string)($_POST['smtp_usuario'] ?? '')) ?: null);
        $sen = (string)($_POST['smtp_senha'] ?? '');
        if ($sen !== '') config_gravar('smtp_senha', $sen);
        if (!empty($_POST['apagar_senha'])) config_gravar('smtp_senha', null);
        $rem = trim((string)($_POST['email_remetente'] ?? ''));
        config_gravar('email_remetente', filter_var($rem, FILTER_VALIDATE_EMAIL) ? $rem : null);
        config_gravar('email_nome', trim((string)($_POST['email_nome'] ?? '')) ?: null);
        registrar_log('email_config', 'Configuração do e-mail do sistema alterada');
        flash('success', 'Configuração do e-mail salva.');
    } elseif ($acao === 'testar') {
        $para = trim((string)($_POST['para'] ?? ''));
        $erro = enviar_email($para, '', 'Teste de e-mail · ' . ($ESCOLA['nome'] ?? 'Sistema escolar'),
            email_modelo('Funcionou!', '<p>Este é um e-mail de teste do sistema da escola. Se você recebeu, o envio de e-mails (como o "Esqueci minha senha") está funcionando.</p>'));
        $erro === '' ? flash('success', 'E-mail de teste enviado para ' . $para . '. Confira a caixa de entrada e o spam.') : flash('danger', 'Não foi possível enviar: ' . $erro);
    }
    redirecionar('email_sistema.php');
}

$c = email_cfg();
$tem_senha = (string)config_ler('smtp_senha', '') !== '';
$titulo = 'E-mail do sistema';
$subtitulo = 'O e-mail que envia o link de "Esqueci minha senha" para professores e gestão.';
$menu = 'site';
require __DIR__ . '/../includes/layout_topo.php';
require __DIR__ . '/../includes/site_abas.php';
?>
<div class="row g-3">
    <div class="col-xl-7">
        <form method="post" class="card">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
            <div class="card-body">
                <h5 class="mb-1">Como os e-mails saem</h5>
                <p class="text-secondary small mb-3"><?= $c['smtp_host'] !== '' ? 'Pelo servidor SMTP abaixo.' : 'Pelo envio da própria hospedagem. Funciona sem configurar nada, mas alguns e-mails podem cair no spam. Para mais garantia, crie uma conta de e-mail no painel da hospedagem (ex.: nao-responda@seudominio) e preencha o SMTP.' ?></p>
                <div class="row g-2">
                    <div class="col-sm-6"><label class="form-label small fw-semibold">Nome que aparece</label><input class="form-control" name="email_nome" value="<?= e((string)config_ler('email_nome', '')) ?>" placeholder="<?= e($ESCOLA['nome'] ?? '') ?>"></div>
                    <div class="col-sm-6"><label class="form-label small fw-semibold">E-mail remetente</label><input class="form-control" name="email_remetente" type="email" value="<?= e((string)config_ler('email_remetente', '')) ?>" placeholder="<?= e($c['remetente']) ?>"></div>
                </div>
                <hr>
                <h6 class="mb-2">SMTP <small class="text-secondary fw-normal">(opcional)</small></h6>
                <div class="row g-2">
                    <div class="col-sm-8"><label class="form-label small fw-semibold">Servidor</label><input class="form-control" name="smtp_host" value="<?= e($c['smtp_host']) ?>" placeholder="smtp.hostinger.com"></div>
                    <div class="col-sm-4"><label class="form-label small fw-semibold">Porta</label><input class="form-control" name="smtp_porta" type="number" value="<?= (int)$c['smtp_porta'] ?>"></div>
                    <div class="col-sm-6"><label class="form-label small fw-semibold">Usuário (e-mail)</label><input class="form-control" name="smtp_usuario" value="<?= e($c['smtp_usuario']) ?>" autocomplete="off" placeholder="nao-responda@seudominio"></div>
                    <div class="col-sm-6"><label class="form-label small fw-semibold">Senha</label><input class="form-control" name="smtp_senha" type="password" autocomplete="new-password" placeholder="<?= $tem_senha ? '•••••••• (deixe vazio para manter)' : 'Senha da conta de e-mail' ?>">
                        <?php if ($tem_senha): ?><label class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="apagar_senha" value="1"> Apagar a senha salva</label><?php endif; ?></div>
                </div>
                <p class="small text-secondary mt-2 mb-0">Na Hostinger: servidor <code>smtp.hostinger.com</code>, porta <code>465</code>, usuário e senha da conta de e-mail.</p>
            </div>
            <div class="card-footer bg-white text-end"><button class="btn btn-success"><i class="bi bi-check2"></i> Salvar</button></div>
        </form>
    </div>
    <div class="col-xl-5">
        <form method="post" class="card">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="testar">
            <div class="card-body">
                <h5 class="mb-1">Enviar um e-mail de teste</h5>
                <p class="text-secondary small">Confira se os e-mails estão chegando.</p>
                <div class="input-group"><input class="form-control" type="email" name="para" required value="<?= e((string)(usuario()['email'] ?? '')) ?>"><button class="btn btn-outline-success"><i class="bi bi-send"></i> Testar</button></div>
            </div>
        </form>
        <div class="card mt-3"><div class="card-body small text-secondary">
            <strong class="d-block text-body mb-1"><i class="bi bi-key"></i> Como funciona o "Esqueci minha senha"</strong>
            Na tela de login, a pessoa digita o e-mail. Se estiver cadastrado, recebe um link que vale por 1 hora para criar a nova senha. Se não estiver, aparece "E-mail não encontrado".
        </div></div>
    </div>
</div>
<?php require __DIR__ . '/../includes/layout_rodape.php'; ?>
