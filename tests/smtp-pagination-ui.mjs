import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const require = createRequire(new URL('../../concilioapp/package.json', import.meta.url));
const { JSDOM } = require('jsdom');
const code = fs.readFileSync(new URL('../public/assets/admin-ux.js', import.meta.url), 'utf8');
const html = `<meta name="csrf-token" content="token"><section>
<div class="list-summary"><strong data-registration-total>Total de registros: 33</strong></div>
<div data-registration-results><div class="table-wrap" data-no-pagination><table><thead><tr><th>Nombre</th></tr></thead><tbody>${'<tr><td>Registro</td></tr>'.repeat(25)}</tbody></table></div></div><nav data-registration-pages></nav></section>
<form><input name="action" value="edition"><input name="csrf" value="token"><input name="id" value="2">
<label><input name="smtp_host" value="smtp.example.invalid"></label><label><input name="smtp_user" value="user"></label><label><input name="smtp_from" value="sender@example.invalid"></label><label><input name="smtp_port" value="587"></label><label><select name="smtp_encryption"><option value="tls">TLS</option></select></label><label><input name="smtp_password" value=""></label>
<div data-smtp-test><label>Destino<input type="email" data-smtp-recipient></label><button type="button" data-smtp-send>Enviar</button><p data-smtp-status></p></div><div class="form-actions"></div></form>`;
const dom = new JSDOM(html, {url:'http://localhost/concilio/public/?page=settings',runScripts:'outside-only'});
let calls = [];
dom.window.fetch = async (url, options) => { calls.push({url, options}); return {ok:true,json:async()=>({message:'Correo aceptado'})}; };
vm.runInContext(code, dom.getInternalVMContext());
const doc = dom.window.document;
assert.equal(doc.querySelectorAll('.list-summary').length, 1);
assert.equal(doc.querySelectorAll('nav.pagination').length, 0);
assert.equal(doc.querySelector('[data-registration-total]').textContent, 'Total de registros: 33');
assert.equal(doc.querySelector('[data-smtp-test]').closest('.settings-panel').id, 'settings-panel-5');
const recipient = doc.querySelector('[data-smtp-recipient]');
recipient.value='destino@example.invalid';
doc.querySelector('[data-smtp-send]').click();
await new Promise(resolve=>setTimeout(resolve,0));
assert.equal(calls.length, 1);
assert.equal(JSON.parse(calls[0].options.body).edition, 2);
assert.equal(calls[0].options.headers['X-CSRF-Token'], 'token');
assert.equal(doc.querySelector('[data-smtp-status]').textContent, 'Correo aceptado');
doc.querySelector('[name=smtp_host]').value='modificado.example.invalid';
doc.querySelector('[data-smtp-send]').click();
await new Promise(resolve=>setTimeout(resolve,0));
assert.equal(calls.length, 1);
assert.match(doc.querySelector('[data-smtp-status]').textContent, /Guarda primero/);
dom.window.close();
console.log('PASS paginación de servidor y prueba SMTP en interfaz');
