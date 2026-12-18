<?php
/* v160 · Correção de redação (portal do aluno): chave da NVIDIA, modelo, instruções de correção e uso */
require __DIR__ . '/../includes/app.php';
exigir('ia.config');

$teste = null;
if (isset($_GET['modelos'])) {   // v161: lista os modelos que a chave pode usar
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode(nvidia_modelos(redacao_cfg()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
if (eh_post()) {
    csrf_verificar();
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'salvar') {
        $ch = preg_replace('/\s+/', '', (string)($_POST['chave'] ?? ''));
        $ch = preg_replace('/^Bearer/i', '', $ch);
        if (!empty($_POST['apagar_chave'])) config_gravar('nvidia_chave', null);
        elseif ($ch !== '') {
            if (!preg_match('/^[A-Za-z0-9_.\-]{20,300}$/', $ch)) { flash('warning', 'A chave colada não parece uma chave da NVIDIA (ela começa com "nvapi-"). Copie de novo pelo botão de copiar do site e cole sem nada antes ou depois.'); redirecionar('redacao_ia.php'); }
            config_gravar('nvidia_chave', $ch);
        }
        $mod = trim((string)($_POST['modelo'] ?? ''));
        config_gravar('nvidia_modelo', preg_match('#^[A-Za-z0-9_.\-/:]{3,120}$#', $mod) ? $mod : null);
        $url = trim((string)($_POST['url'] ?? ''));
        config_gravar('nvidia_url', ($url !== '' && $url !== NVIDIA_URL_PADRAO && preg_match('#^https?://\S+$#', $url)) ? $url : null);
        config_gravar('redacao_instrucoes', trim(str_replace("\r\n", "\n", (string)($_POST['instrucoes'] ?? ''))));
        config_gravar('redacao_cota', (string)max(1, min(100, (int)($_POST['cota'] ?? 5))));
        config_gravar('redacao_contexto', (string)max(0, min(40, (int)($_POST['contexto'] ?? 10))));
        config_gravar('redacao_max_tokens', (string)max(512, min(16384, (int)($_POST['max_tokens'] ?? 4096))));
        $temp = str_replace(',', '.', (string)($_POST['temperatura'] ?? '0.3'));
        config_gravar('redacao_temperatura', (string)max(0, min(1.5, (float)$temp)));
        config_gravar('redacao_pensar', !empty($_POST['pensar']) ? '1' : '0');   // v168
        config_gravar('redacao_ativa', !empty($_POST['ativa']) ? '1' : '0');
        registrar_log('redacao_config', 'Configuração da correção de redação alterada');
        flash('success', 'Correção de redação salva.');
        redirecionar('redacao_ia.php');
    }
    if ($acao === 'testar') {
        // v164: o teste roda em segundo plano (evita o erro 504 do servidor e não trava as outras páginas)
        $cfg = redacao_cfg();
        $txt = trim((string)($_POST['texto_teste'] ?? ''));
        $tema = mb_substr(trim((string)($_POST['tema_teste'] ?? '')), 0, 200);
        $job = ['estado' => 'processando', 'tema' => $tema, 'texto' => $txt, 'inicio' => date('Y-m-d H:i:s'), 'modelo' => $cfg['modelo'], 'etapa' => 0, 'base' => ''];
        config_gravar('redacao_teste_u' . uid(), json_encode($job, JSON_UNESCAPED_UNICODE));
        $fundo = resposta_pode_encerrar();
        if ($fundo) { header('Location: redacao_ia.php?teste=1#rdcTeste'); resposta_encerrar(); }
        else { session_write_close(); @set_time_limit(300); }
        do { $seguir = rdc_teste_etapa($job); } while ($seguir && !$fundo && ($job = rdc_teste_pegar()));   // sem segundo plano: todas as etapas aqui
        if (!$fundo) redirecionar('redacao_ia.php?teste=1#rdcTeste');
        exit;
    }
}

/** v167: uma etapa do teste (no máximo $cfg['prazo'] s, abaixo do limite de 120 s da hospedagem).
 *  Retorna true se a IA não terminou e falta outra etapa (estado 'continuar'). */
function rdc_teste_etapa(array $job): bool
{
    $cfg = redacao_cfg();
    $chave_job = 'redacao_teste_u' . uid();
    $etapa = (int)($job['etapa'] ?? 0); $anterior = (string)($job['base'] ?? '');
    $base_job = ['estado' => 'processando'] + $job;
    $ini = microtime(true);
    $terminou = false;
    register_shutdown_function(function () use (&$terminou, $chave_job, $base_job, $ini, $etapa) {   // v166: o servidor interrompeu o PHP
        if ($terminou) return;
        $seg = round(microtime(true) - $ini);
        try {
            db(true);
            $atual = json_decode((string)q_valor('SELECT valor FROM configuracoes WHERE chave = ?', [$chave_job]), true) ?: $base_job;
            if (trim((string)($atual['parcial'] ?? '')) !== '' && $etapa < 7) {   // v167: já tem texto: segue na próxima etapa
                config_gravar($chave_job, json_encode(['estado' => 'continuar', 'etapa' => $etapa + 1, 'base' => redacao_ponto_corte((string)$atual['parcial']), 'progresso' => date('Y-m-d H:i:s')] + $atual, JSON_UNESCAPED_UNICODE));
                return;
            }
            config_gravar($chave_job, json_encode(['estado' => 'erro', 'resposta' => 'O servidor da escola interrompeu o teste depois de ' . $seg . ' s.', 'seg' => $seg] + $base_job, JSON_UNESCAPED_UNICODE));
            registrar_log('redacao_erro', 'Teste interrompido pelo servidor após ' . $seg . ' s');
        } catch (Throwable $x) {}
    });
    $txt = (string)$job['texto']; $tema = (string)$job['tema'];
    $msgs = [['role' => 'system', 'content' => redacao_sistema(['serie' => 3], $cfg)],
             ['role' => 'user', 'content' => ($tema !== '' ? "Tema da redação: $tema\n\n" : '') . ($txt !== '' ? $txt : 'Responda só com: "Corretor funcionando."')]];
    $r = nvidia_chat(redacao_msgs_continuar($msgs, $anterior), $cfg,
                     function (string $parcial, bool $pensando) use ($chave_job, $base_job, $anterior) {   // v166: mostra o texto enquanto a IA escreve
                         config_gravar($chave_job, json_encode(['parcial' => redacao_juntar($anterior, $parcial), 'pensando' => $pensando, 'progresso' => date('Y-m-d H:i:s')] + $base_job, JSON_UNESCAPED_UNICODE));
                     });
    if (microtime(true) - $ini > 10) db(true);   // v162: reabre a conexão com o banco depois da espera
    $terminou = true;
    $total = round(time() - strtotime((string)$job['inicio']), 1);
    if ($r['ok'] && !empty($r['cortado'])) {
        if ($etapa < 7) {
            $t = redacao_ponto_corte(redacao_juntar($anterior, $r['texto']));
            config_gravar($chave_job, json_encode(['estado' => 'continuar', 'etapa' => $etapa + 1, 'base' => $t, 'parcial' => $t, 'pensando' => false, 'progresso' => date('Y-m-d H:i:s')] + $base_job, JSON_UNESCAPED_UNICODE));
            return true;
        }
        $r = ['ok' => false, 'texto' => 'A correção não terminou em 8 etapas. Escolha um modelo mais rápido.'];
    }
    $texto = $r['ok'] ? redacao_juntar($anterior, $r['texto']) : $r['texto'];
    registrar_log($r['ok'] ? 'redacao_ok' : 'redacao_erro', mb_strimwidth('Teste · ' . $cfg['modelo'] . ' · ' . num($total) . ' s' . ($etapa > 0 ? ' · ' . ($etapa + 1) . ' etapas' : '') . ($r['ok'] ? (!empty($r['tokens']) ? ' · ' . $r['tokens'] . ' tokens' : '') : ' · ' . ($r['tecnico'] ?? $r['texto'])), 0, 250, '…'));
    config_gravar($chave_job, json_encode(['estado' => $r['ok'] ? 'ok' : 'erro', 'tema' => $tema, 'texto' => $txt, 'resposta' => $texto, 'tecnico' => $r['tecnico'] ?? '',
                                           'modelo' => $cfg['modelo'], 'quando' => date('Y-m-d H:i:s'), 'seg' => $total, 'tokens' => $r['tokens'] ?? null, 'etapas' => $etapa + 1], JSON_UNESCAPED_UNICODE));
    return false;
}
/** v167: pega (de forma atômica) um teste que está esperando a próxima etapa. Retorna o job ou null. */
function rdc_teste_pegar(): ?array
{
    $chave_job = 'redacao_teste_u' . uid();
    $bruto = (string)q_valor('SELECT valor FROM configuracoes WHERE chave = ?', [$chave_job]);
    $job = json_decode($bruto, true);
    if (!is_array($job) || ($job['estado'] ?? '') !== 'continuar') return null;
    $job['estado'] = 'processando'; $job['progresso'] = date('Y-m-d H:i:s');
    $st = db()->prepare('UPDATE configuracoes SET valor = ? WHERE chave = ? AND valor = ?');
    $st->execute([json_encode($job, JSON_UNESCAPED_UNICODE), $chave_job, $bruto]);
    return $st->rowCount() === 1 ? $job : null;
}

/* v164: último teste (fica guardado por usuário) */
$job = json_decode((string)config_ler('redacao_teste_u' . uid(), ''), true) ?: null;
if ($job && $job['estado'] === 'processando' && (strtotime($job['progresso'] ?? $job['inicio']) < time() - 120 || strtotime($job['inicio']) < time() - 720)) {
    $job = ['estado' => 'erro', 'resposta' => !empty($job['progresso']) ? 'O teste parou no meio: o servidor da escola interrompeu a correção (sem sinal de vida há 2 minutos).' : 'O teste não chegou a começar no servidor.'] + $job;
    registrar_log('redacao_erro', 'Teste sem sinal de vida' . (!empty($job['progresso']) ? ' (parou após ' . (strtotime($job['progresso']) - strtotime($job['inicio'])) . ' s)' : ' (não começou)'));
    config_gravar('redacao_teste_u' . uid(), json_encode($job, JSON_UNESCAPED_UNICODE));
}
if ($job && $job['estado'] === 'continuar' && strtotime($job['inicio']) < time() - 720) {
    $job = ['estado' => 'erro', 'resposta' => 'O teste demorou demais e não terminou. Escolha um modelo mais rápido.'] + $job;
    config_gravar('redacao_teste_u' . uid(), json_encode($job, JSON_UNESCAPED_UNICODE));
}
if (isset($_GET['teste_status'])) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $pp = trim((string)($job['parcial'] ?? ''));
    $prox = ($job['estado'] ?? '') === 'continuar' ? rdc_teste_pegar() : null;   // v167: roda a próxima etapa
    $resp = json_encode(['estado' => $prox ? 'processando' : ($job['estado'] ?? 'nenhum'), 'html' => $pp !== '' ? md_simples($pp) : '', 'pensando' => !empty($job['pensando']), 'etapa' => (int)($job['etapa'] ?? 0) + 1], JSON_UNESCAPED_UNICODE);
    if (!$prox) exit($resp);
    if (resposta_pode_encerrar()) { echo $resp; resposta_encerrar(); rdc_teste_etapa($prox); exit; }
    session_write_close(); @set_time_limit(300);
    rdc_teste_etapa($prox);
    exit($resp);
}
$testando = $job && in_array($job['estado'], ['processando', 'continuar'], true);
if ($job && !$testando && isset($_GET['teste'])) {
    $teste = ['ok' => $job['estado'] === 'ok', 'texto' => (string)$job['resposta'], 'tecnico' => $job['tecnico'] ?? '', 'seg' => $job['seg'] ?? 0, 'tokens' => $job['tokens'] ?? null, 'etapas' => (int)($job['etapas'] ?? 1), 'enviado' => $job['texto'], 'tema' => $job['tema']];
}

$cfg = redacao_cfg();
$chave_vis = $cfg['chave'] !== '' ? substr($cfg['chave'], 0, 9) . str_repeat('•', 10) . substr($cfg['chave'], -4) : '';
$hoje = date('Y-m-d 00:00:00'); $mes = date('Y-m-01 00:00:00');
$st = q_um("SELECT SUM(papel = 'ia' AND situacao = 'ok' AND criado_em >= ?) AS hoje, SUM(papel = 'ia' AND situacao = 'ok' AND criado_em >= ?) AS mes,
                   COUNT(DISTINCT CASE WHEN criado_em >= ? THEN aluno_id END) AS alunos_mes, SUM(papel = 'aluno' AND situacao = 'erro' AND criado_em >= ?) AS erros_mes,
                   SUM(CASE WHEN criado_em >= ? THEN tokens END) AS tokens_mes
              FROM redacao_mensagens", [$hoje, $mes, $mes, $mes, $mes]) ?: [];
$n_acesso = (int)q_valor('SELECT COUNT(*) FROM alunos WHERE acesso_ativo = 1');
$recentes = q_todos("SELECT a.id, a.nome, COUNT(*) AS n, MAX(m.criado_em) AS ultimo,
                            (SELECT t.serie FROM aluno_turmas xa JOIN turmas t ON t.id = xa.turma_id WHERE xa.aluno_id = a.id ORDER BY xa.ano_letivo DESC LIMIT 1) AS serie,
                            (SELECT t.letra FROM aluno_turmas xa JOIN turmas t ON t.id = xa.turma_id WHERE xa.aluno_id = a.id ORDER BY xa.ano_letivo DESC LIMIT 1) AS letra
                       FROM redacao_mensagens m JOIN alunos a ON a.id = m.aluno_id
                      WHERE m.papel = 'ia' AND m.situacao = 'ok' AND m.criado_em >= ? GROUP BY a.id, a.nome ORDER BY ultimo DESC LIMIT 15", [$mes]);
$exemplo = "Corrija a redação no modelo do ENEM (texto dissertativo-argumentativo).\n\n1. Avalie as 5 competências do ENEM, cada uma de 0 a 200 pontos (0, 40, 80, 120, 160 ou 200):\n   - C1: domínio da norma padrão da língua escrita;\n   - C2: compreensão da proposta e do tema, e estrutura dissertativo-argumentativa;\n   - C3: seleção e organização das informações e argumentos;\n   - C4: coesão (conectivos e mecanismos linguísticos);\n   - C5: proposta de intervenção (agente, ação, meio, finalidade e detalhamento), respeitando os direitos humanos.\n2. Para cada competência, diga a nota e explique o motivo em 2 ou 3 frases, citando trechos do texto.\n3. Liste os erros de gramática e ortografia encontrados, com a forma correta.\n4. Dê a nota final (soma das competências, de 0 a 1000).\n5. Termine com 3 dicas práticas para a próxima redação.\n\nSe o texto tiver menos de 7 linhas, fugir totalmente do tema ou não for dissertativo-argumentativo, explique o motivo e dê nota zero, como no ENEM.";

$titulo = 'Correção de redação';
$subtitulo = 'IA da NVIDIA que corrige as redações dos alunos no portal do aluno, seguindo as instruções da escola.';
$menu = 'site';
require __DIR__ . '/../includes/layout_topo.php';
require __DIR__ . '/../includes/site_abas.php';
?>
<div class="rdc-kpis mb-3">
    <div class="rdc-k <?= $cfg['chave'] !== '' && $cfg['ativa'] ? 'ok' : 'falta' ?>"><i class="bi bi-<?= $cfg['chave'] === '' ? 'key' : ($cfg['ativa'] ? 'check-circle-fill' : 'pause-circle-fill') ?>"></i><div><b><?= $cfg['chave'] === '' ? 'Falta a chave' : ($cfg['ativa'] ? 'Ligada' : 'Pausada') ?></b><small><?= e($cfg['modelo']) ?></small></div></div>
    <div class="rdc-k"><i class="bi bi-calendar-day"></i><div><b><?= (int)($st['hoje'] ?? 0) ?></b><small>correções hoje</small></div></div>
    <div class="rdc-k"><i class="bi bi-calendar3"></i><div><b><?= (int)($st['mes'] ?? 0) ?></b><small>correções no mês</small></div></div>
    <div class="rdc-k"><i class="bi bi-people"></i><div><b><?= (int)($st['alunos_mes'] ?? 0) ?> <span>de <?= $n_acesso ?></span></b><small>alunos usaram no mês</small></div></div>
    <?php if ((int)($st['erros_mes'] ?? 0)): ?><div class="rdc-k aviso"><i class="bi bi-exclamation-triangle"></i><div><b><?= (int)$st['erros_mes'] ?></b><small>falhas no mês</small></div></div><?php endif; ?>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <form method="post" class="card" id="rdcForm">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
            <div class="card-header"><h2><i class="bi bi-journal-check me-1"></i>Instruções de correção</h2></div>
            <div class="card-body">
                <p class="small text-secondary mb-2">Escreva aqui como a IA deve corrigir: critérios, notas, o que comentar e como responder. Ela segue estas instruções em <strong>toda</strong> correção, junto com o conhecimento dela. Pode ser bem detalhado.</p>
                <textarea class="form-control rdc-instr" name="instrucoes" id="rdcInstr" rows="16" placeholder="Ex.: Corrija no modelo do ENEM, com as 5 competências de 0 a 200…"><?= e($cfg['instrucoes']) ?></textarea>
                <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
                    <button type="button" class="btn btn-sm btn-light" id="rdcExemplo"><i class="bi bi-magic me-1"></i>Inserir modelo de exemplo (ENEM)</button>
                    <span class="small text-secondary ms-auto" id="rdcConta"></span>
                </div>
                <hr>
                <div class="row g-3">
                    <div class="col-sm-6"><label class="form-label" for="rdcCota">Correções por aluno por dia</label><input class="form-control" type="number" min="1" max="100" id="rdcCota" name="cota" value="<?= $cfg['cota'] ?>"><div class="form-text">Perguntas de dúvida também contam.</div></div>
                    <div class="col-sm-6"><label class="form-label" for="rdcCtx">Mensagens anteriores lembradas</label><input class="form-control" type="number" min="0" max="40" id="rdcCtx" name="contexto" value="<?= $cfg['contexto'] ?>"><div class="form-text">Quantas mensagens do chat do aluno vão junto, para a IA lembrar da conversa.</div></div>
                </div>
                <label class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="ativa" value="1"<?= $cfg['ativa'] ? ' checked' : '' ?>> Correção ligada para os alunos</label>
            </div>
            <div class="card-header border-top"><h2><i class="bi bi-cpu me-1"></i>API da NVIDIA</h2></div>
            <div class="card-body">
                <label class="form-label" for="rdcChave">Chave da API</label>
                <input class="form-control font-monospace small" id="rdcChave" name="chave" type="password" placeholder="<?= $chave_vis ? e($chave_vis) . '  (deixe vazio para manter)' : 'nvapi-…' ?>" autocomplete="new-password" spellcheck="false">
                <div class="form-text">Crie em <a href="https://build.nvidia.com/" target="_blank" rel="noopener">build.nvidia.com</a> › entre com a conta › escolha um modelo › <em>Get API Key</em>. Trate como senha.</div>
                <?php if ($chave_vis): ?><label class="form-check small mt-2 text-danger"><input class="form-check-input" type="checkbox" name="apagar_chave" value="1"> Apagar a chave salva</label><?php endif; ?>
                <label class="form-label mt-3" for="rdcModelo">Modelo</label>
                <div class="input-group">
                    <input class="form-control font-monospace small" id="rdcModelo" name="modelo" value="<?= e($cfg['modelo']) ?>" spellcheck="false">
                    <button class="btn btn-light border" type="button" id="rdcVerMod"<?= $cfg['chave'] === '' ? ' disabled title="Salve a chave primeiro"' : '' ?>><i class="bi bi-list-ul me-1"></i>Ver disponíveis</button>
                </div>
                <div class="rdc-mods mt-2" id="rdcMods" hidden>
                    <input class="form-control form-control-sm mb-2" id="rdcModBusca" placeholder="Filtrar (ex.: llama, qwen, deepseek)…">
                    <div class="rdc-mods-lista" id="rdcModLista"></div>
                </div>
                <div class="form-text">Toque em <strong>Ver disponíveis</strong> para buscar na NVIDIA os modelos que a sua chave pode usar (os mais indicados aparecem primeiro), escolha um, salve e faça um teste. Se um modelo for desativado pela NVIDIA, é só trocar aqui.</div>
                <details class="mt-3 small">
                    <summary>Opções avançadas</summary>
                    <div class="row g-2 mt-1">
                        <div class="col-sm-6"><label class="form-label" for="rdcTemp">Temperatura (0 a 1,5)</label><input class="form-control form-control-sm" id="rdcTemp" name="temperatura" value="<?= e((string)$cfg['temperatura']) ?>"><div class="form-text">Mais baixo = correções mais consistentes.</div></div>
                        <div class="col-sm-6"><label class="form-label" for="rdcTok">Tamanho máximo da resposta (tokens)</label><input class="form-control form-control-sm" type="number" min="512" max="16384" id="rdcTok" name="max_tokens" value="<?= $cfg['max_tokens'] ?>"></div>
                        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="rdcPensar" name="pensar" value="1" <?= $cfg['pensar'] ? 'checked' : '' ?>><label class="form-check-label" for="rdcPensar">Deixar a IA "pensar" antes de responder (raciocínio)</label></div>
                            <div class="form-text">Só vale para modelos com raciocínio (Nemotron 3, Qwen3, DeepSeek…). <strong>Desligado é o recomendado</strong>: a correção sai bem mais rápido. Ligado, o modelo pode passar minutos pensando e gastar o tamanho máximo da resposta antes de escrever (use 16384 tokens).</div></div>
                        <div class="col-12"><label class="form-label" for="rdcUrl">Endereço da API</label><input class="form-control form-control-sm font-monospace" id="rdcUrl" name="url" value="<?= e($cfg['url']) ?>" spellcheck="false"></div>
                    </div>
                </details>
                <button class="btn btn-primary w-100 mt-3" type="submit"><i class="bi bi-check2 me-1"></i>Salvar</button>
            </div>
        </form>
    </div>

    <div class="col-xl-5">
        <form method="post" class="card" id="rdcTeste">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="testar">
            <div class="card-header"><h2><i class="bi bi-play-circle me-1"></i>Testar a correção</h2></div>
            <div class="card-body">
                <p class="small text-secondary mb-2">Cole uma redação para ver como a IA corrige com as instruções <strong>salvas</strong>. O teste não fica no chat de nenhum aluno. Vazio = só testa a conexão.</p>
                <input class="form-control form-control-sm mb-2" name="tema_teste" maxlength="200" placeholder="Tema (opcional)" value="<?= e($teste['tema'] ?? ($testando ? $job['tema'] : '')) ?>">
                <textarea class="form-control small" name="texto_teste" rows="6" placeholder="Cole a redação de teste…"><?= e($teste['enviado'] ?? ($testando ? $job['texto'] : '')) ?></textarea>
                <button class="btn btn-light w-100 mt-2" type="submit" id="rdcTestar"<?= $cfg['chave'] === '' ? ' disabled title="Salve a chave primeiro"' : ($testando ? ' disabled' : '') ?>><?= $testando ? '<span class="spinner-border spinner-border-sm me-1"></span>Corrigindo…' : '<i class="bi bi-send me-1"></i>Testar agora' ?></button>
                <?php if ($testando): ?>
                <div class="rdc-res mt-3" id="rdcAndamento" data-testando="1"><div class="rdc-res-cab"><span class="spinner-border spinner-border-sm"></span>A IA está corrigindo… <span class="ms-auto fw-normal" id="rdcSeg"></span></div>
                    <div class="rdc-md small text-secondary" id="rdcParcial">Começou às <?= e(date('H:i:s', strtotime($job['inicio']))) ?>. O texto aparece aqui enquanto a IA escreve. Pode navegar por outras páginas do painel enquanto isso.</div></div>
                <?php endif; ?>
                <?php if ($teste): ?>
                <div class="rdc-res <?= $teste['ok'] ? 'ok' : 'erro' ?> mt-3">
                    <div class="rdc-res-cab"><i class="bi bi-<?= $teste['ok'] ? 'check-circle-fill' : 'x-octagon-fill' ?>"></i><?= $teste['ok'] ? 'Resposta em ' . num($teste['seg']) . ' s' . ($teste['etapas'] > 1 ? ' · ' . $teste['etapas'] . ' etapas' : '') . (!empty($teste['tokens']) ? ' · ' . $teste['tokens'] . ' tokens' : '') : 'Falhou' ?>
                        <?php if ($teste['ok']): ?><a class="btn btn-sm btn-light ms-auto rdc-pdf" href="redacao_teste_pdf.php" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-1"></i>Exportar PDF</a><?php endif; ?></div>
                    <div class="rdc-md"><?= $teste['ok'] ? md_simples($teste['texto']) : e($teste['texto']) . (!empty($teste['tecnico']) ? '<br><small class="text-secondary">' . e($teste['tecnico']) . '</small>' : '') ?></div>
                </div>
                <?php endif; ?>
            </div>
        </form>

        <div class="card mt-3">
            <div class="card-header"><h2><i class="bi bi-clock-history me-1"></i>Quem usou este mês</h2></div>
            <?php if (!$recentes): ?>
            <div class="card-body small text-secondary">Nenhuma correção este mês.<?= $n_acesso ? '' : ' Ainda nenhum aluno tem acesso ao portal: libere em <a href="alunos_acesso.php">Acesso dos alunos</a>.' ?></div>
            <?php else: ?>
            <ul class="list-group list-group-flush small">
                <?php foreach ($recentes as $r): ?>
                <li class="list-group-item d-flex align-items-center gap-2">
                    <div class="flex-grow-1 min-w-0"><strong class="d-block text-truncate"><?= e(nome_proprio($r['nome'])) ?></strong><span class="text-secondary"><?= $r['serie'] ? e($r['serie'] . 'º ' . $r['letra'] . ' · ') : '' ?>última em <?= e(date('d/m H:i', strtotime($r['ultimo']))) ?></span></div>
                    <span class="badge text-bg-light"><?= (int)$r['n'] ?></span>
                    <?php if (pode('alunos.editar')): ?><a class="btn btn-sm btn-light" href="alunos_acesso.php?chat=<?= (int)$r['id'] ?>" title="Ver o chat"><i class="bi bi-chat-text"></i></a><?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php if (pode('alunos.editar')): ?><div class="card-footer"><a class="small" href="alunos_acesso.php"><i class="bi bi-person-lock me-1"></i>Acesso dos alunos ao portal</a></div><?php endif; ?>
        </div>

        <?php /* v166: diagnóstico das últimas correções (tempo, modelo e falhas) e do servidor */
        $dg = redacao_diag_servidor();
        $eventos = q_todos("SELECT acao, detalhe, criado_em FROM log_atividades WHERE acao IN ('redacao_ok', 'redacao_erro') ORDER BY id DESC LIMIT 12"); ?>
        <div class="card mt-3" id="diagnostico">
            <div class="card-header"><h2><i class="bi bi-activity me-1"></i>Diagnóstico</h2></div>
            <div class="card-body small pb-2">
                <div class="rdc-dg">
                    <span class="<?= $dg['fundo'] ? 'ok' : 'av' ?>"><i class="bi bi-<?= $dg['fundo'] ? 'check-circle-fill' : 'exclamation-triangle-fill' ?>"></i><?= $dg['fundo'] ? 'Segundo plano ativo' : 'Sem segundo plano' ?></span>
                    <span><i class="bi bi-hourglass-split"></i>Limite do PHP: <?= $dg['max_execution_time'] ? $dg['max_execution_time'] . ' s' : 'sem limite' ?><?= $dg['set_time_limit'] ? '' : ' (fixo)' ?></span>
                    <span><i class="bi bi-layers"></i>Correção em etapas de até <?= $cfg['prazo'] ?> s (o servidor da escola encerra processos de 120 s)</span>
                    <span><i class="bi bi-cpu"></i><?= e($dg['sapi']) ?> · PHP <?= e($dg['php']) ?></span>
                </div>
            </div>
            <?php if (!$eventos): ?>
            <div class="card-body pt-0 small text-secondary">Ainda não há correções registradas.</div>
            <?php else: ?>
            <ul class="list-group list-group-flush small rdc-ev">
                <?php foreach ($eventos as $ev): $okv = $ev['acao'] === 'redacao_ok'; ?>
                <li class="list-group-item d-flex gap-2"><i class="bi bi-<?= $okv ? 'check-circle-fill text-success' : 'x-circle-fill text-danger' ?>"></i>
                    <div class="min-w-0"><span class="text-secondary"><?= e(date('d/m H:i:s', strtotime($ev['criado_em']))) ?></span> · <?= e((string)$ev['detalhe']) ?></div></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
$script_pagina = '<script>
(function(){const t=document.getElementById("rdcInstr"),c=document.getElementById("rdcConta"),ex=' . json_encode($exemplo, JSON_UNESCAPED_UNICODE) . ';
const at=()=>{c.textContent=t.value.length.toLocaleString("pt-BR")+" caracteres";};t.addEventListener("input",at);at();
document.getElementById("rdcExemplo").addEventListener("click",()=>{if(t.value.trim()&&!confirm("Trocar o texto atual pelo modelo de exemplo?"))return;t.value=ex;at();t.focus();});
const vm=document.getElementById("rdcVerMod"),bx=document.getElementById("rdcMods"),li=document.getElementById("rdcModLista"),bu=document.getElementById("rdcModBusca"),mi=document.getElementById("rdcModelo");let todos=[];
const des=()=>{const q=bu.value.trim().toLowerCase();const l=todos.filter(m=>!q||m.toLowerCase().includes(q));li.innerHTML=l.length?l.map(m=>"<button type=\"button\" class=\"rdc-mod"+(m===mi.value?" ativo":"")+"\" data-m=\""+m.replace(/"/g,"")+"\">"+m.replace(/</g,"&lt;")+"</button>").join(""):"<p class=\"small text-secondary mb-0\">Nenhum modelo com esse nome.</p>";};
if(vm)vm.addEventListener("click",async()=>{bx.hidden=false;li.innerHTML="<p class=\"small text-secondary mb-0\"><span class=\"spinner-border spinner-border-sm me-1\"></span>Buscando na NVIDIA…</p>";
try{const j=await (await fetch("redacao_ia.php?modelos=1",{credentials:"same-origin"})).json();if(!j.ok){li.innerHTML="<p class=\"small text-danger mb-0\">"+j.erro+"</p>";return;}todos=j.modelos;des();bu.focus();}catch(e){li.innerHTML="<p class=\"small text-danger mb-0\">Não foi possível buscar agora.</p>";}});
bu.addEventListener("input",des);li.addEventListener("click",e=>{const b=e.target.closest(".rdc-mod");if(!b)return;mi.value=b.dataset.m;des();mi.classList.add("is-valid");setTimeout(()=>mi.classList.remove("is-valid"),1500);});
const f=document.getElementById("rdcTeste"),b=document.getElementById("rdcTestar");f.addEventListener("submit",()=>{b.disabled=true;b.innerHTML="<span class=\"spinner-border spinner-border-sm me-1\"></span>Enviando…";});
const and=document.getElementById("rdcAndamento");if(and){const t0=Date.now()-' . (int)max(0, time() - strtotime($job['inicio'] ?? 'now')) * 1000 . ',sg=document.getElementById("rdcSeg");
setInterval(()=>{sg.textContent=Math.round((Date.now()-t0)/1000)+" s";},1000);
const ver=async()=>{try{const j=await (await fetch("redacao_ia.php?teste_status=1",{credentials:"same-origin",cache:"no-store"})).json();if(j.estado!=="processando"&&j.estado!=="continuar"){location.replace("redacao_ia.php?teste="+Date.now()+"#rdcTeste");return;}const pc=document.getElementById("rdcParcial");if(j.html){pc.className="rdc-md";pc.innerHTML=j.html;}else if(j.pensando){pc.textContent="A IA está analisando a redação antes de escrever…";}}catch(e){}setTimeout(ver,3000);};setTimeout(ver,2500);}
})();
</script>';
require __DIR__ . '/../includes/layout_rodape.php';
