<?php
/* Foto pública de quem aparece na equipe do site (galeria de gestores e de funcionários).
 * Só entrega fotos de pessoas cadastradas e ativas em "Equipe no site".
 * v122: entrega leve (sem sessão e quase sempre sem banco), para todas as fotos carregarem juntas. */
require __DIR__ . '/includes/imagem_leve.php';
leve_foto('equipe_fotos', 'SELECT id, foto FROM equipe_site WHERE ativo = 1 AND foto IS NOT NULL', '#^fotos/(equipe|usuarios)/[\w.-]+$#');
