<?php
/* v160 · Acesso dos alunos ao portal (e-mail institucional, senha provisória, liberar/bloquear) e o chat de redação de cada um */
require __DIR__ . '/../includes/app.php';
exigir('alunos.editar');

/* ---- ver o chat de redação de um aluno (só leitura) ---- */
if (isset($_GET['chat'])) {
    $al = q_um('SELECT * FROM alunos WHERE id = ?', [(int)$_GET['chat']]);
    if (!$al) redirecionar('alunos_acesso.php');
    $hist = redacao_historico((int)$al['id'], 400);
    registrar_log('redacao_ver_chat', 'Abriu o chat de redação do aluno', (int)$al['id']);
    $titulo = 'Chat de redação';
    $subtitulo = nome_proprio($al['nome']);
    $menu = 'alunos';
    require __DIR__ . '/../includes/layout_topo.php'; ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="btn btn-light btn-sm" href="javascript:history.back()"><i class="bi bi-arrow-left me-1"></i>Voltar</a>
        <a class="btn btn-light btn-sm" href="aluno.php?id=<?= (int)$al['id'] ?>"><i class="bi bi-person-vcard me-1"></i>Ficha do aluno</a>
        <span class="ms-auto small text-secondary align-self-center"><?= count(array_filter($hist, fn($m) => $m['papel'] === 'aluno')) ?> mensagens do aluno · somente leitura</span>
    </div>
    <div class="rdc-chat card"><div class="card-body">
        <?php if (!$hist): ?><p class="text-secondary mb-0">Este aluno ainda não usou a correção de redação.</p><?php endif; ?>
        <?php foreach ($hist as $m): $eu = $m['papel'] === 'aluno'; ?>
        <div class="rdc-m <?= $eu ? 'eu' : 'ia' ?>">
            <div class="rdc-m-cab"><i class="bi bi-<?= $eu ? 'person' : 'stars' ?>"></i><?= $eu ? 'Aluno' : 'Corretor (IA)' ?> · <?= e(date('d/m/Y H:i', strtotime($m['criado_em']))) ?><?= $m['situacao'] === 'erro' ? ' · <span class="text-danger">não corrigida</span>' : '' ?><?= $m['tema'] ? ' · Tema: ' . e($m['tema']) : '' ?></div>
            <div class="rdc-md"><?= $eu ? nl2br(e($m['conteudo'])) : md_simples($m['conteudo']) ?></div>
        </div>
        <?php endforeach; ?>
    </div></div>
    <?php require __DIR__ . '/../includes/layout_rodape.php'; exit;
}

$turmas = turmas_lista();
$tid = (int)($_GET['turma'] ?? $_POST['turma'] ?? ($turmas[0]['id'] ?? 0));

