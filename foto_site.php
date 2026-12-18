<?php
/* Fotos públicas do site (álbuns publicados e informes publicados). ?f=ID (foto), ?i=ID (informe) ou ?b=ID (banner); &p=1 = miniatura */
define('SESSAO_SO_LEITURA', true);   // v122: várias fotos ao mesmo tempo sem esperar umas pelas outras
require __DIR__ . '/includes/app.php';
$arq = null;
if (isset($_GET['f'])) $arq = q_valor('SELECT f.arquivo FROM site_fotos f JOIN site_albuns a ON a.id = f.album_id WHERE f.id = ? AND (a.publicado = 1 OR ? = 1)', [(int)$_GET['f'], usuario() ? 1 : 0]);
elseif (isset($_GET['b'])) $arq = q_valor('SELECT ' . (!empty($_GET['l']) ? 'imagem_larga' : 'imagem') . ' FROM site_banners WHERE id = ? AND (ativo = 1 OR ? = 1)', [(int)$_GET['b'], usuario() ? 1 : 0]);
elseif (isset($_GET['g'])) $arq = config_ler('site_gestao_foto');
elseif (isset($_GET['dq'])) $arq = config_ler('site_destaques_foto_' . min(2, max(0, (int)$_GET['dq'])));   // v80: foto de cada aluno do card de destaques
elseif (isset($_GET['vs'])) $arq = config_ler('site_venha_foto');   // v87: foto do card "Venha ser EEEP"
elseif (isset($_GET['e'])) $arq = (estudantes_lista() ?? [])[(int)$_GET['e']]['a'] ?? null;
elseif (isset($_GET['c'])) $arq = (escola_fotos_lista() ?? [])[(int)$_GET['c']]['a'] ?? null;
elseif (isset($_GET['am'])) { $am = q_um('SELECT id, fotos FROM site_ambientes WHERE id = ? AND (ativo = 1 OR ? = 1)', [(int)$_GET['am'], usuario() ? 1 : 0]); $arq = $am ? (ambiente_fotos($am)[(int)($_GET['n'] ?? 0)] ?? null) : null; }
elseif (isset($_GET['i'])) $arq = q_valor('SELECT imagem FROM site_informes WHERE id = ? AND (publicado = 1 OR ? = 1)', [(int)$_GET['i'], usuario() ? 1 : 0]);
if ($arq && !empty($_GET['p'])) { $mini = preg_replace('/\.jpg$/', '_p.jpg', $arq); if (is_file(PASTA_DADOS . '/' . $mini)) $arq = $mini; }
if (!$arq || !preg_match('#^site/[\w/.-]+\.jpg$#', $arq) || str_contains($arq, '..') || !is_file(PASTA_DADOS . '/' . $arq)) { http_response_code(404); exit; }
require_once __DIR__ . '/includes/imagem_leve.php';
leve_enviar(PASTA_DADOS . '/' . $arq, 'image/jpeg');   // com "304, nada mudou" para quem já tem a foto
