<?php
// Tarea programada: publica lo programado y actualiza los datos de las redes. Se llama desde el planificador de tareas del alojamiento.
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals(cron_key(), (string)($seg[1] ?? ''))) { http_response_code(403); exit("clave no valida\n"); }
expire_orders();
$out = social_run_due();
foreach (social_autosync(55) as $m) $out[] = ($m[0] === 'ok' ? 'OK ' : 'ERROR ') . $m[1];
set_setting('cron_last', now());
echo $out ? implode("\n", $out) . "\n" : "sin tareas pendientes\n";
