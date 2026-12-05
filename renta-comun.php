<?php
// Utilidades compartidas de la renta de autos. No se abre directamente desde el navegador.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'renta-comun.php') { http_response_code(404); exit; }
date_default_timezone_set('America/Cancun');
require_once __DIR__ . '/smtp.php';

function config() {
    static $c = null;
    if ($c === null) {
        // El archivo de claves vive FUERA de public_html: nunca se publica ni se sube a GitHub.
        $ruta = __DIR__ . '/../renta-config.php';
        $c = is_file($ruta) ? include $ruta : [];
        if (!is_array($c)) { $c = []; }
    }
    return $c;
}

function responder($datos, $codigo = 200) {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function vehiculo() {
    $j = json_decode((string) @file_get_contents(__DIR__ . '/datos/renta.json'), true);
    $v = (is_array($j) && isset($j['vehiculo']) && is_array($j['vehiculo'])) ? $j['vehiculo'] : [];
    $v['precio_dia'] = isset($v['precio_dia']) ? (float) $v['precio_dia'] : 0.0;
    $v['nombre'] = isset($v['nombre']) ? (string) $v['nombre'] : 'Auto';
    // Depósito en garantía que el cliente entrega al recoger el auto (editable en datos/renta.json).
    $v['deposito_garantia'] = (isset($v['deposito_garantia']) && is_numeric($v['deposito_garantia'])) ? (float) $v['deposito_garantia'] : 5000.0;
    return $v;
}

// Versión vigente de los términos y condiciones (fecha de actualización y huella del archivo), para guardar
// evidencia de qué texto aceptó el cliente.
function terminos_vigentes() {
    $ruta = __DIR__ . '/datos/terminos-renta.json';
    $j = json_decode((string) @file_get_contents($ruta), true);
    return [
        'version' => (is_array($j) && !empty($j['actualizado'])) ? (string) $j['actualizado'] : '',
        'huella' => is_file($ruta) ? substr((string) hash_file('sha256', $ruta), 0, 16) : '',
    ];
}

// Fecha de actualización del Aviso de Privacidad vigente, leída de la propia página (aviso-privacidad.html),
// para guardar qué versión aceptó la persona sin tener que actualizarla a mano en otro lado.
function aviso_privacidad_version() {
    $html = (string) @file_get_contents(__DIR__ . '/aviso-privacidad.html');
    return preg_match('/Última actualización:\s*([^<]+)</u', $html, $m) ? trim($m[1]) : '';
}

// Depósito en garantía de una reservación (el pactado al reservar; en reservas anteriores, el vigente).
function deposito_reserva($r) {
    if (isset($r['deposito']) && is_numeric($r['deposito'])) { return (float) $r['deposito']; }
    $v = vehiculo();
    return (float) $v['deposito_garantia'];
}

// Saldo de la renta que se paga al recoger el auto (total menos el Anticipo Primer Día de Renta).
// Nota: el campo interno se sigue llamando 'garantia' para no romper reservaciones ya guardadas.
function saldo_reserva($r) {
    return max(0.0, (float) $r['total'] - (float) $r['garantia']);
}

function ruta_datos() {
    $dir = __DIR__ . '/../renta-datos';
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    return $dir . '/reservas.json';
}

// Abre la lista de reservas con acceso exclusivo, marca las pendientes vencidas
// como expiradas, ejecuta $fn y guarda los cambios.
function con_reservas($fn) {
    $fh = @fopen(ruta_datos(), 'c+');
    if (!$fh) { responder(['ok' => false, 'error' => 'No se pudo abrir el almacenamiento de reservas.'], 500); }
    flock($fh, LOCK_EX);
    $txt = stream_get_contents($fh);
    $lista = json_decode(($txt === false || $txt === '') ? '[]' : $txt, true);
    if (!is_array($lista)) { $lista = []; }
    $ahora = time();
    foreach ($lista as $i => $r) {
        if ($r['estado'] === 'pendiente' && $r['expira'] < $ahora) { $lista[$i]['estado'] = 'expirada'; }
    }
    $resultado = $fn($lista);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($lista, JSON_UNESCAPED_UNICODE));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $resultado;
}

function ocupa($r) { return $r['estado'] === 'confirmada' || $r['estado'] === 'pendiente'; }

function traslapa($lista, $desde, $hasta) {
    foreach ($lista as $r) {
        if (ocupa($r) && $desde <= $r['hasta'] && $hasta >= $r['desde']) { return true; }
    }
    return false;
}

function fecha_ok($f) {
    $d = DateTime::createFromFormat('!Y-m-d', (string) $f);
    return $d && $d->format('Y-m-d') === $f;
}

function clip_token() {
    $c = config();
    $t = trim((string) ($c['clip_token'] ?? ''));
    if ($t === '' && !empty($c['clip_api_key']) && !empty($c['clip_api_secret'])) {
        $t = base64_encode($c['clip_api_key'] . ':' . $c['clip_api_secret']);
    }
    if (stripos($t, 'basic ') === 0) { $t = trim(substr($t, 6)); }
    if ($t === 'PEGA_AQUI_EL_TOKEN_DE_CLIP') { $t = ''; }
    return $t;
}

