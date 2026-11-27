import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
const require=createRequire(new URL('../../concilioapp/package.json',import.meta.url));
const {JSDOM}=require('jsdom');
const script=fs.readFileSync(new URL('../public/assets/admin-ux.js',import.meta.url),'utf8');
let passed=0;
function ok(v,label){assert.ok(v,label);passed++;console.log('OK '+label);}
function history(count,attribute){
 const rows=Array.from({length:count},(_,i)=>'<tr><td>Edición '+i+'</td><td>Aprobado</td></tr>').join('');
 const dom=new JSDOM('<div class="table-wrap" '+attribute+'><table><thead><tr><th>Edición</th><th>Estado</th></tr></thead><tbody>'+rows+'</tbody></table></div>',{url:'http://localhost/concilio/public/?page=portal',runScripts:'outside-only'});
 vm.runInContext(script,dom.getInternalVMContext());return dom;
}
const short=history(5,'data-no-pagination');
ok(!short.window.document.querySelector('.pagination')&&!short.window.document.querySelector('.list-summary'),'Hasta cinco ediciones no muestran paginación ni total');
ok([...short.window.document.querySelectorAll('tbody tr')].every(row=>!row.hidden),'Historial corto muestra todas sus ediciones');
short.window.close();
const long=history(6,'data-page-size="5"');
ok([...long.window.document.querySelectorAll('tbody tr')].filter(row=>!row.hidden).length===5,'Historial mayor de cinco ediciones pagina de cinco en cinco');
[...long.window.document.querySelectorAll('.page-link')].find(b=>b.textContent==='2').click();
ok([...long.window.document.querySelectorAll('tbody tr')].filter(row=>!row.hidden).length===1,'Segunda página muestra la edición restante');
long.window.close();console.log('PASS '+passed+' comprobaciones de historial personal');
