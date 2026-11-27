<?php
use Concilio\{WebAccess,View,Controller};
$currentEdition = $events->current();
check((int)$currentEdition['id'] === $se, 'Edición en curso se obtiene por fecha local y excluye otras ediciones');
$futureDay=date('Y-m-d',time()+86400*40);
$futureEdition=$events->save($u,['title'=>'Concilio futuro','kind'=>'ordinario','starts_on'=>$futureDay,'ends_on'=>$futureDay,'registration_start'=>$futureDay.'T00:00','registration_end'=>$futureDay.'T23:59','cost'=>'0','max_payments'=>1]);
check((int)$events->current()['id']===$se,'Crear una edición futura no cambia el acceso de los conciliares');
rejects(fn()=>$events->requireCurrent($su[0],$futureEdition),'Conciliar no accede a elecciones de una edición futura',403);
$events->requireCurrent($u,$futureEdition);
check(true,'Administración conserva acceso a otras ediciones');
$getBefore=$_GET;$_GET=['page'=>'portal','edition'=>$futureEdition];ob_start();(new View(new Controller($runtime),$su[0]))->render('portal');$personalHtml=ob_get_clean();$_GET=$getBefore;
check(str_contains($personalHtml,'data-edition="'.$se.'"')&&!str_contains($personalHtml,'aria-label="Edición"'),'Portal personal ignora una edición ajena en la URL y no ofrece selector');
check(str_contains($personalHtml,'data-no-pagination'),'Historial corto del conciliar no agrega total ni paginación');
check(WebAccess::url(['HTTP_HOST'=>'eventos.example.invalid','HTTPS'=>'on'])==='https://eventos.example.invalid/concilioapp/www/','Acceso web usa el dominio institucional sin duplicar el cliente');
rejects(fn()=>WebAccess::url(['HTTP_HOST'=>'invalid/host']),'QR rechaza un encabezado de servidor inválido');
$qr=WebAccess::qr('https://eventos.example.invalid/concilioapp/www/');
check(str_starts_with($qr,"\x89PNG\r\n\x1a\n"),'QR de acceso se genera como PNG válido');
