import fs from 'node:fs';
const root=new URL('../',import.meta.url);
const path=new URL('app/View.php',root);
let source=fs.readFileSync(path,'utf8');
function replaceMethod(name,next,body){const start=source.indexOf('    private function '+name+'('),end=source.indexOf('    private function '+next+'(',start);if(start<0||end<0)throw Error(name);source=source.slice(0,start)+body+source.slice(end);}
replaceMethod('reports','completeReports',"    private function reports(): void\n    {\n        $this->completeReports();\n    }\n");
replaceMethod('staffForm','seatConfigForm','');
replaceMethod('home','login',"    private function home(): void\n    {\n        $this->login('login');\n    }\n");
replaceMethod('seatMap','referenceSeatMap',"    private function seatMap(?array $r = null): void\n    {\n        $this->referenceSeatMap($r);\n    }\n");
source=source.replace("$paid = $this->k->one(\"SELECT COALESCE(SUM(amount_cents),0) paid,COUNT(*) n FROM payments WHERE registration_id=? AND status='confirmed'\", [$r['id']]);", "$paid = ['paid'=>$r['paid_total'],'n'=>$r['paid_count']];");
source=source.replace("SELECT CASE WHEN r.country<>'MX' THEN 'invitado' ELSE r.grade END grade,COUNT(*) total FROM registrations r WHERE", "SELECT CASE WHEN r.country<>'MX' OR p.tipo_persona='invitado' THEN 'invitado' ELSE r.grade END grade,COUNT(*) total FROM registrations r JOIN persons p ON p.id=r.person_id WHERE");
fs.writeFileSync(path,source);
const reads=new URL('app/ReadModel.php',root);let sql=fs.readFileSync(reads,'utf8');
sql=sql.replace("'registration_list' => 'SELECT r.*,p.first_name", "'registration_list' => 'SELECT (SELECT COALESCE(SUM(amount_cents),0) FROM payments pay WHERE pay.registration_id=r.id AND pay.status=\\'confirmed\\') paid_total,(SELECT COUNT(*) FROM payments pay WHERE pay.registration_id=r.id AND pay.status=\\'confirmed\\') paid_count,r.*,p.first_name");
sql=sql.replace("FROM members m JOIN persons p ON p.id=m.person_id WHERE 1=1@where", "FROM members m JOIN persons p ON p.id=m.person_id WHERE p.tipo_persona=\\'miembro\\'@where");
fs.writeFileSync(reads,sql);
console.log('Vistas anteriores retiradas y consulta de pagos integrada.');
