<?php
/* Professores do cadastro da escola, com as lotações em que cada um aparece. */
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
exigir_login();

$profs = q('esc', "SELECT id, nome, nome_exibicao, email FROM usuarios WHERE ativo = 1 AND perfil = 'professor' ORDER BY nome")->fetchAll();
$contagem = [];
foreach (q('lot', 'SELECT professor_id, COUNT(DISTINCT lotacao_id) AS n FROM lotacao_itens WHERE professor_id IS NOT NULL GROUP BY professor_id')->fetchAll() as $r) {
    $contagem[(int)$r['professor_id']] = (int)$r['n'];
}

cabecalho('Professores', 'professores');
?>
<h2 class="lt-titulo-pagina">Professores</h2>
<p class="lt-obs mb-3">Lista do cadastro da escola. A lotação de cada professor aparece ao abrir o nome.</p>

<?php if (!$profs): ?>
    <div class="lt-card"><p class="mb-0">Nenhum professor ativo encontrado no cadastro da escola.</p></div>
<?php else: ?>
<div class="lt-card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Professor(a)</th><th>E-mail</th><th class="text-center">Lotações</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($profs as $p): ?>
                <tr>
                    <td><?= e($p['nome_exibicao'] ?: $p['nome']) ?></td>
                    <td class="lt-obs"><?= e($p['email']) ?></td>
                    <td class="text-center"><?= $contagem[(int)$p['id']] ?? 0 ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-success" href="professor.php?id=<?= (int)$p['id'] ?>">Ver lotação</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php rodape(); ?>
