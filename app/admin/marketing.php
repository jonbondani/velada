<?php
// Marketing: calendario de publicaciones, cuentas de redes, metricas, codigos promocionales y suscriptoras
need('marketing');
$w = can('marketing', 'w');
$tabsAll = ['calendario' => 'Publicaciones', 'cuentas' => 'Cuentas', 'metricas' => 'Seguidores y alcance', 'codigos' => 'Códigos promocionales', 'suscriptoras' => 'Suscriptoras'];
$tab = isset($tabsAll[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'calendario';
$P = ['tab' => $tab]; $self = fn($x = []) => url('admin/marketing', $x + $P);
$accOpts = function () { $o = []; foreach (rows('SELECT * FROM social_accounts ORDER BY active DESC, platform') as $a) $o[$a['id']] = (PLATFORMS[$a['platform']] ?? $a['platform']) . ($a['handle'] ? ' ' . $a['handle'] : ''); return $o; };

// Actualizar a mano los datos de las redes conectadas (ademas se actualizan solos, ver social_autosync)
if (is_post() && ($_GET['act'] ?? '') === 'sync') {
    need('marketing', 'w');
    $msgs = social_autosync(0);
    if (!$msgs) flash('No hay ninguna cuenta conectada. Añade el identificador y el token en la pestaña Cuentas.', 'err');
    foreach ($msgs as $m) flash($m[1], $m[0]);
    redirect($self());
}
$netHome = ['instagram' => 'https://www.instagram.com/', 'facebook' => 'https://www.facebook.com/', 'tiktok' => 'https://www.tiktok.com/upload', 'linkedin' => 'https://www.linkedin.com/feed/', 'x' => 'https://x.com/compose/post',
    'whatsapp' => 'https://web.whatsapp.com/', 'pinterest' => 'https://www.pinterest.com/pin-builder/', 'youtube' => 'https://studio.youtube.com/'];

/* ---------- Editor de publicaciones: imagen con filtros y texto, vista previa y publicacion ---------- */
if ($tab === 'calendario' && ($_GET['do'] ?? '') === 'compose') {
    $rid = (int)($_GET['rid'] ?? 0); $post = $rid ? row('SELECT * FROM social_posts WHERE id=?', [$rid]) : null;
    if ($rid && !$post) redirect($self());
    $accs = rows('SELECT * FROM social_accounts WHERE active=1' . ($post ? ' OR id=' . (int)$post['account_id'] : '') . ' ORDER BY platform, id');
    if (!$accs) { flash('Antes de crear una publicación, añade al menos una cuenta.', 'err'); redirect(url('admin/marketing', ['tab' => 'cuentas'])); }
    $me = fn($x = []) => $self(['do' => 'compose', 'rid' => $rid ?: null] + $x);
    $err = '';
    if (is_post()) {
        need('marketing', 'w');
        $go = (string)($_POST['go'] ?? 'save'); $P1 = fn($k) => trim((string)($_POST[$k] ?? ''));
        $d = ['account_id' => (int)$P1('account_id'), 'event_id' => (int)$P1('event_id'), 'format' => in_array($P1('format'), POST_FORMATS, true) ? $P1('format') : 'Publicación', 'body' => str_replace(["\r\n", "\r"], "\n", $P1('body')),
            'scheduled_at' => $P1('scheduled_at'), 'auto_publish' => !empty($_POST['auto_publish']) ? 1 : 0, 'utm_campaign' => $P1('utm_campaign'), 'title' => $P1('title')];
        if ($d['title'] === '') $d['title'] = mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $d['body'])), 0, 70, '…') ?: 'Publicación sin título';
        $acc = row('SELECT * FROM social_accounts WHERE id=?', [$d['account_id']]);
        try {
            if (!$acc) throw new RuntimeException('Elige la cuenta en la que se va a publicar.');
            if ($post && $post['status'] === 'publicado' && $go !== 'save') throw new RuntimeException('Esta publicación ya está publicada.');
            if (trim((string)($_POST['image_data'] ?? '')) !== '') {
                $d['image'] = store_data_jpeg($_POST['image_data'], ROOT . '/uploads');
                if ($post && $post['image'] && preg_match('/^[a-f0-9]+\.(jpg|png|webp)$/', $post['image'])) @unlink(ROOT . '/uploads/' . $post['image']);
            } elseif (!empty($_POST['image_del']) && $post && $post['image']) { if (preg_match('/^[a-f0-9]+\.(jpg|png|webp)$/', $post['image'])) @unlink(ROOT . '/uploads/' . $post['image']); $d['image'] = ''; }
            if ($go === 'schedule') {
                $ts = strtotime(str_replace('T', ' ', $d['scheduled_at']));
                if (!$ts || $ts < time()) throw new RuntimeException('Para programarla, indica una fecha y hora futuras.');
                $d['status'] = 'programado';
                if ($d['auto_publish'] && !social_connected($acc)) throw new RuntimeException('La publicación automática solo funciona en cuentas conectadas por API (Instagram o Facebook con identificador y token).');
            } elseif (!$post || in_array($post['status'], ['idea', 'programado'], true)) { $d['status'] = 'borrador'; $d['auto_publish'] = 0; }
            if ($post && $post['status'] === 'publicado') unset($d['scheduled_at'], $d['auto_publish']);
            if (isset($_POST['hashtags'])) set_setting('hashtags', mb_substr($P1('hashtags'), 0, 500));
            if ($post) update('social_posts', $d, $rid); else $rid = insert('social_posts', $d);
            $post = row('SELECT * FROM social_posts WHERE id=?', [$rid]);
            if ($go === 'publish') {
                [$ok, $msg] = social_publish($post); flash($msg, $ok ? 'ok' : 'err');
                redirect($ok ? $self() : $self(['do' => 'compose', 'rid' => $rid]));
            }
            if ($go === 'done') {
                update('social_posts', ['status' => 'publicado', 'published_at' => now(), 'scheduled_at' => now(), 'url' => $P1('url'), 'auto_publish' => 0, 'publish_error' => ''], $rid);
                log_activity('Publicación marcada como publicada', $post['title']); flash('Marcada como publicada. Cuando tengas resultados, anótalos en su ficha.'); redirect($self());
            }
            flash($go === 'schedule' ? ($d['auto_publish'] ? 'Programada: se publicará sola el ' . fdt($post['scheduled_at']) . '.' : 'Programada para el ' . fdt($post['scheduled_at']) . '. Ese día tendrás que publicarla tú.') : 'Publicación guardada.');
            redirect($self(['do' => 'compose', 'rid' => $rid, 'manual' => $go === 'manual' ? 1 : null]));
        } catch (RuntimeException $e) { $err = $e->getMessage(); $post = array_merge($post ?? ['id' => 0, 'status' => 'borrador', 'image' => '', 'url' => '', 'publish_error' => ''], $d); }
    }
    $v = fn($k, $def = '') => $post[$k] ?? $def;
    $accSel = (int)$v('account_id', $accs[0]['id']); $evSel = (int)$v('event_id', (int)($_GET['ev'] ?? 0));
    $accData = []; foreach ($accs as $a) $accData[$a['id']] = ['platform' => $a['platform'], 'net' => PLATFORMS[$a['platform']] ?? $a['platform'], 'handle' => $a['handle'] ?: (PLATFORMS[$a['platform']] ?? ''), 'api' => social_connected($a), 'limit' => POST_LIMITS[$a['platform']] ?? 0, 'home' => $a['url'] ?: ($netHome[$a['platform']] ?? '')];
    $evData = []; foreach (rows("SELECT e.id, e.title, e.slug, e.starts_at, v.name AS vname, v.city FROM events e LEFT JOIN venues v ON v.id=e.venue_id WHERE e.status IN ('draft','published','closed') OR e.id=? ORDER BY e.starts_at", [$evSel]) as $e1)
        $evData[$e1['id']] = ['title' => $e1['title'], 'when' => ucfirst(fecha_larga($e1['starts_at'], true)), 'where' => trim($e1['vname'] . ($e1['city'] ? ', ' . $e1['city'] : ''), ', '), 'slug' => $e1['slug'], 'link' => abs_url('evento/' . $e1['slug'], ['utm_source' => '__RED__', 'utm_medium' => 'social', 'utm_campaign' => $e1['slug']])];
    $published = $v('status') === 'publicado'; $cur = $accData[$accSel] ?? reset($accData);
    $sel = function ($name, array $opts, $val, $empty = null) { $o = '<select name="' . $name . '" id="c_' . $name . '">' . ($empty !== null ? '<option value="">' . e($empty) . '</option>' : ''); foreach ($opts as $k => $l) $o .= '<option value="' . e($k) . '"' . ((string)$k === (string)$val ? ' selected' : '') . '>' . e($l) . '</option>'; return $o . '</select>'; };
    $range = fn($id, $label, $min, $max, $val) => '<label class="rng"><span>' . $label . '</span><input type="range" id="' . $id . '" min="' . $min . '" max="' . $max . '" value="' . $val . '"></label>';
    $h = ($err ? '<div class="flash err">' . e($err) . '</div>' : '') . ($v('publish_error') ? '<div class="flash err">El último intento de publicar falló: ' . e($v('publish_error')) . '</div>' : '');
    if (!empty($_GET['manual']) && $post && !$published) {
        $h .= '<div class="card panel manualpub"><h2>Publicar a mano en ' . e($cur['net']) . '</h2><ol><li>Copia el texto. <button type="button" class="btn sm" data-copy="' . e($post['body']) . '">Copiar texto</button></li>'
            . ($post['image'] ? '<li>Descarga la imagen. <a class="btn sm" download="publicacion.jpg" href="' . e(base_path() . '/uploads/' . $post['image']) . '">Descargar imagen</a></li>' : '')
            . '<li>Abre la red y pega el texto. ' . ($cur['home'] ? '<a class="btn sm" target="_blank" rel="noopener" href="' . e($cur['home']) . '">Abrir ' . e($cur['net']) . '</a>' : '') . '</li><li>Cuando esté publicada, márcala aquí para medir sus resultados.</li></ol></div>';
    }
    $h .= '<form method="post" id="composer" class="composer" action="' . e($me()) . '">' . csrf_field() . '<input type="hidden" name="image_data" id="image_data"><div class="cmp-edit"><fieldset' . ($w ? '' : ' disabled') . '>'
        . '<section class="card panel"><h2>Dónde y para qué</h2><div class="grid3"><label class="fld"><span>Cuenta</span>' . $sel('account_id', array_map(fn($a) => $a['net'] . ' ' . $a['handle'] . ($a['api'] ? ' · conectada' : ''), $accData), $accSel) . '</label>'
        . '<label class="fld"><span>Evento que promociona</span>' . $sel('event_id', array_column($evData, 'title', null) ? array_map(fn($x) => $x['title'], $evData) : [], $evSel, 'Ninguno, es contenido de marca') . '</label>'
        . '<label class="fld"><span>Formato</span>' . $sel('format', opts(POST_FORMATS), $v('format', 'Publicación')) . '</label></div><p class="mute small" id="c_apinote"></p></section>'
        . '<section class="card panel"><h2>Imagen</h2><div class="upl"><input type="file" id="c_file" accept="image/jpeg,image/png,image/webp"><span class="mute small">o deja el fondo de color para una imagen solo con texto</span></div>'
        . '<div class="chips" id="c_ratio"><button type="button" data-v="1:1">Cuadrada 1:1</button><button type="button" data-v="4:5" class="on">Vertical 4:5</button><button type="button" data-v="1.91:1">Horizontal</button><button type="button" data-v="9:16">Historia 9:16</button></div>'
        . $range('c_zoom', 'Acercar', 100, 300, 100) . '<p class="mute small">Arrastra la imagen en la vista previa para encuadrarla.</p>'
        . '<h3>Filtros</h3><div class="chips" id="c_preset"><button type="button" data-v="original" class="on">Original</button><button type="button" data-v="calido">Cálido</button><button type="button" data-v="frio">Frío</button><button type="button" data-v="vivo">Vivo</button><button type="button" data-v="suave">Suave</button><button type="button" data-v="bn">Blanco y negro</button><button type="button" data-v="vintage">Vintage</button><button type="button" data-v="noche">Noche</button></div>'
        . '<div class="rngs">' . $range('c_b', 'Brillo', -100, 100, 0) . $range('c_c', 'Contraste', -100, 100, 0) . $range('c_s', 'Saturación', -100, 100, 0) . $range('c_w', 'Calidez', -100, 100, 0) . $range('c_v', 'Viñeta', 0, 100, 0) . '</div>'
        . '<h3>Texto sobre la imagen</h3><textarea id="c_text" rows="2" placeholder="Opcional. Por ejemplo: Últimas plazas"></textarea><div class="chips" id="c_tstyle"><button type="button" data-v="elegante" class="on">Elegante</button><button type="button" data-v="moderno">Moderno</button><button type="button" data-v="etiqueta">Etiqueta</button><button type="button" data-v="neon">Neón</button><button type="button" data-v="maquina">Máquina de escribir</button></div>'
        . '<div class="chips colors" id="c_tcolor"><button type="button" data-v="#ffffff" class="on" style="background:#fff" aria-label="Blanco"></button><button type="button" data-v="#1d1d1f" style="background:#1d1d1f" aria-label="Negro"></button><button type="button" data-v="' . e(setting('accent', '#a8665a')) . '" style="background:' . e(setting('accent', '#a8665a')) . '" aria-label="Color de marca"></button><button type="button" data-v="#f3d9a4" style="background:#f3d9a4" aria-label="Dorado"></button><button type="button" data-v="#f6c1c7" style="background:#f6c1c7" aria-label="Rosa"></button><button type="button" data-v="#bfe0c8" style="background:#bfe0c8" aria-label="Verde"></button></div>'
        . '<div class="rngs">' . $range('c_tsize', 'Tamaño', 30, 160, 76) . $range('c_ty', 'Altura', 5, 95, 50) . '</div>'
        . ($v('image') ? '<label class="fld chk"><input type="checkbox" name="image_del" value="1"><span>Quitar la imagen guardada</span></label>' : '') . '</section>'
        . '<section class="card panel"><h2>Texto de la publicación</h2><div class="emojis" id="c_emoji"></div><textarea name="body" id="c_body" rows="8" placeholder="Escribe aquí lo que acompañará a la imagen…">' . e($v('body')) . '</textarea>'
        . '<div class="cmp-count"><span id="c_count"></span><span id="c_tags"></span></div><div class="btnrow"><button type="button" class="btn sm" id="c_inslink">Insertar enlace del evento</button><button type="button" class="btn sm" id="c_insev">Insertar fecha y lugar</button><button type="button" class="btn sm" id="c_instags">Insertar hashtags habituales</button></div>'
        . '<label class="fld"><span>Hashtags habituales</span><input name="hashtags" id="c_hashtags" value="' . e(setting('hashtags', '')) . '" placeholder="#eventos #marbella #planesconamigas" maxlength="500"><small>Se guardan para todas las publicaciones.</small></label></section>'
        . '<section class="card panel"><h2>Cuándo</h2><div class="grid3"><label class="fld"><span>Nombre interno</span><input name="title" value="' . e($v('title')) . '" maxlength="255" placeholder="Para encontrarla en el calendario"></label>'
        . '<label class="fld"><span>Fecha de publicación</span><input type="datetime-local" name="scheduled_at" value="' . e(str_replace(' ', 'T', substr((string)$v('scheduled_at'), 0, 16))) . '"></label>'
        . '<label class="fld"><span>Nombre de campaña</span><input name="utm_campaign" id="c_utm" value="' . e($v('utm_campaign')) . '" maxlength="60"></label></div>'
        . '<label class="fld chk"><input type="checkbox" name="auto_publish" value="1"' . ($v('auto_publish') ? ' checked' : '') . '><span>Publicar sola a esa hora (solo cuentas conectadas y con la tarea programada activa)</span></label></section></fieldset></div>'
        . '<aside class="cmp-side"><div class="phone"><div class="ph-head"><i></i><b id="p_handle"></b><span id="p_net"></span></div><canvas id="c_canvas" width="540" height="675"' . ($v('image') ? ' data-src="' . e(base_path() . '/uploads/' . $v('image')) . '"' : '') . '></canvas><div class="ph-cap"><b id="p_handle2"></b> <span id="p_text"></span></div></div>'
        . '<p class="mute small center">Vista previa orientativa. Cada red recorta y muestra el texto a su manera.</p>';
    if ($w) {
        $h .= '<div class="cmp-actions">';
        if ($published) $h .= '<p class="center">' . badge('Publicada el ' . fdt($v('published_at') ?: $v('scheduled_at')), 'green') . ($v('url') ? '<br><a href="' . e($v('url')) . '" target="_blank" rel="noopener">Ver publicación</a>' : '') . '</p><button class="btn wide" name="go" value="save">Guardar cambios</button>';
        else $h .= '<button class="btn primary wide" name="go" value="publish" id="c_pub" data-confirm="¿Publicar ahora en la cuenta elegida? Se publicará de verdad.">Publicar ahora</button><button class="btn primary wide" name="go" value="manual" id="c_man">Guardar y publicar a mano</button>'
            . '<button class="btn wide" name="go" value="schedule">Programar</button><button class="btn wide" name="go" value="save">Guardar borrador</button>'
            . ($post && !empty($post['id']) ? '<details class="donebox"><summary>Ya la he publicado yo</summary><label class="fld"><span>Enlace a la publicación (opcional)</span><input type="url" name="url" value="' . e($v('url')) . '"></label><button class="btn wide" name="go" value="done">Marcar como publicada</button></details>' : '');
        $h .= '</div>';
    }
    $h .= '</aside></form><script>window.COMPOSER=' . json_encode(['accounts' => $accData, 'events' => $evData, 'accent' => setting('accent', '#a8665a')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="' . asset('composer.js') . '"></script>';
    admin_page($post && !empty($post['id']) ? 'Editar publicación' : 'Crear publicación', $h, $post && !empty($post['id']) ? btn('Resultados y datos', $self(['do' => 'edit', 'rid' => $post['id']])) : '', $self());
    return;
}

$h = ''; $actions = ''; $sub = null;
switch ($tab) {
case 'calendario':
    $sub = crud(['table' => 'social_posts', 'route' => 'admin/marketing', 'params' => $P, 'perm' => 'marketing', 'singular' => 'publicación', 'new' => 'Anotar sin editor', 'row_url' => fn($r) => $self($r['status'] === 'publicado' ? ['do' => 'edit', 'rid' => $r['id']] : ['do' => 'compose', 'rid' => $r['id']]),
        'form_extra' => fn($rec) => $w ? '<p>' . btn('Abrir en el editor de publicaciones', $self(['do' => 'compose', 'rid' => $rec['id']])) . '</p>' : '', 'order' => "CASE WHEN status='publicado' THEN 1 ELSE 0 END, scheduled_at IS NULL, scheduled_at", 'search' => ['title', 'body'], 'filters' => ['status', 'account_id'],
        'empty' => 'Planifica aquí qué vas a publicar en cada red, para qué evento y cuándo. Después anota los resultados para saber qué funciona.',
        'fields' => [
            'title' => ['label' => 'Título o idea', 'req' => 1, 'list' => 1, 'short' => 'Publicación', 'full' => 1],
            'account_id' => ['label' => 'Cuenta', 'type' => 'select', 'req' => 1, 'options' => $accOpts, 'list' => 1, 'short' => 'Red'],
            'event_id' => ['label' => 'Evento que promociona', 'type' => 'select', 'options' => fn() => pairs('SELECT id, title FROM events ORDER BY starts_at DESC'), 'empty' => 'Ninguno, es contenido de marca', 'default' => (int)($_GET['ev'] ?? 0) ?: '', 'list' => 1, 'short' => 'Evento'],
            'format' => ['label' => 'Formato', 'type' => 'select', 'options' => fn() => opts(POST_FORMATS), 'default' => 'Publicación', 'list' => 1],
            'status' => ['label' => 'Estado', 'type' => 'select', 'req' => 1, 'options' => POST_STATUS, 'default' => 'idea', 'list' => 1, 'badge' => POST_BADGE],
            'scheduled_at' => ['label' => 'Fecha de publicación', 'type' => 'datetime', 'list' => 1, 'short' => 'Fecha'],
            'body' => ['label' => 'Texto de la publicación', 'type' => 'textarea', 'rows' => 6],
            'url' => ['label' => 'Enlace a la publicación (cuando esté publicada)', 'type' => 'url', 'full' => 1],
            'utm_campaign' => ['label' => 'Nombre de campaña', 'help' => 'Para relacionarla con las ventas que llegan con ese nombre en el enlace (utm_campaign).'],
            'spend' => ['label' => 'Inversión en publicidad', 'type' => 'money'],
            'reach' => ['label' => 'Alcance (cuentas alcanzadas)', 'type' => 'number', 'section' => 'Resultados', 'list' => 1, 'short' => 'Alcance'],
            'impressions' => ['label' => 'Impresiones o reproducciones', 'type' => 'number'],
            'likes' => ['label' => 'Me gusta', 'type' => 'number'],
            'comments' => ['label' => 'Comentarios', 'type' => 'number'],
            'shares' => ['label' => 'Compartidos', 'type' => 'number'],
            'saves' => ['label' => 'Guardados', 'type' => 'number'],
            'clicks' => ['label' => 'Clics en el enlace', 'type' => 'number'],
            'notes' => ['label' => 'Notas', 'type' => 'textarea', 'rows' => 2],
        ],
        'cols' => ['Interacciones' => fn($r) => '<span class="n">' . num($r['likes'] + $r['comments'] + $r['shares'] + $r['saves']) . '</span>'],
    ]);
    if ($w && $sub['mode'] === 'list') $sub['actions'] .= btn('Crear publicación', $self(['do' => 'compose', 'ev' => (int)($_GET['ev'] ?? 0) ?: null]), 'primary');
    if ($sub['mode'] === 'list' && !val('SELECT COUNT(*) FROM social_accounts')) $sub['html'] = '<div class="flash">Antes de planificar, añade tus cuentas en la pestaña Cuentas.</div>' . $sub['html'];
    break;
case 'cuentas':
    $sub = crud(['table' => 'social_accounts', 'route' => 'admin/marketing', 'params' => $P, 'perm' => 'marketing', 'singular' => 'cuenta', 'new' => 'Añadir cuenta', 'order' => 'active DESC, platform',
        'intro' => 'Todas las redes y canales donde promocionas los eventos. Instagram es la principal, pero puedes llevar aquí cualquier otra.',
        'fields' => [
            'platform' => ['label' => 'Red o canal', 'type' => 'select', 'req' => 1, 'options' => PLATFORMS, 'default' => 'instagram', 'list' => 1],
            'handle' => ['label' => 'Nombre de la cuenta', 'ph' => '@tumarca', 'list' => 1],
            'url' => ['label' => 'Enlace al perfil', 'type' => 'url', 'full' => 1],
            'active' => ['label' => 'Cuenta en uso', 'type' => 'check', 'default' => 1, 'list' => 1, 'short' => 'En uso'],
            'ext_id' => ['label' => 'Identificador de la cuenta en la API', 'section' => 'Conexión por API con Instagram o Facebook (opcional)', 'help' => 'En Instagram, el ID de la cuenta profesional. En Facebook, el ID de la página. Con el identificador y el token la plataforma publica directamente y trae seguidores y resultados sin teclearlos.'],
            'access_token' => ['label' => 'Token de acceso de la API de Meta', 'type' => 'password', 'help' => 'Necesita permiso de publicación de contenido. Los tokens de larga duración caducan a los 60 días: hay que renovarlos.'],
        ],
        'cols' => ['Conexión' => fn($r) => social_connected($r) ? badge('Conectada', 'green') . ($r['synced_at'] ? ' <small class="mute">' . fdt($r['synced_at']) . '</small>' : '') : (in_array($r['platform'], SOCIAL_API, true) ? '<span class="mute">Sin conectar</span>' : '<span class="mute">Publicación a mano</span>'), 'Seguidores' => function ($r) { $f = val('SELECT followers FROM social_metrics WHERE account_id=? ORDER BY day DESC', [$r['id']]); return $f === null ? '<span class="mute">Sin datos</span>' : '<span class="n">' . num($f) . '</span>'; }],
        'validate' => function (array &$d, $rec) { if ($d['access_token'] === '' && $rec) unset($d['access_token']); return null; },
        'before_delete' => function ($r) { if (val('SELECT COUNT(*) FROM social_posts WHERE account_id=?', [$r['id']])) throw new RuntimeException('Esta cuenta tiene publicaciones. Desmarca "Cuenta en uso" en lugar de eliminarla.'); q('DELETE FROM social_metrics WHERE account_id=?', [$r['id']]); },
    ]);
    if ($sub['mode'] === 'list' && user()['role'] === 'admin') $sub['html'] .= panel('Publicación programada y datos al día', '<p class="mute">Para que las publicaciones programadas salgan solas y los datos de las redes se actualicen sin entrar en el panel, crea en el alojamiento una tarea programada (cron) que abra esta dirección cada 15 minutos:</p><div class="links"><div><input readonly value="' . e(abs_url('cron/' . cron_key())) . '" onclick="this.select()"><button type="button" class="btn sm" data-copy="' . e(abs_url('cron/' . cron_key())) . '">Copiar</button></div></div><p class="mute small">' . (setting('cron_last') ? 'Última ejecución: ' . fdt(setting('cron_last')) . '.' : 'Todavía no se ha ejecutado nunca.') . ' Sin esta tarea, los datos se actualizan igualmente cuando alguien abre Estadísticas o Marketing, como mucho una vez por hora.</p>');
    break;
case 'metricas':
    $sub = crud(['table' => 'social_metrics', 'route' => 'admin/marketing', 'params' => $P, 'perm' => 'marketing', 'singular' => 'registro', 'new' => 'Anotar datos', 'order' => 'day DESC, id DESC', 'filters' => ['account_id'],
        'intro' => 'Anota cada semana o cada mes los datos de cada cuenta para ver su evolución en Estadísticas. Las cuentas de Instagram y Facebook conectadas por API se rellenan solas.',
        'fields' => [
            'account_id' => ['label' => 'Cuenta', 'type' => 'select', 'req' => 1, 'options' => $accOpts, 'list' => 1],
            'day' => ['label' => 'Fecha', 'type' => 'date', 'req' => 1, 'default' => date('Y-m-d'), 'list' => 1],
            'followers' => ['label' => 'Seguidores', 'type' => 'number', 'req' => 1, 'list' => 1],
            'reach' => ['label' => 'Alcance del periodo', 'type' => 'number', 'list' => 1, 'short' => 'Alcance'],
            'impressions' => ['label' => 'Impresiones del periodo', 'type' => 'number'],
            'profile_visits' => ['label' => 'Visitas al perfil', 'type' => 'number', 'list' => 1],
            'link_clicks' => ['label' => 'Clics en el enlace del perfil', 'type' => 'number', 'list' => 1, 'short' => 'Clics al enlace'],
        ],
    ]);
    if ($w && $sub['mode'] === 'list' && social_api_accounts()) $sub['actions'] = post_btn('Actualizar ahora', $self(['act' => 'sync'])) . $sub['actions'];
    break;
case 'codigos':
    $sub = crud(['table' => 'discount_codes', 'route' => 'admin/marketing', 'params' => $P, 'perm' => 'marketing', 'singular' => 'código promocional', 'new' => 'Crear código', 'order' => 'active DESC, id DESC',
        'intro' => 'Códigos de descuento para campañas, colaboraciones con creadoras de contenido o clientas habituales. Cada reserva guarda qué código se usó.',
        'fields' => [
            'code' => ['label' => 'Código', 'req' => 1, 'list' => 1, 'ph' => 'AMIGAS10', 'help' => 'Sin espacios. Se guarda en mayúsculas.'],
            'kind' => ['label' => 'Tipo de descuento', 'type' => 'select', 'req' => 1, 'options' => ['pct' => 'Porcentaje', 'fixed' => 'Importe fijo en euros'], 'default' => 'pct', 'list' => 1, 'short' => 'Tipo'],
            'amount' => ['label' => 'Valor', 'type' => 'money', 'req' => 1, 'help' => 'Por ejemplo 10 para un 10 % o para 10 €.'],
            'event_id' => ['label' => 'Válido para', 'type' => 'select', 'options' => fn() => pairs("SELECT id, title FROM events WHERE status IN ('draft','published') ORDER BY starts_at"), 'empty' => 'Todos los eventos', 'list' => 1],
            'max_uses' => ['label' => 'Usos máximos', 'type' => 'number', 'help' => '0 = sin límite.'],
            'valid_until' => ['label' => 'Válido hasta', 'type' => 'date', 'list' => 1],
            'active' => ['label' => 'Código activo', 'type' => 'check', 'default' => 1, 'list' => 1, 'short' => 'Activo'],
        ],
        'cols' => ['Valor' => fn($r) => '<span class="n">' . ($r['kind'] === 'pct' ? num($r['amount'], 0) . ' %' : money($r['amount'])) . '</span>', 'Usos' => fn($r) => '<span class="n">' . (int)$r['used'] . ((int)$r['max_uses'] ? ' / ' . (int)$r['max_uses'] : '') . '</span>'],
        'validate' => function (array &$d, $rec) { $d['code'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $d['code'])); if ($d['code'] === '') return 'El código solo puede llevar letras y números.'; if ($d['kind'] === 'pct' && (float)$d['amount'] > 100) return 'Un porcentaje no puede superar el 100 %.'; return null; },
    ]);
    break;
case 'suscriptoras':
    $list = rows('SELECT * FROM customers WHERE marketing_ok=1 ORDER BY id DESC LIMIT 1000');
    if (($_GET['do'] ?? '') === 'csv') csv_out('suscriptoras', ['Nombre', 'Correo', 'Teléfono', 'Origen', 'Alta'], array_map(fn($r) => [$r['name'], $r['email'], $r['phone'], $r['source'], fdate($r['created_at'])], $list));
    $h .= '<p class="intro">Personas que han aceptado recibir novedades, al reservar o desde el formulario de la web. Descarga la lista para tu herramienta de envío de correos.</p>';
    if (!$list) { $h .= '<div class="empty"><b>Todavía no hay suscriptoras.</b><br>Se añaden solas cuando alguien marca que quiere recibir novedades.</div>'; break; }
    $actions = btn('Descargar lista', $self(['do' => 'csv']));
    $h .= '<div class="card table"><table><thead><tr><th>Nombre</th><th>Correo</th><th>Origen</th><th>Alta</th></tr></thead><tbody>';
    foreach ($list as $r) $h .= '<tr><td><a class="lead" href="' . e(url('admin/customers', ['do' => 'edit', 'rid' => $r['id']])) . '">' . e($r['name'] ?: '(sin nombre)') . '</a></td><td>' . e($r['email']) . '</td><td>' . e(['newsletter' => 'Formulario de la web', 'compra' => 'Al reservar', 'taquilla' => 'Venta manual', 'manual' => 'Añadida a mano'][$r['source']] ?? $r['source']) . '</td><td>' . fdate($r['created_at']) . '</td></tr>';
    $h .= '</tbody></table></div>';
    break;
}
$back = '';
if ($sub) { $h .= $sub['html']; $actions = $sub['mode'] === 'list' ? $sub['actions'] : ''; $back = $sub['mode'] === 'form' ? $self() : ''; }
admin_page('Marketing y redes', ($back ? '' : tabs('admin/marketing', [], $tabsAll, $tab)) . $h, $actions, $back);
