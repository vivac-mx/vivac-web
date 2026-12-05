<?php
// Arma y envía los correos de "Reserva confirmada" (cliente y vivac.mx) con PDF adjunto.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'renta-correos.php') { http_response_code(404); exit; }
require_once __DIR__ . '/renta-comun.php';
require_once __DIR__ . '/renta-pdf.php';

function h_esc($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }

function detalle_reserva($r) {
    return [
        ['Número de reserva', numero_reserva($r)], ['Vehículo', $r['vehiculo']], ['Sucursal', 'Cancún, Quintana Roo'],
        ['Recogida', fecha_larga($r['desde'])], ['Devolución', fecha_larga($r['hasta'])], ['Días de renta', (string) $r['dias']],
        ['Total de la renta', dinero($r['total'])], ['Anticipo Primer Día de Renta (pagado)', dinero($r['garantia'])],
        ['Saldo de la renta al recoger', dinero(saldo_reserva($r))], ['Depósito en garantía al recoger', dinero(deposito_reserva($r))],
    ];
}

function detalle_cliente($r) {
    $filas = [['Nombre', $r['nombre']], ['Correo', $r['correo']], ['Teléfono', $r['telefono']]];
    if (!empty($r['terminos']['aceptado'])) {
        $t = $r['terminos'];
        $det = [];
        if (!empty($t['version'])) { $det[] = 'términos del ' . $t['version']; }
        if (!empty($t['aviso_privacidad'])) { $det[] = 'aviso del ' . $t['aviso_privacidad']; }
        $filas[] = ['Términos y Aviso de Privacidad aceptados', date('d/m/Y H:i', (int) $t['aceptado']) . ($det ? ' (' . implode('; ', $det) . ')' : '')];
    }
    return $filas;
}

function cuerpo_texto($filas) {
    $t = '';
    foreach ($filas as $f) { $t .= $f[0] . ': ' . $f[1] . "\n"; }
    return $t;
}

function cuerpo_html($titulo, $intro, $bloques, $pie) {
    $h = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;color:#111">'
        . '<table width="100%" cellpadding="0" cellspacing="0"><tr><td height="6" width="33%" bgcolor="#1E7A02"></td><td bgcolor="#ffffff"></td><td width="33%" bgcolor="#880808"></td></tr></table>'
        . '<p style="font-size:20px;font-weight:bold;margin:18px 0 0"><span style="color:#880808">vi</span><span style="color:#1E7A02">vac</span>.mx</p>'
        . '<h1 style="color:#880808;font-size:22px;margin:16px 0 8px">' . h_esc($titulo) . '</h1>'
        . '<p style="font-size:15px;line-height:1.5">' . h_esc($intro) . '</p>';
    foreach ($bloques as $nombre => $filas) {
        $h .= '<h2 style="font-size:13px;color:#880808;text-transform:uppercase;margin:20px 0 4px">' . h_esc($nombre) . '</h2>'
            . '<table width="100%" cellpadding="7" cellspacing="0" style="border-collapse:collapse;font-size:15px">';
        foreach ($filas as $f) {
            $h .= '<tr><td width="42%" style="color:#555;border-bottom:1px solid #e5e5e5">' . h_esc($f[0])
                . '</td><td style="border-bottom:1px solid #e5e5e5"><b>' . h_esc($f[1]) . '</b></td></tr>';
        }
        $h .= '</table>';
    }
    return $h . '<p style="font-size:14px;color:#555;line-height:1.5;margin-top:22px">' . h_esc($pie) . '</p>'
        . '<p style="font-size:13px;color:#777">WhatsApp +52 998 339 4281 · info@vivac.mx · www.vivac.mx</p></div>';
}

