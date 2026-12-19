<?php
declare(strict_types=1);

/*
 * ENVÍO DE CORREO POR SMTP, sin librerías externas.
 * Usa la misma configuración que la recuperación de contraseña (variables MAIL_* del .env):
 * MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM, MAIL_FROM_NAME, MAIL_ENCRYPTION.
 * Habla el protocolo SMTP a mano: EHLO, STARTTLS, AUTH LOGIN, MAIL FROM, RCPT TO, DATA y QUIT.
 */

function mailerRead($socket): string
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        // En SMTP, "250-..." sigue en otra línea y "250 ..." es la última.
        if (strlen($line) < 4 || $line[3] === ' ') break;
    }
    if ($response === '') throw new RuntimeException('El servidor SMTP no respondió.');
    return $response;
}

function mailerCommand($socket, string $command, array $expected): string
{
    if (fwrite($socket, $command . "\r\n") === false) throw new RuntimeException('No se pudo escribir en SMTP.');
    $response = mailerRead($socket);
    if (!in_array((int) substr($response, 0, 3), $expected, true)) throw new RuntimeException('Respuesta SMTP inesperada: ' . trim($response));
    return $response;
}

/** Manda un correo de texto plano en UTF-8. Lanza RuntimeException si algo falla. */
function bloomeSmtpSend(string $recipient, string $subject, string $text): void
{
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $recipient . $subject)) {
        throw new RuntimeException('Destinatario o asunto inválido.');
    }
    $host = trim((string) getenv('MAIL_HOST'));
    $port = (int) (getenv('MAIL_PORT') ?: 587);
    $username = (string) getenv('MAIL_USERNAME');
    $password = (string) getenv('MAIL_PASSWORD');
    $from = trim((string) getenv('MAIL_FROM'));
    $fromName = trim((string) (getenv('MAIL_FROM_NAME') ?: 'Bloome'));
    $encryption = strtolower(trim((string) (getenv('MAIL_ENCRYPTION') ?: 'tls')));
    if ($host === '' || !filter_var($from, FILTER_VALIDATE_EMAIL) || $username === '' || $password === '') {
        throw new RuntimeException('Falta configurar MAIL_HOST, MAIL_FROM, MAIL_USERNAME o MAIL_PASSWORD.');
    }
    if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) throw new RuntimeException('MAIL_ENCRYPTION debe ser tls, ssl o none.');

    $target = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
    $socket = @stream_socket_client($target, $errno, $error, 12, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) throw new RuntimeException('No se pudo conectar al servidor SMTP: ' . $error);
    stream_set_timeout($socket, 12);

    try {
        if ((int) substr(mailerRead($socket), 0, 3) !== 220) throw new RuntimeException('Saludo SMTP inválido.');
        $hostname = preg_replace('/[^A-Za-z0-9.-]/', '', gethostname() ?: 'bloome.local');
        mailerCommand($socket, 'EHLO ' . $hostname, [250]);
        if ($encryption === 'tls') {
            mailerCommand($socket, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('No se pudo activar TLS para SMTP.');
            mailerCommand($socket, 'EHLO ' . $hostname, [250]);
        }
        mailerCommand($socket, 'AUTH LOGIN', [334]);
        mailerCommand($socket, base64_encode($username), [334]);
        mailerCommand($socket, base64_encode($password), [235]);
        mailerCommand($socket, 'MAIL FROM:<' . $from . '>', [250]);
        mailerCommand($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        mailerCommand($socket, 'DATA', [354]);

        // Los textos con acentos van codificados en Base64 en las cabeceras (RFC 2047).
        $message = 'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . ">\r\n"
            . 'To: <' . $recipient . ">\r\n"
            . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
            . 'Date: ' . date(DATE_RFC2822) . "\r\n"
            . 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $hostname . ">\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
            . str_replace(["\r\n", "\n"], ["\n", "\r\n"], $text);
        // Una línea que empieza con "." se duplica para que el servidor no la tome como fin del mensaje.
        $message = preg_replace('/(^|\r\n)\./', '$1..', $message) ?? $message;
        if (fwrite($socket, $message . "\r\n.\r\n") === false) throw new RuntimeException('No se pudo enviar el mensaje SMTP.');
        $response = mailerRead($socket);
        if ((int) substr($response, 0, 3) !== 250) throw new RuntimeException('El servidor SMTP rechazó el mensaje: ' . trim($response));
        mailerCommand($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}
