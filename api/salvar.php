<?php
/* Grava uma lotação (JSON). Só para quem entrou no sistema e com o token da página. */
require __DIR__ . '/../includes/app.php';
header('Content-Type: application/json; charset=utf-8');

function responder(int $codigo, array $corpo): never
{
    http_response_code($codigo);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
}

$u = usuario_logado();
if (!$u) responder(401, ['ok' => false, 'erro' => 'Sessão expirada. Entre de novo.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['ok' => false, 'erro' => 'Método não permitido.']);
if (!csrf_valido((string)($_SERVER['HTTP_X_CSRF'] ?? ''))) responder(403, ['ok' => false, 'erro' => 'Sessão inválida. Atualize a página.']);

$dados = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($dados)) responder(400, ['ok' => false, 'erro' => 'Dados inválidos.']);

$curso = trim((string)($dados['curso'] ?? ''));
$fonte = mb_substr(trim((string)($dados['fonte_pdf'] ?? '')), 0, 200);
$itens = $dados['itens'] ?? null;
if ($curso === '' || mb_strlen($curso) > 160) responder(400, ['ok' => false, 'erro' => 'Informe o nome do curso.']);
if (!is_array($itens) || !$itens || count($itens) > 500) responder(400, ['ok' => false, 'erro' => 'A lotação está vazia.']);

$tipos = ['base_comum', 'tecnica', 'diversificada'];
$limpos = [];
foreach ($itens as $it) {
    $serie = (int)($it['serie'] ?? 0);
    $componente = trim((string)($it['componente'] ?? ''));
    $tipo = in_array($it['tipo'] ?? '', $tipos, true) ? $it['tipo'] : 'base_comum';
    $a1 = (int)($it['aulas_sem_1'] ?? 0);
    $a2 = (int)($it['aulas_sem_2'] ?? 0);
    $profId = isset($it['professor_id']) && $it['professor_id'] !== '' ? (int)$it['professor_id'] : null;
    if ($serie < 1 || $serie > 9 || mb_strlen($componente) < 2 || mb_strlen($componente) > 160) continue;
    if ($a1 < 0 || $a1 > 99 || $a2 < 0 || $a2 > 99) responder(400, ['ok' => false, 'erro' => 'Aulas por semana fora do intervalo.']);
    $limpos[] = ['serie' => $serie, 'componente' => $componente, 'tipo' => $tipo, 'a1' => $a1, 'a2' => $a2, 'prof' => $profId];
}
if (!$limpos) responder(400, ['ok' => false, 'erro' => 'Nenhum componente válido.']);

/* Confere se os professores indicados existem no cadastro da escola */
$idsProf = array_values(array_unique(array_filter(array_column($limpos, 'prof'))));
$nomesProf = [];
if ($idsProf) {
    $marcas = implode(',', array_fill(0, count($idsProf), '?'));
    foreach (q('esc', "SELECT id, COALESCE(NULLIF(nome_exibicao, ''), nome) AS nome FROM usuarios WHERE perfil = 'professor' AND id IN ($marcas)", $idsProf)->fetchAll() as $p) {
        $nomesProf[(int)$p['id']] = $p['nome'];
    }
    foreach ($idsProf as $pid) {
        if (!isset($nomesProf[$pid])) responder(400, ['ok' => false, 'erro' => 'Um dos professores não está no cadastro da escola.']);
    }
}

$pdo = db('lot');
$pdo->beginTransaction();
try {
    q('lot', 'INSERT INTO lotacoes (curso, fonte_pdf, criado_por, criado_por_nome) VALUES (?, ?, ?, ?)', [$curso, $fonte, $u['id'], $u['nome_exibicao'] ?: $u['nome']]);
    $id = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO lotacao_itens (lotacao_id, serie, componente, tipo, aulas_sem_1, aulas_sem_2, professor_id, professor_nome) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($limpos as $l) {
        $ins->execute([$id, $l['serie'], $l['componente'], $l['tipo'], $l['a1'], $l['a2'], $l['prof'], $l['prof'] ? $nomesProf[$l['prof']] : null]);
    }
    $pdo->commit();
} catch (Throwable $erro) {
    $pdo->rollBack();
    responder(500, ['ok' => false, 'erro' => 'Não consegui salvar a lotação. Tente de novo.']);
}
responder(200, ['ok' => true, 'id' => $id]);
