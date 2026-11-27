<?php
use Concilio\{Auth,Kernel,PrintLayouts,BadgeLayouts,MemberDocuments,AccountAdministration,Refinements,Storage,PaymentReceipt};
$secret=$ordinary;$secret['tipo_administrador']='secretaria';$treasury=$ordinary;$treasury['tipo_administrador']='tesoreria';$general=$ordinary;$general['tipo_administrador']='administrador';
check(Auth::can($secret,'secretariat')&&!Auth::can($secret,'treasury'),'Secretaría sólo valida su propia área aunque tenga capacidades antiguas');
check(Auth::can($treasury,'treasury')&&!Auth::can($treasury,'secretariat'),'Tesorería sólo valida su propia área');
check(!Auth::can($general,'treasury')&&!Auth::can($general,'secretariat'),'Administrador general no puede simular validaciones');
rejects(fn()=>$ledger->review($general,$opReg,['area'=>'treasury','approved'=>1]),'Servidor impide validación con tipo de administrador incorrecto',403);
$reg->status($u,$opReg,'in_progress');check((new Refinements($k))->state($reg->accessible($u,$opReg))==='in_progress','Volver a enviar el estado En proceso conserva el estado derivado');
$f=$root.'/storage/oct30-'.bin2hex(random_bytes(6)).'.png';$im=imagecreatetruecolor(3,3);imagepng($im,$f);imagedestroy($im);$GLOBALS['sirecUploadFixture']=$f;$upload=['tmp_name'=>$f,'name'=>'documento prueba.png','size'=>filesize($f),'error'=>0];$stored=[];
try{
 $docs=new MemberDocuments($runtime);$runtime->tx(fn()=>$docs->batch($u,$opMember,['member_document_0'=>$upload,'member_document_title_0'=>'Certificado de ejemplo']));$d=$k->one('SELECT * FROM documentos_miembro WHERE miembro_id=? AND fecha_eliminacion IS NULL',[$opMember]);$stored[]=$d['filename'];
 check($d['nombre']==='Certificado de ejemplo'&&is_file(Storage::path($d['filename'])),'Documentos de miembro guardan título, original y archivo privado');
 $scoped=$secret;$scoped['district']=2;rejects(fn()=>$docs->member($scoped,$opMember),'Documentos de miembro respetan el distrito',403);
 $docs->remove($u,$opMember,(int)$d['id']);check($k->one('SELECT fecha_eliminacion FROM documentos_miembro WHERE id=?',[$d['id']])['fecha_eliminacion']!==null,'Retirar documento de miembro conserva auditoría');
 $reg->document($u,$opReg,['kind'=>'documento_extra','document'=>$upload]);$d=$k->one('SELECT * FROM registration_documents WHERE registration_id=? AND fecha_eliminacion IS NULL',[$opReg]);$stored[]=$d['filename'];$reg->documentApprove($u,$opReg,(int)$d['id']);
 rejects(fn()=>(new Refinements($runtime))->documentRemove($secret,$opReg,(int)$d['id']),'Documento validado no puede eliminarse por un administrador',403);
 (new Refinements($runtime))->documentRemove($u,$opReg,(int)$d['id']);check($k->one('SELECT fecha_eliminacion FROM registration_documents WHERE id=?',[$d['id']])['fecha_eliminacion']!==null,'Superadministrador puede retirar un documento validado');
 $layouts=[];foreach(PrintLayouts::RECEIPTS as$slot=>$label){$layout=PrintLayouts::defaults($slot);$layout['items'][]=array_replace($layout['items'][0],['id'=>'marca_personalizada','text'=>'SIREC PRUEBA PERSONALIZADA','x'=>5,'y'=>98,'w'=>90,'h'=>2,'background'=>'transparent','color'=>'#142134']);$layouts[$slot]=BadgeLayouts::validate(Kernel::json($layout),[],PrintLayouts::fields());}
 $settings=$events->edition($opEd)['settings'];$settings=array_replace($settings,$layouts);$settings['badge_layout_staff']=BadgeLayouts::layout([],'badge_layout_staff');$k->run('UPDATE editions SET settings=? WHERE id=?',[Kernel::json($settings),$opEd]);
 foreach(PrintLayouts::RECEIPTS as$slot=>$label){$context=PrintLayouts::preview($runtime,$u,$opEd,$slot,$opReg);$pdf=PrintLayouts::pdf($settings[$slot],$context);check(str_starts_with($pdf,'%PDF-')&&preg_match_all('/\/Type \/Page\b/',$pdf)===1,'Diseño personalizado genera una página PDF: '.$label);}
 check(str_starts_with(PaymentReceipt::download($runtime,$u,$opReg,$replacement),'%PDF-'),'Recibo descargable usa el diseño guardado');
 check(str_starts_with(PaymentReceipt::download($runtime,$u,$opReg,$replacement,true),'%PDF-'),'Comprobante de efectivo usa su diseño independiente');
 $ctx=PrintLayouts::preview($runtime,$u,$opEd,'badge_layout_staff',$staffReg);check($ctx['values']['grado']==='Personal'&&$ctx['values']['com']===$reg->accessible($u,$staffReg)['com'],'Gafete de personal tiene contexto y clave propios');
 $wrong=$settings['receipt_payment'];$wrong['items'][1]['image']='no_autorizada.png';rejects(fn()=>BadgeLayouts::validate(Kernel::json($wrong),[],PrintLayouts::fields()),'Recibos rechazan imágenes ajenas a la edición');
}finally{unset($GLOBALS['sirecUploadFixture']);if(is_file($f))unlink($f);foreach($stored as$file)if(is_file(Storage::path($file)))unlink(Storage::path($file));}
$k->run("INSERT INTO accounts(username,password_hash,role,capabilities) VALUES(?,?,'admin','[]')",['eliminar-oct30',password_hash('Prueba-sin-uso-2026!',PASSWORD_DEFAULT)]);$removeAccount=$k->id();$service=new AccountAdministration($runtime);
rejects(fn()=>$service->remove($secret,$removeAccount),'Sólo superadministrador elimina cuentas',403);
rejects(fn()=>$service->remove($u,(int)$u['id']),'No se elimina la cuenta propia');
$service->remove($u,$removeAccount);$removed=$k->one('SELECT * FROM accounts WHERE id=?',[$removeAccount]);check(!$removed['active']&&$removed['fecha_eliminacion']!==null&&$removed['session_version']>0,'Eliminar cuenta revoca acceso y conserva trazabilidad');
rejects(fn()=>(new Auth($runtime))->save($secret,['id'=>$removeAccount,'username'=>'invalido','role'=>'admin']),'Administrador no puede editar usuarios mediante petición directa',403);
