<?php
/* Uma lotação salva: as turmas e componentes, agrupados por professor. */
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
exigir_login();

$id = (int)($_GET['id'] ?? 0);
$lot = $id ? q('lot', 'SELECT * FROM lotacoes WHERE id = ?', [$id])->fetch() : false;
if (!$lot) {
    http_response_code(404);
    cabecalho('Lotação não encontrada');
    echo '<div class="lt-card"><p class="mb-0">Lotação não encontrada. <a href="lotacoes.php">Voltar às lotações</a>.</p></div>';
    rodape();
    exit;
}

$itens = q('lot', 'SELECT * FROM lotacao_itens WHERE lotacao_id = ? ORDER BY serie, componente', [$id])->fetchAll();
$porProfessor = [];
foreach ($itens as $it) {
    $chave = $it['professor_nome'] ?: 'Sem professor indicado';
    $porProfessor[$chave][] = $it;
}
ksort($porProfessor, SORT_NATURAL | SORT_FLAG_CASE);

cabecalho('Lotação · ' . $lot['curso'], 'lotacoes');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h2 class="lt-titulo-pagina mb-1"><?= e($lot['curso']) ?></h2>
        <small class="lt-obs">Salva em <?= e(date('d/m/Y H:i', strtotime($lot['criado_em']))) ?> por <?= e($lot['criado_por_nome']) ?> · <?= e($lot['fonte_pdf']) ?></small>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="lotacoes.php">Voltar</a>
        <button class="btn btn-outline-success btn-sm" type="button" onclick="window.print()"><i class="bi bi-printer me-1"></i>Imprimir</button>
    </div>
</div>

<?php foreach ($porProfessor as $nome => $linhas):
    $tot1 = array_sum(array_column($linhas, 'aulas_sem_1'));
    $tot2 = array_sum(array_column($linhas, 'aulas_sem_2')); ?>
<section class="lt-card mb-3">
    <div class="lt-prof-cab">
        <h3 class="lt-subtitulo mb-0"><?= e($nome) ?></h3>
        <small class="lt-obs"><?= $tot1 ?> aulas/sem (1º) · <?= $tot2 ?> aulas/sem (2º)</small>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Turma</th><th>Componente</th><th class="text-center">Aulas/sem · 1º</th><th class="text-center">Aulas/sem · 2º</th></tr></thead>
            <tbody>
            <?php foreach ($linhas as $l): ?>
                <tr>
                    <td><?= (int)$l['serie'] ?>ª série</td>
                    <td><?= e($l['componente']) ?></td>
                    <td class="text-center"><?= (int)$l['aulas_sem_1'] ?: '—' ?></td>
                    <td class="text-center"><?= (int)$l['aulas_sem_2'] ?: '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endforeach; ?>
<?php rodape(); ?>
