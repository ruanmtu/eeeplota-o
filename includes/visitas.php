<?php
/* =====================================================================
 *  v102 · Visitas ao site
 *  Cada página pública aberta por uma pessoa vira um registro (robôs,
 *  pré-visualizações de link e pedidos automáticos ficam de fora).
 *  Nada de IP é guardado: o visitante é um código aleatório no cookie.
 *  O histórico de antes do contador pode entrar pelo arquivo de acesso
 *  (access log) da hospedagem, em Site › Visitas ao site.
 * ===================================================================== */

function visitas_migrar(): void
{
    if (config_ler('migracao_visitas')) return;
    try {
        $pdo = db();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $fim = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_visitas (id $id, criado_em DATETIME NOT NULL, dia DATE NOT NULL, hora TINYINT NOT NULL DEFAULT 0,
                    pagina VARCHAR(150) NOT NULL, titulo VARCHAR(150) NULL, origem VARCHAR(40) NOT NULL DEFAULT 'Direto', ref_host VARCHAR(100) NULL,
                    dispositivo VARCHAR(12) NOT NULL DEFAULT 'computador', navegador VARCHAR(20) NULL, sistema VARCHAR(12) NULL,
                    visitante CHAR(16) NOT NULL, novo TINYINT NOT NULL DEFAULT 0, equipe TINYINT NOT NULL DEFAULT 0, fonte VARCHAR(6) NOT NULL DEFAULT 'site')$fim");
        try { $pdo->exec('CREATE INDEX site_visitas_dia ON site_visitas (dia)'); } catch (Throwable $e) {}
        try { $pdo->exec('CREATE INDEX site_visitas_vis ON site_visitas (visitante)'); } catch (Throwable $e) {}
        config_gravar('migracao_visitas', date('Y-m-d H:i:s'));
    } catch (Throwable $e) { /* tenta de novo no próximo acesso */ }
}

/** Robôs, buscadores, pré-visualização de link (WhatsApp, Facebook…) e programas automáticos */
function visita_robo(string $ua): bool
{
    return $ua === '' || (bool)preg_match('~bot|crawl|spider|slurp|scrap|facebookexternalhit|meta-externalagent|whatsapp|telegram|skype|discord|preview|embedly|'
        . 'curl|wget|python|java/|okhttp|go-http|axios|node-fetch|php/|libwww|httpclient|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|'
        . 'gptbot|claude|anthropic|bytespider|petalbot|semrush|ahrefs|mj12|dotbot|yandex|baidu|bingpreview|google-inspectiontool|feedfetcher~i', $ua);
}

function visita_dispositivo(string $ua): string
{
    if (preg_match('~ipad|tablet|kindle|silk|(android(?!.*mobile))~i', $ua)) return 'tablet';
    if (preg_match('~mobi|iphone|ipod|android|windows phone~i', $ua)) return 'celular';
    return 'computador';
}

function visita_navegador(string $ua): string
{
    foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Instagram' => 'Instagram', 'FBAN' => 'Facebook', 'FBAV' => 'Facebook',
              'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'FxiOS' => 'Firefox', 'Firefox/' => 'Firefox', 'Safari/' => 'Safari'] as $k => $n)
        if (stripos($ua, $k) !== false) return $n;
    return 'Outro';
}

