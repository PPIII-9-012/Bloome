<?php
/*
 * Agenda: vista de día y semana como grilla horaria (columnas por profesional o por día),
 * y vista de mes como calendario. La posición de cada turno se calcula acá en PHP y se
 * expresa con clases (rs-N / re-N = fila de inicio y fin en tramos de 5 minutos), porque
 * la política de seguridad del sistema no permite estilos en línea.
 */
$viewNames = ['day' => 'Día', 'week' => 'Semana', 'month' => 'Mes'];
$filters = ['mode' => $mode, 'employee' => $employeeFilter, 'status' => $statusFilter];
$byDay = [];
foreach ($appointments as $appointment) $byDay[substr($appointment['starts_at'], 0, 10)][] = $appointment;
$first = new DateTimeImmutable($period['from']);
$until = new DateTimeImmutable($period['until']);
$lastDay = $until->modify('-1 day');
$today = date('Y-m-d');
$weekdays = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
$weekdaysLong = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
$months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$monthOf = fn (DateTimeImmutable $d) => $months[(int)$d->format('n') - 1];

if ($mode === 'day') {
    $periodLabel = ucfirst($weekdaysLong[(int)$first->format('N') - 1]) . ' ' . $first->format('j') . ' de ' . $monthOf($first);
} elseif ($mode === 'week') {
    $periodLabel = $first->format('n') === $lastDay->format('n')
        ? $first->format('j') . ' al ' . $lastDay->format('j') . ' de ' . $monthOf($lastDay)
        : $first->format('j') . ' de ' . $monthOf($first) . ' al ' . $lastDay->format('j') . ' de ' . $monthOf($lastDay);
} else {
    $periodLabel = ucfirst($monthOf($first)) . ' ' . $first->format('Y');
}
$count = count($appointments);
$canWrite = canEdit($user);

/** Acciones de un turno (editar, vender o ver la venta). Se repiten igual en todas las vistas. */
$appointmentActions = function (array $appointment) use ($user, $date, $filters, $saleByAppointment): string {
    if (!canEdit($user)) return '';
    $html = '<a class="agenda-edit" href="' . e(url('appointment-edit', ['id' => $appointment['id'], 'date' => $date] + $filters)) . '">Editar turno</a>';
    if (isset($saleByAppointment[(int)$appointment['id']])) {
        $html .= '<a class="agenda-edit" href="' . e(url('sale', ['id' => $saleByAppointment[(int)$appointment['id']]])) . '">Ver venta</a>';
    } elseif (!in_array($appointment['status'], ['cancelled', 'missed'], true)) {
        $html .= '<a class="agenda-edit agenda-sell" href="' . e(url('sale-new', ['appointment' => $appointment['id']])) . '">Vender</a>';
    }
    return '<div class="agenda-actions">' . $html . '</div>';
};
?>
<header class="agenda-header">
    <div class="agenda-title">
        <h1>Agenda</h1>
        <p><span class="agenda-period"><?= e($periodLabel) ?></span> <span class="agenda-count"><?= $count === 1 ? '1 turno' : $count . ' turnos' ?></span></p>
    </div>
    <div class="agenda-header-actions">
        <?php if (!$filterError): ?>
            <p class="agenda-output-links">
                <a href="<?= e(url('agenda-print', $filters + ['date' => $date])) ?>">Vista para imprimir</a>
                <a href="<?= e(url('agenda-export', $filters + ['date' => $date])) ?>">Exportar CSV</a>
            </p>
        <?php endif; ?>
        <?php if ($canWrite): ?><a class="figma-action-btn agenda-new-appointment" href="<?= e(url('appointment-new', $filters + ['date' => $date])) ?>">+ Nuevo turno</a><?php endif; ?>
    </div>
</header>

