<?php
declare(strict_types=1);
# Sólo se alcanza con sesión Zoho o con Basic Auth (nginx). Redirige al panel.
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Location: /panel/', true, 303);
exit;
