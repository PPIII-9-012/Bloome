<?php
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

/*
 * RECORDATORIOS DE TURNOS
 * - Por correo: lo envía el sistema (botón en el turno o script diario bin/recordatorios.php).
 * - Por WhatsApp o SMS: el sistema arma el mensaje y un enlace que lo abre ya escrito
 *   en el teléfono o la compu de recepción. Un SMS automático necesitaría un proveedor pago.
 * Cada correo enviado queda registrado en appointment_reminders, así no se manda dos veces.
 */

/** Crea la tabla de recordatorios si todavía no existe (una sola vez por pedido). */
function ensureReminderTable(): void
{
    static $ready = false;
    if ($ready) return;
    // CREATE TABLE confirma cualquier transacción abierta: nunca se llama dentro de una.
    db()->exec("CREATE TABLE IF NOT EXISTS appointment_reminders (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        appointment_id BIGINT UNSIGNED NOT NULL,
        channel ENUM('email') NOT NULL DEFAULT 'email',
        recipient VARCHAR(190) NOT NULL,
        sent_by BIGINT UNSIGNED NULL,
        sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX reminders_appointment (appointment_id, sent_at),
        CONSTRAINT reminders_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Datos del turno que necesita el recordatorio: clienta, profesional, servicios y centro. */
function reminderAppointment(int $appointmentId): array|false
{
    $row = query(
        'SELECT a.id, a.starts_at, a.status, c.first_name, c.email, c.phone, u.name AS employee_name
         FROM appointments a
         JOIN clients c ON c.id = a.client_id
         JOIN employees e ON e.id = a.employee_id
         JOIN users u ON u.id = e.user_id
         WHERE a.id = ?',
        [$appointmentId]
    )->fetch();
    if (!$row) return false;
    $row['services'] = array_column(query(
        'SELECT s.name FROM appointment_services aps JOIN services s ON s.id = aps.service_id
         WHERE aps.appointment_id = ? ORDER BY s.name',
        [$appointmentId]
    )->fetchAll(), 'name');
    try {
        $center = query('SELECT center_name, address, phone FROM business_settings WHERE id = 1')->fetch();
    } catch (PDOException) {
        $center = false; // Base sin la tabla de configuración: se usa el nombre por defecto.
    }
    $row['center_name'] = trim((string)($center['center_name'] ?? '')) ?: 'Bloome';
    $row['center_address'] = trim((string)($center['address'] ?? ''));
    $row['center_phone'] = trim((string)($center['phone'] ?? ''));
    return $row;
}

/** "martes 10/12 a las 15:30" (sin depender de la configuración regional del servidor). */
function reminderWhen(string $startsAt): string
{
    $days = ['', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
    $date = new DateTimeImmutable($startsAt);
    return $days[(int)$date->format('N')] . ' ' . $date->format('d/m') . ' a las ' . $date->format('H:i');
}

/** El texto del recordatorio. Es el mismo para correo, WhatsApp y SMS. */
function reminderText(array $row): string
{
    $services = $row['services'] ? ' (' . implode(', ', $row['services']) . ')' : '';
    $text = 'Hola ' . $row['first_name'] . ', te recordamos tu turno en ' . $row['center_name']
        . ' el ' . reminderWhen($row['starts_at']) . ' con ' . $row['employee_name'] . $services . '.';
    if ($row['center_address'] !== '') $text .= ' Te esperamos en ' . $row['center_address'] . '.';
    return $text . ' Si no podés venir, avisanos respondiendo este mensaje.';
}

/**
 * Teléfono en formato internacional solo con números, para wa.me y sms:.
 * En Argentina: 11 2345-6789 -> 5491123456789. Si no parece un número válido, devuelve ''.
 */
function reminderPhone(?string $phone): string
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') return '';
    if (str_starts_with($digits, '00')) $digits = substr($digits, 2);
    elseif (str_starts_with($digits, '0')) $digits = substr($digits, 1);
    if (strlen($digits) === 10) $digits = '549' . $digits;
    return strlen($digits) >= 11 && strlen($digits) <= 15 ? $digits : '';
}

/** Enlaces que abren WhatsApp o la app de SMS con el mensaje ya escrito. */
function reminderLinks(array $row): array
{
    $phone = reminderPhone($row['phone'] ?? null);
    if ($phone === '') return [];
    $text = reminderText($row);
    return [
        'whatsapp' => 'https://wa.me/' . $phone . '?text=' . rawurlencode($text),
        'sms' => 'sms:+' . $phone . '?body=' . rawurlencode($text),
    ];
}

/** Último correo enviado para este turno, o null. */
function lastReminder(int $appointmentId): ?array
{
    ensureReminderTable();
    return query(
        'SELECT recipient, sent_at FROM appointment_reminders WHERE appointment_id = ? ORDER BY sent_at DESC, id DESC LIMIT 1',
        [$appointmentId]
    )->fetch() ?: null;
}

/**
 * Envía el correo. En el servidor usa el mismo envío SMTP de la recuperación de contraseña.
 * Las pruebas reemplazan el transporte con $GLOBALS['bloomeMailTransport'] para no mandar correos reales,
 * y en desarrollo local BLOOME_MAIL_LOG los guarda en un archivo de texto.
 */
function sendReminderMail(string $to, string $subject, string $text): void
{
    $transport = $GLOBALS['bloomeMailTransport'] ?? null;
    if (is_callable($transport)) { $transport($to, $subject, $text); return; }
    // En la compu de desarrollo, con BLOOME_MAIL_LOG=archivo.txt los correos se escriben en ese archivo.
    $log = getenv('BLOOME_MAIL_LOG');
    if (is_string($log) && $log !== '') {
        file_put_contents($log, "Para: $to\nAsunto: $subject\n\n$text\n----\n", FILE_APPEND | LOCK_EX);
        return;
    }
    if (function_exists('bloomeSmtpSend')) { bloomeSmtpSend($to, $subject, $text); return; }
    throw new RuntimeException('El envío de correo no está configurado en este servidor.');
}

/**
 * Manda el recordatorio por correo y lo registra.
 * Lanza DomainException con un mensaje para mostrar si el turno no puede recibirlo.
 */
function sendAppointmentReminder(int $appointmentId, ?int $actorId): string
{
    ensureReminderTable();
    $row = reminderAppointment($appointmentId);
    if (!$row) throw new DomainException('Turno no encontrado.', 404);
    if (in_array($row['status'], ['cancelled', 'completed', 'missed'], true)) throw new DomainException('Solo se envían recordatorios de turnos pendientes o confirmados.', 422);
    if (new DateTimeImmutable($row['starts_at']) <= new DateTimeImmutable()) throw new DomainException('El turno ya pasó.', 422);
    $email = trim((string)$row['email']);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new DomainException('La clienta no tiene un correo válido cargado.', 422);
    $last = lastReminder($appointmentId);
    if ($last && strtotime($last['sent_at']) > time() - 120) throw new DomainException('El recordatorio ya se envió hace menos de dos minutos.', 429);

    $subject = 'Recordatorio de tu turno en ' . $row['center_name'];
    // Primero se manda y después se registra: si el envío falla, no queda un registro falso.
    sendReminderMail($email, $subject, reminderText($row));
    query('INSERT INTO appointment_reminders (appointment_id, channel, recipient, sent_by) VALUES (?, ?, ?, ?)', [$appointmentId, 'email', $email, $actorId]);
    return $email;
}

/** Turnos de una fecha que todavía no recibieron recordatorio por correo (para el script diario). */
function pendingReminders(string $date): array
{
    ensureReminderTable();
    $next = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    return array_map('intval', array_column(query(
        "SELECT a.id FROM appointments a JOIN clients c ON c.id = a.client_id
         WHERE a.starts_at >= ? AND a.starts_at < ? AND a.status IN ('pending', 'confirmed')
           AND c.email IS NOT NULL AND c.email <> ''
           AND NOT EXISTS (SELECT 1 FROM appointment_reminders r WHERE r.appointment_id = a.id)
         ORDER BY a.starts_at, a.id",
        [$date, $next]
    )->fetchAll(), 'id'));
}
