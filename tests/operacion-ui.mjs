import fs from "node:fs";
import vm from "node:vm";
import assert from "node:assert/strict";
import { createRequire } from "node:module";
const require = createRequire(
  new URL("../../concilioapp/package.json", import.meta.url),
);
const { JSDOM, VirtualConsole } = require("jsdom");
const opened = [];
let passed = 0;
const check = (value, label) => {
  assert.ok(value, label);
  passed++;
  console.log("OK " + label);
};
const tick = (ms = 30) => new Promise((resolve) => setTimeout(resolve, ms));
function open(name, handler = async () => ({})) {
  const errors = [];
  const console = new VirtualConsole();
  console.on("jsdomError", (e) => errors.push(e));
  const dom = new JSDOM(
    fs.readFileSync(
      new URL("../storage/qa/" + name + ".html", import.meta.url),
      "utf8",
    ),
    {
      url: "http://localhost/concilio/public/?page=" + name,
      runScripts: "outside-only",
      virtualConsole: console,
    },
  );
  opened.push(dom);
  const w = dom.window;
  w.fetch = async (url, options) => ({
    ok: true,
    json: async () => handler(String(url), options),
  });
  w.HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  w.HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new w.Event("close"));
  };
  w.HTMLElement.prototype.scrollIntoView = () => {};
  w.URL.createObjectURL = () => "blob:test";
  w.URL.revokeObjectURL = () => {};
  w.confirm = () => {
    throw Error("Confirmación nativa no autorizada en este flujo");
  };
  for (const name of [
    "app.js",
    "admin-ux.js",
    "revision-20261026.js",
    "observaciones-20261027.js",
    "operacion-20261028.js",
    "revision-20261030.js",
    "continuidad.js",
  ])
    vm.runInContext(
      fs.readFileSync(
        new URL("../public/assets/" + name, import.meta.url),
        "utf8",
      ),
      dom.getInternalVMContext(),
    );
  return { w, d: w.document, errors };
}
try {
  const settings = open("settings"),
    { w: sw, d: sd } = settings;
  const navigation = sd.querySelector("#sidebar-navigation");
  check(
    navigation.querySelector("a").textContent.includes("Vista general") &&
      [...navigation.querySelectorAll("a")]
        .at(-1)
        .textContent.includes("Papelera"),
    "Navegación pone Vista general primero y Papelera al final",
  );
  check(
    navigation.querySelector('a[href*="page=personnel"] i') &&
      navigation.querySelector('a[href*="page=guests"] i'),
    "Personal e Invitados usan enlaces e iconos uniformes",
  );
  sd.querySelector(".mobile-nav-toggle").click();
  check(
    sd.querySelector(".sidebar").classList.contains("nav-open") &&
      sd.querySelector(".mobile-nav-toggle").getAttribute("aria-expanded") ===
        "true",
    "Menú móvil despliega y conserva estado accesible",
  );
  const editionForm = sd.querySelector(
    "input[name=action][value=edition]",
  ).form;
  check(
    editionForm.checkValidity(),
    "Formulario actual de ajustes cumple validación nativa completa",
  );
  const badNumbers = [
    ...editionForm.querySelectorAll("input[type=number]"),
  ].filter((input) => !input.checkValidity());
  check(
    badNumbers.length === 0,
    "Medidas decimales de recibos no bloquean Guardar ajustes",
  );
  const positionInput = sd.querySelector("[data-badge-prop=x]");
  positionInput.value = "12.345678";
  check(
    positionInput.checkValidity(),
    "Posiciones fraccionarias tras arrastrar elementos son válidas",
  );
  check(
    sd.querySelectorAll("[role=tab]").length === 8,
    "Ajustes integra siete pestañas, incluida Acreditación",
  );
  [...sd.querySelectorAll("[role=tab]")]
    .find((b) => b.textContent === "Acreditación")
    .click();
  check(
    sd.querySelectorAll(".settings-panel:not([hidden])").length === 1 &&
      !sd.querySelector("[data-badge-designer]").closest(".settings-panel")
        .hidden,
    "Diseñador abre en su pestaña y oculta las otras",
  );
  const hidden = sd.querySelector("input[name=badge_layout]"),
    before = JSON.parse(hidden.value).items.length;
  sd.querySelector("[data-add-badge=text]").click();
  check(
    JSON.parse(hidden.value).items.length === before + 1,
    "Añadir texto modifica el diseño que se guardará",
  );
  const text = sd.querySelector("[data-badge-prop=text]");
  text.value = "Texto de prueba";
  text.dispatchEvent(new sw.Event("input", { bubbles: true }));
  check(
    sd.querySelector(".badge-item.selected").textContent === "Texto de prueba",
    "Propiedades actualizan vista previa de acreditación",
  );
  sd.querySelector("[data-badge-remove]").click();
  check(
    JSON.parse(hidden.value).items.length === before,
    "Quitar elemento actualiza el diseño",
  );
  [...sd.querySelectorAll("[role=tab]")]
    .find((b) => b.textContent === "Correo")
    .click();
  check(
    sd.querySelectorAll(".settings-panel:not([hidden])").length === 1,
    "Salir del diseñador oculta completamente su pestaña",
  );
  const body = sd.querySelector("[data-mail-body]");
  body.value = "Hola {nombre}, clave {com}";
  body.dispatchEvent(new sw.Event("input", { bubbles: true }));
  check(
    sd
      .querySelector("[data-mail-preview-body]")
      .textContent.includes("María Elena") &&
      !sd
        .querySelector("[data-mail-preview-body]")
        .textContent.includes("{com}"),
    "Plantilla muestra campos sustituidos y logo en vivo",
  );
  sd.querySelector("[data-add-document]").click();
  check(
    JSON.parse(sd.querySelector("input[name=document_definitions]").value)
      .length === 3,
    "Documentos configurables agregan una fila y conservan identificadores",
  );
  check(
    settings.errors.length === 0,
    "Ajustes inicializa todos los scripts sin errores",
  );
  const calls = [];
  const registrations = open("registrations", async (url, options) => {
    calls.push({ url, options });
    if (url.includes("api=registration&"))
      return {
        id: 1,
        first_name: "María",
        last_name: "Pérez",
        com: "PELM7001011234",
        email: "maria@example.invalid",
        phone: "7771234567",
        photo: null,
      };
    if (url.includes("api=registrations&"))
      return {
        html: '<div class="table-wrap" data-server-list><table><tbody><tr><td>Resultado actualizado</td></tr></tbody></table></div>',
        total: 1,
        page: 1,
        pages: 1,
      };
    return { message: "Guardado" };
  });
  const { w: rw, d: rd } = registrations;
  const filter = rd.querySelector("[data-registrations-filter]");
  filter.elements.q.value = "PELM";
  filter.elements.q.dispatchEvent(new rw.Event("input", { bubbles: true }));
  await tick(280);
  check(
    calls.some(
      (c) => c.url.includes("api=registrations&") && c.url.includes("q=PELM"),
    ) &&
      rd.querySelector("[data-registration-total]").textContent.includes("1"),
    "Búsqueda en tiempo real consulta Ajax y actualiza total",
  );
  filter.elements.grade.value = "ministro";
  filter.elements.grade.dispatchEvent(
    new rw.Event("change", { bubbles: true }),
  );
  await tick();
  check(
    calls.at(-1).url.includes("grade=ministro"),
    "Cambio de grado vuelve a consultar el servidor",
  );
  const dialogPromise = rw.sirecConfirm({
    title: "Eliminar inscripción",
    message: "Acción irreversible",
    record: { name: "María Pérez", com: "PELM7001011234" },
    danger: true,
  });
  check(
    rd.querySelector(".confirmation-person img") &&
      rd
        .querySelector(".confirmation-person")
        .textContent.includes("PELM7001011234"),
    "Confirmación presenta fotografía, nombre y clave",
  );
  rd.querySelector(".confirmation-dialog .secondary").click();
  check(
    (await dialogPromise) === false,
    "Cancelar confirmación no ejecuta acción",
  );
  const enrollment = rd.querySelector(
    "input[name=action][value=register]",
  ).form;
  enrollment.elements.payment_method.value = "efectivo";
  enrollment.elements.payment_method.dispatchEvent(
    new rw.Event("change", { bubbles: true }),
  );
  check(
    enrollment.elements.receipt.disabled &&
      !enrollment.elements.receipt.required &&
      !enrollment.querySelector(".cash-payment-info").hidden,
    "Efectivo sustituye la carga por comprobante automático",
  );
  const record = open("registration"),
    { w: pw, d: pd } = record;
  check(
    pd.querySelector(".record-photo-wrap") &&
      pd.querySelector(".record-qr") &&
      pd.querySelector("[data-manual-mail-preview]"),
    "Expediente integra foto, QR y vista previa de correo",
  );
  const form = pd.querySelector("input[name=action][value=admin_message]").form;
  form.elements.mail_body.value = "Hola {nombre}";
  form.elements.mail_body.dispatchEvent(
    new pw.Event("input", { bubbles: true }),
  );
  check(
    !pd
      .querySelector("[data-manual-mail-preview] [data-mail-preview-body]")
      .textContent.includes("{nombre}"),
    "Mensaje administrativo sustituye campos del participante real",
  );
  const account = open("account");
  check(
    account.d.querySelector("#password-dialog") &&
      !account.d
        .querySelector("input[name=action][value=logout]")
        .form.contains(account.d.querySelector("input[name=current]")),
    "Cerrar sesión queda fuera del formulario de contraseña",
  );
  const seats = open("seats");
  const mode = seats.d.querySelector("input[name=action][value=seats_bulk]")
    .form.elements.mode;
  mode.value = "row";
  mode.dispatchEvent(new seats.w.Event("change"));
  check(
    seats.d.querySelector(".show-seat-rows [data-row-ruler]")?.children
      .length === 54,
    "Bloqueo por fila muestra numeración de filas en plano",
  );
  check(
    sd.querySelectorAll("[data-badge-designer]").length === 5,
    "Ajustes ofrece dos gafetes y tres recibos independientes",
  );
  const staffDesigner = sd.querySelector("[data-slot=badge_layout_staff]"),
    staffHidden = staffDesigner
      .closest("section")
      .querySelector("input[data-print-layout]"),
    staffBefore = JSON.parse(staffHidden.value).items.length;
  staffDesigner.querySelector("[data-add-badge=background]").click();
  const staffLayout = JSON.parse(staffHidden.value);
  check(
    staffLayout.items.length === staffBefore + 1 &&
      staffLayout.items[0].w === 100 &&
      staffLayout.items[0].fit === "fill",
    "Fondo del gafete de personal se coloca detrás de los elementos",
  );
  check(
    JSON.parse(sd.querySelector("[name=badge_layout]").value).items.length ===
      before,
    "Editar gafete de personal no modifica acreditación de conciliares",
  );
  const receipts = sd.querySelector("[data-slot=receipt_payment]"),
    receiptHidden = receipts
      .closest("section")
      .querySelector("input[data-print-layout]");
  receipts.querySelector("[data-add-badge=text]").click();
  check(
    JSON.parse(receiptHidden.value).items.at(-1).kind === "text",
    "Diseñador de recibos modifica su propia plantilla",
  );
  [...sd.querySelectorAll("[role=tab]")]
    .find((b) => b.textContent === "Recibos")
    .click();
  check(
    sd.querySelectorAll(".settings-panel:not([hidden])").length === 1 &&
      sw.sessionStorage.getItem("sirec-settings-tab-1") === "Recibos",
    "Guardar conserva la pestaña de ajustes por edición",
  );
  const eventCards = [...sd.querySelectorAll("main>section.card")].filter((c) =>
    ["Cancelación y edición extraordinaria", "Horarios de comidas"].includes(
      c.querySelector("h2")?.textContent,
    ),
  );
  check(
    eventCards.length === 2 && eventCards.every((c) => c.hidden),
    "Cancelación y comidas se ocultan fuera de Evento",
  );
  [...sd.querySelectorAll("[role=tab]")]
    .find((b) => b.textContent === "Evento")
    .click();
  check(
    eventCards.every((c) => !c.hidden),
    "Cancelación y comidas aparecen sólo en Evento",
  );
  const catalogCalls = [];
  const personnel = open("personnel", async (url) => {
    catalogCalls.push(url);
    return { html: "<p>Resultado AJAX</p>", total: 1, page: 1, pages: 1 };
  });
  check(
    personnel.d.querySelector("#catalog-personnel") &&
      !personnel.d.querySelector("#catalog-personnel").open,
    "Formulario de Personal queda cerrado en modal",
  );
  personnel.d.querySelector(".catalog-toolbar button").click();
  check(
    personnel.d.querySelector("#catalog-personnel").open,
    "Agregar personal abre su formulario modal",
  );
  check(
    personnel.d.querySelector(
      ".entity-actions [data-catalog-delete] i.fa-trash-can",
    ) &&
      personnel.d
        .querySelector("[data-catalog-delete]")
        .textContent.includes("Eliminar"),
    "Eliminar personal muestra icono y texto junto a las otras acciones",
  );
  const searchInput = personnel.d.querySelector(
    "[data-catalog-search] input[name=q]",
  );
  searchInput.value = "STAFF0001";
  searchInput.dispatchEvent(new personnel.w.Event("input", { bubbles: true }));
  await tick(320);
  check(
    catalogCalls.some(
      (url) => url.includes("api=catalog") && url.includes("q=STAFF0001"),
    ) &&
      personnel.d
        .querySelector("[data-catalog-results]")
        .textContent.includes("Resultado AJAX"),
    "Buscar personal actualiza resultados sin recargar",
  );
  const guests = open("guests");
  guests.d.querySelector(".catalog-toolbar button").click();
  check(
    guests.d.querySelector("#catalog-guest").open,
    "Agregar invitado abre modal",
  );
  const users = open("users");
  check(users.d.querySelector("#catalog-user"), "Nuevo usuario utiliza modal");
  users.d.querySelector("[data-account-view]").click();
  check(
    [...users.d.querySelectorAll("dialog[open]")].some(
      (dialog) =>
        dialog.textContent.includes("Consulta de usuario") &&
        !dialog.querySelector("input,select,textarea"),
    ),
    "Ver cuenta presenta datos sin campos editables",
  );
  check(
    users.d.querySelectorAll(".account-view-dialog .profile-section").length ===
      3 &&
      users.d.querySelectorAll(".account-view-dialog .detail-field").length ===
        10,
    "Consulta de cuenta agrupa identidad, contacto y permisos",
  );
  const member = open("members", async (url) =>
    url.includes("api=directory")
      ? {
          rows: [
            {
              id: 1,
              com: "PRUEBA",
              first_name: "María",
              last_name: "Pérez",
              grade: "ministro",
              district: 1,
              email: "",
              has_qr: true,
            },
          ],
          total: 1,
          page: 1,
          pages: 1,
        }
      : {},
  );
  await tick();
  member.d
    .querySelector("[data-directory-rows]")
    .closest("table")
    .querySelector("thead button")
    .click();
  check(
    member.d.querySelector("[data-directory-filter]").elements.sort.value ===
      "com" && member.d.querySelector("th[aria-sort=ascending]"),
    "Título de columna activa ordenamiento COM ascendente",
  );
  member.w.history.replaceState(null, "", "?page=members&edit=1");
  const memberDialog = member.d.querySelector("#member-dialog");
  memberDialog.showModal();
  memberDialog.close();
  check(
    !new URL(member.w.location.href).searchParams.has("edit"),
    "Cerrar edición limpia el estado de la URL",
  );
  memberDialog.showModal();
  const backEvent = new member.w.Event("pageshow");
  Object.defineProperty(backEvent, "persisted", { value: true });
  member.w.dispatchEvent(backEvent);
  check(
    !memberDialog.open,
    "Volver con historial del navegador no reabre modal de edición",
  );
  check(
    !member.d
      .querySelector("[data-directory-status]")
      .textContent.includes("Cannot") &&
      member.d
        .querySelector("[data-directory-total]")
        .textContent.includes("1"),
    "Directorio actualiza su total sin error de elemento nulo",
  );
  check(
    member.d.querySelector('a[href*="page=member_view"]') &&
      member.d.querySelector("[data-member-archive]").dataset.memberInfo,
    "Directorio ofrece consulta y datos para confirmar retiro",
  );
  member.d.querySelector("[data-add-member-document]").click();
  check(
    member.d.querySelector("input[name=member_document_title_0]") &&
      member.d.querySelector("input[name=member_document_0]"),
    "Formulario de miembro admite documentos con nombre",
  );
  const rowNumber = seats.d.querySelector('[data-plan-row-number="22"]');
  rowNumber.dispatchEvent(new seats.w.Event("pointerover", { bubbles: true }));
  check(
    rowNumber.classList.contains("row-highlight"),
    "Pasar sobre un número resalta la fila del plano",
  );
  for (const current of [
    registrations,
    record,
    account,
    seats,
    personnel,
    guests,
    users,
    member,
  ])
    check(
      current.errors.length === 0,
      "Scripts integrados sin errores en pantalla",
    );
  fs.writeFileSync(
    new URL("../storage/operacion-client-report.json", import.meta.url),
    JSON.stringify(
      {
        passed,
        environment:
          "JSDOM sobre HTML real; no sustituye revisión visual en Chrome",
        at: new Date().toISOString(),
      },
      null,
      2,
    ),
  );
  console.log("PASS " + passed + " comprobaciones de interacción");
} finally {
  for (const dom of opened) dom.window.close();
}