<div class="agenda-toolbar">
    <nav class="agenda-navigation" aria-label="Navegación del calendario">
        <a class="agenda-nav-arrow" href="<?= e(url('agenda', $filters + ['date' => $period['previous']])) ?>" title="Período anterior (tecla ←)" data-shortcut="ArrowLeft"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg><span class="sr-only">Anterior</span></a>
        <a class="agenda-nav-today" title="Ir a hoy (tecla H)" data-shortcut="h" href="<?= e(url('agenda', $filters + ['date' => $today])) ?>">Hoy</a>
        <a class="agenda-nav-arrow" href="<?= e(url('agenda', $filters + ['date' => $period['next']])) ?>" title="Período siguiente (tecla →)" data-shortcut="ArrowRight"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg><span class="sr-only">Siguiente</span></a>
    </nav>
    <nav class="agenda-view-switch" aria-label="Tipo de vista del calendario">
        <?php foreach ($viewNames as $value => $label): ?><a class="agenda-view-option<?= $mode === $value ? ' is-active' : '' ?>" href="<?= e(url('agenda', array_replace($filters, ['date' => $date, 'mode' => $value]))) ?>" <?= $mode === $value ? 'aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?>
    </nav>
    <form method="get" class="agenda-controls">
        <input type="hidden" name="page" value="agenda"><input type="hidden" name="mode" value="<?= e($mode) ?>">
        <label class="agenda-date-filter"><span>Fecha</span><input type="date" name="date" value="<?= e($date) ?>" required></label>
        <label><span>Profesional</span><select name="employee"><option value="">Todos</option><?php foreach ($employees as $employee): ?><option value="<?= (int)$employee['id'] ?>" <?= $employeeFilter === (string)$employee['id'] ? 'selected' : '' ?>><?= e($employee['name']) ?><?= !$employee['active'] || !$employee['user_active'] ? ' (inactivo)' : '' ?></option><?php endforeach; ?></select></label>
        <label><span>Estado</span><select name="status"><option value="">Todos</option><?php foreach (appointmentStatuses() as $value => $label): ?><option value="<?= e($value) ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <button type="submit" class="btn-pill-action">Aplicar</button>
        <?php if ($employeeFilter !== '' || $statusFilter !== ''): ?><a class="agenda-clear-filters" href="<?= e(url('agenda', ['date' => $date, 'mode' => $mode])) ?>">Limpiar filtros</a><?php endif; ?>
    </form>
</div>

<?php if ($filterError): ?>
<p class="notice error" role="alert">Los filtros no son válidos. Seleccioná un empleado y un estado de la lista y aplicalos nuevamente.</p>
<?php else: ?>
<?php if (!$appointments): ?><p class="agenda-empty" role="status">No hay turnos para este período y estos filtros.</p><?php endif; ?>

<?php if ($mode === 'month'): ?>
<div class="agenda-calendar agenda-month">
    <?php foreach ($weekdays as $weekday): ?><div class="agenda-weekday" aria-hidden="true"><?= e($weekday) ?></div><?php endforeach; ?>
    <?php for ($i = 1; $i < (int)$first->format('N'); $i++): ?><div class="agenda-padding" aria-hidden="true"></div><?php endfor; ?>
    <?php for ($day = $first; $day < $until; $day = $day->modify('+1 day')): $key = $day->format('Y-m-d'); $dayItems = $byDay[$key] ?? []; ?>
    <section class="agenda-day-card dow-<?= $day->format('N') ?><?= $key === $today ? ' agenda-today' : '' ?><?= $key < $today ? ' is-past' : '' ?>" aria-label="<?= e($day->format('d/m/Y')) ?>">
        <h2><a href="<?= e(url('agenda', array_replace($filters, ['date' => $key, 'mode' => 'day']))) ?>"<?= $key === $today ? ' aria-current="date"' : '' ?> title="Ver el día"><?= e($day->format('j')) ?></a></h2>
        <?php foreach (array_slice($dayItems, 0, 4) as $appointment): ?>
        <article class="agenda-appointment status-<?= e($appointment['status']) ?>" data-appointment-color="<?= e(employeeColor($appointment['appointment_color'] ?? null)) ?>" tabindex="-1">
            <strong><?= e(substr($appointment['starts_at'], 11, 5) . '–' . substr($appointment['ends_at'], 11, 5)) ?></strong>
            <p><a href="<?= e(url('client', ['id' => $appointment['client_id']])) ?>"><?= e($appointment['first_name'] . ' ' . $appointment['last_name']) ?></a></p>
            <div class="agenda-pop">
                <p class="agenda-month-detail agenda-pop-title"><?= e($appointment['first_name'] . ' ' . $appointment['last_name']) ?></p>
                <p class="agenda-month-detail"><?= e($appointment['service_name']) ?></p>
                <p class="agenda-month-detail"><?= employeeSwatch($appointment['appointment_color'] ?? null) ?> <?= e($appointment['employee_name']) ?></p>
                <span class="badge <?= e($appointment['status']) ?>"><?= e(appointmentStatuses()[$appointment['status']]) ?></span>
                <?= $appointmentActions($appointment) ?>
            </div>
        </article>
        <?php endforeach; ?>
        <?php if (count($dayItems) > 4): ?><a class="agenda-more" href="<?= e(url('agenda', array_replace($filters, ['date' => $key, 'mode' => 'day']))) ?>">+<?= count($dayItems) - 4 ?> más</a><?php endif; ?>
    </section>
    <?php endfor; ?>
