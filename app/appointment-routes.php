<?php
declare(strict_types=1);
// Authentication and CSRF are checked by the front controller.
require_once ROOT . '/app/reminders.php';
$deny = static function(int $status,string $message) use ($user,$page): never {
    http_response_code($status);
    render('message',compact('user','page','message')+['title'=>'Turnos']); exit;
};
if (!canEdit($user)) $deny(403,'Solo administración y recepción pueden modificar turnos.');
if (!in_array($method,['GET','POST'],true) || ($page==='appointment-cancel' && $method!=='POST')) $deny(405,'Método no permitido.');
$new=$page==='appointment-new';
$id=$new?null:filter_var(input($_GET,'id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$new && !$id) $deny(404,'Turno no encontrado.');
$record=$new?false:appointmentRecord($id);
if (!$new && !$record) $deny(404,'Turno no encontrado.');
$formData=$new?['client_id'=>'','employee_id'=>'','starts_at'=>date('Y-m-d').'T09:00','status'=>'pending','notes'=>'','services'=>[]]:[
    'client_id'=>(string)$record['client_id'],'employee_id'=>(string)$record['employee_id'],
    'starts_at'=>str_replace(' ','T',substr($record['starts_at'],0,16)), 'status'=>$record['status'],'notes'=>$record['notes']??'',
    'services'=>array_map('strval',array_column($record['services'],'service_id'))];
$version=$record?appointmentVersion($record):''; $errors=[];
$context=agendaContext($_GET);
$draftToken=input($_GET,'draft');
$draft=$draftToken!==''?appointmentDraft($draftToken):null;
if ($draftToken!=='' && (!$draft || $draft['id']!==$id)) $deny(410,'El borrador venció o no corresponde a este turno. Volvé a la agenda.');
if ($draft) { $formData=$draft['form']; $version=$draft['version']; $context=$draft['context']; }
if ($new && !$draft) {
    if (ctype_digit(input($_GET,'client')) && query('SELECT id FROM clients WHERE id=?',[input($_GET,'client')])->fetchColumn()) $formData['client_id']=input($_GET,'client');
    if (isset($context['date'])) $formData['starts_at']=$context['date'].'T09:00';
    // Desde la grilla de la agenda se puede llegar con una hora elegida (clic en un hueco libre).
    if (isset($context['date']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', input($_GET,'time'))) $formData['starts_at']=$context['date'].'T'.input($_GET,'time');
    if (isset($context['employee']) && query('SELECT e.id FROM employees e JOIN users u ON u.id=e.user_id WHERE e.id=? AND e.active=1 AND u.active=1',[$context['employee']])->fetchColumn()) $formData['employee_id']=$context['employee'];
}
if ($method==='POST') {
    $context=agendaContext(is_array($_POST['agenda']??null)?$_POST['agenda']:[]);
    // Recordatorio por correo: botón "Enviar recordatorio" del turno (no modifica el turno).
    if (input($_POST,'intent')==='remind') {
        if ($new || $page!=='appointment-edit') $deny(404,'Turno no encontrado.');
        try {
            $sentTo=sendAppointmentReminder((int)$id,(int)$user['id']);
            recordAudit((int)$user['id'],'appointments.remind','appointments',(int)$id,'success');
            flash('Recordatorio enviado por correo a '.$sentTo.'.');
        } catch (DomainException $e) {
            flash($e->getMessage());
        } catch (RuntimeException $e) {
            error_log('Bloome reminder error: '.$e->getMessage());
            flash('No se pudo enviar el correo en este momento. Probá de nuevo en unos minutos.');
        }
        redirect('appointment-edit',['id'=>$id]+$context);
    }
    if (input($_POST,'intent')==='new-client' && $page!=='appointment-cancel') {
        $draftForm=[];
        foreach(['client_id','employee_id','starts_at','status','notes'] as $field) $draftForm[$field]=input($_POST,$field);
        $draftForm['services']=is_array($_POST['services']??null)?array_values(array_filter($_POST['services'],'is_string')):[];
        if (strlen($draftForm['notes'])>20000 || count($draftForm['services'])>30) $deny(422,'El borrador excede el tamaño permitido.');
        foreach($draftForm as $field=>$value) if ($field!=='notes' && is_string($value) && strlen($value)>100) $deny(422,'El borrador contiene campos demasiado largos.');
        foreach($draftForm['services'] as $value) if (strlen($value)>20) $deny(422,'Servicio inválido.');
        foreach($_SESSION['appointment_drafts']??[] as $key=>$item) if ($item['created']<time()-3600) unset($_SESSION['appointment_drafts'][$key]);
        if (count($_SESSION['appointment_drafts']??[])>=10) $deny(422,'Hay demasiados borradores abiertos. Completá uno antes de continuar.');
        $token=bin2hex(random_bytes(16));
        $_SESSION['appointment_drafts'][$token]=['id'=>$id,'created'=>time(),'form'=>$draftForm,'version'=>input($_POST,'version'),'context'=>$context];
        redirect('client-new',['draft'=>$token]);
    }
    try {
        $savedId=saveAppointment((int)$user['id'],$id,$_POST,$page==='appointment-cancel');
        $saved=appointmentRecord($savedId);
        flash($page==='appointment-cancel'?'Turno cancelado. El historial se conserva.':'Turno guardado correctamente.');
        if ($draftToken!=='') unset($_SESSION['appointment_drafts'][$draftToken]);
        redirect('agenda',$context+['date'=>substr($saved['starts_at'],0,10)]);
    } catch(DomainException $e) {
        if (in_array($e->getCode(),[403,404],true) || $page==='appointment-cancel') $deny($e->getCode(),$e->getMessage());
        http_response_code($e->getCode()); $errors[]=$e->getMessage();
        foreach(['client_id','employee_id','starts_at','status','notes'] as $field) $formData[$field]=input($_POST,$field);
        $formData['services']=is_array($_POST['services']??null)?array_values(array_filter($_POST['services'],'is_string')):[];
        // A stale form must not silently acquire a new version and overwrite another edit.
        $version=input($_POST,'version');
    }
}
$clients=query('SELECT id,first_name,last_name,phone FROM clients ORDER BY last_name,first_name,id')->fetchAll();
$employees=query('SELECT e.id,u.name,(e.active AND u.active) AS active FROM employees e JOIN users u ON u.id=e.user_id WHERE (e.active=1 AND u.active=1) OR e.id=? ORDER BY u.name',[$record['employee_id']??0])->fetchAll();
$services=query('SELECT * FROM services ORDER BY name,id')->fetchAll();
$previous=$record?array_column($record['services'],null,'service_id'):[];
// Datos para el asistente del formulario: horarios, ausencias y turnos ocupados.
// Con esto el navegador muestra solo los horarios libres; el servidor vuelve a validar todo al guardar.
$plannerFrom=(new DateTimeImmutable('today'))->modify('-1 day')->format('Y-m-d');
$plannerUntil=(new DateTimeImmutable('today'))->modify('+120 days')->format('Y-m-d');
$plannerEmployees=[];
foreach(query('SELECT e.id,e.user_id,e.appointment_color FROM employees e JOIN users u ON u.id=e.user_id WHERE (e.active=1 AND u.active=1) OR e.id=?',[$record['employee_id']??0])->fetchAll() as $row) {
    $plannerEmployees[(string)$row['id']]=[
        'color'=>employeeColor($row['appointment_color']),
        'schedule'=>array_map(fn($d)=>['on'=>$d['is_working'],'start'=>substr($d['start_time'],0,5),'end'=>substr($d['end_time'],0,5),'breakStart'=>substr((string)$d['break_start'],0,5),'breakEnd'=>substr((string)$d['break_end'],0,5)],employeeSchedule((int)$row['user_id'])),
        'away'=>query('SELECT starts_at AS `from`,ends_at AS `until` FROM employee_vacations WHERE user_id=? AND ends_at>=?',[$row['user_id'],$plannerFrom])->fetchAll(),
    ];
}
$planner=[
    'business'=>array_map(fn($d)=>['on'=>$d['is_open'],'start'=>substr($d['start_time'],0,5),'end'=>substr($d['end_time'],0,5)],businessSchedule()),
    'holidays'=>array_column(query('SELECT holiday_date FROM holidays WHERE holiday_date BETWEEN ? AND ?',[$plannerFrom,$plannerUntil])->fetchAll(),'holiday_date'),
    'employees'=>$plannerEmployees,
    'busy'=>query("SELECT employee_id AS e,DATE_FORMAT(starts_at,'%Y-%m-%d') AS d,DATE_FORMAT(starts_at,'%H:%i') AS s,DATE_FORMAT(ends_at,'%H:%i') AS f FROM appointments WHERE status<>'cancelled' AND id<>? AND starts_at BETWEEN ? AND ?",[$id??0,$plannerFrom.' 00:00:00',$plannerUntil.' 23:59:59'])->fetchAll(),
];
$serviceCategories=array_column(query('SELECT id,name FROM service_categories')->fetchAll(),'name','id');
// Recordatorio: solo para turnos pendientes o confirmados que todavía no pasaron.
$reminder=null;
if ($record && in_array($record['status'],['pending','confirmed'],true) && strtotime($record['starts_at'])>time()) {
    $reminderRow=reminderAppointment((int)$id);
    $reminderEmail=trim((string)$reminderRow['email']);
    $reminder=['email'=>filter_var($reminderEmail,FILTER_VALIDATE_EMAIL)?$reminderEmail:'','links'=>reminderLinks($reminderRow),'text'=>reminderText($reminderRow),'last'=>lastReminder((int)$id)];
}
render('appointment-form',compact('user','page','id','new','formData','version','errors','clients','employees','services','previous','record','context','draftToken','planner','serviceCategories','reminder')+['title'=>$new?'Nuevo turno':'Editar turno']);
exit;
