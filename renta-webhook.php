<?php
// Recibe los avisos de Clip. No se confía en el contenido del aviso: se consulta a Clip el estado real del pago.
require __DIR__ . '/renta-comun.php';
require __DIR__ . '/renta-correos.php';

$cuerpo = (string) file_get_contents('php://input');
registro_clip('[aviso de Clip] ' . substr(preg_replace('/\s+/', ' ', $cuerpo), 0, 400));
$e = json_decode($cuerpo, true);
$pid = is_array($e) ? (string) ($e['payment_request_id'] ?? ($e['resource_id'] ?? '')) : '';
if (!preg_match('/^[0-9a-fA-F-]{20,40}$/', $pid)) {
    registro_clip('[aviso de Clip] sin identificador de pago válido');
    responder(['ok' => true]);
}
procesar_pago($pid, 'aviso');
responder(['ok' => true]);
