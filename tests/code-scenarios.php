<?php
use Concilio\EmailCode;
$contactPerson=(int)$reg->accessible($u,$sr[1])['person_id'];
$contactEmail='codigo-prueba@example.invalid';
$k->run('UPDATE persons SET email=?,correo_provisional=0 WHERE id=?',[$contactEmail,$contactPerson]);
$k->run('UPDATE accounts SET must_reset=1 WHERE id=?',[$su[1]['id']]);
$account=$k->one('SELECT * FROM accounts WHERE id=?',[$su[1]['id']]);
$authRuntime=new Concilio\Auth($runtime);
$testPass='Acceso-de-prueba-2026!';$k->run('UPDATE accounts SET password_hash=? WHERE id=?',[password_hash($testPass,PASSWORD_DEFAULT),$account['id']]);
$_SESSION=[];$_SERVER['REMOTE_ADDR']='192.0.2.176';
$loginByEmail=$authRuntime->login($contactEmail,$testPass);
check((int)($loginByEmail['id']??0)===(int)$account['id']&&(int)($_SESSION['uid']??0)===(int)$account['id'],'Correo y contraseña autentican la misma cuenta personal que la clave COM');

check((int)$authRuntime->resolve('PANTALLA-1')['id']===(int)$account['id']&&(int)$authRuntime->resolve($contactEmail)['id']===(int)$account['id'],'Se puede identificar a un conciliar por COM o correo único');
$dupePerson=(int)$reg->accessible($u,$sr[2])['person_id'];$dupeEmail=$k->one('SELECT email FROM persons WHERE id=?',[$dupePerson])['email'];
$k->run('UPDATE persons SET email=? WHERE id=?',[$contactEmail,$dupePerson]);
check($authRuntime->resolve($contactEmail)===null,'Correo compartido entre cuentas no identifica a una persona de forma ambigua');
$k->run('UPDATE persons SET email=? WHERE id=?',[$dupeEmail,$dupePerson]);
$_SESSION=[];$_SERVER['REMOTE_ADDR']='192.0.2.177';
$fixture=tempnam(sys_get_temp_dir(),'sirec-smtp-');$pipes=[];
$mock=proc_open([PHP_BINARY,__DIR__.'/smtp-fixture.php',$fixture],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);
$port=(int)trim(fgets($pipes[1]));
$settings=$events->edition($se)['settings'];$originalSettings=$settings;$settings['smtp_host']='127.0.0.1';$settings['smtp_port']=$port;$settings['smtp_from']='sirec@example.invalid';$settings['smtp_user']='';$settings['smtp_encryption']='';
$k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($settings),$se]);
try {
 (new EmailCode($runtime))->request($contactEmail);
 $wire=json_decode(trim((string)file_get_contents($fixture)),true);
 check(is_string($wire)&&preg_match('/Tu c[oó]digo de acceso es: ([0-9]{6})/u',$wire,$match)===1,'Código de seis dígitos llega a un servidor SMTP de prueba local');
 $smtpTest=new Concilio\SmtpTest($runtime);
 rejects(fn()=>$smtpTest->send($account,$se,'destino@example.invalid'),'Prueba SMTP reservada a superadministración',403);
 rejects(fn()=>$smtpTest->send($u,$se,'correo inválido'),'Prueba SMTP valida el destinatario');
 $settings['smtp_host']='smtp.hostinger.com';$settings['smtp_port']=465;$settings['smtp_encryption']='tls';
 $k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($settings),$se]);
 rejects(fn()=>$smtpTest->send($u,$se,'destino@example.invalid'),'Rechaza STARTTLS en puerto 465 de Hostinger antes de conectar',422);
 $settings['smtp_host']='127.0.0.1';$settings['smtp_port']=$port;$settings['smtp_encryption']='';
 $k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($settings),$se]);
 $smtpTest->send($u,$se,'destino@example.invalid');
 $messages=file($fixture, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
 check(count($messages) >= 2 && str_contains((string)json_decode(end($messages),true),'SIREC 7D'),'Prueba SMTP envía el mensaje al servidor local configurado');
 $code=$match[1];$nonce=$_SESSION['otp_challenge'];$stored=$k->one('SELECT * FROM codigos_acceso WHERE huella_sesion=?',[hash('sha256',$nonce)]);
 check($stored&&!str_contains(Concilio\Kernel::json($stored),$code),'Código sólo se conserva como huella, no como texto legible');
 (new EmailCode($runtime))->verify($code);
 $logged=$authRuntime->current();
 check((int)$logged['id']===(int)$account['id']&&!$logged['must_reset']&&(bool)$k->one('SELECT must_reset FROM accounts WHERE id=?',[$account['id']])['must_reset'],'Código abre sesión personal sin modificar la contraseña temporal guardada');
 $savedGet=$_GET;$_GET=['page'=>'registration','id'=>$sr[1],'edition'=>$se];ob_start();(new Concilio\View(new Concilio\Controller($runtime),$logged))->render('registration');$recordHtml=ob_get_clean();
 check(!str_contains($recordHtml,'Imprimir acreditación'),'Conciliar no ve impresión de acreditación cuando ajustes la ocultan');
 $_GET=['page'=>'badge','id'=>$sr[1],'edition'=>$se];
 rejects(fn()=>(new Concilio\View(new Concilio\Controller($runtime),$logged))->render('badge'),'No se accede por URL a una acreditación oculta',403);
 $settings['participant_print_badge']=true;$k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($settings),$se]);
 $_GET=['page'=>'registration','id'=>$sr[1],'edition'=>$se];ob_start();(new Concilio\View(new Concilio\Controller($runtime),$logged))->render('registration');$recordHtml=ob_get_clean();
 check(str_contains($recordHtml,'Imprimir acreditación'),'Ajustes habilitan la impresión de acreditación al conciliar');
 unset($settings['participant_print_badge']);$k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($settings),$se]);$_GET=$savedGet;

 $_SESSION['otp_challenge']=$nonce;
 rejects(fn()=>(new EmailCode($runtime))->verify($code),'Código ya utilizado no puede reutilizarse',403);
 $codeElection=$elect->create($u,$se,['position_id'=>$pos,'method'=>'majority']);
 $elect->candidate($u,$codeElection,['member_id'=>$sm[1],'bio'=>'Candidata de prueba']);
 $elect->rules($u,$codeElection,$rules);
 $candidateId=(int)$k->one('SELECT id FROM candidates WHERE election_id=?',[$codeElection])['id'];
 $codeRound=$elect->open($u,$codeElection,[$candidateId]);
 $receipt=(new Concilio\Controller($runtime))->action('vote',$logged,['round_id'=>$codeRound,'kind'=>'valid','choices'=>[$candidateId],'request_key'=>'code-vote-test-0000001']);
 check(!empty($receipt['receipt'])&&(int)$k->one('SELECT COUNT(*) n FROM ballots WHERE round_id=?',[$codeRound])['n']===1,'Cuenta autenticada por código puede votar una vez en el padrón congelado');
 $elect->close($u,$codeRound);
 $k->run('UPDATE persons SET email=? WHERE id=?',['cambiado@example.invalid',$contactPerson]);
 check($authRuntime->current()===null,'Cambiar el correo revoca la sesión autenticada mediante código');
 $k->run('UPDATE persons SET email=? WHERE id=?',[$contactEmail,$contactPerson]);
 $captured='';$service=new EmailCode($runtime,function($to,$value)use(&$captured){$captured=$value;});
 $_SESSION=[];$service->request($contactEmail);$wrong=$captured==='000000'?'000001':'000000';
 for($n=0;$n<5;$n++)rejects(fn()=>$service->verify($wrong),'Código incorrecto es rechazado',403);
 rejects(fn()=>$service->verify($captured),'Cinco intentos incorrectos bloquean el código correcto',403);
 $_SESSION=[];$service->request($contactEmail);$raceNonce=$_SESSION['otp_challenge'];
 $racing=workers([['task'=>'code_verify','user'=>$account['id'],'nonce'=>$raceNonce,'code'=>$captured],['task'=>'code_verify','user'=>$account['id'],'nonce'=>$raceNonce,'code'=>$captured]]);
 check(count(array_filter($racing,fn($x)=>$x['success']))===1,'Dos usos simultáneos del código producen una sola sesión');
 $_SESSION=[];$service->request($contactEmail);$expired=$_SESSION['otp_challenge'];$k->run('UPDATE codigos_acceso SET vence_el=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE huella_sesion=?',[hash('sha256',$expired)]);
 rejects(fn()=>$service->verify($captured),'Código vencido no abre sesión',403);
 $settings['smtp_port']=1;$k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($settings),$se]);
 rejects(fn()=>$smtpTest->send($u,$se,'destino@example.invalid'),'Prueba SMTP informa cuando el servidor no está disponible',422);
 $stallPipes=[];$stall=proc_open([PHP_BINARY,__DIR__.'/smtp-stall.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$stallPipes);fclose($stallPipes[0]);
 try {
  $settings['smtp_port']=(int)trim(fgets($stallPipes[1]));$k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($settings),$se]);
  $start=microtime(true);rejects(fn()=>$smtpTest->send($u,$se,'destino@example.invalid'),'Servidor SMTP que no responde produce un error',422);
  check(microtime(true)-$start<12,'La espera SMTP queda limitada ante un servidor que no responde');
 } finally { fclose($stallPipes[1]);fclose($stallPipes[2]);proc_close($stall); }
} finally {
 $k->run('UPDATE editions SET settings=? WHERE id=?',[Concilio\Kernel::json($originalSettings),$se]);
 fclose($pipes[1]);fclose($pipes[2]);proc_close($mock);@unlink($fixture);unset($_SESSION['otp_challenge']);
}
