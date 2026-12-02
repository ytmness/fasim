<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib.php';
header('X-Content-Type-Options: nosniff');
fasim_votacion_json(['ok' => true, 'csrf' => fasim_votacion_csrf_token()]);
