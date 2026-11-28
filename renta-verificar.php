<?php
// Cuando el cliente regresa de Clip al sitio, se verifica su pago de inmediato (respaldo por si el aviso de Clip tarda o falla).
require __DIR__ . '/renta-comun.php';
require __DIR__ . '/renta-correos.php';

$id = preg_replace('/[^0-9a-f]/', '', (string) ($_GET['r'] ?? ''));
if (strlen($id) !== 12) { responder(['ok' => false, 'confirmada' => false]); }
$r = null;
foreach (con_reservas(function (&$l) { return $l; }) as $x) {
    if ($x['id'] === $id) { $r = $x; }
}
if (!$r || empty($r['clip_id']) || (($r['tipo'] ?? '') === 'bloqueo')) { responder(['ok' => false, 'confirmada' => false]); }
if ($r['estado'] === 'confirmada') { responder(['ok' => true, 'confirmada' => true]); }
if (($r['estado'] !== 'pendiente' && $r['estado'] !== 'expirada') || time() - (int) $r['creado'] > 3 * 86400) {
    responder(['ok' => true, 'confirmada' => false]);
}
$res = procesar_pago($r['clip_id'], 'regreso del cliente');
responder(['ok' => true, 'confirmada' => $res['confirmada']]);
