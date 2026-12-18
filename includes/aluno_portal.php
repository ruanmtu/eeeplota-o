<?php
/* =====================================================================
 *  v160 · Portal do aluno
 *  - O aluno entra pelo mesmo login.php, com o e-mail institucional
 *    cadastrado na ficha dele (alunos.email) e a senha gerada pela gestão.
 *    A sessão do aluno é separada da sessão da equipe ($_SESSION['aluno_id']).
 *  - Correção de redação com a IA da NVIDIA (API compatível com OpenAI):
 *    cada aluno tem UM chat, guardado em redacao_mensagens. As instruções
 *    de correção são escritas pela gestão (Configurações › Correção de redação)
 *    e vão como mensagem de sistema em toda correção.
 * ===================================================================== */

const NVIDIA_URL_PADRAO = 'https://integrate.api.nvidia.com/v1/chat/completions';
const NVIDIA_MODELO_PADRAO = 'meta/llama-3.3-70b-instruct';

function aluno_portal_migrar(): void
{
    if (config_ler('migracao_v160_portal')) return;
    try {
        $pdo = db();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') return;
        $tem = fn(string $c) => (bool)q_valor("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alunos' AND COLUMN_NAME = ?", [$c]);
        if (!$tem('senha_hash')) $pdo->exec('ALTER TABLE alunos ADD COLUMN senha_hash VARCHAR(255) NULL');
        if (!$tem('acesso_ativo')) $pdo->exec('ALTER TABLE alunos ADD COLUMN acesso_ativo TINYINT(1) NOT NULL DEFAULT 0');
        if (!$tem('trocar_senha')) $pdo->exec('ALTER TABLE alunos ADD COLUMN trocar_senha TINYINT(1) NOT NULL DEFAULT 1');
        if (!$tem('ultimo_acesso')) $pdo->exec('ALTER TABLE alunos ADD COLUMN ultimo_acesso DATETIME NULL');
        $pdo->exec("CREATE TABLE IF NOT EXISTS redacao_mensagens (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            aluno_id INT UNSIGNED NOT NULL,
            papel VARCHAR(10) NOT NULL,              -- aluno | ia
            conteudo MEDIUMTEXT NOT NULL,
            tema VARCHAR(200) NULL,                  -- tema da redação (quando o aluno informa)
            situacao VARCHAR(20) NOT NULL DEFAULT 'ok', -- ok | erro
            tokens INT UNSIGNED NULL,
            criado_em DATETIME NOT NULL,
            PRIMARY KEY (id), KEY idx_red_aluno (aluno_id, id),
            CONSTRAINT fk_red_aluno FOREIGN KEY (aluno_id) REFERENCES alunos (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        config_gravar('migracao_v160_portal', date('Y-m-d H:i:s'));
    } catch (Throwable $e) { /* tenta de novo no próximo acesso */ }
}

/* ------------------------------ sessão ------------------------------ */

/** Aluno logado (dados frescos do banco) */
function aluno_logado(): ?array
{
    static $a = false;
    if ($a !== false) return $a;
    $id = (int)($_SESSION['aluno_id'] ?? 0);
    if (!$id) return $a = null;
    $r = q_um('SELECT a.*, t.serie, t.letra, c.nome AS curso FROM alunos a
                 LEFT JOIN turmas t ON t.id = COALESCE((SELECT xa.turma_id FROM aluno_turmas xa WHERE xa.aluno_id = a.id ORDER BY xa.ano_letivo DESC LIMIT 1), a.turma_id)
                 LEFT JOIN cursos c ON c.id = t.curso_id WHERE a.id = ?', [$id]);
    if (!$r || !(int)$r['acesso_ativo']) { unset($_SESSION['aluno_id']); return $a = null; }
    return $a = $r;
}

function exigir_aluno(bool $deixar_trocar = false): array
{
    $a = aluno_logado();
    if (!$a) redirecionar('../login.php');
    if (time() - ($_SESSION['ultimo_uso'] ?? time()) > 7200) {
        unset($_SESSION['aluno_id']);
        $_SESSION['login_aviso'] = ['erro', 'Sua sessão expirou. Entre de novo.'];
        redirecionar('../login.php');
    }
    $_SESSION['ultimo_uso'] = time();
    if (!$deixar_trocar && (int)$a['trocar_senha'] && empty($_SESSION['aluno_google'])) redirecionar('senha.php');
    return $a;
}

/** Procura o aluno com acesso pelo e-mail (login com senha ou com Google) */
function aluno_por_email(string $email): ?array
{
    try { return q_um('SELECT * FROM alunos WHERE LOWER(email) = ? AND email <> \'\' ORDER BY acesso_ativo DESC, id DESC LIMIT 1', [mb_strtolower(trim($email))]); }
    catch (Throwable $e) { return null; }
}

function aluno_iniciar_sessao(array $a, string $como): void
{
    session_regenerate_id(true);
    unset($_SESSION['tentativas'], $_SESSION['google_oauth'], $_SESSION['usuario']);
    $_SESSION['aluno_id'] = (int)$a['id'];
    $_SESSION['aluno_google'] = $como === 'google';   // entrou com o Google: não precisa trocar a senha provisória
    $_SESSION['ultimo_uso'] = time();
    q('UPDATE alunos SET ultimo_acesso = ? WHERE id = ?', [date('Y-m-d H:i:s'), $a['id']]);
    registrar_log('login_aluno', $como === 'google' ? 'Aluno entrou com a conta Google' : 'Aluno entrou no portal', (int)$a['id']);
}

/** Senha provisória fácil de ditar: 3 letras + 4 números (ex.: kmt-4821) */
function aluno_senha_provisoria(): string
{
    $l = 'abcdefghjkmnpqrstuvwxyz';
    $s = '';
    for ($i = 0; $i < 3; $i++) $s .= $l[random_int(0, strlen($l) - 1)];
    return $s . '-' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
}

/* ------------------------- correção de redação ------------------------- */

function redacao_cfg(): array
{
    return [
        'chave'      => trim((string)config_ler('nvidia_chave', '')),
        'modelo'     => trim((string)config_ler('nvidia_modelo', '')) ?: NVIDIA_MODELO_PADRAO,
        'url'        => trim((string)config_ler('nvidia_url', '')) ?: NVIDIA_URL_PADRAO,
        'instrucoes' => (string)config_ler('redacao_instrucoes', ''),
        'cota'       => max(1, (int)(config_ler('redacao_cota', 0) ?: 5)),     // correções por aluno por dia
        'ativa'      => (string)config_ler('redacao_ativa', '1') !== '0',
        'temperatura'=> (float)(config_ler('redacao_temperatura', '') !== '' ? config_ler('redacao_temperatura') : 0.3),
        'max_tokens' => max(512, (int)(config_ler('redacao_max_tokens', 0) ?: 4096)),
        'contexto'   => max(0, (int)(config_ler('redacao_contexto', '') !== '' ? config_ler('redacao_contexto') : 10)), // mensagens anteriores enviadas junto
        'pensar'     => (string)config_ler('redacao_pensar', '0') === '1',   // v168: raciocínio da IA (desligado = bem mais rápido)
        'prazo'      => min(100, max(5, (int)(config_ler('redacao_etapa_seg', 0) ?: 85))),   // v167: segundos por etapa (a hospedagem encerra o PHP aos 120 s)
    ];
}

/** Instrução de sistema: regras fixas de segurança + as instruções de correção da escola */
function redacao_sistema(array $aluno, array $cfg): string
{
    global $ESCOLA;
    $base = "Você é o corretor de redações da " . ($ESCOLA['nome_oficial'] ?? 'escola') . ". Você conversa com um(a) estudante do ensino médio"
          . (!empty($aluno['serie']) ? ' (' . $aluno['serie'] . 'º ano)' : '') . ". Responda sempre em português do Brasil, com linguagem respeitosa e encorajadora. "
          . "Seu papel é corrigir e orientar redações: não escreva a redação inteira no lugar do(a) estudante; explique os erros, mostre exemplos curtos e sugira como melhorar. "
          . "Se a mensagem não for sobre redação, escrita ou língua portuguesa, diga com gentileza que este espaço é só para correção de redações. "
          . "Não peça nem guarde dados pessoais. Use formatação simples: títulos curtos com **negrito**, listas com '-' e notas em números.";
    $esc = trim($cfg['instrucoes']);
    return $esc !== '' ? $base . "\n\n=== INSTRUÇÕES DE CORREÇÃO DA ESCOLA (siga à risca) ===\n" . $esc : $base;
}

function redacao_historico(int $aluno_id, int $limite = 200): array
{
    try { return array_reverse(q_todos('SELECT * FROM redacao_mensagens WHERE aluno_id = ? ORDER BY id DESC LIMIT ' . (int)$limite, [$aluno_id])); }
    catch (Throwable $e) { return []; }
}

/** Correções feitas hoje pelo aluno */
function redacao_uso_hoje(int $aluno_id): int
{
    try { return (int)q_valor("SELECT COUNT(*) FROM redacao_mensagens WHERE aluno_id = ? AND criado_em >= ? AND ((papel = 'ia' AND situacao = 'ok') OR (papel = 'aluno' AND situacao IN ('processando', 'continuar')))", [$aluno_id, date('Y-m-d 00:00:00')]); }
    catch (Throwable $e) { return 0; }
}

/** Chama a API da NVIDIA. Retorna ['ok'=>bool, 'texto'=>string, 'tokens'=>?int] */
function nvidia_chat(array $mensagens, array $cfg, ?callable $progresso = null): array
{
    if ($cfg['chave'] === '') return ['ok' => false, 'texto' => 'A correção de redação ainda não foi ativada pela escola (falta a chave da API). Tente mais tarde.'];
    if (!function_exists('curl_init')) return ['ok' => false, 'texto' => 'O servidor não tem a extensão cURL do PHP ativa.'];
    // v166: com $progresso a resposta chega aos pedaços (stream): o texto aparece enquanto a IA escreve
    // e o sistema sabe que a correção continua viva (se o servidor interromper, dá para perceber).
    $stream = $progresso !== null;
    $corpo = json_encode(['model' => $cfg['modelo'], 'messages' => $mensagens, 'temperature' => $cfg['temperatura'], 'top_p' => 0.9,
                          'max_tokens' => $cfg['max_tokens'], 'stream' => $stream]
                          // v168: modelos de raciocínio (Nemotron 3, Qwen3, DeepSeek…) "pensam" por minutos antes de escrever e
                          // gastam o limite de tokens nisso. Com o raciocínio desligado (padrão) a correção sai direto.
                          + (empty($cfg['sem_kwargs']) ? ['chat_template_kwargs' => ['enable_thinking' => !empty($cfg['pensar'])]] : []), JSON_UNESCAPED_UNICODE);
    $ch = curl_init($cfg['url']);
    $bruto = ''; $buf = ''; $texto_st = ''; $raciocinio = 0; $tokens = null; $ultimo = 0.0;
    // v167: $cfg['prazo'] = segundos desta etapa. Ao passar do prazo a conexão é cortada e o que já foi
    // escrito volta com 'cortado' => true (a próxima etapa pede para a IA continuar de onde parou).
    $prazo = $stream ? (float)($cfg['prazo'] ?? 0) : 0.0; $t_ini = microtime(true); $cortado = false;
    $opts = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corpo, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $prazo > 0 ? (int)ceil($prazo) + 8 : 600,
             CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: ' . ($stream ? 'text/event-stream' : 'application/json'), 'Authorization: Bearer ' . $cfg['chave']]];
    if ($stream) {
        $opts[CURLOPT_LOW_SPEED_LIMIT] = 1; $opts[CURLOPT_LOW_SPEED_TIME] = 120;   // 2 min sem receber nada = desiste
        $opts[CURLOPT_WRITEFUNCTION] = function ($c, $pedaco) use (&$bruto, &$buf, &$texto_st, &$raciocinio, &$tokens, &$ultimo, &$cortado, $progresso, $prazo, $t_ini) {
            if (strlen($bruto) < 20000) $bruto .= $pedaco;   // guarda o começo (para mensagens de erro)
            $buf .= $pedaco;
            while (($p = strpos($buf, "\n")) !== false) {
                $linha = trim(substr($buf, 0, $p)); $buf = substr($buf, $p + 1);
                if (!str_starts_with($linha, 'data:')) continue;
                $dado = trim(substr($linha, 5));
                if ($dado === '' || $dado === '[DONE]') continue;
                $j = json_decode($dado, true);
                if (!is_array($j)) continue;
                $d = $j['choices'][0]['delta'] ?? [];
                if (isset($d['content']) && is_string($d['content'])) $texto_st .= $d['content'];
                foreach (['reasoning_content', 'reasoning'] as $k) if (!empty($d[$k]) && is_string($d[$k])) $raciocinio += strlen($d[$k]);
                if (isset($j['usage']['total_tokens'])) $tokens = (int)$j['usage']['total_tokens'];
            }
            if (microtime(true) - $ultimo >= 2.5) {
                $ultimo = microtime(true);
                $vis = preg_replace('#<think>.*?</think>#s', '', $texto_st);
                $pensando = $raciocinio > 0 && trim($vis) === '';
                if (($q = strpos($vis, '<think>')) !== false) { $vis = substr($vis, 0, $q); $pensando = true; }   // ainda "pensando"
                try { $progresso(trim($vis), $pensando); } catch (Throwable $e) {}
            }
            if ($prazo > 0 && microtime(true) - $t_ini >= $prazo) { $cortado = true; return 0; }   // fim da etapa: corta aqui
            return strlen($pedaco);
        };
    } else {
        $opts[CURLOPT_RETURNTRANSFER] = true; $opts[CURLOPT_TIMEOUT] = 150;
    }
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); $errno = curl_errno($ch); curl_close($ch);
    if ($stream) $res = $res === false ? false : $bruto;
    if ($stream && $prazo > 0 && ($cortado || ($errno === 28 && microtime(true) - $t_ini >= $prazo)) && $cod < 400) {
        $vis = preg_replace('#<think>.*?</think>#s', '', $texto_st);
        if (($q = strpos($vis, '<think>')) !== false) $vis = substr($vis, 0, $q);
        if (trim($vis) !== '') return ['ok' => true, 'texto' => $vis, 'tokens' => $tokens, 'cortado' => true];
        return ['ok' => false, 'texto' => 'A IA passou ' . round($prazo) . ' s só "pensando", sem começar a escrever a correção, e o servidor da escola não deixa esperar mais. A gestão pode desligar o raciocínio da IA (Opções avançadas) ou escolher um modelo mais rápido.', 'tecnico' => 'Etapa sem texto visível após ' . round($prazo) . ' s'];
    }
    if ($res === false || ($stream && $errno)) {
        if ($stream && $errno === 28) return ['ok' => false, 'texto' => 'A IA ficou tempo demais sem responder. Tente de novo em instantes.', 'tecnico' => $err];
        return ['ok' => false, 'texto' => 'Não foi possível falar com o corretor agora (' . $err . '). Tente de novo em instantes.', 'tecnico' => $err];
    }
    $j = json_decode((string)$res, true);   // em erro, a NVIDIA responde JSON mesmo pedindo stream
    $msg = is_array($j) ? (string)($j['detail'] ?? $j['error']['message'] ?? $j['title'] ?? (is_string($j['error'] ?? null) ? $j['error'] : '')) : '';
    if ($cod === 401 || $cod === 403) return ['ok' => false, 'texto' => 'A NVIDIA não aceitou a chave da API (' . $cod . '). A gestão precisa conferir a chave nas configurações.', 'tecnico' => $msg];
    if ($cod === 404 || $cod === 410) return ['ok' => false, 'texto' => 'O modelo de IA configurado ("' . $cfg['modelo'] . '") ' . ($cod === 410 ? 'foi desativado pela NVIDIA' : 'não foi encontrado na NVIDIA') . '. A gestão precisa escolher outro modelo nas configurações.', 'tecnico' => $msg];
    if ($cod === 429) return ['ok' => false, 'texto' => 'Muitas correções ao mesmo tempo agora. Espere um minuto e tente de novo.', 'tecnico' => $msg];
    if (($cod === 400 || $cod === 422) && empty($cfg['sem_kwargs']) && preg_match('/chat_template|enable_thinking|extra|unexpected|not permitted|unrecognized/i', $msg ?: (string)$res))
        return nvidia_chat($mensagens, ['sem_kwargs' => true] + $cfg, $progresso);   // v168: modelo que não aceita a opção de raciocínio
    if ($cod >= 400) return ['ok' => false, 'texto' => 'O corretor não respondeu como esperado (' . $cod . '). Tente de novo em instantes.', 'tecnico' => mb_strimwidth($msg ?: (string)$res, 0, 300, '…')];
    if ($stream) {
        if ($texto_st === '' && is_array($j) && isset($j['choices'][0]['message']['content'])) $texto_st = (string)$j['choices'][0]['message']['content'];   // servidor que ignorou o stream
        $texto = $texto_st;
    } else {
        if (!is_array($j)) return ['ok' => false, 'texto' => 'O corretor não respondeu como esperado (' . $cod . '). Tente de novo em instantes.', 'tecnico' => mb_strimwidth((string)$res, 0, 300, '…')];
        $texto = (string)($j['choices'][0]['message']['content'] ?? '');
        $tokens = isset($j['usage']['total_tokens']) ? (int)$j['usage']['total_tokens'] : null;
    }
    $texto = trim(preg_replace('#<think>.*?</think>#s', '', $texto));   // modelos de raciocínio mandam o "pensamento" junto
    if ($texto === '') return ['ok' => false, 'texto' => $raciocinio > 0 || str_contains($texto_st, '<think>') ? 'A IA gastou todo o limite de tamanho só "pensando" e não escreveu a correção. A gestão pode desligar o raciocínio da IA (Opções avançadas), aumentar o tamanho máximo da resposta ou escolher outro modelo.' : 'O corretor devolveu uma resposta vazia. Tente de novo.'];
    return ['ok' => true, 'texto' => $texto, 'tokens' => $tokens];
}

/** v161: modelos de conversa disponíveis para a chave (GET /v1/models). Retorna ['ok'=>bool, 'modelos'=>[], 'erro'=>string] */
function nvidia_modelos(array $cfg): array
{
    if ($cfg['chave'] === '') return ['ok' => false, 'erro' => 'Salve a chave da API primeiro.'];
    $url = preg_replace('#/chat/completions/?$#', '/models', $cfg['url']);
    if ($url === $cfg['url']) $url = 'https://integrate.api.nvidia.com/v1/models';
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
                            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $cfg['chave']]]);
    $res = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($res === false) return ['ok' => false, 'erro' => 'Sem conexão com a NVIDIA (' . $err . ').'];
    $j = json_decode((string)$res, true);
    if ($cod >= 400 || !isset($j['data']) || !is_array($j['data'])) return ['ok' => false, 'erro' => 'A NVIDIA respondeu ' . $cod . '. Confira a chave.'];
    $fora = '/embed|rerank|retriev|guard|safety|reward|parse|ocr|asr|tts|whisper|flux|diffusion|sdxl|clip|cosmos|vila|paligemma|deplot|kosmos|neva|fuyu|nemoretriever|detector|segment|pii|topic-control|content-safety|bge|arctic-embed|e5-/i';
    $ids = [];
    foreach ($j['data'] as $m) { $id = (string)($m['id'] ?? ''); if ($id !== '' && !preg_match($fora, $id)) $ids[] = $id; }
    $ids = array_values(array_unique($ids));
    // os mais indicados para corrigir redação em português primeiro
    $peso = function (string $id): int {
        $p = 0;
        foreach (['instruct' => 2, 'chat' => 1, 'llama' => 2, 'qwen' => 2, 'deepseek' => 2, 'gpt-oss' => 2, 'nemotron' => 1, 'mistral' => 1, 'gemma' => 1, 'kimi' => 1] as $k => $v) if (stripos($id, $k) !== false) $p += $v;
        if (preg_match('/(70b|72b|120b|235b|253b|405b|480b|large|super|ultra|v3|r1)/i', $id)) $p += 2;
        if (preg_match('/(?<![\d.])[1-4]b\b|mini|nano|tiny|small/i', $id)) $p -= 2;
        return $p;
    };
    usort($ids, fn($a, $b) => [$peso($b), $a] <=> [$peso($a), $b]);
    return ['ok' => true, 'modelos' => $ids];
}

