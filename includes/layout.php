<?php
/* Cabeçalho e rodapé padrão da escola (mesmo visual do painel e do site). */

function cabecalho(string $titulo, string $ativo = ''): void
{
    $u = usuario_logado();
    $atalhos = [
        ['inicio', 'index.php', 'house-door', 'Início'],
        ['gerar', 'gerar.php', 'filetype-pdf', 'Gerar lotação'],
        ['professores', 'professores.php', 'person-video3', 'Professores'],
        ['lotacoes', 'lotacoes.php', 'journal-check', 'Lotações geradas'],
    ];
    ?>
<!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($titulo) ?> · Lotação · EEEP Venceslau</title>
<link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="assets/css/fontes.css?v=3" rel="stylesheet">
<link href="assets/vendor/icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/painel.css" rel="stylesheet">
<link href="assets/css/padrao.css?v=4" rel="stylesheet">
<link href="assets/css/lotacao.css?v=5" rel="stylesheet">
<link rel="icon" href="assets/img/favicon.png" type="image/png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<meta name="theme-color" content="#0b4a20">
</head>
<body class="painel">

<header class="pn-cab no-print">
    <div class="pn-barra">
        <div class="pn-largura pn-barra-linha">
            <a class="pn-logo" href="index.php" aria-label="Início"><img src="assets/img/logo-branca.png" alt="EEEP Venceslau Vieira Batista" width="1400" height="451"></a>
            <?php if ($u): ?>
            <nav class="pn-atalhos" aria-label="Atalhos">
                <?php foreach ($atalhos as [$chave, $href, $icone, $rotulo]): ?>
                    <a href="<?= $href ?>" class="<?= $ativo === $chave ? 'ativo' : '' ?>"><i class="bi bi-<?= $icone ?>"></i><span><?= $rotulo ?></span></a>
                <?php endforeach; ?>
            </nav>
            <div class="ms-auto d-flex align-items-center gap-3 text-white">
                <div class="small text-end lh-sm">
                    <strong><?= e($u['nome_exibicao'] ?: $u['nome']) ?></strong><br>
                    <span class="opacity-75"><?= e(nome_perfil($u['perfil'])) ?></span>
                </div>
                <a class="btn btn-sm btn-outline-light" href="logout.php"><i class="bi bi-box-arrow-right me-1"></i>Sair</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</header>

<div class="conteudo">
<main class="area">
<h1 class="visually-hidden"><?= e($titulo) ?></h1>
<div class="pn-largura">
    <?php
}

function rodape(string $scripts = ''): void
{
    ?>
</div>
</main>
</div>

<footer class="rodape no-print">
    <div class="rodape-onda" aria-hidden="true"></div>
    <div class="largura rodape-grade">
        <div class="rodape-marca">
            <img src="assets/img/logo-branca.png" alt="EEEP Venceslau Vieira Batista" width="1400" height="451" loading="lazy">
            <p>Ensino médio integrado à educação profissional. Rede estadual de Escolas de Educação Profissional do Ceará.</p>
        </div>
        <nav class="rodape-col" aria-label="Navegação do rodapé">
            <h3>Navegação</h3>
            <a href="index.php"><span class="rd-i"><i class="bi bi-house"></i></span>Início</a>
            <a href="https://eeepvenceslau.com.br/"><span class="rd-i"><i class="bi bi-globe2"></i></span>Site da escola</a>
        </nav>
        <nav class="rodape-col" aria-label="Acesso rápido">
            <h3>Acesso rápido</h3>
            <a href="gerar.php"><span class="rd-i"><i class="bi bi-filetype-pdf"></i></span>Gerar lotação</a>
            <a href="lotacoes.php"><span class="rd-i"><i class="bi bi-journal-check"></i></span>Lotações geradas</a>
        </nav>
        <nav class="rodape-col rodape-fale" aria-label="Fale com a escola">
            <h3>Fale com a escola</h3>
            <a href="https://www.google.com/maps/search/?api=1&amp;query=Escola%20Estadual%20de%20Educa%C3%A7%C3%A3o%20Profissional%20Venceslau%20Vieira%20Batista%2C%20Boa%20Viagem%20-%20CE" target="_blank" rel="noopener" title="R. José Viêira Costa, 1048 - Alto da Queiroz · Boa Viagem - CE"><span class="rd-i"><i class="bi bi-geo-alt"></i></span>Localização</a>
            <a href="mailto:eeepboaviagem@escola.ce.gov.br" title="eeepboaviagem@escola.ce.gov.br"><span class="rd-i"><i class="bi bi-envelope"></i></span>E-mail</a>
            <a href="tel:+558834271546" title="(88) 3427-1546"><span class="rd-i"><i class="bi bi-telephone"></i></span>Telefone</a>
            <div class="rodape-atend"><span class="rd-i"><i class="bi bi-clock"></i></span><div><small>Atendimento ao público</small><span>08h às 11h | 13h às 16h</span></div></div>
        </nav>
    </div>
    <div class="rodape-base">
        <div class="largura rodape-base-linha">
            <span>© <?= date('Y') ?> EEEP Venceslau Vieira Batista | Todos os direitos reservados.</span>
            <span class="rodape-dev">Desenvolvido por <a href="https://www.instagram.com/ruanmtu_/" target="_blank" rel="noopener">Ruan Uchoa</a></span>
        </div>
    </div>
</footer>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<?= $scripts ?>
</body>
</html>
    <?php
}
