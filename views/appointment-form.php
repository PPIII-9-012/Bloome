<?php
/*
 * Formulario de turno en cinco pasos: cliente, servicios, profesional, día y horario, notas.
 * Funciona sin JavaScript (selects, casillas y fecha/hora comunes). Con JavaScript,
 * appointment-form.js agrega búsqueda, muestra solo los horarios libres y arma el resumen.
 * La validación real (horarios, feriados, ausencias y superposiciones) la hace el servidor al guardar.
 */
$formAction = url($new ? 'appointment-new' : 'appointment-edit', ($new ? [] : ['id' => $id]) + ($draftToken !== '' ? ['draft' => $draftToken] : []));
?>
<div class="employee-heading"><h1><?= e($title) ?></h1><p><?= $new ? 'Elegí cliente, servicios y profesional: te mostramos solo los horarios libres.' : 'Cambiá lo que necesites. Los horarios libres se calculan con los servicios elegidos.' ?></p></div>
<?php if ($errors): ?><div class="notice error" role="alert"><ul><?php foreach($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$clients || !$employees || !$services): ?><div class="notice" role="status">Necesitás clientes, empleados activos y servicios para cargar un turno.</div><?php endif; ?>

<form method="post" action="<?= e($formAction) ?>" class="ap-form" data-appointment-form<?= $new ? '' : ' data-editing' ?><?= $new && !$errors && $draftToken === '' && input($_GET, 'time') === '' ? ' data-fresh' : '' ?>>
<?= csrfField() ?><input type="hidden" name="version" value="<?= e($version) ?>">
<?php foreach($context as $key=>$value): ?><input type="hidden" name="agenda[<?= e($key) ?>]" value="<?= e($value) ?>"><?php endforeach; ?>
<script type="application/json" id="appointment-planner"><?= json_encode($planner, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<div class="ap-layout">
<div class="ap-steps">

    <section class="ap-step" aria-labelledby="ap-step-client">
        <h2 id="ap-step-client"><span class="ap-step-n" aria-hidden="true">1</span> Cliente</h2>
        <div class="field ap-client-field">
            <label for="client_id">Cliente *</label>
            <select id="client_id" name="client_id" required>
                <option value="">Seleccionar cliente</option>
                <?php foreach($clients as $client): ?><option data-search="<?= e(mb_strtolower($client['first_name'].' '.$client['last_name'].' '.($client['phone'] ?? ''))) ?>" value="<?= e($client['id']) ?>" <?= (string)$client['id']===$formData['client_id']?'selected':'' ?>><?= e($client['last_name'].', '.$client['first_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <p class="ap-hint">¿Es la primera vez que viene? <button class="ap-link-button" type="submit" name="intent" value="new-client" formnovalidate>Crear cliente y volver al turno</button></p>
    </section>

    <section class="ap-step" aria-labelledby="ap-step-services">
        <h2 id="ap-step-services"><span class="ap-step-n" aria-hidden="true">2</span> Servicios</h2>
        <fieldset class="appointment-services">
            <legend class="sr-only">Servicios *</legend>
            <?php if (!$new): ?><p>Los servicios que ya tenía el turno conservan su precio y duración.</p><?php endif; ?>
            <?php foreach($services as $service): if(!$service['active'] && !isset($previous[$service['id']])) continue; $detail=$previous[$service['id']]??$service; ?>
            <label class="appointment-service" data-search="<?= e(mb_strtolower($service['name'].' '.($serviceCategories[$service['category_id']] ?? ''))) ?>" data-category="<?= e($serviceCategories[$service['category_id']] ?? 'Otros') ?>">
                <input type="checkbox" name="services[]" data-name="<?= e($service['name']) ?>" data-minutes="<?= e((int)$detail['duration_minutes']) ?>" data-price="<?= e((float)$detail['price']) ?>" value="<?= e($service['id']) ?>" <?= in_array((string)$service['id'],$formData['services'],true)?'checked':'' ?>>
                <span class="ap-service-text">
                    <span class="ap-service-name"><?= e($service['name']) ?><?= $service['active']?'':' (inactivo, conservado)' ?></span>
                    <span class="ap-service-meta"><?= e($detail['duration_minutes']) ?> min · $ <?= e(number_format((float)$detail['price'],2,',','.')) ?></span>
                </span>
            </label>
            <?php endforeach; ?>
        </fieldset>
    </section>

    <section class="ap-step" aria-labelledby="ap-step-employee">
        <h2 id="ap-step-employee"><span class="ap-step-n" aria-hidden="true">3</span> Profesional</h2>
        <div class="field">
            <label for="employee_id">Empleado *</label>
            <select id="employee_id" name="employee_id" required>
                <option value="">Seleccionar empleado</option>
                <?php foreach($employees as $employee): ?><option value="<?= e($employee['id']) ?>" <?= (string)$employee['id']===$formData['employee_id']?'selected':'' ?>><?= e($employee['name'].($employee['active']?'':' (inactivo)')) ?></option><?php endforeach; ?>
            </select>
        </div>
    </section>

    <section class="ap-step" aria-labelledby="ap-step-when">
        <h2 id="ap-step-when"><span class="ap-step-n" aria-hidden="true">4</span> Día y horario</h2>
        <div class="field ap-datetime">
            <label for="starts_at">Fecha y hora *</label>
            <input type="datetime-local" id="starts_at" name="starts_at" value="<?= e($formData['starts_at']) ?>" required>
        </div>
        <div class="ap-when" data-when hidden></div>
        <div class="field ap-status">
            <label for="status">Estado *</label>
            <select id="status" name="status"><?php foreach(appointmentStatuses() as $key=>$label): if($new && $key==='cancelled') continue; ?><option value="<?= e($key) ?>" <?= $formData['status']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        </div>
        <?php if($record): ?><p class="ap-hint">Horario guardado: <?= e(substr($record['starts_at'],11,5)) ?> a <?= e(substr($record['ends_at'],11,5)) ?>.</p><?php endif; ?>
    </section>

    <section class="ap-step" aria-labelledby="ap-step-notes">
        <h2 id="ap-step-notes"><span class="ap-step-n" aria-hidden="true">5</span> Notas <small>(opcional)</small></h2>
        <div class="field"><label for="notes" class="sr-only">Notas</label><textarea id="notes" name="notes" rows="3" maxlength="5000" placeholder="Preferencias, indicaciones o algo para tener en cuenta ese día"><?= e($formData['notes']) ?></textarea></div>
    </section>
</div>

<aside class="ap-summary" aria-labelledby="ap-summary-title">
    <h2 id="ap-summary-title">Resumen del turno</h2>
    <dl class="ap-summary-list" data-summary>
        <div><dt>Cliente</dt><dd data-sum="client">—</dd></div>
        <div><dt>Servicios</dt><dd data-sum="services">—</dd></div>
        <div><dt>Profesional</dt><dd data-sum="employee">—</dd></div>
        <div><dt>Cuándo</dt><dd data-sum="when">—</dd></div>
    </dl>
    <div class="ap-summary-total" data-sum-total hidden><span data-sum="duration"></span><strong data-sum="price"></strong></div>
    <p class="ap-summary-warning" data-sum-warning hidden></p>
    <div class="form-actions ap-actions">
        <button class="button-orange" type="submit">Guardar turno</button>
        <a class="button-secondary" href="<?= e(url('agenda',$context)) ?>">Volver a agenda</a>
        <?php if(!$new): ?><a class="button-secondary" href="<?= e(url('appointment-edit',['id'=>$id]+$context)) ?>">Recargar turno</a><?php endif; ?>
    </div>
</aside>
</div>
</form>

<?php if($record && $record['status']!=='cancelled'): ?><details class="appointment-cancel"><summary>Cancelar este turno</summary><p>Se libera el horario y se conservan sus datos y servicios.</p><form method="post" action="<?= e(url('appointment-cancel',['id'=>$id]+($draftToken!==''?['draft'=>$draftToken]:[]))) ?>"><?= csrfField() ?><input type="hidden" name="version" value="<?= e($version) ?>"><?php foreach($context as $key=>$value): ?><input type="hidden" name="agenda[<?= e($key) ?>]" value="<?= e($value) ?>"><?php endforeach; ?><button class="button-secondary" type="submit">Confirmar cancelación</button></form></details><?php endif; ?>
<?php if(!empty($reminder)): ?>
<section class="form-card appointment-reminder" aria-labelledby="reminder-title">
    <h2 id="reminder-title">Recordatorio para la clienta</h2>
    <p class="reminder-preview"><?= e($reminder['text']) ?></p>
    <div class="reminder-actions">
        <?php if($reminder['email']!==''): ?>
        <form method="post" action="<?= e(url('appointment-edit',['id'=>$id])) ?>">
            <?= csrfField() ?><input type="hidden" name="intent" value="remind">
            <?php foreach($context as $key=>$value): ?><input type="hidden" name="agenda[<?= e($key) ?>]" value="<?= e($value) ?>"><?php endforeach; ?>
            <button class="button" type="submit">Enviar por correo</button>
        </form>
        <?php endif; ?>
        <?php if($reminder['links']): ?>
        <a class="button-secondary" href="<?= e($reminder['links']['whatsapp']) ?>" target="_blank" rel="noopener">Enviar por WhatsApp</a>
        <a class="button-secondary" href="<?= e($reminder['links']['sms']) ?>">Enviar por SMS</a>
        <?php endif; ?>
    </div>
    <p class="reminder-meta">
        <?php if($reminder['email']===''): ?>La clienta no tiene correo cargado. <?php endif; ?>
        <?php if(!$reminder['links']): ?>La clienta no tiene un teléfono válido para WhatsApp o SMS. <?php endif; ?>
        <?= $reminder['last'] ? 'Último correo enviado a '.e($reminder['last']['recipient']).' el '.e(date('d/m H:i',strtotime($reminder['last']['sent_at']))).'.' : 'Todavía no se envió ningún correo para este turno.' ?>
    </p>
</section>
<?php endif; ?>
<script src="/assets/appointment-form.js?v=1" defer></script>