if (eh_post()) {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    $ids = array_values(array_unique(array_map('intval', (array)($_POST['sel'] ?? []))));
    $volta = 'alunos_acesso.php?turma=' . $tid;

    // 1) e-mails (sempre salvos junto, para não perder o que foi digitado)
    $mudou = 0; $problemas = [];
    foreach ((array)($_POST['email'] ?? []) as $id => $em) {
        $id = (int)$id; $em = mb_strtolower(trim((string)$em));
        $atual = q_um('SELECT id, nome, email FROM alunos WHERE id = ?', [$id]);
        if (!$atual || mb_strtolower((string)$atual['email']) === $em) continue;
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) { $problemas[] = nome_proprio($atual['nome']) . ': e-mail inválido'; continue; }
        if ($em !== '' && q_valor('SELECT id FROM alunos WHERE LOWER(email) = ? AND id <> ?', [$em, $id])) { $problemas[] = nome_proprio($atual['nome']) . ': e-mail já usado por outro aluno'; continue; }
        if ($em !== '' && q_valor('SELECT id FROM usuarios WHERE LOWER(email) = ?', [$em])) { $problemas[] = nome_proprio($atual['nome']) . ': e-mail já é de um usuário da equipe'; continue; }
        q('UPDATE alunos SET email = ? WHERE id = ?', [$em !== '' ? $em : null, $id]);
        $mudou++;
    }
    if ($problemas) flash('warning', 'Não salvei alguns e-mails: ' . implode('; ', array_slice($problemas, 0, 6)) . (count($problemas) > 6 ? '…' : ''));

    // 2) ações nos marcados
    if (in_array($acao, ['liberar', 'nova_senha', 'bloquear'], true)) {
        if (!$ids) { flash('warning', 'Marque pelo menos um aluno.'); redirecionar($volta); }
        $lista = []; $sem_email = 0;
        foreach ($ids as $id) {
            $al = q_um('SELECT id, nome, email, acesso_ativo FROM alunos WHERE id = ?', [$id]);
            if (!$al) continue;
            if ($acao === 'bloquear') { q('UPDATE alunos SET acesso_ativo = 0 WHERE id = ?', [$id]); registrar_log('aluno_acesso', 'Bloqueou o acesso ao portal', $id); continue; }
            if (trim((string)$al['email']) === '') { $sem_email++; continue; }
            $s = aluno_senha_provisoria();
            q('UPDATE alunos SET senha_hash = ?, trocar_senha = 1, acesso_ativo = 1 WHERE id = ?', [password_hash($s, PASSWORD_DEFAULT), $id]);
            registrar_log('aluno_acesso', $acao === 'liberar' ? 'Liberou o acesso ao portal' : 'Gerou nova senha do portal', $id);
            $lista[] = ['nome' => $al['nome'], 'email' => $al['email'], 'senha' => $s];
        }
        if ($acao === 'bloquear') flash('success', count($ids) . ' aluno(s) bloqueado(s). Eles não conseguem mais entrar no portal.');
        else {
            if ($lista) { $_SESSION['senhas_portal'] = ['turma' => $tid, 'lista' => $lista, 't' => time()]; flash('success', count($lista) . ' senha(s) provisória(s) gerada(s). Imprima ou anote agora: elas não aparecem de novo.'); }
            if ($sem_email) flash('warning', $sem_email . ' aluno(s) sem e-mail ficaram de fora. Preencha o e-mail institucional e tente de novo.');
        }
    } elseif ($mudou) flash('success', $mudou . ' e-mail(s) salvo(s).');
    redirecionar($volta);
}

