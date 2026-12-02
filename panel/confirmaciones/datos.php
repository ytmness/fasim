<?php
require __DIR__.'/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
echo json_encode(fasim_datos(), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
