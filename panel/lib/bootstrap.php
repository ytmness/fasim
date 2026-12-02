<?php
declare(strict_types=1);

function fasim_panel_h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fasim_panel_now(): string {
    return (new DateTimeImmutable('now', new DateTimeZone('America/Monterrey')))->format('Y-m-d H:i:s');
}