/* ---- v164: a correção roda "em segundo plano" ----
 * O servidor (nginx) derruba pedidos que passam de ~60 s (erro 504) e, enquanto um pedido segura a sessão,
 * as outras páginas do mesmo usuário ficam esperando. Por isso: o pedido do aluno é guardado como
 * "processando", a resposta volta na hora para o navegador e a IA é chamada depois; a página consulta
 * o andamento a cada poucos segundos. */

/** Fecha a sessão e entrega a resposta ao navegador, continuando o PHP. false = o servidor não permite (segue síncrono) */
function resposta_encerrar(): bool
{
    ignore_user_abort(true);
    @set_time_limit(300);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return true; }
    if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return true; }
    return false;
}
function resposta_pode_encerrar(): bool { return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'); }

function redacao_migrar_v164(): void
{
    if (config_ler('migracao_v164_redacao')) return;
    try {
        $tem = fn(string $c) => (bool)q_valor("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redacao_mensagens' AND COLUMN_NAME = ?", [$c]);
        if (!$tem('erro')) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN erro VARCHAR(500) NULL');
        if (!$tem('pergunta_id')) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN pergunta_id INT UNSIGNED NULL');
        config_gravar('migracao_v164_redacao', date('Y-m-d H:i:s'));
    } catch (Throwable $e) {}
}
/* v166: texto parcial (a correção aparece enquanto a IA escreve), sinal de vida e tempo gasto */
function redacao_migrar_v166(): void
{
    if (config_ler('migracao_v166_redacao')) return;
    try {
        $tem = fn(string $c) => (bool)q_valor("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redacao_mensagens' AND COLUMN_NAME = ?", [$c]);
        if (!$tem('parcial')) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN parcial MEDIUMTEXT NULL');
        if (!$tem('pensando')) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN pensando TINYINT(1) NOT NULL DEFAULT 0');
        if (!$tem('progresso_em')) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN progresso_em DATETIME NULL');
        if (!$tem('segundos')) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN segundos DECIMAL(6,1) NULL');
        if (!$tem('modelo')) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN modelo VARCHAR(120) NULL');
        config_gravar('migracao_v166_redacao', date('Y-m-d H:i:s'));
    } catch (Throwable $e) {}
}
/** v167: correção em etapas (a hospedagem encerra o PHP aos 120 s) */
function redacao_migrar_v167(): void
{
    if (config_ler('migracao_v167_redacao')) return;
    try {
        $n = (int)q_valor("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redacao_mensagens' AND COLUMN_NAME = 'etapa'");
        if (!$n) db()->exec('ALTER TABLE redacao_mensagens ADD COLUMN etapa TINYINT NOT NULL DEFAULT 0');
        $tipo = (string)q_valor("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redacao_mensagens' AND COLUMN_NAME = 'situacao'");
        if (str_starts_with(strtolower($tipo), 'enum') && !str_contains($tipo, 'continuar'))
            db()->exec("ALTER TABLE redacao_mensagens MODIFY situacao VARCHAR(20) NOT NULL DEFAULT 'ok'");
        config_gravar('migracao_v167_redacao', date('Y-m-d H:i:s'));
    } catch (Throwable $e) {}
}
/** Diagnóstico do servidor para a correção em segundo plano */
function redacao_diag_servidor(): array
{
    $fundo = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : '');
    $dis = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return ['fundo' => $fundo, 'sapi' => PHP_SAPI, 'max_execution_time' => (int)ini_get('max_execution_time'),
            'set_time_limit' => function_exists('set_time_limit') && !in_array('set_time_limit', $dis, true), 'php' => PHP_VERSION];
}