</div>

<?php else:
    // Columnas: en la vista de día, una por profesional; en la de semana, una por día.
    $columns = [];
    if ($mode === 'day') {
        foreach ($employees as $employee) {
            $id = (string)$employee['id'];
            if ($employeeFilter !== '' && $employeeFilter !== $id) continue;
            $columns[$id] = ['label' => $employee['name'], 'sub' => '', 'items' => [], 'today' => false, 'link' => null,
                'show' => $employee['active'] && $employee['user_active']];
        }
        foreach ($appointments as $appointment) {
            $id = (string)$appointment['employee_id'];
            $columns[$id] ??= ['label' => $appointment['employee_name'], 'sub' => '', 'items' => [], 'today' => false, 'link' => null, 'show' => true];
            $columns[$id]['items'][] = $appointment;
            $columns[$id]['show'] = true;
            $columns[$id]['color'] = $appointment['appointment_color'] ?? null;
        }
        // Con un filtro de estado activo, mostramos solo a quienes tienen turnos que coinciden.
        $columns = array_filter($columns, fn ($c) => $c['show'] && ($statusFilter === '' || $c['items'] || $employeeFilter !== ''));
        if (!$columns) $columns['none'] = ['label' => 'Sin profesionales', 'sub' => '', 'items' => [], 'today' => false, 'link' => null];
    } else {
        for ($day = $first; $day < $until; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $columns[$key] = ['label' => $weekdays[(int)$day->format('N') - 1], 'sub' => $day->format('j'), 'items' => $byDay[$key] ?? [],
                'today' => $key === $today, 'past' => $key < $today, 'date' => $key,
                'link' => url('agenda', array_replace($filters, ['date' => $key, 'mode' => 'day']))];
        }
    }

    // Franja horaria visible: de 8 a 21 por defecto, ampliada si hay turnos fuera de ese rango.
    $minutesOf = fn (string $dateTime) => (int)substr($dateTime, 11, 2) * 60 + (int)substr($dateTime, 14, 2);
    $startHour = 8; $endHour = 21;
    foreach ($appointments as $appointment) {
        $startHour = min($startHour, intdiv($minutesOf($appointment['starts_at']), 60));
        $endMinutes = substr($appointment['ends_at'], 0, 10) > substr($appointment['starts_at'], 0, 10) ? 1440 : $minutesOf($appointment['ends_at']);
        $endHour = max($endHour, (int)ceil($endMinutes / 60));
    }
    $endHour = min($endHour, 24);
    $dayStart = $startHour * 60;
    $totalRows = ($endHour - $startHour) * 12;
    $rowOf = fn (int $minutes) => max(1, min($totalRows + 1, intdiv($minutes - $dayStart, 5) + 1));

    // Ubica cada turno: fila de inicio/fin y, si se superpone con otros, qué parte del ancho ocupa.
    // Los turnos que se pisan forman un grupo; dentro del grupo cada uno va en su carril.
    foreach ($columns as &$column) {
        $placed = [];
        $group = []; $groupEnd = -1; $lanesEnd = [];
        $flush = function () use (&$group, &$placed, &$lanesEnd) {
            $lanes = max(1, count($lanesEnd));
            foreach ($group as $item) $placed[] = $item + ['_lanes' => $lanes];
            $group = []; $lanesEnd = [];
        };
        foreach ($column['items'] as $appointment) {
            $start = $minutesOf($appointment['starts_at']);
            $end = substr($appointment['ends_at'], 0, 10) > substr($appointment['starts_at'], 0, 10) ? 1440 : $minutesOf($appointment['ends_at']);
            $end = max($end, $start + 15);
            if ($start >= $groupEnd) $flush();
            $lane = 0;
            while (isset($lanesEnd[$lane]) && $lanesEnd[$lane] > $start) $lane++;
            $lanesEnd[$lane] = $end;
            $groupEnd = max($groupEnd, $end);
            $group[] = $appointment + ['_rs' => $rowOf($start), '_re' => max($rowOf($start) + 1, (int)ceil(($end - $dayStart) / 5) + 1), '_lane' => $lane, '_short' => ($end - $start) <= 30];
        }
        $flush();
        $column['items'] = $placed;
    }
    unset($column);
    $nowMinutes = (int)date('G') * 60 + (int)date('i');
    $showNow = $nowMinutes >= $dayStart && $nowMinutes < $endHour * 60;
    $colCount = min(count($columns), 14);
