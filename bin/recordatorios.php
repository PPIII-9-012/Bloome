<?php
declare(strict_types=1);

/*
 * RECORDATORIOS AUTOMÁTICOS (se corre una vez por día con un cron del hosting)
 * Manda un correo a cada clienta con turno MAÑANA que todavía no recibió recordatorio.
 *
 *   php bin/recordatorios.php                    -> turnos de mañana
 *   php bin/recordatorios.php --fecha=2026-12-10 -> turnos de esa fecha
 *
 * Cron de ejemplo en cPanel (todos los días a las 10:00):
 *   0 10 * * * php /home/USUARIO/CARPETA/bin/recordatorios.php
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';
require_once ROOT . '/app/reminders.php';

$options = getopt('', ['fecha:']);
$date = $options['fecha'] ?? (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
if (!is_string($date) || !validDate($date)) { fwrite(STDERR, "Fecha inválida. Usá --fecha=AAAA-MM-DD\n"); exit(2); }

$sent = 0; $failed = 0;
foreach (pendingReminders($date) as $appointmentId) {
    try {
        $email = sendAppointmentReminder($appointmentId, null);
        echo "Enviado: turno $appointmentId -> $email\n";
        $sent++;
    } catch (Throwable $e) {
        // Un correo que falla no frena a los demás.
        fwrite(STDERR, "No enviado: turno $appointmentId -> " . $e->getMessage() . "\n");
        $failed++;
    }
}
echo "Recordatorios del $date: $sent enviados, $failed con error.\n";
exit($failed > 0 ? 1 : 0);