// Envía la confirmación al cliente y/o a vivac.mx. $a: 'ambos', 'cliente' o 'staff' (true equivale a 'staff').
// Devuelve qué correos aceptó el servidor de correo (null = no se intentó) y si se pudo generar el PDF.
function enviar_confirmaciones($r, $a = 'ambos') {
    if ($a === true) { $a = 'staff'; }
    if ($a !== 'cliente' && $a !== 'staff') { $a = 'ambos'; }
    $salida = ['cliente' => null, 'staff' => null, 'pdf' => false];
    $auto = vehiculo();
    $num = numero_reserva($r);
    $staff = (string) (config()['correo_aviso'] ?? 'info@vivac.mx');
    $adj = [];
    try {
        $adj[] = ['nombre' => "Reserva-$num.pdf", 'tipo' => 'application/pdf', 'datos' => pdf_reserva($r, $auto)];
    } catch (Throwable $e) {
        error_log('PDF de reserva: ' . $e->getMessage());
    }
    $salida['pdf'] = count($adj) > 0;
    $res = detalle_reserva($r);
    $cli = detalle_cliente($r);

    if ($a !== 'staff') {
        $texto = "Hola {$r['nombre']},\n\n¡Tu reserva está confirmada!\n\n" . cuerpo_texto($res) . "\n"
            . ($adj ? "Adjuntamos tu comprobante de reserva en PDF.\n" : '')
            . "Al recoger el auto pagas el saldo de la renta y entregas el depósito en garantía, que se devuelve al regresar el auto conforme a los términos y condiciones.\n"
            . "Un asesor de vivac.mx te contactará por WhatsApp para coordinar la entrega.\nWhatsApp +52 998 339 4281 · info@vivac.mx\n";
        $html = cuerpo_html('Reserva confirmada', 'Hola ' . $r['nombre'] . ', ¡tu reserva está confirmada!', ['Datos de la reserva' => $res],
            ($adj ? 'Adjuntamos tu comprobante de reserva en PDF. ' : '') . 'Al recoger el auto pagas el saldo de la renta y entregas el depósito en garantía, que se devuelve al regresar el auto conforme a los términos y condiciones. Un asesor de vivac.mx te contactará por WhatsApp para coordinar la entrega.');
        $salida['cliente'] = enviar_completo($r['correo'], "Reserva confirmada $num - vivac.mx", $texto, $html, $adj);
    }

    if ($a !== 'cliente') {
        $adjStaff = $adj;
        $adjStaff[] = ['nombre' => "Reserva-$num.ics", 'tipo' => 'text/calendar; charset=UTF-8; method=PUBLISH', 'datos' => ics_calendario([ics_evento($r, $auto)])];
        $texto = "Se confirmó el pago del Anticipo Primer Día de Renta y las fechas quedaron bloqueadas.\n\n" . cuerpo_texto($res) . "\nCLIENTE\n" . cuerpo_texto($cli)
            . "\nSe adjunta el PDF y un archivo .ics para agregar la reserva a Google Calendar.\n";
        $html = cuerpo_html("Reserva confirmada $num", 'Se confirmó el pago del Anticipo Primer Día de Renta y las fechas quedaron bloqueadas.',
            ['Datos de la reserva' => $res, 'Datos del cliente' => $cli],
            'Se adjunta el PDF de la reserva y un archivo .ics para agregarla a Google Calendar.');
        $salida['staff'] = enviar_completo($staff, "Reserva confirmada $num - {$r['nombre']}", $texto, $html, $adjStaff, $r['correo']);
    }
    return $salida;
}

// Registro de avisos y verificaciones de pago (carpeta privada, fuera de public_html).
function registro_clip($linea) {
    $f = dirname(ruta_datos()) . '/avisos-clip.log';
    if (is_file($f) && filesize($f) > 200000) {
        $t = array_slice((array) file($f), -200);
        @file_put_contents($f, implode('', $t));
    }
    @file_put_contents($f, date('Y-m-d H:i:s') . ' ' . $linea . "\n", FILE_APPEND | LOCK_EX);
}

