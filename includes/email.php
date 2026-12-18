<?php
/* =====================================================================
 *  v144 · Envio de e-mail e "Esqueci minha senha"
 *  - enviar_email(): usa o SMTP configurado no painel (Site › E-mail do
 *    sistema); sem SMTP, usa o envio da própria hospedagem (mail()).
 *  - senha_reset: links de redefinição de senha (valem 1 hora, uso único;
 *    no banco fica só o hash do código).
 * ===================================================================== */

function email_migrar(): void
{
    if (config_ler('migracao_senha_reset')) return;
    try {
        $pdo = db();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $int = $mysql ? 'INT UNSIGNED' : 'INTEGER';
        $fim = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $pdo->exec("CREATE TABLE IF NOT EXISTS senha_reset (id $id, usuario_id $int NOT NULL, token_hash CHAR(64) NOT NULL, criado_em DATETIME NOT NULL,
                    expira_em DATETIME NOT NULL, usado_em DATETIME NULL, ip VARCHAR(45) NULL)$fim");
        try { $pdo->exec('CREATE INDEX senha_reset_token ON senha_reset (token_hash)'); } catch (Throwable $e) {}
        config_gravar('migracao_senha_reset', date('Y-m-d H:i:s'));
    } catch (Throwable $e) { /* tenta de novo no próximo acesso */ }
}

/** Configuração de envio (SMTP opcional) */
function email_cfg(): array
{
    $host = preg_replace('/^www\./i', '', preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    return [
        'smtp_host' => trim((string)config_ler('smtp_host', '')),
        'smtp_porta' => (int)(config_ler('smtp_porta', '465') ?: 465),
        'smtp_usuario' => trim((string)config_ler('smtp_usuario', '')),
        'smtp_senha' => (string)config_ler('smtp_senha', ''),
        'remetente' => trim((string)config_ler('email_remetente', '')) ?: ('nao-responda@' . $host),
        'nome' => trim((string)config_ler('email_nome', '')) ?: ($GLOBALS['ESCOLA']['nome'] ?? 'Sistema escolar'),
    ];
}

function email_cabecalho_utf8(string $s): string { return '=?UTF-8?B?' . base64_encode($s) . '?='; }

/** Envia um e-mail em HTML (com versão em texto). Devolve '' se deu certo ou a mensagem do erro. */
function enviar_email(string $para, string $para_nome, string $assunto, string $html, string $texto = ''): string
{
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) return 'E-mail de destino inválido.';
    $html = str_replace('[[AVISO]]', '', $html);
    $c = email_cfg();
    $texto = $texto !== '' ? $texto : trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
    $limite = 'b' . bin2hex(random_bytes(12));
    $de = $c['smtp_host'] !== '' && $c['smtp_usuario'] !== '' && filter_var($c['smtp_usuario'], FILTER_VALIDATE_EMAIL) && !config_ler('email_remetente') ? $c['smtp_usuario'] : $c['remetente'];
    $cab = [
        'Date: ' . date('r'),
        'From: ' . email_cabecalho_utf8($c['nome']) . ' <' . $de . '>',
        'To: ' . ($para_nome !== '' ? email_cabecalho_utf8($para_nome) . ' ' : '') . '<' . $para . '>',
        'Subject: ' . email_cabecalho_utf8($assunto),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . substr(strrchr($de, '@'), 1) . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $limite . '"',
    ];
    $corpo = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto))
           . "--$limite\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
           . "--$limite--\r\n";

    if ($c['smtp_host'] !== '') return email_smtp($c, $de, $para, $cab, $corpo);

    // sem SMTP: envio da hospedagem (To e Subject vão à parte)
    $extra = array_values(array_filter($cab, fn($l) => !preg_match('/^(To|Subject):/', $l)));
    $ok = @mail($para, email_cabecalho_utf8($assunto), $corpo, implode("\r\n", $extra), '-f' . $de);
    return $ok ? '' : 'A hospedagem não conseguiu enviar o e-mail.';
}

