<?php
// Pagina publica de una entrada suelta: es lo que se envia por WhatsApp, correo o cualquier otro canal
$t = ticket_ctx($seg[1] ?? '');
if (!$t) not_found();
$past = $t['starts_at'] < date('Y-m-d H:i:s', time() - 86400);
$h = '<section class="wrap narrow order"><p class="eyebrow">Tu entrada</p><h1>' . e($t['title']) . '</h1>'
    . '<div class="facts card"><div><span>Cuándo</span><b>' . e(ucfirst(fecha_larga($t['starts_at'], true))) . '</b></div>'
    . ($t['vname'] ? '<div><span>Dónde</span><b>' . e($t['vname']) . '</b><em>' . e(trim($t['vaddress'] . ', ' . $t['vcity'], ', ')) . '</em></div>' : '') . '</div>';
if ($t['status'] === 'void') $h .= '<div class="notice err">Esta entrada está anulada y ya no es válida.</div>';
else $h .= '<div class="tickets"><div class="ticket' . ($t['status'] === 'used' ? ' used' : '') . '" data-ticket="' . e(json_encode(ticket_share_data($t), JSON_UNESCAPED_UNICODE)) . '"><div class="qr" data-qr="' . e(abs_url('c/' . $t['code'])) . '"></div><div class="tinfo"><span>Entrada</span><b>' . e($t['type_name']) . '</b><em>' . e($t['holder_name']) . '</em><code>' . e($t['code']) . '</code>' . ($t['status'] === 'used' ? '<i>Ya utilizada</i>' : '') . '</div></div></div>'
    . ($past ? '' : '<p class="lead">Enseña este código en el móvil al llegar. Cada entrada sirve para una persona y una sola vez.</p>')
    . '<p class="actions noprint"><button class="ghost" data-tk="imagen">Guardar como imagen</button><button class="ghost" onclick="print()">Imprimir</button></p>';
$h .= (setting('contact_email') ? '<p class="small noprint">¿Alguna duda? Escríbenos a <a href="mailto:' . e(setting('contact_email')) . '">' . e(setting('contact_email')) . '</a>.</p>' : '') . '</section>';
site_page('Tu entrada', $h, ['noindex' => true, 'scripts' => '<script src="' . asset('qrcode.js') . '"></script><script src="' . asset('tickets.js') . '"></script>']);