?>
<div class="agenda-calendar agenda-<?= e($mode) ?> tg">
    <div class="tg-scroll">
        <div class="tg-head tg-cols-<?= $colCount ?>">
            <div class="tg-corner" aria-hidden="true"></div>
            <?php foreach ($columns as $column): ?>
                <div class="tg-colhead<?= $column['today'] ? ' is-today' : '' ?>">
                    <?php if ($mode === 'week'): ?>
                        <a href="<?= e($column['link']) ?>"<?= $column['today'] ? ' aria-current="date"' : '' ?> title="Ver el día">
                            <span class="tg-weekday"><?= e($column['label']) ?></span>
                            <span class="tg-daynum"><?= e($column['sub']) ?></span>
                        </a>
                    <?php else: ?>
                        <span class="tg-person"><?= isset($column['color']) ? employeeSwatch($column['color']) : '' ?><?= e($column['label']) ?></span>
                        <span class="tg-person-count"><?= count($column['items']) === 1 ? '1 turno' : count($column['items']) . ' turnos' ?></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="tg-body tg-cols-<?= $colCount ?>" data-day-start="<?= $dayStart ?>" data-day-end="<?= $endHour * 60 ?>"<?= $canWrite ? ' data-new-base="' . e(url('appointment-new', $filters)) . '"' : '' ?>>
            <div class="tg-axis" aria-hidden="true">
                <?php for ($h = $startHour; $h < $endHour; $h++): $r = ($h - $startHour) * 12 + 1; ?>
                    <span class="tg-hour rs-<?= $r ?> re-<?= $r + 12 ?>"><?= sprintf('%02d:00', $h) ?></span>
                <?php endfor; ?>
            </div>
            <?php foreach ($columns as $key => $column): ?>
            <section data-date="<?= e($mode === 'week' ? $column['date'] : $first->format('Y-m-d')) ?>" data-employee="<?= e($mode === 'day' ? (ctype_digit((string)$key) ? (string)$key : '') : $employeeFilter) ?>" class="agenda-day-card tg-col<?= $column['today'] ? ' agenda-today' : '' ?><?= !empty($column['past']) ? ' is-past' : '' ?>" aria-label="<?= e($mode === 'week' ? (new DateTimeImmutable($column['date']))->format('d/m/Y') : $column['label']) ?>">
                <div class="tg-fill rs-1 re-<?= $totalRows + 1 ?>" aria-hidden="true"></div>
                <?php if ($showNow && ($mode === 'week' ? $column['today'] : $first->format('Y-m-d') === $today)): ?>
                    <div class="tg-now rs-<?= $rowOf($nowMinutes) ?> re-<?= $rowOf($nowMinutes) + 1 ?>" aria-hidden="true"></div>
                <?php endif; ?>
                <?php foreach ($column['items'] as $appointment): ?>
                <article class="agenda-appointment status-<?= e($appointment['status']) ?> rs-<?= $appointment['_rs'] ?> re-<?= $appointment['_re'] ?> <?= $appointment['_lanes'] > 1 ? 'w' . min($appointment['_lanes'], 4) . '-' . min($appointment['_lane'], 3) : 'lane-all' ?><?= $appointment['_short'] ? ' is-short' : '' ?>" data-appointment-color="<?= e(employeeColor($appointment['appointment_color'] ?? null)) ?>" tabindex="-1">
                    <strong><?= e(substr($appointment['starts_at'], 11, 5) . '–' . substr($appointment['ends_at'], 11, 5)) ?></strong>
                    <p class="agenda-client"><a href="<?= e(url('client', ['id' => $appointment['client_id']])) ?>"><?= e($appointment['first_name'] . ' ' . $appointment['last_name']) ?></a></p>
                    <p class="agenda-service"><?= e($appointment['service_name']) ?></p>
                    <?php if ($mode === 'week'): ?><p class="agenda-employee"><?= employeeSwatch($appointment['appointment_color'] ?? null) ?> <?= e($appointment['employee_name']) ?></p><?php endif; ?>
                    <span class="badge <?= e($appointment['status']) ?>"><?= e(appointmentStatuses()[$appointment['status']]) ?></span>
                    <?= $appointmentActions($appointment) ?>
                </article>
                <?php endforeach; ?>
            </section>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
