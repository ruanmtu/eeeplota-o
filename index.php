<?php
/* Página inicial: saudação e atalhos. Quem não entrou é levado ao login. */
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$u = exigir_login();

$hora = (int)date('G');
$saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
$lotacoes = (int)q('lot', 'SELECT COUNT(*) FROM lotacoes')->fetchColumn();
$professores = (int)q('esc', "SELECT COUNT(*) FROM usuarios WHERE ativo = 1 AND perfil = 'professor'")->fetchColumn();

cabecalho('Início', 'inicio');
?>
<section class="lt-saudacao mb-4">
    <h2><?= e($saudacao) ?>, <?= e(primeiro_nome($u)) ?>!</h2>
    <p>Bem-vindo(a) ao sistema de lotação dos professores. Escolha uma opção abaixo.</p>
</section>

<div class="row g-3">
    <div class="col-md-4">
        <a class="lt-atalho" href="gerar.php">
            <i class="bi bi-filetype-pdf"></i>
            <strong>Gerar lotação</strong>
            <span>Leia a matriz em PDF, escolha os professores e salve a lotação.</span>
        </a>
    </div>
    <div class="col-md-4">
        <a class="lt-atalho" href="professores.php">
            <i class="bi bi-person-video3"></i>
            <strong>Professores</strong>
            <span><?= $professores ?> professor(es) ativo(s) no cadastro da escola.</span>
        </a>
    </div>
    <div class="col-md-4">
        <a class="lt-atalho" href="lotacoes.php">
            <i class="bi bi-journal-check"></i>
            <strong>Lotações geradas</strong>
            <span><?= $lotacoes ?> lotação(ões) salva(s).</span>
        </a>
    </div>
</div>
<?php rodape(); ?>
