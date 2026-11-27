<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$options=getopt('', ['csv:','base:','count:']);
$csv=fopen($options['csv']??'','r');if(!$csv)throw new RuntimeException('Indica --csv con los accesos privados.');
$base=$options['base']??'http://localhost/concilio/public/index.php';
$headers=fgetcsv($csv,0,',','"','');$userColumn=array_search('COM / usuario',$headers,true);$passwordColumn=array_search('Contraseña temporal',$headers,true);if($passwordColumn===false)$passwordColumn=array_search('Contraseña de pruebas',$headers,true);
if($userColumn===false||$passwordColumn===false)throw new RuntimeException('No se reconocieron las columnas de acceso.');$expected=(int)($options['count']??25);$verified=0;
function callApi(CurlHandle $curl,string $url,?array $data=null):array{
 curl_setopt_array($curl,[CURLOPT_URL=>$url,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_POST=>$data!==null]);
 if($data!==null)curl_setopt($curl,CURLOPT_POSTFIELDS,http_build_query($data));
 $body=curl_exec($curl);if($body===false)throw new RuntimeException('No se pudo conectar con la API.');
 $parsed=json_decode($body,true);if(!is_array($parsed))throw new RuntimeException('La API no devolvió JSON.');
 return [curl_getinfo($curl,CURLINFO_HTTP_CODE),$parsed];
}
while(($row=fgetcsv($csv,0,',','"',''))!==false){
 $curl=curl_init();curl_setopt($curl,CURLOPT_COOKIEFILE,'');
 try{
  [$code,$s]=callApi($curl,$base.'?api=session');
  [$code,$login]=callApi($curl,$base.'?api=login',['action'=>'login','username'=>$row[$userColumn],'password'=>$row[$passwordColumn],'csrf'=>$s['csrf']]);
  if($code!==200)throw new RuntimeException('Falló un acceso del lote de pruebas.');
  [$code,$s]=callApi($curl,$base.'?api=session');
  if($code!==200||$s['user']['username']!==$row[$userColumn]||$s['user']['role']!=='user'||!$s['user']['must_reset'])throw new RuntimeException('La sesión individual no conserva sus restricciones.');
  [$code,$v]=callApi($curl,$base.'?api=vote',['action'=>'vote','round_id'=>0,'csrf'=>$s['csrf']]);
  if($code!==403||!str_contains($v['error']??'','Cambia tu contraseña'))throw new RuntimeException('Un acceso temporal no debe poder emitir votos.');
  [$code]=callApi($curl,$base.'?api=logout',['action'=>'logout','csrf'=>$s['csrf']]);
  if($code!==200)throw new RuntimeException('No se pudo cerrar la sesión de prueba.');
  $verified++;
 }finally{curl_close($curl);}
}
fclose($csv);if($verified!==$expected)throw new RuntimeException('La cantidad de accesos no coincide con la esperada.');
echo "PASS $verified accesos HTTP individuales: sesión de usuario, cambio obligatorio y bloqueo previo del voto. No se cambiaron contraseñas ni se emitieron votos.\n";
