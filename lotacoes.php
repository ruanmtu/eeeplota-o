<?php
/* Lista das lotações já salvas. */
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
exigir_login();

$lista = q('lot', 'SELECT l.id, l.curso, l.fonte_pdf, l.criado_por_nome, l.criado_em,
                  (SELECT COUNT(*) FROM lotacao_itens i WHERE i.lotacao_id = l.id) AS componentes,
                  (SELECT COUNT(DISTINCT i.professor_id) FROM lotacao_itens i WHERE i.lotacao_id = l.id AND i.professor_id IS NOT NULL) AS professores
                  FROM lotacoes l ORDER BY l.criado_em DESC')->fetchAll();

cabecalho('Lotações geradas', 'lotacoes');
?>
<h2 class="lt-titulo-pagina">Lotações geradas</h2>
<p class="lt-obs mb-3">Lotações salvas a partir das matrizes em PDF.</p>

<?php if (!$lista): ?>
    <div class="lt-card"><p class="mb-0">Nenhuma lotação salva ainda. <a href="gerar.php">Gerar lotação</a>.</p></div>
<?php else: ?>
<div class="lt-card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Curso</th><th>Salva em</th><th>Por</th><th class="text-center">Componentes</th><th class="text-center">Professores</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($lista as $l): ?>
                <tr>
                    <td><?= e($l['curso']) ?><div class="lt-obs"><?= e($l['fonte_pdf']) ?></div></td>
                    <td><?= e(date('d/m/Y H:i', strtotime($l['criado_em']))) ?></td>
                    <td><?= e($l['criado_por_nome']) ?></td>
                    <td class="text-center"><?= (int)$l['componentes'] ?></td>
                    <td class="text-center"><?= (int)$l['professores'] ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-success" href="lotacao.php?id=<?= (int)$l['id'] ?>">Abrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php rodape(); ?>
