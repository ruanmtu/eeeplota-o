<?php
require_once __DIR__ . '/venha.php';   // v87: card "Venha ser EEEP!"
require_once __DIR__ . '/novo_curso.php';   // v96: card "Novo curso técnico: Inteligência Artificial"
require_once __DIR__ . '/musica.php';   // card e bloco "Música da escola" (letra + áudio)
/* ======================================================================
 *  v79 — Editais de seleção e Grêmio estudantil no site
 * ====================================================================== */

function v79_migrar(): void
{
    if (config_ler('migracao_v79')) return;
    try {
        $pdo = db();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $int = $mysql ? 'INT UNSIGNED' : 'INTEGER';
        $fim = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_editais (id $id, titulo VARCHAR(180) NOT NULL, numero VARCHAR(40) NULL, descricao TEXT NULL,
                    inscricao_inicio DATE NULL, inscricao_fim DATE NULL, link_inscricao VARCHAR(255) NULL,
                    arquivo VARCHAR(255) NULL, arquivo_ext VARCHAR(8) NULL, arquivo_tam $int NULL,
                    resultado VARCHAR(255) NULL, resultado_ext VARCHAR(8) NULL, resultado_tam $int NULL,
                    ativo TINYINT NOT NULL DEFAULT 1, criado_por $int NULL, criado_em DATETIME NOT NULL)$fim");
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_gremio (id $id, nome VARCHAR(120) NOT NULL, funcao VARCHAR(80) NOT NULL, curso VARCHAR(120) NULL,
                    foto VARCHAR(255) NULL, ordem SMALLINT NOT NULL DEFAULT 100, ativo TINYINT NOT NULL DEFAULT 1, criado_em DATETIME NOT NULL)$fim");
        config_gravar('migracao_v79', date('Y-m-d H:i:s'));
    } catch (Throwable $e) { /* tenta de novo no próximo acesso */ }
}

/* ---------------- Editais ---------------- */
function editais_lista(bool $so_ativos = true): array
{
    try {
        $l = q_todos('SELECT * FROM site_editais' . ($so_ativos ? ' WHERE ativo = 1' : '')
                     . ' ORDER BY CASE WHEN inscricao_fim IS NULL OR inscricao_fim >= ? THEN 0 ELSE 1 END, COALESCE(inscricao_inicio, criado_em) DESC, id DESC', [date('Y-m-d')]);
        // inscrições abertas primeiro, depois as que vão abrir, depois o resto
        $pri = ['aberto' => 0, 'breve' => 1, 'publicado' => 2, 'resultado' => 3, 'encerrado' => 4];
        $pos = array_flip(array_keys($l));
        uksort($l, fn($a, $b) => [$pri[edital_status($l[$a])[0]], $pos[$a]] <=> [$pri[edital_status($l[$b])[0]], $pos[$b]]);
        return array_values($l);
    } catch (PDOException $e) { return []; }
}

/** Situação do edital: [chave, rótulo, detalhe] */
function edital_status(array $e): array
{
    $hoje = date('Y-m-d');
    $d = fn($x) => date('d/m/Y', strtotime($x));
    if (!empty($e['resultado'])) return ['resultado', 'Resultado publicado', ''];
    /* v104: o edital já saiu; só as inscrições é que começam depois */
    if (!empty($e['inscricao_inicio']) && $e['inscricao_inicio'] > $hoje) return ['publicado', 'Edital publicado', 'Inscrições a partir de ' . $d($e['inscricao_inicio'])];
    if (!empty($e['inscricao_fim']) && $e['inscricao_fim'] < $hoje) return ['encerrado', 'Inscrições encerradas', 'Encerradas em ' . $d($e['inscricao_fim'])];
    if (!empty($e['inscricao_inicio']) || !empty($e['inscricao_fim'])) return ['aberto', 'Inscrições abertas', !empty($e['inscricao_fim']) ? 'Até ' . $d($e['inscricao_fim']) : ''];
    return ['publicado', 'Publicado', ''];
}

/** Guarda o PDF do edital ou do resultado (mesma regra dos arquivos do site) */
function edital_arquivo_guardar(array $f): array
{
    [$rel, $ext, $tam] = site_arquivo_guardar($f);
    return [$rel, $ext, $tam];
}

