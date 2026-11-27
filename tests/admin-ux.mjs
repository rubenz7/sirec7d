import fs from "node:fs";
import vm from "node:vm";
import assert from "node:assert/strict";
import { createRequire } from "node:module";
const require = createRequire(
  new URL("../../concilioapp/package.json", import.meta.url),
);
const { JSDOM } = require("jsdom");
const code = fs.readFileSync(
  new URL("../public/assets/admin-ux.js", import.meta.url),
  "utf8",
);
let passed = 0;
const check = (test, message) => {
  assert.ok(test, message);
  passed++;
  console.log("OK " + message);
};
const settings = new JSDOM(
  fs.readFileSync(
    new URL("../storage/qa/settings.html", import.meta.url),
    "utf8",
  ),
  { url: "http://localhost/concilio/public/", runScripts: "outside-only" },
);
vm.runInContext(code, settings.getInternalVMContext());
const sd = settings.window.document;
check(
  sd.querySelectorAll("[role=tab]").length === 6,
  "Ajustes se organizan en seis pestañas",
);
check(
  sd.querySelectorAll(".settings-panel:not([hidden])").length === 1,
  "Sólo una pestaña está visible",
);
[...sd.querySelectorAll("[role=tab]")]
  .find((tab) => tab.textContent.includes("Imagen"))
  .click();
check(
  !sd.querySelector("[name=privacy_url]").closest(".settings-panel").hidden,
  "Aviso de privacidad está en Imagen y pie de página",
);
check(
  sd.querySelector("[name=title]").closest(".settings-panel").hidden,
  "Cambiar de pestaña oculta la anterior",
);
check(
  sd
    .querySelector("form [name=action][value=edition]")
    .form.querySelectorAll("[name=title]").length === 1,
  "Las pestañas conservan un único formulario integrado",
);
const registrations = new JSDOM(
  fs.readFileSync(
    new URL("../storage/qa/registrations.html", import.meta.url),
    "utf8",
  ),
  { url: "http://localhost/concilio/public/", runScripts: "outside-only" },
);
const win = registrations.window,
  doc = win.document;
win.fetch = async () => ({
  ok: true,
  json: async () => [
    {
      id: 1,
      com: "AUBG6005270250",
      first_name: "GUILLERMO",
      last_name: "AGUILAR BARRIOS",
      grade: "ministro",
      district: 1,
    },
  ],
});
win.request = async () => ({
  id: 1,
  first_name: "GUILLERMO",
  last_name: "AGUILAR BARRIOS",
  email: "",
  phone: "",
});
win.HTMLDialogElement.prototype.showModal = function () {
  this.open = true;
};
win.HTMLDialogElement.prototype.close = function () {
  this.open = false;
  this.dispatchEvent(new win.Event("close"));
};
vm.runInContext(code, registrations.getInternalVMContext());
const tbody = doc.querySelector(".table-wrap tbody");
check(
  [...tbody.rows].filter((row) => !row.hidden).length === 25,
  "Inscripciones muestran 25 filas por página",
);
check(
  doc.querySelector("[data-server-list]") &&
    doc.querySelector("[data-registration-pages]"),
  "Listado parcial utiliza paginación de servidor",
);
const search = doc.querySelector("[data-member-search]");
search.value = "GU";
search.dispatchEvent(new win.Event("input"));
await new Promise((resolve) => setTimeout(resolve, 350));
const result = doc.querySelector(".member-result");
check(
  result &&
    result.textContent.includes("AUBG6005270250") &&
    result.textContent.includes("Distrito 1"),
  "Búsqueda Ajax muestra clave, nombre, grado y distrito",
);
result.click();
check(
  doc.querySelector("[name=member_id]").value === "1" && search.checkValidity(),
  "Seleccionar resultado vincula el ID validado",
);
doc.querySelector("[data-registration-edit]").click();
await new Promise((resolve) => setTimeout(resolve, 0));
check(
  doc.querySelector("dialog.registration-dialog")?.open &&
    doc.querySelector("dialog.registration-dialog [name=first_name]").value ===
      "GUILLERMO",
  "Editar abre un popup con los datos",
);
doc.querySelector("dialog.registration-dialog button[type=button]").click();
check(
  !doc.querySelector("dialog.registration-dialog"),
  "Cerrar popup conserva la lista",
);
const login = new JSDOM(
  '<form><input name="password" type="password"><input type="checkbox" data-password-toggle></form>',
  { runScripts: "outside-only" },
);
vm.runInContext(code, login.getInternalVMContext());
const toggle = login.window.document.querySelector("[data-password-toggle]");
toggle.checked = true;
toggle.dispatchEvent(new login.window.Event("change"));
check(
  login.window.document.querySelector("[name=password]").type === "text",
  "Mostrar contraseña",
);
toggle.checked = false;
toggle.dispatchEvent(new login.window.Event("change"));
check(
  login.window.document.querySelector("[name=password]").type === "password",
  "Ocultar contraseña",
);
fs.writeFileSync(
  new URL("../storage/admin-client-report.json", import.meta.url),
  JSON.stringify(
    {
      passed,
      environment: "JSDOM sobre HTML real; sin navegador visual",
      at: new Date().toISOString(),
    },
    null,
    2,
  ),
);
console.log("PASS " + passed + " comprobaciones de interfaz");
settings.window.close();
registrations.window.close();
login.window.close();
