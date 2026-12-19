<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/app/reminders.php';
$database='bloome_test_reminders_'.bin2hex(random_bytes(5));
$host=getenv('DB_HOST')?:'127.0.0.1'; $port=getenv('DB_PORT')?:'3306'; $password=getenv('MYSQL_ROOT_PASSWORD')?:'';
$root=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",'root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$checks=0; $server=null; $webPort=random_int(28001,31000); $cookies=[]; $mailLog=sys_get_temp_dir().'/bloome-mail-'.bin2hex(random_bytes(4)).'.txt';
function rmCheck(bool $ok,string $label): void { global $checks; if(!$ok) throw new RuntimeException($label); $checks++; echo "OK: $label\n"; }
function rmReject(callable $fn,int $code,string $label): void { try { $fn(); } catch(DomainException $e) { rmCheck($e->getCode()===$code,$label); return; } throw new RuntimeException('Se aceptó: '.$label); }
function rmRequest(string $query,?array $data=null): array {
    global $webPort,$cookies;
    $ctx=stream_context_create(['http'=>['method'=>$data===null?'GET':'POST','header'=>"Content-Type: application/x-www-form-urlencoded\r\nCookie: ".implode('; ',$cookies),'content'=>$data===null?'':http_build_query($data),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
    $body=file_get_contents("http://127.0.0.1:$webPort/?$query",false,$ctx);
    $headers=http_get_last_response_headers(); preg_match('/\s(\d{3})\s/',$headers[0],$m);
    foreach($headers as $header) if(preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i',$header,$cookie)) $cookies[$cookie[1]]=$cookie[1].'='.$cookie[2];
    $location=''; foreach($headers as $header) if(str_starts_with($header,'Location: ')) $location=substr($header,10);
    return [(int)$m[1],$body,$location];
}
function rmToken(string $body): string { preg_match('/name="csrf" value="([a-f0-9]+)"/',$body,$m); return $m[1]??''; }
try {
    $root->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    putenv('DB_DATABASE='.$database); putenv('DB_USERNAME=root'); putenv('DB_PASSWORD='.$password);
    foreach(explode(';',file_get_contents(ROOT.'/database/schema.sql')) as $sql) if(trim($sql)!=='') db()->exec($sql);
    $loginPassword=bin2hex(random_bytes(16)); $hash=password_hash($loginPassword,PASSWORD_DEFAULT);
    foreach([[1,'Ana Admin','admin'],[2,'Paula Profesional','professional']] as [$uid,$name,$role]) query('INSERT INTO users(id,name,email,password_hash,role) VALUES (?,?,?,?,?)',[$uid,$name,$role.'@example.test',$hash,$role]);
    query('INSERT INTO employees(id,user_id) VALUES (501,1),(502,2)');
    query("INSERT INTO clients(id,first_name,last_name,email,phone) VALUES (1,'María','Pérez','maria@example.test','11 2345-6789'),(2,'Sin','Correo',NULL,'abc')");
    query("INSERT INTO services(id,name,duration_minutes,price) VALUES (1,'Limpieza facial',60,100),(2,'Masaje',30,200)");
    $tomorrow=(new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    $insert=function(int $id,int $client,string $start,string $status) { query('INSERT INTO appointments(id,client_id,employee_id,starts_at,ends_at,status) VALUES (?,?,502,?,DATE_ADD(?,INTERVAL 1 HOUR),?)',[$id,$client,$start,$start,$status]); query('INSERT INTO appointment_services(appointment_id,service_id,price,duration_minutes) VALUES (?,1,100,60),(?,2,200,30)',[$id,$id]); };
    $insert(10,1,"$tomorrow 15:30:00",'confirmed');
    $insert(11,2,"$tomorrow 16:30:00",'pending');
    $insert(12,1,"$tomorrow 17:30:00",'cancelled');
    $insert(13,1,'2020-01-10 10:00:00','pending');
    $insert(14,1,"$tomorrow 18:30:00",'pending');

    // Formato del teléfono para WhatsApp y SMS.
    rmCheck(reminderPhone('11 2345-6789')==='5491123456789','Celular de Buenos Aires sin prefijo pasa a 549');
    rmCheck(reminderPhone('+54 9 11 2345-6789')==='5491123456789','Número internacional queda igual');
    rmCheck(reminderPhone('011 2345-6789')==='5491123456789','Se quita el 0 inicial');
    rmCheck(reminderPhone('abc')==='' && reminderPhone(null)==='' && reminderPhone('123')==='','Un teléfono inválido no genera enlaces');

    // Texto y enlaces.
    $row=reminderAppointment(10);
    $text=reminderText($row);
    rmCheck(str_contains($text,'Hola María') && str_contains($text,'15:30') && str_contains($text,'Paula Profesional'),'El texto tiene nombre, hora y profesional');
    rmCheck(str_contains($text,'Limpieza facial, Masaje'),'El texto incluye los servicios');
    rmCheck(str_contains($text,(new DateTimeImmutable('tomorrow'))->format('d/m')),'El texto incluye la fecha');
    $links=reminderLinks($row);
    rmCheck(str_starts_with($links['whatsapp'],'https://wa.me/5491123456789?text=Hola%20Mar'),'Enlace de WhatsApp con el mensaje escrito');
    rmCheck(str_starts_with($links['sms'],'sms:+5491123456789?body='),'Enlace de SMS con el mensaje escrito');
    rmCheck(reminderLinks(reminderAppointment(11))===[],'Sin teléfono válido no hay enlaces');

    // Envío por correo con un transporte de prueba (no sale ningún correo real).
    $sent=[]; $GLOBALS['bloomeMailTransport']=function(string $to,string $subject,string $text) use (&$sent) { $sent[]=compact('to','subject','text'); };
    rmCheck(pendingReminders($tomorrow)===[10,14],'El script diario toma solo turnos activos de mañana con correo');
    rmCheck(sendAppointmentReminder(10,1)==='maria@example.test','Se envía el recordatorio a la clienta');
    rmCheck(count($sent)===1 && $sent[0]['to']==='maria@example.test' && str_contains($sent[0]['subject'],'Recordatorio') && $sent[0]['text']===$text,'El correo tiene destinatario, asunto y texto');
    rmCheck(lastReminder(10)['recipient']==='maria@example.test','El envío queda registrado');
    rmCheck(pendingReminders($tomorrow)===[14],'Un turno ya recordado no se vuelve a mandar');
    rmReject(fn()=>sendAppointmentReminder(10,1),429,'No se manda dos veces seguidas');
    rmReject(fn()=>sendAppointmentReminder(11,1),422,'Sin correo no se envía');
    rmReject(fn()=>sendAppointmentReminder(12,1),422,'Un turno cancelado no recibe recordatorio');
    rmReject(fn()=>sendAppointmentReminder(13,1),422,'Un turno pasado no recibe recordatorio');
    rmReject(fn()=>sendAppointmentReminder(999,1),404,'Un turno inexistente da 404');
    $GLOBALS['bloomeMailTransport']=function() { throw new RuntimeException('SMTP caído'); };
    try { sendAppointmentReminder(14,1); rmCheck(false,'Debió fallar'); } catch(RuntimeException $e) { rmCheck(!$e instanceof DomainException,'Si el correo falla, se informa el error'); }
    rmCheck(lastReminder(14)===null,'Si el correo falla, no queda un registro falso');
    unset($GLOBALS['bloomeMailTransport']);

    // Script diario.
    putenv('BLOOME_MAIL_LOG='.$mailLog);
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(ROOT.'/bin/recordatorios.php').' --fecha='.$tomorrow.' 2>&1',$out,$code);
    rmCheck($code===0 && str_contains(implode("\n",$out),'1 enviados, 0 con error'),'El script diario manda los pendientes');
    rmCheck(str_contains((string)@file_get_contents($mailLog),'Para: maria@example.test'),'El script usa el envío configurado');
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(ROOT.'/bin/recordatorios.php').' --fecha='.$tomorrow.' 2>&1',$out2,$code2);
    rmCheck($code2===0 && str_contains(implode("\n",$out2),'0 enviados, 0 con error'),'Correr el script dos veces no duplica correos');
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(ROOT.'/bin/recordatorios.php').' --fecha=mañana 2>&1',$out3,$code3);
    rmCheck($code3===2,'El script rechaza una fecha inválida');

    // Pantalla del turno por HTTP.
    query('DELETE FROM appointment_reminders');
    $server=proc_open([PHP_BINARY,'-S',"127.0.0.1:$webPort",'-t',ROOT.'/public',ROOT.'/public/router.php'],[0=>['pipe','r'],1=>['file','php://temp','w'],2=>['file','php://temp','w']],$pipes,ROOT);
    for($i=0;$i<50 && !@fsockopen('127.0.0.1',$webPort);$i++) usleep(100000);
    [, $body]=rmRequest('page=login'); rmRequest('page=login',['csrf'=>rmToken($body),'email'=>'admin@example.test','password'=>$loginPassword]);
    [$status,$body]=rmRequest('page=appointment-edit&id=10');
    rmCheck($status===200 && str_contains($body,'Recordatorio para la clienta') && str_contains($body,'Enviar por correo'),'El turno muestra el panel de recordatorio');
    rmCheck(str_contains($body,'https://wa.me/5491123456789?text=') && str_contains($body,'sms:+5491123456789'),'El panel tiene los enlaces de WhatsApp y SMS');
    [$status]=rmRequest('page=appointment-edit&id=10',['intent'=>'remind']);
    rmCheck($status===419,'Sin token CSRF no se envía');
    [$status,,$location]=rmRequest('page=appointment-edit&id=10',['csrf'=>rmToken($body),'intent'=>'remind','agenda'=>['mode'=>'week']]);
    rmCheck($status===303 && str_contains($location,'page=appointment-edit') && str_contains($location,'id=10') && str_contains($location,'mode=week'),'Después de enviar vuelve al turno (POST/Redirect/GET)');
    [, $body]=rmRequest('page=appointment-edit&id=10');
    rmCheck(str_contains($body,'Recordatorio enviado por correo a maria@example.test') && str_contains($body,'Último correo enviado'),'Se informa el envío y la fecha');
    rmCheck(query("SELECT COUNT(*) FROM audit_logs WHERE action='appointments.remind'")->fetchColumn()==1,'El envío queda en la auditoría');
    [, $body]=rmRequest('page=appointment-edit&id=12');
    rmCheck(!str_contains($body,'Recordatorio para la clienta'),'Un turno cancelado no muestra el panel');
    [, $body]=rmRequest('page=appointment-edit&id=11');
    rmCheck(str_contains($body,'no tiene correo cargado') && !str_contains($body,'Enviar por correo') && !str_contains($body,'wa.me'),'Sin correo ni teléfono se explica qué falta');
    echo "$checks pruebas de recordatorios aprobadas.\n";
} finally {
    if(is_resource($server)) { proc_terminate($server); proc_close($server); }
    @unlink($mailLog);
    if(preg_match('/^bloome_test_reminders_[a-f0-9]{10}$/D',$database)) $root->exec("DROP DATABASE IF EXISTS `$database`");
}