/** Guarda a mensagem do aluno como "processando". Retorna ['ok'=>true,'id'=>..] ou ['ok'=>false,'texto'=>motivo] */
function redacao_iniciar(array $aluno, string $texto, string $tema = ''): array
{
    $cfg = redacao_cfg();
    $aid = (int)$aluno['id'];
    if (!$cfg['ativa']) return ['ok' => false, 'texto' => 'A correção de redação está pausada pela escola no momento.'];
    if ($cfg['chave'] === '') return ['ok' => false, 'texto' => 'A correção de redação ainda não foi ativada pela escola. Tente mais tarde.'];
    $limite = date('Y-m-d H:i:s', time() - 720);
    if (q_valor("SELECT id FROM redacao_mensagens WHERE aluno_id = ? AND papel = 'aluno' AND situacao IN ('processando', 'continuar') AND criado_em >= ? LIMIT 1", [$aid, $limite]))
        return ['ok' => false, 'texto' => 'Aguarde terminar a correção anterior.'];
    if (redacao_uso_hoje($aid) >= $cfg['cota']) return ['ok' => false, 'texto' => 'Você já usou as ' . $cfg['cota'] . ' correções de hoje. Amanhã tem mais!'];
    $texto = trim(str_replace("\r\n", "\n", $texto));
    $tema = trim($tema);
    q('INSERT INTO redacao_mensagens (aluno_id, papel, conteudo, tema, situacao, criado_em) VALUES (?, ?, ?, ?, ?, ?)',
      [$aid, 'aluno', $texto, $tema !== '' ? mb_substr($tema, 0, 200) : null, 'processando', date('Y-m-d H:i:s')]);
    return ['ok' => true, 'id' => (int)db()->lastInsertId()];
}