function clip_configurado() { return clip_token() !== ''; }

// Llama a la API de Clip. Devuelve [codigo_http, respuesta_decodificada].
function clip($metodo, $ruta, $cuerpo = null) {
    $token = clip_token();
    if ($token === '') { return [0, null]; }
    $ch = curl_init('https://api.payclip.com' . $ruta);
    $op = [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Basic ' . $token, 'Content-Type: application/json', 'Accept: application/json'],
    ];
    if ($cuerpo !== null) { $op[CURLOPT_POSTFIELDS] = json_encode($cuerpo, JSON_UNESCAPED_UNICODE); }
    curl_setopt_array($ch, $op);
    $resp = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$codigo, json_decode((string) $resp, true)];
}

function enviar($para, $asunto, $texto, $responder = '') {
    return vivac_smtp_send($para, $asunto, $texto, '', [], $responder);
}

// ---------- Formato, número de reserva, correo con adjuntos y calendario ----------
function fecha_larga($f) {
    $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $t = strtotime($f);
    return date('j', $t) . ' de ' . $m[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
}

function dinero($n) { return '$' . number_format((float) $n, 2) . ' MXN'; }

function codigo_reserva_usado($lista, $codigo) {
    foreach ($lista as $reserva) {
        if (strcasecmp((string) ($reserva['codigo_reserva'] ?? ''), $codigo) === 0) { return true; }
    }
    return false;
}

// Código de reserva alfanumérico: prefijo VIV + 8 caracteres aleatorios (sin 0, O, 1, I para evitar confusiones).
// Se verifica contra todas las reservaciones guardadas; si hubiera una coincidencia (casi imposible) se genera otro
// y, tras muchos intentos fallidos, se alarga el código. Se llama dentro de con_reservas(), con el archivo bloqueado.
function nuevo_codigo_reserva($lista) {
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alfabeto) - 1;
    $largo = 8;
    $intentos = 0;
    while (true) {
        $codigo = 'VIV';
        for ($i = 0; $i < $largo; $i++) {
            $codigo .= $alfabeto[random_int(0, $max)];
        }
        if (!codigo_reserva_usado($lista, $codigo)) { return $codigo; }
        if (++$intentos % 25 === 0) { $largo++; }
    }
}

function numero_reserva($r) {
    if (($r['tipo'] ?? '') === 'bloqueo') { return 'BLOQUEO'; }
    if (!empty($r['codigo_reserva'])) { return strtoupper((string) $r['codigo_reserva']); }
    return isset($r['seq']) ? sprintf('RES-%04d', (int) $r['seq']) : strtoupper((string) $r['id']);
}

// Correo con texto, HTML y adjuntos. $adjuntos: [['nombre' => , 'tipo' => , 'datos' => ]]
function enviar_completo($para, $asunto, $texto, $html, $adjuntos = [], $responder = '') {
    return vivac_smtp_send($para, $asunto, $texto, $html, $adjuntos, $responder);
}

function ics_texto($t) {
    return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], (string) $t);
}

// Evento de día completo: del día de recogida al de devolución (ambos incluidos).
function ics_evento($r, $auto) {
    $ini = date('Ymd', strtotime($r['desde']));
    $fin = date('Ymd', strtotime($r['hasta'] . ' +1 day'));
    $desc = 'Reserva ' . numero_reserva($r) . "\n" . 'Cliente: ' . $r['nombre'] . "\n" . 'Teléfono: ' . $r['telefono'] . "\n"
        . 'Correo: ' . $r['correo'] . "\n" . 'Total de la renta: ' . dinero($r['total']) . "\n" . 'Anticipo Primer Día de Renta pagado: ' . dinero($r['garantia']) . "\n" . 'Saldo al recoger: ' . dinero(saldo_reserva($r)) . "\n" . 'Depósito en garantía al recoger: ' . dinero(deposito_reserva($r));
    return "BEGIN:VEVENT\r\nUID:" . $r['id'] . "@vivac.mx\r\nDTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n"
        . "DTSTART;VALUE=DATE:$ini\r\nDTEND;VALUE=DATE:$fin\r\n"
        . 'SUMMARY:' . ics_texto((($r['tipo'] ?? '') === 'bloqueo') ? 'Auto no disponible - ' . $r['nombre'] : 'Renta ' . $r['vehiculo'] . ' - ' . $r['nombre'] . ' (' . numero_reserva($r) . ')') . "\r\n"
        . 'DESCRIPTION:' . ics_texto($desc) . "\r\nLOCATION:Cancún\\, Quintana Roo\r\nEND:VEVENT\r\n";
}

function ics_calendario($eventos) {
    return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//vivac.mx//Renta de autos//ES\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n"
        . "X-WR-CALNAME:Renta de autos vivac.mx\r\nX-WR-TIMEZONE:America/Cancun\r\n" . implode('', $eventos) . "END:VCALENDAR\r\n";
}
