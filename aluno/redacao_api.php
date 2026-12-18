<?php
/* v160/v164/v167 · Portal do aluno: envia a redação para a IA (POST) e consulta o andamento (GET ?ver=id). JSON. */
require __DIR__ . '/../includes/app.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$a = aluno_logado();
if (!$a) { http_response_code(401); exit(json_encode(['ok' => false, 'texto' => 'Sua sessão expirou. Entre de novo.'])); }
$_SESSION['ultimo_uso'] = time();

// andamento de uma correção
if (!eh_post()) {
    session_write_close();
    $id = (int)($_GET['ver'] ?? 0);
    $st = redacao_status((int)$a['id'], $id);
    if (empty($st['retomar'])) exit(json_encode($st, JSON_UNESCAPED_UNICODE));
    // v167: a etapa anterior parou no prazo; esta consulta roda a próxima etapa (cada uma abaixo do limite do servidor)
    unset($st['retomar']);
    if (resposta_pode_encerrar()) {
        echo json_encode($st, JSON_UNESCAPED_UNICODE);
        resposta_encerrar();
        redacao_processar($a, $id);
        exit;
    }
    @set_time_limit(300);
    redacao_processar($a, $id);
    exit(json_encode(redacao_status((int)$a['id'], $id), JSON_UNESCAPED_UNICODE));
}

if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit(json_encode(['ok' => false, 'texto' => 'Recarregue a página e tente de novo.'])); }
$texto = trim((string)($_POST['texto'] ?? ''));
$tema = mb_substr(trim((string)($_POST['tema'] ?? '')), 0, 200);
if (mb_strlen($texto) < 2) exit(json_encode(['ok' => false, 'texto' => 'Escreva ou cole o texto antes de enviar.']));
if (mb_strlen($texto) > 12000) exit(json_encode(['ok' => false, 'texto' => 'O texto ficou grande demais (máximo de 12 mil caracteres).']));

$i = redacao_iniciar($a, $texto, $tema);
if (!$i['ok']) exit(json_encode($i, JSON_UNESCAPED_UNICODE));

if (resposta_pode_encerrar()) {
    // responde já e corrige depois: a página consulta o andamento (evita o erro 504 do servidor)
    echo json_encode(['ok' => true, 'pendente' => true, 'id' => $i['id']]);
    resposta_encerrar();
    redacao_processar($a, $i['id']);
    exit;
}
// servidor sem esse recurso: corrige aqui mesmo, sem segurar a sessão
session_write_close();
@set_time_limit(300);
$r = redacao_processar($a, $i['id']);
while (!empty($r['continuar']) && !empty(redacao_status((int)$a['id'], $i['id'])['retomar'])) $r = redacao_processar($a, $i['id']);   // v167
echo json_encode(['ok' => $r['ok'], 'html' => $r['ok'] ? md_simples($r['texto']) : '', 'texto' => $r['ok'] ? '' : $r['texto'],
                  'restam' => $r['restam'] ?? null, 'hora' => date('H:i')], JSON_UNESCAPED_UNICODE);
