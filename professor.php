<?php
/* Lotação individual de um professor: todas as lotações salvas em que ele aparece. */
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
exigir_login();

$id = (int)($_GET['id'] ?? 0);
$prof = $id ? q('esc', "SELECT id, nome, nome_exibicao FROM usuarios WHERE id = ? AND perfil = 'professor'", [$id])->fetch() : false;
if (!$prof) {
    http_response_code(404);
    cabecalho('Professor não encontrado');
    echo '<div class="lt-card"><p class="mb-0">Professor não encontrado no cadastro.</p></div>';
    rodape();
    exit;
}

$itens = q('lot', 'SELECT l.id AS lotacao_id, l.curso, l.criado_em, i.serie, i.componente, i.aulas_sem_1, i.aulas_sem_2
                  FROM lotacao_itens i JOIN lotacoes l ON l.id = i.lotacao_id
                  WHERE i.professor_id = ? ORDER BY l.criado_em DESC, i.serie, i.componente', [$id])->fetchAll();

$porLotacao = [];
foreach ($itens as $it) $porLotacao[$it['lotacao_id']][] = $it;

cabecalho('Lotação de ' . ($prof['nome_exibicao'] ?: $prof['nome']), 'professores');
?>
<h2 class="lt-titulo-pagina"><?= e($prof['nome_exibicao'] ?: $prof['nome']) ?></h2>
<p class="lt-obs mb-3"><a href="professores.php">← Voltar aos professores</a></p>

<?php if (!$porLotacao): ?>
    <div class="lt-card"><p class="mb-0">Este professor ainda não aparece em nenhuma lotação salva.</p></div>
<?php endif; ?>

<?php foreach ($porLotacao as $lotacaoId => $linhas):
    $tot1 = array_sum(array_column($linhas, 'aulas_sem_1'));
    $tot2 = array_sum(array_column($linhas, 'aulas_sem_2'));
    $cab = $linhas[0]; ?>
<section class="lt-card mb-3">
    <div class="lt-prof-cab">
        <h3 class="lt-subtitulo mb-0"><?= e($cab['curso']) ?></h3>
        <small class="lt-obs">Salva em <?= e(date('d/m/Y H:i', strtotime($cab['criado_em']))) ?> · <a href="lotacao.php?id=<?= (int)$lotacaoId ?>">Ver lotação completa</a></small>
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
            <tfoot><tr class="lt-total"><th colspan="2">Total por semana</th><th class="text-center"><?= $tot1 ?></th><th class="text-center"><?= $tot2 ?></th></tr></tfoot>
        </table>
    </div>
</section>
<?php endforeach; ?>
<?php rodape(); ?>
