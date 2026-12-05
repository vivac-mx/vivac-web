<?php
// Recibe el formulario de cotización de vivac.mx y lo envía por SMTP autenticado.
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('America/Cancun');
require_once __DIR__ . '/smtp.php';

const DESTINO = 'info@vivac.mx';

function responder($ok, $error = null) {
    echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function linea($clave, $max = 200) {
    $valor = isset($_POST[$clave]) ? trim((string) $_POST[$clave]) : '';
    $valor = preg_replace('/[\r\n]+/', ' ', $valor);
    return mb_substr($valor, 0, $max);
}

// Versión del Aviso de Privacidad vigente (se lee de la fecha publicada en aviso-privacidad.html).
function aviso_version() {
    $html = (string) @file_get_contents(__DIR__ . '/aviso-privacidad.html');
    return preg_match('/Última actualización:\s*([^<]+)</u', $html, $m) ? ' (versión del ' . trim($m[1]) . ')' : '';
}

function fecha_valida($texto) {
    $fecha = DateTime::createFromFormat('!Y-m-d', $texto);
    return $fecha && $fecha->format('Y-m-d') === $texto ? $fecha : null;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    responder(false, 'Método no permitido.');
}

if (!empty($_POST['web'])) {
    responder(true);
}

if (($_POST['acepta_privacidad'] ?? '') !== '1') {
    responder(false, 'Debes aceptar el Aviso de Privacidad para enviar tu solicitud.');
}

$nombre = linea('nombre', 100);
$correo = linea('correo', 150);
$clave = preg_replace('/\D/', '', linea('clave', 4));
$telefono = preg_replace('/\D/', '', linea('telefono', 20));
$origen = linea('origen', 100);
$destino = linea('destino', 60);
$otroDestino = linea('otro_destino', 100);
$presupuesto = linea('presupuesto', 60);
$salida = linea('salida', 10);
$regreso = linea('regreso', 10);
$adultos = (int) linea('adultos', 3);
$menores = (int) linea('menores', 3);
$notas = isset($_POST['notas']) ? trim((string) $_POST['notas']) : '';
$notas = mb_substr(str_replace("\r", '', $notas), 0, 1000);

if ($nombre === '' || $origen === '') {
    responder(false, 'Escribe tu nombre y tu ciudad de salida.');
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    responder(false, 'Escribe un correo electrónico válido para poder responderte.');
}

$destinosValidos = ['Cancún', 'Los Cabos', 'Puerto Vallarta', 'Huatulco', 'San Cristóbal de las Casas', 'Ciudad de México', 'Puebla', 'San Miguel de Allende', 'Otro destino de México', 'Destino internacional'];
if (!in_array($destino, $destinosValidos, true)) {
    responder(false, 'Elige un destino válido.');
}
if ($destino === 'Otro destino de México' || $destino === 'Destino internacional') {
    if ($otroDestino === '') { responder(false, 'Escribe el destino al que quieres viajar.'); }
    $destino .= ': ' . $otroDestino;
}
if ($telefono !== '') {
    if ($clave === '') { $clave = '52'; }
    $largo = strlen($telefono);
    if ($largo > 10 || $largo < 6 || ($clave === '52' && $largo !== 10)) {
        responder(false, 'Revisa tu número de teléfono.');
    }
}

$hoy = new DateTime('today');
$dSalida = fecha_valida($salida);
$dRegreso = fecha_valida($regreso);
if (!$dSalida || !$dRegreso) { responder(false, 'Elige fechas de salida y de regreso válidas.'); }
if ($dSalida < $hoy) { responder(false, 'La fecha de salida no puede ser un día pasado.'); }
if ($dRegreso < $dSalida) { responder(false, 'La fecha de regreso no puede ser anterior a la fecha de salida.'); }
if ($adultos < 1 || $adultos > 50 || $menores < 0 || $menores > 50) {
    responder(false, 'Revisa el número de viajeros.');
}

$cuerpo = "Nueva solicitud de cotización desde vivac.mx\n\n"
    . "Nombre: $nombre\n"
    . "Correo: $correo\n"
    . "WhatsApp o teléfono: " . ($telefono !== '' ? "+$clave $telefono" : 'no indicado') . "\n"
    . "Ciudad de salida: $origen\n"
    . "Destino: $destino\n"
    . "Fechas: $salida al $regreso\n"
    . "Viajeros: $adultos adultos, $menores menores\n"
    . "Presupuesto aproximado: " . ($presupuesto !== '' ? $presupuesto : 'por definir') . "\n"
    . "Comentarios: " . ($notas !== '' ? $notas : 'ninguno') . "\n"
    . "Aviso de privacidad: aceptado el " . date('d/m/Y H:i') . aviso_version() . "\n";

$asunto = 'Nueva cotización de ' . $nombre;
if (!vivac_smtp_send(DESTINO, $asunto, $cuerpo, '', [], $correo)) {
    http_response_code(500);
    responder(false, 'No pudimos enviar tu solicitud. Escríbenos por WhatsApp y te atendemos de inmediato.');
}

responder(true);