/** v167: a etapa anterior foi cortada no prazo; pede para a IA continuar exatamente de onde parou */
function redacao_msgs_continuar(array $msgs, string $anterior): array
{
    if (trim($anterior) === '') return $msgs;
    $msgs[] = ['role' => 'assistant', 'content' => $anterior];
    $msgs[] = ['role' => 'user', 'content' => 'Sua resposta acima foi interrompida. Continue exatamente de onde o texto parou (no meio da frase, se for o caso). Não repita nada do que já foi escrito, não recomece e não comente que está continuando.'];
    return $msgs;
}
/** v167: junta o texto já salvo (que termina em espaço/quebra, ver redacao_ponto_corte) com a continuação */
function redacao_juntar(string $anterior, string $novo): string
{
    if ($anterior === '') return $novo;
    if (preg_match('/\s$/u', $anterior)) return $anterior . ltrim($novo, " \t");
    return $anterior . (preg_match('/^[\s.,;:!?)\]]/u', $novo) ? '' : ' ') . $novo;
}
/** v167: volta até o último espaço/quebra, para a próxima etapa não começar no meio de uma palavra */
function redacao_ponto_corte(string $t): string
{
    $p = max(strrpos($t, ' ') ?: 0, strrpos($t, "\n") ?: 0);
    return $p > strlen($t) * 0.5 ? substr($t, 0, $p + 1) : $t;
}

