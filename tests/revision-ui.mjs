import fs from "node:fs";
import vm from "node:vm";
import assert from "node:assert/strict";
import { createRequire } from "node:module";
const require = createRequire(
  new URL("../../concilioapp/package.json", import.meta.url),
);
const { JSDOM } = require("jsdom");
const code = fs.readFileSync(
  new URL("../public/assets/revision-20261026.js", import.meta.url),
  "utf8",
);
const adminCode = fs.readFileSync(
  new URL("../public/assets/admin-ux.js", import.meta.url),
  "utf8",
);
let passed = 0;
const check = (ok, label) => {
  assert.ok(ok, label);
  passed++;
  console.log("OK " + label);
};
const opened = [];
function fixture(name) {
  const dom = new JSDOM(
    fs.readFileSync(
      new URL("../storage/qa/" + name + ".html", import.meta.url),
      "utf8",
    ),
    { url: "http://localhost/concilio/public/", runScripts: "outside-only" },
  );
  opened.push(dom);
  dom.window.HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  dom.window.HTMLDialogElement.prototype.close = function () {
    this.open = false;
  };
  dom.window.alert = (message) => {
    throw Error(message);
  };
  dom.window.sirecConfirm = async () => true;
  vm.runInContext(adminCode, dom.getInternalVMContext());
  return dom;
}
const tick = () => new Promise((resolve) => setTimeout(resolve, 20));
try {
  const dom = fixture("registrations"),
    w = dom.window,
    d = w.document;
  const member = {
    id: 1,
    com: "AUBG6005270250",
    first_name: "GUILLERMO",
    last_name: "AGUILAR BARRIOS",
    grade: "ministro",
    district: 1,
    phone: "7771234567",
    email: "contacto@example.invalid",
    photo: null,
  };
  w.fetch = async (url) => ({
    ok: true,
    json: async () =>
      String(url).includes("member_card")
        ? member
        : String(url).includes("seat_assignment")
          ? { table_label: "1", label: "9" }
          : { id: 1 },
  });
  vm.runInContext(code, dom.getInternalVMContext());
  d.querySelector('[data-open-dialog="enrollment-dialog"]').click();
  check(
    d.querySelector("#enrollment-dialog").open,
    "Nuevo conciliar abre el formulario modal",
  );
  const form = d.querySelector("input[name=action][value=register]").form;
  check(
    form.elements.namedItem("receipt").required &&
      form.elements.namedItem("amount").required,
    "Registro de pago requiere importe y comprobante",
  );
  const courtesy = form.elements.namedItem("courtesy");
  courtesy.checked = true;
  courtesy.dispatchEvent(new w.Event("change"));
  check(
    form.elements.namedItem("receipt").disabled &&
      !form.elements.namedItem("amount").required,
    "Cortesía autorizada desactiva requisitos de pago",
  );
  courtesy.checked = false;
  courtesy.dispatchEvent(new w.Event("change"));
  form.elements.namedItem("member_id").value = String(member.id);
  Object.defineProperty(form.elements.namedItem("photo"), "value", {
    value: "foto-anterior.png",
    writable: true,
  });
  form.dispatchEvent(
    new w.CustomEvent("sirec-member-selected", {
      bubbles: true,
      detail: member,
    }),
  );
  await tick();
  check(
    form.elements.namedItem("contact_email").value === member.email &&
      form.elements.namedItem("contact_phone").value === member.phone &&
      form.querySelector("[data-enrollment-com]").value === member.com,
    "Selección carga COM y datos de contacto editables del directorio",
  );
  check(
    !form.querySelector("[data-enrollment-preview]").hidden &&
      form
        .querySelector("[data-enrollment-details]")
        .textContent.includes(member.com),
    "Selección Ajax muestra datos del miembro",
  );
  check(
    !form.elements.namedItem("photo").closest("label").hidden &&
      form.elements.namedItem("photo").value === "",
    "Cambiar miembro limpia la foto anterior y permite cargar la correspondiente",
  );
  const receipt = form.elements.namedItem("receipt");
  receipt.reportValidity = () => false;
  Object.defineProperty(receipt, "files", {
    value: [{ size: 4194304 }],
    configurable: true,
  });
  receipt.dispatchEvent(new w.Event("change"));
  check(
    receipt.validationMessage.includes("menos de 4 MB"),
    "Comprobante de 4 MB se rechaza antes del envío",
  );
  Object.defineProperty(receipt, "files", {
    value: [{ size: 100 }],
    configurable: true,
  });
  receipt.dispatchEvent(new w.Event("change"));
  check(
    !receipt.validity.customError,
    "Comprobante menor de 4 MB permite continuar",
  );
  const random = d.querySelector("[data-random-seat]");
  check(!!random, "La lista ofrece asignación aleatoria de asiento");
  const id = random.dataset.randomSeat;
  random.click();
  await tick();
  check(
    d
      .querySelector('[data-seat-fixed="' + id + '"]')
      .textContent.includes("Mesa 1 / 9"),
    "Asignación aleatoria actualiza la fila sin recargar",
  );
  const members = fixture("members"),
    mw = members.window,
    md = mw.document;
  let calls = [];
  mw.fetch = async (url) => {
    calls.push(String(url));
    return {
      ok: true,
      json: async () => ({ rows: [member], page: 1, pages: 2, total: 26 }),
    };
  };
  vm.runInContext(code, members.getInternalVMContext());
  await tick();
  check(
    md.querySelector("[data-directory-rows]").textContent.includes(member.com),
    "Directorio dibuja resultados Ajax",
  );
  const directoryForm = md.querySelector("[data-directory-filter]");
  directoryForm.elements.namedItem("district").value = "1";
  directoryForm.elements.namedItem("grade").value = "ministro";
  directoryForm.dispatchEvent(new mw.Event("submit", { cancelable: true }));
  await tick();
  check(
    calls.at(-1).includes("district=1") &&
      calls.at(-1).includes("grade=ministro"),
    "Directorio envía filtros combinados al servidor",
  );
  [...md.querySelectorAll("[data-directory-pagination] button")]
    .find((x) => x.textContent === "Siguiente")
    .click();
  await tick();
  check(
    calls.at(-1).includes("list_page=2"),
    "Directorio solicita la segunda página al servidor",
  );
  const com = md.querySelector("[data-com-preview]"),
    mf = com.form;
  for (const [name, value] of Object.entries({
    first_name: "GUILLERMO",
    apellido_paterno: "AGUILAR",
    apellido_materno: "BARRIOS",
    fecha_nacimiento: "1960-05-27",
  }))
    mf.elements.namedItem(name).value = value;
  mf.elements.namedItem("first_name").dispatchEvent(new mw.Event("input"));
  check(
    com.value ===
      "AUBG600527" + String(com.dataset.consecutive).padStart(4, "0"),
    "Vista previa de COM respeta vocales, apellidos, fecha y consecutivo",
  );
  const personnel = fixture("personnel"),
    pw = personnel.window,
    pd = pw.document;
  pw.fetch = async () => ({
    ok: true,
    json: async () => ({
      ...member,
      first_name: "Voluntario",
      last_name: "Existente",
    }),
  });
  vm.runInContext(code, personnel.getInternalVMContext());
  const pf = pd.querySelector("input[name=action][value=personnel]").form,
    select = pf.elements.namedItem("person_id");
  select.value = select.options[1].value;
  select.dispatchEvent(new pw.Event("change"));
  await tick();
  check(
    pf.elements.namedItem("first_name").value === "Voluntario" &&
      pf.elements.namedItem("last_name").value === "Existente",
    "Reutilizar personal carga sus datos sin duplicar la persona",
  );
  fs.writeFileSync(
    new URL("../storage/revision-client-report.json", import.meta.url),
    JSON.stringify(
      {
        passed,
        environment: "JSDOM sobre HTML real; sin revisión visual",
        at: new Date().toISOString(),
      },
      null,
      2,
    ),
  );
  console.log("PASS " + passed + " comprobaciones de revisiones");
} finally {
  for (const dom of opened) dom.window.close();
}