function visita_sistema(string $ua): string
{
    foreach (['Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iOS', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'] as $k => $n)
        if (stripos($ua, $k) !== false) return $n;
    return 'Outro';
}

/** De onde a pessoa veio (pelo endereço anterior). null = navegação dentro do próprio site */
function visita_origem(string $ref, string $host_site): array
{
    $h = strtolower((string)parse_url($ref, PHP_URL_HOST));
    if ($h === '') return ['Direto', null];
    $h = preg_replace('/^www\./', '', $h);
    $site = preg_replace('/^www\./', '', strtolower($host_site));
    if ($site !== '' && ($h === $site || str_ends_with($h, '.' . $site))) return [null, $h];
    foreach (['google' => 'Google', 'bing' => 'Bing', 'yahoo' => 'Yahoo', 'duckduckgo' => 'DuckDuckGo', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'fb.' => 'Facebook',
              'whatsapp' => 'WhatsApp', 'wa.me' => 'WhatsApp', 't.co' => 'X (Twitter)', 'twitter' => 'X (Twitter)', 'x.com' => 'X (Twitter)', 'youtube' => 'YouTube',
              'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn', 'seduc.ce.gov.br' => 'Seduc', 'ce.gov.br' => 'Governo do Ceará'] as $k => $n)
        if (str_contains($h, $k)) return [$n, $h];
    return ['Outros sites', $h];
}

/** Página aberta, sem parâmetros que não importam (só o id de notícia, álbum etc.) */
function visita_pagina(string $uri): string
{
    $p = (string)parse_url($uri, PHP_URL_PATH);
    $p = '/' . ltrim(preg_replace('~/+~', '/', $p), '/');
    if (preg_match('~/(index\.php)?$~', $p)) $p = preg_replace('~index\.php$~', '', $p);
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $q);
    $q = array_intersect_key($q, array_flip(['id', 'p', 'slug', 'ano']));
    return mb_substr($p . ($q ? '?' . http_build_query($q) : ''), 0, 150);
}

/** Registra a visita da página pública que está abrindo (chamado no cabeçalho do site) */
function visita_registrar(?string $titulo = null): void
{
    static $feito = false;
    if ($feito || PHP_SAPI === 'cli') return;
    $feito = true;
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
        $pre = strtolower(($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? '') . ($_SERVER['HTTP_X_MOZ'] ?? ''));
        if (str_contains($pre, 'prefetch') || str_contains($pre, 'prerender')) return;
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (visita_robo($ua)) return;
        visitas_migrar();
        $novo = 0;
        $vis = (string)($_COOKIE['vsv'] ?? '');
        if (!preg_match('/^[a-f0-9]{16}$/', $vis)) {
            $vis = bin2hex(random_bytes(8)); $novo = 1;
            if (!headers_sent()) setcookie('vsv', $vis, ['expires' => time() + 2 * 365 * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
        }
        [$origem, $ref_host] = visita_origem((string)($_SERVER['HTTP_REFERER'] ?? ''), (string)($_SERVER['HTTP_HOST'] ?? ''));
        $agora = time();
        q('INSERT INTO site_visitas (criado_em, dia, hora, pagina, titulo, origem, ref_host, dispositivo, navegador, sistema, visitante, novo, equipe, fonte)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
          [date('Y-m-d H:i:s', $agora), date('Y-m-d', $agora), (int)date('G', $agora), visita_pagina((string)($_SERVER['REQUEST_URI'] ?? '/')),
           $titulo ? mb_substr($titulo, 0, 150) : null, $origem ?? 'Navegação no site', $ref_host ? mb_substr($ref_host, 0, 100) : null,
           visita_dispositivo($ua), visita_navegador($ua), visita_sistema($ua), $vis, $novo, uid() ? 1 : 0, 'site']);
    } catch (Throwable $e) { /* o contador nunca pode derrubar o site */ }
}

/** Nome amigável de uma página do site */
function visita_nome_pagina(string $p, ?string $titulo = null): string
{
    $base = strtok($p, '?');
    $mapa = ['/' => 'Página inicial', '/informes.php' => 'Notícias e agenda', '/informe.php' => 'Notícia', '/editais.php' => 'Editais', '/album.php' => 'Álbum de fotos',
             '/ambiente.php' => 'Ambiente da escola', '/pessoa.php' => 'Perfil da equipe', '/busca.php' => 'Busca do site'];
    $n = $mapa[$base] ?? $base;
    if ($titulo && $base !== '/' && !in_array($titulo, ['', 'Página inicial'], true)) {
        $t = preg_replace('/\s*·.*$/u', '', $titulo);
        if ($t !== '' && $t !== $n) return $n . ': ' . $t;
    }
    return $n;
}

/* ---------------- Importar o histórico do arquivo de acesso da hospedagem ---------------- */

/** Lê um access log (formato "combined" do Apache/Nginx/LiteSpeed) e guarda as visitas de antes do contador.
 *  Devolve [importadas, ignoradas]. */
function visitas_importar_log(string $conteudo, string $host_site): array
{
    visitas_migrar();
    $inicio = (string)(q_valor("SELECT MIN(criado_em) FROM site_visitas WHERE fonte = 'site'") ?: '9999-12-31 23:59:59');
    $ja = []; foreach (q_todos("SELECT DISTINCT dia FROM site_visitas WHERE fonte = 'log'") as $r) $ja[$r['dia']] = true;   // dia já importado não entra de novo
    $meses = ['Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6, 'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12];
    $ok = 0; $ign = 0; $lote = [];
    $gravar = function () use (&$lote) {
        if (!$lote) return;
        $sql = 'INSERT INTO site_visitas (criado_em, dia, hora, pagina, titulo, origem, ref_host, dispositivo, navegador, sistema, visitante, novo, equipe, fonte) VALUES '
             . implode(',', array_fill(0, count($lote), '(?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, 0, 0, \'log\')'));
        q($sql, array_merge(...$lote)); $lote = [];
    };
    $tz = new DateTimeZone(date_default_timezone_get());
    db()->beginTransaction();
    try {
        foreach (preg_split('/\r?\n/', $conteudo) as $l) {
            if ($l === '') continue;
            if (!preg_match('~^(\S+) \S+ \S+ \[(\d{2})/(\w{3})/(\d{4}):(\d{2}):(\d{2}):(\d{2}) ([+-]\d{4})\] "(\w+) (\S+) [^"]*" (\d{3}) \S+(?: "([^"]*)" "([^"]*)")?~', $l, $m)) { $ign++; continue; }
            [, $ip, $d, $mes, $ano, $h, $mi, $s, $fuso, $met, $uri, $st] = $m; $ref = $m[12] ?? ''; $ua = $m[13] ?? '';
            if ($met !== 'GET' || $st !== '200' || visita_robo($ua)) { $ign++; continue; }
            $pag = visita_pagina($uri);
            $base = strtok($pag, '?');
            if (!preg_match('~^/([a-z_]+\.php)?$~', $base) || preg_match('~^/(foto_|anexo_|arquivo_|logo_|google_|login|logout|verificar|versao|diagnostico|galeria|interclasse_sumula)~', $base)) { $ign++; continue; }
            $dt = DateTime::createFromFormat('Y-n-j H:i:s O', "$ano-" . ($meses[$mes] ?? 1) . "-$d $h:$mi:$s $fuso");
            if (!$dt) { $ign++; continue; }
            $dt->setTimezone($tz); $quando = $dt->format('Y-m-d H:i:s'); $dia = $dt->format('Y-m-d');
            if ($quando >= $inicio || isset($ja[$dia])) { $ign++; continue; }
            [$origem, $rh] = visita_origem($ref === '-' ? '' : $ref, $host_site);
            $lote[] = [$quando, $dia, (int)$dt->format('G'), $pag, $origem ?? 'Navegação no site', $rh, visita_dispositivo($ua), visita_navegador($ua), visita_sistema($ua), substr(hash('sha256', $ip . '|' . $ua), 0, 16)];
            $ok++;
            if (count($lote) >= 200) $gravar();
        }
        $gravar();
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    return [$ok, $ign];
}

/** v108: perfis de diretor e coordenação já personalizados ganham o Painel da TV uma vez (os demais seguem o padrão) */
function perm_tv_migrar(): void
{
    if (config_ler('migracao_perm_tv')) return;
    try {
        foreach (['diretor', 'coordenacao'] as $pf)
            if (q_valor('SELECT personalizado FROM perfis WHERE chave = ?', [$pf]) && !q_valor('SELECT 1 FROM perfil_permissoes WHERE perfil = ? AND permissao = ?', [$pf, 'tv']))
                q('INSERT INTO perfil_permissoes (perfil, permissao) VALUES (?, ?)', [$pf, 'tv']);
        config_gravar('migracao_perm_tv', date('Y-m-d H:i:s'));
    } catch (Throwable $e) {}
}