/** Cliente SMTP simples (SSL na porta 465 ou STARTTLS na 587) */
function email_smtp(array $c, string $de, string $para, array $cab, string $corpo): string
{
    $porta = $c['smtp_porta'];
    $alvo = ($porta === 465 ? 'ssl://' : 'tcp://') . $c['smtp_host'] . ':' . $porta;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $s = @stream_socket_client($alvo, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) return 'Não foi possível conectar ao servidor de e-mail (' . $errstr . ').';
    stream_set_timeout($s, 15);
    $ler = function () use ($s): array { $r = ''; while (($l = fgets($s, 600)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return [(int)substr($r, 0, 3), trim($r)]; };
    $cmd = function (string $linha, array $esperado) use ($s, $ler): string {
        fwrite($s, $linha . "\r\n"); [$cod, $resp] = $ler();
        return in_array($cod, $esperado, true) ? '' : $resp;
    };
    $eu = preg_replace('/[^A-Za-z0-9.\-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
    try {
        [$cod] = $ler(); if ($cod !== 220) return 'O servidor de e-mail recusou a conexão.';
        if ($e = $cmd("EHLO $eu", [250])) return 'Servidor de e-mail: ' . $e;
        if ($porta !== 465) {
            if ($e = $cmd('STARTTLS', [220])) return 'Servidor de e-mail: ' . $e;
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return 'Falha ao proteger a conexão (TLS).';
            if ($e = $cmd("EHLO $eu", [250])) return 'Servidor de e-mail: ' . $e;
        }
        if ($c['smtp_usuario'] !== '') {
            if ($e = $cmd('AUTH LOGIN', [334])) return 'Servidor de e-mail: ' . $e;
            if ($e = $cmd(base64_encode($c['smtp_usuario']), [334])) return 'Usuário do e-mail recusado.';
            if ($cmd(base64_encode($c['smtp_senha']), [235])) return 'Usuário ou senha do e-mail incorretos.';
        }
        if ($e = $cmd("MAIL FROM:<$de>", [250])) return 'Remetente recusado: ' . $e;
        if ($e = $cmd("RCPT TO:<$para>", [250, 251])) return 'Destinatário recusado: ' . $e;
        if ($e = $cmd('DATA', [354])) return 'Servidor de e-mail: ' . $e;
        $msg = implode("\r\n", $cab) . "\r\n\r\n" . $corpo;
        $msg = preg_replace('/^\./m', '..', $msg);
        if ($e = $cmd($msg . "\r\n.", [250])) return 'O e-mail não foi aceito: ' . $e;
        $cmd('QUIT', [221]);
        return '';
    } finally { fclose($s); }
}

/** Modelo visual dos e-mails do sistema (v145: logo no topo e rodapé com os dados da escola) */
function email_modelo(string $titulo, string $conteudo_html, string $botao_txt = '', string $botao_url = ''): string
{
    $E = $GLOBALS['ESCOLA'] ?? [];
    $base = site_base_url();
    $nome = h_email($E['nome'] ?? 'EEEP');
    $logo = $base . '/' . ltrim((string)($E['logo_branca'] ?? 'assets/img/logo-branca.png'), '/');
    $insta = trim((string)($E['instagram'] ?? ''));
    $fone = trim((string)($E['telefone'] ?? ''));
    $mail = trim((string)($E['email'] ?? ''));
    $f = 'font-family:Segoe UI,Helvetica,Arial,sans-serif;';
    $lnk = 'color:#ffd29e;text-decoration:none;font-weight:bold;';
    $item = function (string $rotulo, string $valor, string $ic) use ($f, $base) {
        return '<tr><td style="padding:0 10px 14px 0;vertical-align:top;width:30px">'
             . '<img src="' . h_email($base . '/email_icone.php?i=' . $ic) . '" width="22" height="22" alt="" style="display:block;width:22px;height:22px;border:0;margin-top:1px"></td>'
             . '<td style="' . $f . 'padding:0 0 14px;vertical-align:top">'
             . '<div style="font-size:10px;letter-spacing:1.5px;text-transform:uppercase;color:#8fb89a;font-weight:bold;margin-bottom:2px">' . $rotulo . '</div>'
             . '<div style="font-size:13px;line-height:1.5;color:#e4efe7;word-break:break-word">' . $valor . '</div></td></tr>';
    };
    $bt = $botao_url !== '' ? '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:28px auto 8px"><tr><td style="border-radius:999px;background:#f07c12">'
        . '<a href="' . h_email($botao_url) . '" style="' . $f . 'display:inline-block;padding:15px 34px;color:#ffffff;text-decoration:none;font-weight:bold;font-size:16px;border-radius:999px">' . h_email($botao_txt) . ' &rarr;</a>'
        . '</td></tr></table>'
        . '<p style="' . $f . 'margin:14px 0 0;font-size:12px;line-height:1.5;color:#8a978e;text-align:center">Se o botão não funcionar, copie e cole este endereço no navegador:<br><a href="' . h_email($botao_url) . '" style="color:#13692a;word-break:break-all">' . h_email($botao_url) . '</a></p>' : '';

    // v147: contatos como botões só com o ícone (quadradinhos arredondados) e o atendimento numa caixa completa
    $botao = function (string $url, string $ic, string $titulo) use ($base) {
        return '<td style="padding:0 8px 8px 0"><a href="' . h_email($url) . '" title="' . h_email($titulo) . '" style="display:block;text-decoration:none">'
             . '<table role="presentation" cellpadding="0" cellspacing="0"><tr><td align="center" valign="middle" width="44" height="44" style="width:44px;height:44px;background:#0f3d20;border:1px solid #23603a;border-radius:12px">'
             . '<img src="' . h_email($base . '/email_icone.php?i=' . $ic) . '" width="22" height="22" alt="' . h_email($titulo) . '" style="display:block;width:22px;height:22px;border:0;margin:0 auto"></td></tr></table></a></td>';
    };
    $mapa = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode((string)($E['mapa'] ?? (($E['endereco'] ?? '') . ' ' . ($E['cidade'] ?? ''))));
    $botoes = $botao($base, 'site', 'Site da escola');
    if ($insta !== '') $botoes .= $botao('https://instagram.com/' . rawurlencode($insta), 'insta', 'Instagram @' . $insta);
    if ($mail !== '') $botoes .= $botao('mailto:' . $mail, 'mail', 'E-mail: ' . $mail);
    if ($fone !== '') $botoes .= $botao('tel:' . preg_replace('/\D/', '', $fone), 'fone', 'Telefone: ' . $fone);
    $botoes .= $botao($mapa, 'end', 'Endereço no mapa');
    $atend = !empty($E['atendimento'])
        ? '<table role="presentation" cellpadding="0" cellspacing="0" style="background:#0f3d20;border:1px solid #23603a;border-radius:14px"><tr>'
          . '<td style="padding:11px 0 11px 14px;vertical-align:middle"><img src="' . h_email($base . '/email_icone.php?i=hora') . '" width="22" height="22" alt="" style="display:block;width:22px;height:22px;border:0"></td>'
          . '<td style="' . $f . 'padding:10px 16px 10px 12px;vertical-align:middle"><div style="font-size:10px;letter-spacing:1.5px;text-transform:uppercase;color:#8fb89a;font-weight:bold">Atendimento</div>'
          . '<div style="font-size:14px;font-weight:bold;color:#ffffff;white-space:nowrap">' . h_email($E['atendimento']) . '</div></td></tr></table>'
        : '';

    return '<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"></head>'
         . '<body style="margin:0;padding:0;background:#eef3ef">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3ef;padding:30px 12px"><tr><td align="center">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:20px;overflow:hidden;box-shadow:0 10px 30px rgba(6,42,20,.12)">'
         // topo com a logo
         . '<tr><td align="center" style="background:#0b4a20;background-image:linear-gradient(135deg,#13692a,#0b4a20 60%,#062a14);padding:30px 24px 26px">'
         . '<img src="' . h_email($logo) . '" alt="' . $nome . '" width="220" style="display:block;width:220px;max-width:70%;height:auto;border:0;margin:0 auto"></td></tr>'
         . '<tr><td style="height:5px;line-height:5px;font-size:0;background:#f07c12;background-image:linear-gradient(90deg,#1f9a3a,#f3b22c 55%,#f07c12)">&nbsp;</td></tr>'
         // conteúdo
         . '<tr><td style="' . $f . 'padding:36px 40px 34px;color:#2a3a30">'
         . '<h1 style="' . $f . 'margin:0 0 18px;font-size:24px;line-height:1.25;color:#062a14">' . h_email($titulo) . '</h1>'
         . '<div style="font-size:15px;line-height:1.65;color:#3b4a40">' . $conteudo_html . '</div>' . $bt
         . '</td></tr>'
         // rodapé
         . '<tr><td style="background:#062a14;padding:30px 40px 10px">'
         . '<div style="' . $f . 'font-size:15px;font-weight:bold;color:#ffffff;margin-bottom:2px">' . h_email($E['nome_oficial'] ?? ($E['nome'] ?? '')) . '</div>'
         . '<div style="' . $f . 'font-size:12px;color:#8fb89a;margin-bottom:20px">' . h_email($E['slogan'] ?? '') . '</div>'
         . '<div style="font-size:0">'
         . '<div style="display:inline-block;vertical-align:middle;margin:0 18px 12px 0"><table role="presentation" cellpadding="0" cellspacing="0"><tr>' . $botoes . '</tr></table></div>'
         . '<div style="display:inline-block;vertical-align:middle;margin:0 0 16px">' . $atend . '</div>'
         . '</div></td></tr>'
         . '<tr><td style="background:#062a14;padding:0 40px 26px"><div style="border-top:1px solid #1d4a2c;padding-top:16px;' . $f . 'font-size:11px;line-height:1.6;color:#7fa88b">'
         . '[[AVISO]]Mensagem automática do sistema da escola. Não responda este e-mail.<br>'
         . '&copy; ' . date('Y') . ' ' . $nome . '. Todos os direitos reservados.'
         . '</div></td></tr>'
         . '<tr><td align="center" style="background:#041f0f;padding:14px 24px;' . $f . 'font-size:12px;color:#8fb89a">Desenvolvido por <a href="https://www.instagram.com/ruanmtu_/" style="color:#ffd29e;text-decoration:none;font-weight:bold">Ruan Uchoa</a></td></tr>'
         . '</table></td></tr></table></body></html>';
}
function h_email($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/** Cria o link de redefinição e envia por e-mail. Devolve '' se enviou ou a mensagem do erro. */
function senha_reset_enviar(array $u): string
{
    email_migrar();
    $token = bin2hex(random_bytes(32));
    q('UPDATE senha_reset SET usado_em = ? WHERE usuario_id = ? AND usado_em IS NULL', [date('Y-m-d H:i:s'), $u['id']]);
    q('INSERT INTO senha_reset (usuario_id, token_hash, criado_em, expira_em, ip) VALUES (?, ?, ?, ?, ?)',
      [$u['id'], hash('sha256', $token), date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + 3600), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    $link = site_base_url() . '/redefinir_senha.php?t=' . $token;
    $primeiro = trim(explode(' ', trim((string)($u['nome_exibicao'] ?? '') ?: (string)$u['nome']))[0] ?? '');
    $html = email_modelo('Redefinir sua senha',
        '<p>Olá' . ($primeiro !== '' ? ', ' . h_email($primeiro) : '') . '!</p>'
        . '<p>Recebemos um pedido para criar uma nova senha de acesso ao sistema da escola para o e-mail <b>' . h_email($u['email']) . '</b>.</p>'
        . '<p>Clique no botão abaixo para criar a nova senha. O link vale por <b>1 hora</b> e só pode ser usado uma vez.</p>',
        'Criar nova senha', $link)
        . '';
    $html = str_replace('[[AVISO]]', 'Se não foi você que pediu, ignore este e-mail: sua senha continua a mesma.<br>', $html);
    $texto = "Olá" . ($primeiro !== '' ? ", $primeiro" : '') . "!\n\nPara criar uma nova senha de acesso ao sistema da escola, abra o link abaixo (vale por 1 hora):\n$link\n\nSe não foi você que pediu, ignore este e-mail.";
    $erro = enviar_email((string)$u['email'], (string)$u['nome'], 'Redefinir sua senha · ' . ($GLOBALS['ESCOLA']['nome'] ?? 'Sistema escolar'), $html, $texto);
    if ($erro === '' && function_exists('registrar_log')) { try { registrar_log('senha_reset', 'Link de nova senha enviado para ' . $u['email']); } catch (Throwable $e) {} }
    return $erro;
}

/** Procura um pedido válido pelo código do link */
function senha_reset_buscar(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    email_migrar();
    $r = q_um('SELECT r.id AS reset_id, u.* FROM senha_reset r JOIN usuarios u ON u.id = r.usuario_id
               WHERE r.token_hash = ? AND r.usado_em IS NULL AND r.expira_em > ? AND u.ativo = 1', [hash('sha256', $token), date('Y-m-d H:i:s')]);
    return $r ?: null;
}
