<?php
/**
 * Envío SMTP autenticado para vivac.mx.
 * Colocar este archivo junto a send-cotizacion.php y renta-comun.php.
 * Las credenciales se leen desde ../renta-config.php y no se guardan aquí.
 */
function vivac_smtp_send($para, $asunto, $texto, $html = '', $adjuntos = [], $responder = '') {
    $config = include __DIR__ . '/../renta-config.php';
    $usuario = trim((string) ($config['correo_aviso'] ?? 'info@vivac.mx'));
    $contrasena = (string) ($config['smtp_password'] ?? '');
    if ($usuario === '' || $contrasena === '' || !filter_var($para, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $socket = null;
    try {
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client('tcp://smtp.hostinger.com:587', $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
        if (!$socket) { throw new RuntimeException('No se pudo conectar al servidor SMTP.'); }
        stream_set_timeout($socket, 20);

        $leer = function () use ($socket) {
            $respuesta = '';
            while (($linea = fgets($socket, 515)) !== false) {
                $respuesta .= $linea;
                if (strlen($linea) >= 4 && $linea[3] === ' ') { break; }
            }
            return $respuesta;
        };
        $enviar = function ($comando, $codigo) use ($socket, $leer) {
            fwrite($socket, $comando . "\r\n");
            $respuesta = $leer();
            if (substr($respuesta, 0, 3) !== (string) $codigo) {
                throw new RuntimeException('Respuesta SMTP inesperada.');
            }
        };

        if (substr($leer(), 0, 3) !== '220') { throw new RuntimeException('Saludo SMTP no válido.'); }
        $enviar('EHLO vivac.mx', 250);
        fwrite($socket, "STARTTLS\r\n");
        if (substr($leer(), 0, 3) !== '220') { throw new RuntimeException('STARTTLS no disponible.'); }
        if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
            throw new RuntimeException('No se pudo activar TLS.');
        }
        $enviar('EHLO vivac.mx', 250);
        $enviar('AUTH LOGIN', 334);
        $enviar(base64_encode($usuario), 334);
        $enviar(base64_encode($contrasena), 235);
        $enviar('MAIL FROM:<' . $usuario . '>', 250);
        $enviar('RCPT TO:<' . $para . '>', 250);
        $enviar('DATA', 354);

        $cabeceras = 'Date: ' . date('r') . "\r\n"
            . 'From: vivac.mx <' . $usuario . ">\r\n"
            . 'To: <' . $para . ">\r\n"
            . 'Subject: ' . (function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($asunto, 'UTF-8', 'B') : $asunto) . "\r\n"
            . "MIME-Version: 1.0\r\n";
        if ($responder !== '' && filter_var($responder, FILTER_VALIDATE_EMAIL)) {
            $cabeceras .= 'Reply-To: <' . $responder . ">\r\n";
        }

        if ($html !== '' || !empty($adjuntos)) {
            $mezcla = 'mix_' . bin2hex(random_bytes(8));
            $alternativa = 'alt_' . bin2hex(random_bytes(8));
            $mensaje = $cabeceras . 'Content-Type: multipart/mixed; boundary="' . $mezcla . "\"\r\n\r\n";
            $mensaje .= '--' . $mezcla . "\r\nContent-Type: multipart/alternative; boundary=\"" . $alternativa . "\"\r\n\r\n";
            $mensaje .= '--' . $alternativa . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto));
            if ($html !== '') {
                $mensaje .= '--' . $alternativa . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
            }
            $mensaje .= '--' . $alternativa . "--\r\n";
            foreach ($adjuntos as $adjunto) {
                $mensaje .= '--' . $mezcla . "\r\n"
                    . 'Content-Type: ' . $adjunto['tipo'] . '; name="' . $adjunto['nombre'] . "\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . 'Content-Disposition: attachment; filename="' . $adjunto['nombre'] . "\"\r\n\r\n"
                    . chunk_split(base64_encode($adjunto['datos']));
            }
            $mensaje .= '--' . $mezcla . "--\r\n";
        } else {
            $mensaje = $cabeceras . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $texto . "\r\n";
        }

        $mensaje = preg_replace('/^\./m', '..', $mensaje);
        fwrite($socket, $mensaje . ".\r\n");
        if (substr($leer(), 0, 3) !== '250') { throw new RuntimeException('El servidor SMTP rechazó el mensaje.'); }
        fwrite($socket, "QUIT\r\n");
        fclose($socket);
        return true;
    } catch (Throwable $e) {
        if (is_resource($socket)) { fclose($socket); }
        error_log('vivac SMTP: ' . $e->getMessage());
        return false;
    }
}