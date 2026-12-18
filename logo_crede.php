<?php
/* v98: entrega a logo da CREDE 12 (guardada em includes/logo_crede_png.php) */
$png = base64_decode((string)require __DIR__ . '/includes/logo_crede_png.php');
header('Content-Type: image/png');
header('Content-Length: ' . strlen($png));
header('Cache-Control: public, max-age=31536000, immutable');
echo $png;