/* ---------------- v169: Resultados preliminares (um arquivo por curso) ---------------- */
/** v170: cursos que aparecem no envio dos resultados preliminares (um arquivo por curso) */
const RESULTADOS_CURSOS = ['Administração', 'Enfermagem', 'Informática', 'Inteligência Artificial'];

function resultados_sel_migrar(): void
{
    if (config_ler('migracao_v169_resultados')) return;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS site_resultados (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, edital_id INT UNSIGNED NULL,
                    curso VARCHAR(120) NOT NULL, tipo VARCHAR(20) NOT NULL DEFAULT 'preliminar', arquivo VARCHAR(255) NOT NULL, ext VARCHAR(8) NOT NULL,
                    tam INT UNSIGNED NULL, nome_original VARCHAR(190) NULL, ativo TINYINT NOT NULL DEFAULT 1, criado_por INT UNSIGNED NULL,
                    criado_em DATETIME NOT NULL, KEY (edital_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        config_gravar('migracao_v169_resultados', date('Y-m-d H:i:s'));
    } catch (Throwable $e) {}
}
/** Resultados preliminares publicados, com o título do edital (curso em ordem alfabética) */
function resultados_sel_lista(bool $so_ativos = true, string $tipo = 'preliminar'): array
{
    try {
        return q_todos('SELECT r.*, e.titulo AS edital_titulo, e.numero AS edital_numero FROM site_resultados r LEFT JOIN site_editais e ON e.id = r.edital_id
                        WHERE r.tipo = ?' . ($so_ativos ? ' AND r.ativo = 1 AND (e.id IS NULL OR e.ativo = 1)' : '') . ' ORDER BY r.criado_em DESC, r.curso', [$tipo]);
    } catch (PDOException $e) { return []; }
}
/** Editais que têm resultado preliminar publicado */
function edital_ids_com_preliminar(): array
{
    static $ids = null;
    if ($ids === null) { try { $ids = array_map('intval', array_column(q_todos("SELECT DISTINCT edital_id FROM site_resultados WHERE ativo = 1 AND tipo = 'preliminar' AND edital_id IS NOT NULL"), 'edital_id')); } catch (Throwable $e) { $ids = []; } }
    return $ids;
}
/** Ícone do curso no cartão */
function resultado_sel_icone(string $curso): string
{
    $c = mb_strtolower($curso);
    return match (true) {
        str_contains($c, 'enferm') => 'heart-pulse', str_contains($c, 'adminis') => 'briefcase',
        str_contains($c, 'intelig') => 'cpu', str_contains($c, 'sistema') || str_contains($c, 'desenv') => 'code-slash',
        str_contains($c, 'inform') => 'pc-display', default => 'mortarboard',
    };
}
/** Cartão de um resultado preliminar no site (abre o arquivo como os editais) */
function resultado_sel_cartao(array $r): string
{
    $u = 'arquivo_site.php?resultado=' . (int)$r['id'];
    $meta = 'Resultado preliminar · ' . $r['curso'] . ($r['tam'] ? ' · ' . tamanho_legivel((int)$r['tam']) : '');
    return '<article class="ed2-card rpl-card dc-item" data-id="r' . (int)$r['id'] . '" data-url="' . e($u) . '" data-ext="' . e($r['ext']) . '" data-titulo="' . e('Resultado preliminar · ' . $r['curso']) . '" data-meta="' . e($meta) . '" data-cor="vermelho" data-ic="file-earmark-pdf">'
         . '<div class="rpl-topo"><span class="rpl-ic"><i class="bi bi-' . resultado_sel_icone($r['curso']) . '"></i></span><span class="ed2-st preliminar">Preliminar</span></div>'
         . '<h4>' . e($r['curso']) . '</h4>'
         . (!empty($r['edital_titulo']) ? '<p class="ed2-desc">' . e($r['edital_titulo']) . (!empty($r['edital_numero']) ? ' · Edital nº ' . e($r['edital_numero']) : '') . '</p>' : '')
         . '<p class="ed2-prazo"><i class="bi bi-calendar-check"></i>Publicado em ' . date('d/m/Y', strtotime($r['criado_em'])) . '</p>'
         . '<div class="ed2-bt"><a class="ed2-ver" href="' . e($u) . '" target="_blank" rel="noopener" data-ver><i class="bi bi-file-earmark-text"></i>Ver resultado</a>'
         . '<a class="ed2-res" href="' . e($u) . '&amp;baixar=1"><i class="bi bi-download"></i>Baixar</a></div></article>';
}

/* ---------------- Grêmio estudantil ---------------- */
function gremio_lista(bool $so_ativos = true): array
{
    try { return q_todos('SELECT * FROM site_gremio' . ($so_ativos ? ' WHERE ativo = 1' : '') . ' ORDER BY ordem, nome'); }
    catch (PDOException $e) { return []; }
}
function gremio_foto_src(array $g, string $raiz = ''): ?string
{
    return !empty($g['foto']) ? $raiz . 'foto_gremio.php?id=' . (int)$g['id'] . '&v=' . substr(md5((string)$g['foto']), 0, 8) : null;
}
function gremio_foto_apagar(?string $rel): void
{
    if ($rel && preg_match('#^fotos/gremio/[\w.-]+$#', $rel) && is_file(PASTA_DADOS . '/' . $rel)) @unlink(PASTA_DADOS . '/' . $rel);
}

/** Cartão do edital no site (página inicial e página de editais). Abre o PDF no visor do site. */
function edital_cartao(array $x): string
{
    [$k, $rot, $det] = edital_status($x);
    $u = 'arquivo_site.php?edital=' . (int)$x['id'];
    $ext = (string)($x['arquivo_ext'] ?: 'pdf');
    $meta = 'Edital' . ($x['numero'] ? ' nº ' . $x['numero'] : '') . ($x['arquivo_tam'] ? ' · ' . tamanho_legivel((int)$x['arquivo_tam']) : '');
    $h = '<article class="ed2-card dc-item st-' . $k . '" data-id="e' . (int)$x['id'] . '" data-url="' . e($u) . '" data-ext="' . e($ext) . '" data-titulo="' . e($x['titulo']) . '" data-meta="' . e($meta) . '" data-cor="vermelho" data-ic="file-earmark-pdf">'
       . '<div class="ed2-topo"><span class="ed2-st ' . $k . '">' . ($k === 'aberto' ? '<i></i>' : '') . e($rot) . '</span>' . ($x['numero'] ? '<span class="ed2-num">Nº ' . e($x['numero']) . '</span>' : '') . '</div>'
       . '<h4>' . e($x['titulo']) . '</h4>'
       . ($det ? '<p class="ed2-prazo"><i class="bi bi-calendar-event"></i>' . e($det) . '</p>' : '')
       . ($x['descricao'] ? '<p class="ed2-desc">' . e($x['descricao']) . '</p>' : '')
       . '<div class="ed2-bt"><a class="ed2-ver" href="' . e($u) . '" target="_blank" rel="noopener" data-ver><i class="bi bi-file-earmark-text"></i>Ver edital</a>'
       . ($k === 'aberto' && $x['link_inscricao'] ? '<a class="ed2-insc" href="' . e($x['link_inscricao']) . '" target="_blank" rel="noopener"><i class="bi bi-pencil-square"></i>Inscrever-se</a>' : '')
       . ($x['resultado'] ? '<a class="ed2-res" href="' . e($u) . '&amp;r=1" target="_blank" rel="noopener"><i class="bi bi-trophy"></i>Resultado</a>' : '')
       . (in_array((int)$x['id'], edital_ids_com_preliminar(), true) ? '<a class="ed2-res rpl" href="editais.php?aba=preliminares"><i class="bi bi-list-check"></i>Resultado preliminar</a>' : '')
       . '</div></article>';
    return $h;
}

/* ======================================================================
 *  v80 — Card "Alunos destaque" no carrossel da página inicial
 *  Fica em configuracoes (site_destaques), editado em Painel › Site › Banners.
 * ====================================================================== */
function destaques_cfg(): array
{
    $c = json_decode((string)config_ler('site_destaques'), true);
    if (!is_array($c)) {
        // primeira vez: os destaques do 3º período de 2026
        $c = ['ativo' => 1, 'titulo' => 'Alunos destaque', 'periodo' => '3º período · 2026', 'alunos' => [
            ['nome' => 'Emile Vieira Texeira Fragoso', 'nota' => '9,94', 'turma' => ''],
            ['nome' => 'Lara Emanuelly Vieira Medeiros', 'nota' => '9,82', 'turma' => ''],
            ['nome' => 'Rian Rilare Feitoza da Silva', 'nota' => '9,67', 'turma' => ''],
        ]];
        config_gravar('site_destaques', json_encode($c, JSON_UNESCAPED_UNICODE));
    }
    $c['alunos'] = array_values(array_filter(array_slice((array)($c['alunos'] ?? []), 0, 3), fn($a) => trim((string)($a['nome'] ?? '')) !== ''));
    return $c;
}

/** Foto (em pé) de cada aluno do card: config site_destaques_foto_0..2 */
function destaques_foto(int $k): string { return (string)config_ler('site_destaques_foto_' . $k); }

/** Slide do card de destaques (mesmo tamanho dos banners) */
function destaques_slide(array $c, int $i, int $total): string
{
    /* v84 · banner animado no modelo do esboço: logo + título à esquerda; foto em pé, lugar, nome, turma e média de cada aluno */
    $tit = trim((string)$c['titulo']) ?: 'Alunos destaque';
    $pal = preg_split('/\s+/', $tit, 2);
    $logo = $GLOBALS['ESCOLA']['logo_branca'] ?? 'assets/img/logo-branca.png';
    $h = '<div class="sg-bn sg-bn-dq2" aria-roledescription="slide" aria-label="' . ($i + 1) . ' de ' . $total . ': ' . e($tit) . '">'
       . '<div class="dq2-fundo" aria-hidden="true"><i class="dq2-bolha b1"></i><i class="dq2-bolha b2"></i><i class="dq2-bolha b3"></i><span class="dq2-raios"></span>'
       . str_repeat('<b class="dq2-confete"></b>', 14) . '</div>'
       . '<div class="dq2-intro"><div class="dq2-logo dq2-logos">' . banner_logos($logo) . '</div>'
       . '<div class="dq2-txtbox"><h3 class="dq2-tit"><span>' . e($pal[0]) . '</span>' . (isset($pal[1]) ? '<em>' . e($pal[1]) . '</em>' : '') . '</h3>'
       . '<p class="dq2-per"><i class="bi bi-stars"></i>' . e($c['periodo']) . '</p></div></div><ol class="dq2-lista">';
    foreach ($c['alunos'] as $k => $a) {
        if ($k > 2) break;
        $f = destaques_foto($k);
        $ini = mb_strtoupper(implode('', array_map(fn($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($a['nome'])), 0, 2))));
        $h .= '<li class="dq2-al p' . ($k + 1) . '" style="--k:' . $k . '">'
            . '<div class="dq2-foto">' . ($f ? '<img src="' . e(site_img_url('dq', $k, $f)) . '" alt="' . e($a['nome']) . '"' . ($i > 1 ? ' loading="lazy"' : '') . '>' : '<span class="dq2-ini">' . e($ini) . '</span>')
            . '<span class="dq2-luz"></span><span class="dq2-med"><i class="bi bi-trophy-fill"></i>' . ($k + 1) . 'º</span></div>'
            . '<div class="dq2-txt"><span class="dq2-lugar">' . ($k + 1) . 'º Lugar</span><b class="dq2-nome">' . e($a['nome']) . '</b>'
            . (!empty($a['turma']) ? '<small class="dq2-turma">' . e($a['turma']) . '</small>' : '')
            . '<strong class="dq2-nota" data-nota="' . e($a['nota']) . '">' . e($a['nota']) . '</strong></div></li>';
    }
    return $h . '</ol></div>';
}

/* ======================================================================
 *  v82 — Seções do "Site" no painel, em linguagem simples e agrupadas
 *  [arquivo, ícone, nome, o que é]
 * ====================================================================== */
function site_secoes_painel(): array
{
    $g = [
        ['titulo' => 'Página inicial', 'itens' => [
            ['banners_site.php', 'card-image', 'Banners e alunos destaque', 'As imagens que passam no topo do site'],
            ['informes_site.php', 'newspaper', 'Notícias', 'Publicar o que acontece na escola'],
            ['agenda_site.php', 'calendar-event', 'Próximos eventos', 'Feriados, sábados letivos e eventos'],
            ['editais_site.php', 'megaphone', 'Editais', 'Editais de seleção, inscrição e resultado'],
            ['arquivos_site.php', 'folder2-open', 'Documentos', 'Regimento, matrizes e outros arquivos'],
        ]],
        ['titulo' => 'Acompanhamento', 'itens' => [
            ['visitas_site.php', 'graph-up-arrow', 'Visitas ao site', 'Quantas pessoas abriram o site, por dia e por página'],
        ]],
        ['titulo' => 'Sobre a escola', 'itens' => [
            ['conteudo_site.php', 'building', 'A escola e contato', 'Apresentação, fotos da escola e contatos'],
            ['ambientes_site.php', 'buildings', 'Ambientes', 'Laboratórios, quadra, biblioteca…'],
            ['gestao_site.php', 'person-workspace', 'Gestão escolar', 'Os cartões de quem conduz a escola'],
            ['equipe.php', 'people', 'Professores e funcionários', 'A galeria da equipe'],
            ['gremio_site.php', 'flag', 'Grêmio estudantil', 'Membros do grêmio com foto e função'],
            ['estudantes_site.php', 'images', 'Fotos dos estudantes', '"Quem faz a escola acontecer"'],
        ]],
    ];
    $cfg = [];
    if (pode('ia.config')) $cfg[] = ['assistente_ia.php', 'stars', 'Sofia (assistente de IA)', 'Chave e limite de perguntas'];
    if (pode('ia.config')) $cfg[] = ['redacao_ia.php', 'pencil-square', 'Correção de redação', 'IA da NVIDIA e instruções de correção'];
    if (pode('usuarios')) $cfg[] = ['login_google.php', 'google', 'Login com Google', 'Entrar com a conta da escola'];
    if (pode('usuarios')) $cfg[] = ['email_sistema.php', 'envelope-at', 'E-mail do sistema', 'Envio do "Esqueci minha senha"'];
    if ($cfg) $g[] = ['titulo' => 'Configurações', 'itens' => $cfg];
    return $g;
}

/* ======================================================================
 *  v171 — Banner "Resultado preliminar" (aparece sozinho, em primeiro no
 *  carrossel, enquanto houver resultado preliminar publicado)
 * ====================================================================== */
function resultado_prelim_slide(array $res, int $i, int $total): string
{
    $link = 'editais.php?aba=preliminares';
    $ed = '';
    foreach ($res as $r) if (!empty($r['edital_titulo'])) { $ed = $r['edital_titulo']; break; }
    $ultima = max(array_map(fn($r) => strtotime($r['criado_em']), $res));
    $h = '<div class="sg-bn sg-bn-ia sg-bn-ed sg-bn-rp" aria-roledescription="slide" aria-label="' . ($i + 1) . ' de ' . $total . ': Resultado preliminar">'
       . '<div class="dq2-fundo" aria-hidden="true"><i class="dq2-bolha b1"></i><i class="dq2-bolha b2"></i><i class="dq2-bolha b3"></i><span class="ia-grade"></span>' . banner_enfeites() . '</div>'
       . '<div class="bn-logos ed-logos">' . banner_logos() . '</div>'
       . '<div class="ia-texto">'
       . '<p class="ia-selo"><i class="bi bi-megaphone-fill"></i>' . e($ed !== '' ? $ed : 'Seleção') . '</p>'
       . '<h3 class="ia-tit"><span>Resultado</span><em>preliminar</em></h3>'
       . '<p class="ed-sub">Saiu o resultado preliminar da seleção, por curso. Publicado em ' . date('d/m/Y', $ultima) . '.</p>'
       . '<a class="ia-aviso ed-bt" href="' . $link . '"><i class="bi bi-list-check"></i>Confira o resultado<i class="bi bi-arrow-right"></i></a>'
       . '</div><div class="ed-lado">'
       . '<p class="ed-cursos-tit"><i class="bi bi-mortarboard-fill"></i>Resultado por curso</p><ul class="ed-docs rp-cursos">';
    foreach (array_slice($res, 0, 6) as $k => $r)
        $h .= '<li style="--k:' . $k . '"><a href="arquivo_site.php?resultado=' . (int)$r['id'] . '" target="_blank" rel="noopener"><span class="ed-ok"><i class="bi bi-' . resultado_sel_icone($r['curso']) . '"></i></span><b>' . e($r['curso']) . '</b><i class="bi bi-box-arrow-up-right rp-abre"></i></a></li>';
    return $h . '</ul><span class="ed-doc" aria-hidden="true"><i class="bi bi-trophy-fill"></i></span></div></div>';
}
