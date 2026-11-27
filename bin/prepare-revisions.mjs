import fs from 'node:fs';
const root=new URL('../',import.meta.url);
for(const file of ['app/Registry.php','app/Events.php']){
 const path=new URL(file,root);let source=fs.readFileSync(path,'utf8');
 if(file.includes('Registry'))source=source.replaceAll("Upload::store($d['photo'], true)","Upload::store($d['photo'], true,'fotografias')").replaceAll('Upload::store($file, true)',"Upload::store($file, true,'fotografias')").replace("Upload::store($d['document'] ?? [])","Upload::store($d['document'] ?? [],false,($d['kind']??'')==='solicitud'?'documentos/solicitudes':'documentos/recomendaciones')").replace("Upload::store($d['receipt'])","Upload::store($d['receipt'],false,'comprobantes',4194304)");
 else source=source.replace('Upload::store($d[$f], true)',"Upload::store($d[$f], true,'identidad/logos')");
 fs.writeFileSync(path,source);
}
for(const file of ['public/index.php','bin/rehearsal-new.php','tests/upload-transparency.php','bin/check-logo-originals.php']){
 const path=new URL(file,root);let source=fs.readFileSync(path,'utf8');
 source=source.replaceAll("dirname(__DIR__).'/storage/uploads/'.$name",'\\Concilio\\Storage::path($name)').replaceAll("dirname(__DIR__).'/storage/uploads/'.$f->getFilename()",'\\Concilio\\Storage::path($f->getFilename())').replaceAll("dirname(__DIR__).'/storage/uploads/'.$stored",'\\Concilio\\Storage::path($stored)').replaceAll("dirname(__DIR__).'/storage/uploads/'.$settings[$field]",'\\Concilio\\Storage::path($settings[$field])');
 fs.writeFileSync(path,source);
}
console.log('Rutas de acceso a archivos centralizadas.');