// Consulta a Clip el estado REAL del pago y, si está pagado, confirma la reservación, bloquea las fechas
// y envía los correos. Se usa desde el aviso de Clip, desde el regreso del cliente al sitio y desde el panel.
// Devuelve ['confirmada' => bool, 'detalle' => texto].
function procesar_pago($pid, $origen) {
    list($codigo, $j) = clip('GET', '/v2/checkout/' . $pid);
    $estado = is_array($j) ? (string) ($j['status'] ?? '') : '';
    registro_clip("[$origen] pago $pid -> HTTP $codigo, estado '$estado'");
    $pagado = $codigo === 200 && in_array($estado, ['CHECKOUT_COMPLETED', 'COMPLETED'], true);
    if (!$pagado) {
        return ['confirmada' => false, 'detalle' => "Clip respondió HTTP $codigo con estado '" . ($estado !== '' ? $estado : 'sin estado') . "'. Si el cliente ya pagó, revisa el registro de avisos y avísame este mensaje."];
    }
    $aviso = con_reservas(function (&$lista) use ($pid) {
        foreach ($lista as $i => $r) {
            if (($r['clip_id'] ?? '') !== $pid) { continue; }
            if ($r['estado'] === 'confirmada') { return ['tipo' => 'ya', 'r' => $r]; }
            if ($r['estado'] === 'pago_sin_fechas' || $r['estado'] === 'cancelada') { return ['tipo' => 'ya', 'r' => $r]; }
            if ($r['estado'] === 'expirada') {
                $otras = $lista;
                unset($otras[$i]);
                if (traslapa($otras, $r['desde'], $r['hasta'])) {
                    $lista[$i]['estado'] = 'pago_sin_fechas';
                    return ['tipo' => 'conflicto', 'r' => $lista[$i]];
                }
            }
            $lista[$i]['estado'] = 'confirmada';
            $lista[$i]['pagado'] = time();
            // Código alfanumérico (VIV + 8 caracteres), único entre todas las reservaciones; no cambia una vez asignado.
            if (empty($lista[$i]['codigo_reserva'])) { $lista[$i]['codigo_reserva'] = nuevo_codigo_reserva($lista); }
            unset($lista[$i]['seq']);
            return ['tipo' => 'ok', 'r' => $lista[$i]];
        }
        return null;
    });
    if (!$aviso) {
        return ['confirmada' => false, 'detalle' => 'Clip confirma el pago, pero no encontré una reservación con ese pago.'];
    }
    $r = $aviso['r'];
    if ($aviso['tipo'] === 'ya') {
        $ok = $r['estado'] === 'confirmada';
        return ['confirmada' => $ok, 'detalle' => $ok ? 'La reservación ya estaba confirmada.' : 'La reservación está en estado ' . $r['estado'] . '.'];
    }
    if ($aviso['tipo'] === 'ok') {
        $e = enviar_confirmaciones($r);
        registro_clip('[' . $origen . '] reserva ' . numero_reserva($r) . ' confirmada; correos cliente=' . var_export($e['cliente'], true) . ' vivac=' . var_export($e['staff'], true) . ' pdf=' . var_export($e['pdf'], true));
        return ['confirmada' => true, 'detalle' => 'Pago verificado. Reserva ' . numero_reserva($r) . ' confirmada, fechas bloqueadas y correos enviados.'];
    }
    $staff = (string) (config()['correo_aviso'] ?? 'info@vivac.mx');
    enviar($staff, 'URGENTE: pago recibido sin fechas disponibles ' . strtoupper($r['id']),
        "Clip confirmó un pago, pero las fechas ya fueron tomadas por otra reservación. Hay que contactar al cliente y resolver (otras fechas o reembolso desde Clip).\n\n"
        . cuerpo_texto(detalle_cliente($r)) . 'Fechas: ' . fecha_larga($r['desde']) . ' al ' . fecha_larga($r['hasta']) . "\nPago Clip: " . $r['clip_id'] . "\n", $r['correo']);
    return ['confirmada' => false, 'detalle' => 'El pago está hecho, pero las fechas ya las ocupa otra reservación. Se avisó a vivac.mx para resolverlo con el cliente.'];
}
