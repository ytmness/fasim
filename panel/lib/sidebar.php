<?php
declare(strict_types=1);

/**
 * Sidebar único del panel FASIM. Incluir desde cualquier app del panel
 * (fasim-panel, votación-resultados, confirmaciones).
 */

if (!function_exists('fasim_panel_h')) {
    function fasim_panel_h(?string $s): string {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('fasim_panel_now')) {
    function fasim_panel_now(): string {
        return (new DateTimeImmutable('now', new DateTimeZone('America/Monterrey')))->format('Y-m-d H:i:s');
    }
}

function fasim_panel_sidebar_css_href(): string {
    return '/panel/assets/panel.css?v=20261124s';
}

function fasim_panel_sidebar_override_css_href(): string {
    return '/panel/assets/sidebar-override.css?v=20261124t';
}

function fasim_panel_sidebar_js_href(): string {
    return '/panel/assets/sidebar.js?v=20261124s';
}

function fasim_panel_logo_sprite_path(): string {
    return dirname(__DIR__) . '/docroot/panel/assets/logo-sprite.svg.html';
}

function fasim_panel_logo_sprite(): void {
    $p = fasim_panel_logo_sprite_path();
    if (is_file($p)) {
        readfile($p);
    }
}

function fasim_panel_nav_items(): array {
    return [
        ['href' => '/panel/', 'label' => 'Dashboard', 'id' => 'dash'],
        ['section' => 'Operación'],
        ['href' => '/votacion-resultados/', 'label' => 'Votación regalo', 'id' => 'vot'],
        ['href' => '/confirmaciones/', 'label' => 'Confirmaciones', 'id' => 'conf'],
        ['href' => '/panel/calendario/', 'label' => 'Calendario', 'id' => 'calendario'],
        ['href' => '/panel/becas/', 'label' => 'Rifa de becas', 'id' => 'becas'],
        ['section' => 'Documentos'],
        ['href' => '/panel/archivo/', 'label' => 'Archivo', 'id' => 'archivo'],
        ['href' => '/panel/archivo/calendario.php', 'label' => 'Calendario por empresa', 'id' => 'archivo-cal'],
        ['href' => '/panel/drive/', 'label' => 'Mi drive', 'id' => 'drive'],
        ['section' => 'WhatsApp'],
        ['href' => '/panel/granja/', 'label' => 'Granja de números', 'id' => 'granja'],
        ['href' => '/panel/preguntas/', 'label' => 'Preguntas', 'id' => 'preguntas'],
        ['href' => '/panel/participantes/', 'label' => 'Participantes', 'id' => 'participantes'],
        ['href' => '/panel/contactos/', 'label' => 'Contactos', 'id' => 'contactos'],
        ['section' => 'Próximamente'],
        ['disabled' => 'Afiliados'],
        ['disabled' => 'Reportes'],
        ['disabled' => 'Usuarios'],
    ];
}

function fasim_panel_detect_activo(): string {
    $uri = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
    $map = [
        '/votacion-resultados' => 'vot',
        '/confirmaciones' => 'conf',
        '/panel/calendario' => 'calendario',
        '/panel/archivo/calendario.php' => 'archivo-cal',
        '/panel/archivo' => 'archivo',
        '/panel/drive' => 'drive',
        '/panel/becas' => 'becas',
        '/panel/granja' => 'granja',
        '/panel/preguntas' => 'preguntas',
        '/panel/participantes' => 'participantes',
        '/panel/contactos' => 'contactos',
        '/panel' => 'dash',
    ];
    $best = 'dash';
    $len = -1;
    foreach ($map as $prefix => $id) {
        $trimmed = rtrim($prefix, '/');
        if ($uri === $prefix || $uri === $trimmed || strpos($uri, $trimmed . '/') === 0) {
            if (strlen($prefix) > $len) {
                $len = strlen($prefix);
                $best = $id;
            }
        }
    }
    return $best;
}

function fasim_panel_sidebar(?string $activo = null): void {
    if ($activo === null || $activo === '') {
        $activo = fasim_panel_detect_activo();
    }
    $now = fasim_panel_now();
    echo '<aside class="sidebar" id="sidebar">' . "\n";
    echo "    <div class=\"brand\">\n      <div>\n";
    echo "        <a class=\"logo\" href=\"/panel/\" aria-label=\"Panel FASIM\">\n";
    echo "          <svg viewBox=\"0 0 672.98 212.56\" role=\"img\" aria-hidden=\"true\"><use href=\"#logo-fasim\"></use></svg>\n";
    echo "        </a>\n        <small>Panel interno</small>\n      </div>\n    </div>\n";
    echo "    <nav class=\"nav\" aria-label=\"Módulos\">\n";
    foreach (fasim_panel_nav_items() as $n) {
        if (isset($n['section'])) {
            echo '      <div class="section">' . fasim_panel_h($n['section']) . "</div>\n";
            continue;
        }
        if (isset($n['disabled'])) {
            echo '      <span class="item disabled">' . fasim_panel_h($n['disabled']) . " <span class=\"badge\">Pronto</span></span>\n";
            continue;
        }
        $cls = ($n['id'] === $activo) ? ' class="active"' : '';
        echo '      <a' . $cls . ' href="' . fasim_panel_h($n['href']) . '">' . fasim_panel_h($n['label']) . "</a>\n";
    }
    echo "    </nav>\n";
    echo '    <div class="foot">America/Monterrey · <span id="reloj">' . fasim_panel_h($now) . "</span></div>\n";
    echo "  </aside>\n";
}

/** Sprite + backdrop + layout + sidebar. Deja abierto <div class="main">. */
function fasim_panel_shell_open(?string $activo = null): void {
    echo '<link rel="stylesheet" href="' . fasim_panel_h(fasim_panel_sidebar_override_css_href()) . '">' . "\n";
    fasim_panel_logo_sprite();
    echo '<div class="backdrop" id="backdrop"></div>' . "\n";
    echo '<div class="layout">' . "\n";
    fasim_panel_sidebar($activo);
    echo '  <div class="main">' . "\n";
}

/** Cierra .main y .layout. */
function fasim_panel_shell_close(): void {
    echo "  </div>\n</div>\n";
}

function fasim_panel_sidebar_script(): void {
    echo '<script src="' . fasim_panel_h(fasim_panel_sidebar_js_href()) . "\"></script>\n";
}
