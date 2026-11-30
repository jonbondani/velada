<?php
// Lector de entradas independiente. Se abre con un enlace propio de cada evento, sin entrar en el panel,
// y se puede anadir a la pantalla de inicio del movil para usarlo como una aplicacion.
function door_page($title, $body, $head = '') {
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex"><meta name="referrer" content="no-referrer">'
        . '<meta name="theme-color" content="#1d1d1f"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="apple-mobile-web-app-title" content="Lector">'
        . '<link rel="apple-touch-icon" href="' . asset('lector-180.png') . '"><link rel="icon" href="' . asset('lector-192.png') . '">' . $head
        . '<title>' . e($title) . ' · ' . e(brand()) . '</title><link rel="stylesheet" href="' . asset('admin.css') . '"></head><body class="door">' . $body . '</body></html>';
}
$tok = (string)($seg[1] ?? '');

/* Sin enlace: quien tiene sesion en el panel elige evento; el resto recibe una explicacion */
if ($tok === '') {
    start_session();
    $h = '<div class="door-msg"><h1>Lector de entradas</h1>';
    if (user() && can('checkin', 'w')) {
        $evs = rows("SELECT * FROM events WHERE status<>'cancelled' AND starts_at>=? ORDER BY starts_at", [date('Y-m-d 00:00:00', time() - 2 * 86400)]);
        $h .= $evs ? '<p>Elige el evento. Se abrirá su lector, que puedes añadir a la pantalla de inicio.</p>' : '<p>No hay eventos próximos.</p>';
        foreach ($evs as $e1) $h .= '<a class="door-ev" href="' . e(url('lector/' . door_token($e1))) . '"><b>' . e($e1['title']) . '</b><span>' . e(ucfirst(fecha_larga($e1['starts_at'], true))) . '</span></a>';
    } else $h .= '<p>Para validar entradas necesitas el enlace del lector de tu evento. Pídelo a la organización: se copia desde Accesos QR, en el panel.</p><p><a class="btn" href="' . e(url('acceso')) . '">Entrar en el panel</a></p>';
    door_page('Lector de entradas', $h . '</div>');
    return;
}

$ev = door_event($tok);
if (!$ev) { http_response_code(404); door_page('Enlace no válido', '<div class="door-msg"><h1>Este enlace ya no sirve</h1><p>El lector de este evento ha caducado o su enlace se ha renovado. Pide el enlace nuevo a la organización.</p></div>'); return; }
$self = fn($p = []) => url('lector/' . $tok, $p);

if (($seg[2] ?? '') === 'manifest.json') {
    header('Content-Type: application/manifest+json; charset=utf-8');
    echo json_encode(['name' => 'Lector de entradas · ' . brand(), 'short_name' => 'Lector', 'start_url' => $self(), 'scope' => base_path() . '/', 'display' => 'standalone', 'orientation' => 'portrait',
        'background_color' => '#000000', 'theme_color' => '#1d1d1f', 'lang' => 'es',
        'icons' => [['src' => asset('lector-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'], ['src' => asset('lector-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable']]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}
if (is_post()) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(checkin_scan($_POST['code'] ?? '', $ev['id'], ($_GET['do'] ?? '') === 'undo')); return;
}
if (($_GET['m'] ?? '') === 'state') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['counts' => checkin_counts($ev['id']), 'used' => array_column(rows("SELECT code FROM tickets WHERE event_id=? AND status='used'", [$ev['id']]), 'code')]); return;
}

// Este movil queda asociado al lector: si lee un QR con la camara normal, la entrada se abre aqui
setcookie('velada_door', $tok, ['expires' => time() + 30 * 86400, 'path' => (base_path() ?: '') . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
$c = checkin_counts($ev['id']);
$code0 = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['code'] ?? '')));
$h = '<header class="door-top"><div><b>' . e($ev['title']) . '</b><span>' . e(ucfirst(fecha_larga($ev['starts_at'], true))) . '</span></div><div class="counter"><b id="cin">' . $c['in'] . '</b><span>de <span id="call">' . $c['all'] . '</span></span></div></header>'
    . '<main class="door-main"><div id="result" class="result idle"><b>Listo para leer</b><span>Apunta la cámara al código QR de la entrada</span></div>'
    . '<video id="cam" playsinline muted></video><canvas id="cv" hidden></canvas><div class="btnrow center"><button class="btn primary" id="startcam" type="button">Activar cámara</button></div>'
    . '<form id="manual" class="manual"><input name="code" id="code" placeholder="Código de la entrada" autocomplete="off" autocapitalize="characters"><button class="btn">Validar</button></form>'
    . '<details class="door-list"><summary>Buscar en la lista de asistentes</summary><input type="search" id="filter" placeholder="Buscar por nombre…"><table id="att"><tbody>';
foreach (rows("SELECT * FROM tickets WHERE event_id=? AND status<>'void' ORDER BY holder_name, id", [$ev['id']]) as $t)
    $h .= '<tr data-code="' . e($t['code']) . '" class="' . ($t['status'] === 'used' ? 'in' : '') . '"><td><b>' . e($t['holder_name']) . '</b><br><span class="mute">' . e($t['type_name']) . '</span></td><td class="r"><button type="button" class="btn sm act">' . ($t['status'] === 'used' ? 'Deshacer' : 'Dar entrada') . '</button></td></tr>';
$h .= '</tbody></table></details><p class="door-foot">Para tenerlo como aplicación, usa "Añadir a pantalla de inicio" en el menú del navegador.</p></main>'
    . '<script>window.CHECKIN=' . json_encode(['url' => $self(['m' => 'scan']), 'state' => $self(['m' => 'state']), 'code' => $code0, 'jsqr' => asset('jsqr.js'), 'auto' => true]) . ';</script><script src="' . asset('app.js') . '"></script>';
door_page('Lector · ' . $ev['title'], $h, '<link rel="manifest" href="' . e(url('lector/' . $tok . '/manifest.json')) . '">');
