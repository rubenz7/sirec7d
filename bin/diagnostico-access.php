<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$options=getopt('', ['archivo:']);$file=$options['archivo']??'';
if (!$file || !is_file($file)) {fwrite(STDERR,"Uso: php bin/diagnostico-access.php --archivo=EXPORTACION_JSON\n");exit(1);}
$datos=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
if(!isset($datos['Pastores']) || !is_array($datos['Pastores']))throw new RuntimeException('Exportación inválida.');
$actuales=[];foreach($k->db->query('SELECT m.com,p.distrito FROM miembros m JOIN personas p ON p.id=m.persona_id') as $r)$actuales[mb_strtoupper(trim($r['com']))]=$r;
$reporte=['pastores'=>count($datos['Pastores']),'coincidencias'=>0,'solo_access'=>0,'sin_com'=>0,'com_duplicadas'=>0,'distrito_diferente'=>0,'distrito_fuera_1_17'=>0,'consecutivos_duplicados'=>0,'correos_duplicados'=>0];
$coms=[];$consecutivos=[];$correos=[];
foreach($datos['Pastores'] as $pastor){
 $com=mb_strtoupper(trim((string)($pastor['No_Pastor']??'')));
 if($com===''){$reporte['sin_com']++;continue;}
 $coms[$com]=($coms[$com]??0)+1;
 if(isset($actuales[$com])){$reporte['coincidencias']++;$d=(int)($pastor['Distrito']??0);if($d>=1&&$d<=17&&(int)$actuales[$com]['distrito']!==$d)$reporte['distrito_diferente']++;}else $reporte['solo_access']++;
 $d=(int)($pastor['Distrito']??0);if($d<1||$d>17)$reporte['distrito_fuera_1_17']++;
 $n=$pastor['consec']??null;if($n!==null&&trim((string)$n)!=='')$consecutivos[(string)$n]=($consecutivos[(string)$n]??0)+1;
 $correo=mb_strtolower(trim((string)($pastor['mail']??'')));if($correo!=='')$correos[$correo]=($correos[$correo]??0)+1;
}
foreach(['com_duplicadas'=>$coms,'consecutivos_duplicados'=>$consecutivos,'correos_duplicados'=>$correos] as $name=>$values)$reporte[$name]=count(array_filter($values,static fn($n)=>$n>1));
foreach(['Iglesias','ExperienciaPastoral','Distritos','Sectores','Categoria','Status'] as $table)$reporte[$table]=count($datos[$table]??[]);
echo json_encode($reporte,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
