<?php
/* v79 · Foto pública de quem está no Grêmio estudantil do site (só pessoas ativas)
 * v122: entrega leve (sem sessão e quase sempre sem banco). */
require __DIR__ . '/includes/imagem_leve.php';
leve_foto('gremio_fotos', 'SELECT id, foto FROM site_gremio WHERE ativo = 1 AND foto IS NOT NULL', '#^fotos/gremio/[\w.-]+$#');