$senhas = $_SESSION['senhas_portal'] ?? null; unset($_SESSION['senhas_portal']);
if ($senhas && time() - $senhas['t'] > 600) $senhas = null;
$turma = null; foreach ($turmas as $t) if ((int)$t['id'] === $tid) $turma = $t;
$alunos = $tid ? q_todos("SELECT a.id, a.nome, a.email, a.acesso_ativo, a.trocar_senha, a.ultimo_acesso, a.senha_hash,
                                 (SELECT COUNT(*) FROM redacao_mensagens m WHERE m.aluno_id = a.id AND m.papel = 'ia' AND m.situacao = 'ok') AS n_red
                            FROM alunos a WHERE a.id IN (SELECT xt.aluno_id FROM aluno_turmas xt WHERE xt.turma_id = ? AND xt.situacao = 'ativo') ORDER BY a.nome", [$tid]) : [];
if (class_exists('Collator')) { $col = new Collator('pt_BR'); usort($alunos, fn($x, $y) => $col->compare($x['nome'], $y['nome'])); }
$aa_cont = ['ativo' => 0, 'pendente' => 0, 'sem' => 0, 'sem_email' => 0];
foreach ($alunos as $a) { if (!trim((string)$a['email'])) $aa_cont['sem_email']++; if (!$a['acesso_ativo']) $aa_cont['sem']++; elseif ($a['trocar_senha'] && !$a['ultimo_acesso']) $aa_cont['pendente']++; else $aa_cont['ativo']++; }

$titulo = 'Acesso dos alunos';
$subtitulo = 'Libere o portal do aluno (correção de redação e avisos) com o e-mail institucional e uma senha provisória.';
$menu = 'alunos';
require __DIR__ . '/../includes/layout_topo.php';
?>
<?php if ($senhas): ?>
<div class="card mb-3 border-warning" id="senhasCard">
    <div class="card-header d-flex align-items-center gap-2"><h2 class="me-auto"><i class="bi bi-key-fill me-1 text-warning"></i>Senhas provisórias geradas</h2>
        <button type="button" class="btn btn-sm btn-primary" onclick="imprimirSenhas()"><i class="bi bi-printer me-1"></i>Imprimir para entregar</button></div>
    <div class="card-body">
        <p class="small text-secondary">Entregue a cada aluno. No primeiro acesso, o sistema pede para ele criar a própria senha. <strong>Esta lista só aparece agora.</strong></p>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0" id="senhasTab">
            <thead><tr><th>Aluno</th><th>E-mail (login)</th><th>Senha provisória</th></tr></thead>
            <tbody><?php foreach ($senhas['lista'] as $s): ?><tr><td><?= e(nome_proprio($s['nome'])) ?></td><td class="font-monospace small"><?= e($s['email']) ?></td><td class="font-monospace fw-bold"><?= e($s['senha']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
    </div>
</div>
<?php endif; ?>

<form method="get" class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <label class="small text-secondary" for="selTurma">Turma</label>
    <select class="form-select form-select-sm w-auto" id="selTurma" name="turma" onchange="this.form.submit()">
        <?php foreach ($turmas as $t): ?><option value="<?= (int)$t['id'] ?>"<?= (int)$t['id'] === $tid ? ' selected' : '' ?>><?= e(turma_nome($t)) ?></option><?php endforeach; ?>
    </select>
    <span class="ms-auto d-flex flex-wrap gap-2 small">
        <span class="aa-chip ok"><i class="bi bi-check-circle-fill"></i><?= $aa_cont['ativo'] ?> com acesso</span>
        <span class="aa-chip pend"><i class="bi bi-hourglass-split"></i><?= $aa_cont['pendente'] ?> aguardando 1º acesso</span>
        <span class="aa-chip sem"><i class="bi bi-dash-circle"></i><?= $aa_cont['sem'] ?> sem acesso</span>
    </span>
    <?php if (pode('ia.config')): ?><a class="btn btn-sm btn-light" href="redacao_ia.php"><i class="bi bi-gear me-1"></i>Configurar a correção</a><?php endif; ?>
</form>

<form method="post" class="card" id="aaForm">
    <?= csrf_campo() ?><input type="hidden" name="turma" value="<?= $tid ?>">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <h2 class="me-auto"><i class="bi bi-people me-1"></i><?= e($turma ? turma_nome($turma) : 'Turma') ?> <span class="text-secondary fw-normal small">· <?= count($alunos) ?> alunos</span></h2>
        <button class="btn btn-sm btn-light" name="acao" value="emails" type="submit"><i class="bi bi-envelope-check me-1"></i>Salvar e-mails</button>
        <button class="btn btn-sm btn-primary" name="acao" value="liberar" type="submit" data-precisa><i class="bi bi-unlock me-1"></i>Liberar e gerar senha</button>
        <button class="btn btn-sm btn-light" name="acao" value="nova_senha" type="submit" data-precisa><i class="bi bi-arrow-repeat me-1"></i>Nova senha</button>
        <button class="btn btn-sm btn-outline-danger" name="acao" value="bloquear" type="submit" data-precisa><i class="bi bi-lock me-1"></i>Bloquear</button>
    </div>
    <?php if ($aa_cont['sem_email']): ?><div class="alert alert-info small m-3 mb-0"><i class="bi bi-info-circle me-1"></i><?= $aa_cont['sem_email'] ?> aluno(s) sem e-mail. Digite o <strong>e-mail institucional</strong> de cada um (é o login dele) e salve. Sem e-mail não dá para liberar.</div><?php endif; ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0 aa-tab">
            <thead><tr><th class="aa-ck"><input class="form-check-input" type="checkbox" id="aaTodos" title="Marcar todos"></th><th>Nº</th><th>Aluno</th><th>E-mail institucional (login)</th><th>Situação</th><th class="text-center">Redações</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($alunos as $i => $a):
                $sit = !$a['acesso_ativo'] ? ['sem', 'Sem acesso', 'dash-circle'] : (($a['trocar_senha'] && !$a['ultimo_acesso']) ? ['pend', 'Aguardando 1º acesso', 'hourglass-split'] : ['ok', 'Com acesso', 'check-circle-fill']); ?>
                <tr>
                    <td class="aa-ck"><input class="form-check-input" type="checkbox" name="sel[]" value="<?= (int)$a['id'] ?>" aria-label="Marcar <?= e(nome_proprio($a['nome'])) ?>"></td>
                    <td class="text-secondary"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></td>
                    <td><strong><?= e(nome_proprio($a['nome'])) ?></strong></td>
                    <td><input class="form-control form-control-sm aa-email" type="email" name="email[<?= (int)$a['id'] ?>]" value="<?= e($a['email']) ?>" placeholder="e-mail institucional" spellcheck="false"></td>
                    <td><span class="aa-chip <?= $sit[0] ?>"><i class="bi bi-<?= $sit[2] ?>"></i><?= $sit[1] ?></span><?php if ($a['ultimo_acesso']): ?><small class="d-block text-secondary">último acesso <?= e(date('d/m H:i', strtotime($a['ultimo_acesso']))) ?></small><?php endif; ?></td>
                    <td class="text-center"><?= (int)$a['n_red'] ?: '<span class="text-secondary">—</span>' ?></td>
                    <td class="text-end"><?php if ((int)$a['n_red']): ?><a class="btn btn-sm btn-light" href="?chat=<?= (int)$a['id'] ?>" title="Ver o chat de redação"><i class="bi bi-chat-text"></i></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$alunos): ?><tr><td colspan="7" class="text-secondary p-4">Nenhum aluno ativo nesta turma.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</form>
<?php
$script_pagina = '<script>
(function(){const f=document.getElementById("aaForm"),t=document.getElementById("aaTodos");
if(t)t.addEventListener("change",()=>f.querySelectorAll("input[name=\'sel[]\']").forEach(c=>c.checked=t.checked));
f.addEventListener("submit",e=>{const b=e.submitter;if(!b||!b.hasAttribute("data-precisa"))return;const n=f.querySelectorAll("input[name=\'sel[]\']:checked").length;
if(!n){e.preventDefault();alert("Marque os alunos primeiro.");return;}
const m={liberar:"Liberar o acesso e gerar senha provisória para "+n+" aluno(s)?",nova_senha:"Gerar nova senha para "+n+" aluno(s)? A senha atual deles deixa de valer.",bloquear:"Bloquear o acesso de "+n+" aluno(s) ao portal?"}[b.value];
if(m&&!confirm(m))e.preventDefault();});})();
function imprimirSenhas(){const w=window.open("","_blank");const linhas=[...document.querySelectorAll("#senhasTab tbody tr")].map(r=>{const c=r.children;return "<div class=\"c\"><b>"+c[0].innerHTML+"</b><span>Portal do aluno · ' . e(site_base_url()) . '/login.php</span><p>Login: <code>"+c[1].innerHTML+"</code></p><p>Senha provisória: <code>"+c[2].innerHTML+"</code></p><small>No primeiro acesso, crie a sua própria senha.</small></div>"}).join("");
w.document.write("<!doctype html><meta charset=utf-8><title>Senhas do portal</title><style>body{font-family:Arial,sans-serif;margin:10mm}.g{display:grid;grid-template-columns:1fr 1fr;gap:6mm}.c{border:1px dashed #555;border-radius:6px;padding:4mm 5mm;break-inside:avoid}.c b{font-size:14px;display:block}.c span,.c small{font-size:11px;color:#555}.c p{margin:2mm 0;font-size:13px}code{font-size:14px;font-weight:bold}</style><div class=g>"+linhas+"</div><script>print()<\/script>");w.document.close();}
</script>';
require __DIR__ . '/../includes/layout_rodape.php';