/** Chama a IA para a mensagem guardada e grava a resposta no chat do aluno.
 *  v167: cada chamada é uma ETAPA de no máximo $cfg['prazo'] s (a hospedagem encerra o PHP aos 120 s).
 *  Se a IA não terminar, o texto fica salvo com situacao = 'continuar' e a próxima consulta de andamento
 *  dispara a etapa seguinte, que pede para a IA continuar de onde parou. */
function redacao_processar(array $aluno, int $id): array
{
    $cfg = redacao_cfg();
    $aid = (int)$aluno['id'];
    $m = q_um("SELECT * FROM redacao_mensagens WHERE id = ? AND aluno_id = ? AND papel = 'aluno'", [$id, $aid]);
    if (!$m) return ['ok' => false, 'texto' => 'Mensagem não encontrada.'];
    $etapa = (int)($m['etapa'] ?? 0);
    $anterior = $etapa > 0 ? (string)($m['parcial'] ?? '') : '';
    $msgs = [['role' => 'system', 'content' => redacao_sistema($aluno, $cfg)]];
    if ($cfg['contexto'] > 0) {
        $ant = array_reverse(q_todos("SELECT * FROM redacao_mensagens WHERE aluno_id = ? AND id < ? AND situacao = 'ok' ORDER BY id DESC LIMIT " . (int)$cfg['contexto'], [$aid, $id]));
        foreach ($ant as $x) $msgs[] = ['role' => $x['papel'] === 'ia' ? 'assistant' : 'user', 'content' => (!empty($x['tema']) ? 'Tema da redação: ' . $x['tema'] . "\n\n" : '') . mb_substr($x['conteudo'], 0, 12000)];
    }
    $msgs[] = ['role' => 'user', 'content' => (!empty($m['tema']) ? 'Tema da redação: ' . $m['tema'] . "\n\n" : '') . $m['conteudo']];
    $msgs = redacao_msgs_continuar($msgs, $anterior);
    $t0 = microtime(true);
    $total = fn() => round(time() - strtotime((string)$m['criado_em']), 1);
    // v166: se o servidor encerrar o PHP no meio, fica registrado; v167: se já houver texto salvo, segue em outra etapa
    $terminou = false;
    register_shutdown_function(function () use (&$terminou, $id, $aid, $t0, $etapa) {
        if ($terminou) return;
        $e = error_get_last(); $seg = round(microtime(true) - $t0);
        try {
            db(true);
            $parc = (string)q_valor('SELECT parcial FROM redacao_mensagens WHERE id = ?', [$id]);
            if (trim($parc) !== '' && $etapa < 7) {
                q("UPDATE redacao_mensagens SET situacao = 'continuar', parcial = ?, etapa = ?, progresso_em = ? WHERE id = ? AND situacao = 'processando'", [redacao_ponto_corte($parc), $etapa + 1, date('Y-m-d H:i:s'), $id]);
                registrar_log('redacao_etapa', 'Etapa ' . ($etapa + 1) . ' interrompida pelo servidor após ' . $seg . ' s; continua na próxima', $aid);
                return;
            }
            $txt = 'O servidor da escola interrompeu a correção depois de ' . $seg . ' s. Tente de novo; se continuar, avise a coordenação.';
            q("UPDATE redacao_mensagens SET situacao = 'erro', erro = ?, segundos = ? WHERE id = ? AND situacao = 'processando'", [$txt, $seg, $id]);
            registrar_log('redacao_erro', 'Interrompida pelo servidor após ' . $seg . ' s' . ($e ? ': ' . mb_strimwidth((string)$e['message'], 0, 150, '…') : ''), $aid);
        } catch (Throwable $x) {}
    });
    q('UPDATE redacao_mensagens SET progresso_em = ? WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
    $r = nvidia_chat($msgs, $cfg, function (string $parcial, bool $pensando) use ($id, $anterior) {
        q('UPDATE redacao_mensagens SET parcial = ?, pensando = ?, progresso_em = ? WHERE id = ?', [redacao_juntar($anterior, $parcial), $pensando ? 1 : 0, date('Y-m-d H:i:s'), $id]);
    });
    $seg = round(microtime(true) - $t0, 1);
    if ($seg > 10) db(true);   // v162: a conexão com o banco pode ter caído enquanto a IA respondia
    $terminou = true;
    if (!$r['ok']) {
        q("UPDATE redacao_mensagens SET situacao = 'erro', erro = ?, parcial = NULL, segundos = ?, modelo = ? WHERE id = ?", [mb_substr($r['texto'], 0, 500), $total(), $cfg['modelo'], $id]);   // não entra no contexto das próximas
        registrar_log('redacao_erro', mb_strimwidth($cfg['modelo'] . ' · etapa ' . ($etapa + 1) . ' · ' . num($seg) . ' s · ' . ($r['tecnico'] ?? $r['texto']), 0, 250, '…'), $aid);
        return $r + ['id' => $id];
    }
    $texto = redacao_juntar($anterior, $r['texto']);
    if (!empty($r['cortado'])) {
        if ($etapa >= 7) {
            $txt = 'A correção ficou longa demais e não terminou a tempo. A gestão pode escolher um modelo mais rápido nas configurações.';
            q("UPDATE redacao_mensagens SET situacao = 'erro', erro = ?, parcial = NULL, segundos = ?, modelo = ? WHERE id = ?", [$txt, $total(), $cfg['modelo'], $id]);
            registrar_log('redacao_erro', $cfg['modelo'] . ' · não terminou em 8 etapas', $aid);
            return ['ok' => false, 'texto' => $txt, 'id' => $id];
        }
        q("UPDATE redacao_mensagens SET situacao = 'continuar', parcial = ?, pensando = 0, etapa = ?, progresso_em = ? WHERE id = ?", [redacao_ponto_corte($texto), $etapa + 1, date('Y-m-d H:i:s'), $id]);
        return ['ok' => true, 'continuar' => true, 'id' => $id];
    }
    $seg = $total();
    q('INSERT INTO redacao_mensagens (aluno_id, papel, conteudo, situacao, tokens, pergunta_id, segundos, modelo, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$aid, 'ia', $texto, 'ok', $r['tokens'] ?? null, $id, $seg, $cfg['modelo'], date('Y-m-d H:i:s')]);
    $novo = (int)db()->lastInsertId();
    q("UPDATE redacao_mensagens SET situacao = 'ok', parcial = NULL, segundos = ? WHERE id = ?", [$seg, $id]);
    registrar_log('redacao_ok', mb_strimwidth($cfg['modelo'] . ' · ' . num($seg) . ' s' . ($etapa > 0 ? ' · ' . ($etapa + 1) . ' etapas' : '') . (!empty($r['tokens']) ? ' · ' . $r['tokens'] . ' tokens' : ''), 0, 250, '…'), $aid);
    return ['ok' => true, 'texto' => $texto, 'tokens' => $r['tokens'] ?? null, 'id' => $novo, 'restam' => max(0, $cfg['cota'] - redacao_uso_hoje($aid))];
}

/** Andamento de uma correção: processando | ok (com a resposta) | erro */
function redacao_status(int $aluno_id, int $id): array
{
    $m = q_um("SELECT * FROM redacao_mensagens WHERE id = ? AND aluno_id = ? AND papel = 'aluno'", [$id, $aluno_id]);
    if (!$m) return ['estado' => 'erro', 'texto' => 'Mensagem não encontrada.'];
    if ($m['situacao'] === 'continuar') {
        // v167: a etapa anterior terminou no prazo; quem pegar primeiro (UPDATE atômico) roda a próxima etapa
        $p = trim((string)($m['parcial'] ?? ''));
        if (strtotime($m['criado_em']) < time() - 720) {
            $txt = 'A correção demorou demais e não terminou. A gestão pode escolher um modelo mais rápido nas configurações.';
            q("UPDATE redacao_mensagens SET situacao = 'erro', erro = ?, parcial = NULL WHERE id = ? AND situacao = 'continuar'", [$txt, $id]);
            registrar_log('redacao_erro', 'Passou de 12 min em ' . (int)$m['etapa'] . ' etapas', $aluno_id);
            return ['estado' => 'erro', 'texto' => $txt];
        }
        $st = db()->prepare("UPDATE redacao_mensagens SET situacao = 'processando', progresso_em = ? WHERE id = ? AND situacao = 'continuar'");
        $st->execute([date('Y-m-d H:i:s'), $id]);
        return ['estado' => 'processando', 'retomar' => $st->rowCount() === 1, 'html' => $p !== '' ? md_simples($p) : '', 'pensando' => false, 'seg' => time() - strtotime($m['criado_em']), 'etapa' => (int)$m['etapa'] + 1];
    }
    if ($m['situacao'] === 'processando') {
        // v166: sem sinal de vida há 2 min (ou mais de 12 min no total) = a correção parou no servidor
        $vivo = strtotime((string)($m['progresso_em'] ?: $m['criado_em']));
        if ($vivo < time() - 120 || strtotime($m['criado_em']) < time() - 720) {
            $txt = $m['progresso_em'] ? 'A correção parou no meio (o servidor da escola interrompeu). Tente de novo: seu texto continua na caixa.'
                                      : 'A correção não chegou a começar no servidor. Tente de novo: seu texto continua na caixa.';
            q("UPDATE redacao_mensagens SET situacao = 'erro', erro = ? WHERE id = ? AND situacao = 'processando'", [$txt, $id]);
            registrar_log('redacao_erro', $m['progresso_em'] ? 'Sem sinal de vida há 2 min (parou após ' . (strtotime($m['progresso_em']) - strtotime($m['criado_em'])) . ' s)' : 'Não começou no servidor', $aluno_id);
            return ['estado' => 'erro', 'texto' => $txt];
        }
        $p = trim((string)($m['parcial'] ?? ''));
        return ['estado' => 'processando', 'html' => $p !== '' ? md_simples($p) : '', 'pensando' => (bool)($m['pensando'] ?? 0), 'seg' => time() - strtotime($m['criado_em']), 'etapa' => (int)($m['etapa'] ?? 0) + 1];
    }
    if ($m['situacao'] === 'erro') return ['estado' => 'erro', 'texto' => $m['erro'] ?: 'Não foi possível corrigir agora. Tente de novo.'];
    $ia = q_um("SELECT * FROM redacao_mensagens WHERE aluno_id = ? AND papel = 'ia' AND (pergunta_id = ? OR (pergunta_id IS NULL AND id > ?)) ORDER BY id LIMIT 1", [$aluno_id, $id, $id]);
    if (!$ia) return ['estado' => 'processando'];
    $cfg = redacao_cfg();
    return ['estado' => 'ok', 'html' => md_simples($ia['conteudo']), 'hora' => date('H:i', strtotime($ia['criado_em'])), 'restam' => max(0, $cfg['cota'] - redacao_uso_hoje($aluno_id))];
}

/** Versão direta (sem segundo plano): guarda, corrige e devolve a resposta */
function redacao_enviar(array $aluno, string $texto, string $tema = ''): array
{
    $i = redacao_iniciar($aluno, $texto, $tema);
    return $i['ok'] ? redacao_processar($aluno, $i['id']) : $i;
}

/** Markdown simples e seguro (negrito, itálico, títulos, listas, parágrafos) */
function md_simples(string $t): string
{
    $t = htmlspecialchars(str_replace("\r\n", "\n", $t), ENT_QUOTES, 'UTF-8');
    $linhas = explode("\n", $t);
    $h = ''; $lista = null; $par = [];
    $fecha_par = function () use (&$par, &$h) { if ($par) { $h .= '<p>' . implode('<br>', $par) . '</p>'; $par = []; } };
    $fecha_lista = function () use (&$lista, &$h) { if ($lista) { $h .= '</' . $lista . '>'; $lista = null; } };
    foreach ($linhas as $l) {
        $s = trim($l);
        if ($s === '') { $fecha_par(); $fecha_lista(); continue; }
        if (preg_match('/^(#{1,4})\s+(.*)$/', $s, $m)) { $fecha_par(); $fecha_lista(); $h .= '<h4>' . $m[2] . '</h4>'; continue; }
        if (preg_match('/^(-{3,}|\*{3,})$/', $s)) { $fecha_par(); $fecha_lista(); $h .= '<hr>'; continue; }
        if (preg_match('/^[-*•]\s+(.*)$/', $s, $m)) { $fecha_par(); if ($lista !== 'ul') { $fecha_lista(); $h .= '<ul>'; $lista = 'ul'; } $h .= '<li>' . $m[1] . '</li>'; continue; }
        if (preg_match('/^\d+[.)]\s+(.*)$/', $s, $m)) { $fecha_par(); if ($lista !== 'ol') { $fecha_lista(); $h .= '<ol>'; $lista = 'ol'; } $h .= '<li>' . $m[1] . '</li>'; continue; }
        $fecha_lista(); $par[] = $s;
    }
    $fecha_par(); $fecha_lista();
    $h = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $h);
    $h = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/s', '<em>$1</em>', $h);
    return preg_replace('/`([^`]+)`/', '<code>$1</code>', $h);
}

/* ------------------------------ layout ------------------------------ */

/* v165: o portal do aluno usa o MESMO cabeçalho e rodapé do painel (sem os atalhos e o menu da equipe) */
function aluno_topo(array $a, string $titulo, string $ativa = ''): void
{
    global $ESCOLA;
    $v = fn(string $f) => @filemtime(__DIR__ . '/../assets/css/' . $f) ?: SISTEMA_VERSAO;
    $nome = nome_proprio($a['nome']); $primeiro = explode(' ', $nome)[0];
    $turma = trim(($a['serie'] ? $a['serie'] . 'º ' . $a['letra'] : '') . ($a['curso'] ? ' · ' . $a['curso'] : '')) ?: 'Estudante';
    $av = '<span class="avatar avatar-sm" aria-hidden="true">' . e(iniciais($nome)) . '</span>';
    $av_lg = '<span class="avatar avatar-lg" aria-hidden="true">' . e(iniciais($nome)) . '</span>';
    ?><!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($titulo) ?> · <?= e($ESCOLA['nome_curto']) ?></title>
    <link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/fontes.css?v=3" rel="stylesheet">
    <link href="../assets/vendor/icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/painel.css?v=<?= $v('painel.css') ?>" rel="stylesheet">
    <link href="../assets/css/padrao.css?v=4" rel="stylesheet">
    <link href="../assets/css/aluno.css?v=<?= $v('aluno.css') ?>" rel="stylesheet">
    <link rel="icon" href="../assets/img/favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
    <meta name="theme-color" content="#0b4a20">
</head>
<body class="painel portal-aluno">
<header class="pn-cab">
    <div class="pn-barra">
        <div class="pn-largura pn-barra-linha">
            <a class="pn-logo" href="index.php" aria-label="Início do portal"><img src="../assets/img/logo-branca.png" alt="<?= e($ESCOLA['nome']) ?>" width="1400" height="451"></a>
            <div class="dropdown ms-auto">
                <button class="btn usuario-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Minha conta">
                    <?= $av ?>
                    <span class="usuario-txt"><strong><?= e($primeiro) ?></strong><small><?= e($turma) ?></small></span>
                    <i class="bi bi-chevron-down usuario-seta"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end usuario-menu um2">
                    <div class="um2-capa">
                        <span class="um2-deco" aria-hidden="true"></span>
                        <span class="um2-foto"><?= $av_lg ?><i class="um2-on" title="Conectado"></i></span>
                        <div class="um2-quem"><strong><?= e($nome) ?></strong><span class="um2-cargo"><?= e($turma) ?></span><small><?= e($a['email'] ?? '') ?></small></div>
                    </div>
                    <nav class="um2-itens">
                        <a href="index.php"><i class="bi bi-house-door"></i><span>Início<small>Atalhos e avisos da escola</small></span><em class="bi bi-chevron-right"></em></a>
                        <a href="redacao.php"><i class="bi bi-pencil-square"></i><span>Correção de redação<small>Seu chat de redações</small></span><em class="bi bi-chevron-right"></em></a>
                        <a href="senha.php"><i class="bi bi-key"></i><span>Trocar senha<small>Segurança do acesso</small></span><em class="bi bi-chevron-right"></em></a>
                        <a href="../index.php"><i class="bi bi-globe2"></i><span>Site da escola<small>Notícias e informações</small></span><em class="bi bi-chevron-right"></em></a>
                    </nav>
                    <a class="um2-sair" href="sair.php"><i class="bi bi-box-arrow-right"></i>Sair do portal</a>
                </div>
            </div>
        </div>
    </div>
</header>
<div class="conteudo">
    <main class="area al-area">
        <h1 class="visually-hidden"><?= e($titulo) ?></h1>
<?php if (!empty($_SESSION['al_ok'])): ?>        <div class="alert alert-success d-flex gap-2 align-items-center"><i class="bi bi-check-circle-fill"></i><?= e($_SESSION['al_ok']) ?></div><?php unset($_SESSION['al_ok']); endif; ?>
<?php }

function aluno_rodape(string $script = ''): void
{ ?>
    </main>
    <?php require_once __DIR__ . '/rodape_padrao.php'; echo rodape_padrao('../'); ?>
</div>
<script src="../assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<?= $script ?>
</body>
</html>
<?php }
