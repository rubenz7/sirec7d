<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$options=getopt('', ['output:']);$output=$options['output']??'';$root=dirname(__DIR__);
if(!$output||file_exists($output)||!is_dir(dirname($output)))throw new RuntimeException('Indica un archivo ZIP nuevo en un directorio existente.');
$parent=realpath(dirname($output));$web=realpath(dirname($root));
if(str_starts_with(strtolower(str_replace('\\','/',$parent)).'/',strtolower(str_replace('\\','/',$web)).'/'))throw new RuntimeException('El respaldo debe quedar fuera de la raíz web.');
$zip=new ZipArchive();if($zip->open($output,ZipArchive::CREATE)!==true)throw new RuntimeException('No se pudo crear el ZIP.');
$zip->addFile($root.'/config/local.php','local.php');$count=0;
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/storage/uploads',FilesystemIterator::SKIP_DOTS))as$file){if(!$file->isFile())continue;$relative=substr($file->getPathname(),strlen($root.'/storage/') );$zip->addFile($file->getPathname(),str_replace('\\','/',$relative));$count++;}
if(!$zip->close())throw new RuntimeException('No se pudo finalizar el respaldo.');
echo json_encode(['zip'=>$output,'files'=>$count,'sha256'=>hash_file('sha256',$output)],JSON_UNESCAPED_SLASHES).PHP_EOL;
