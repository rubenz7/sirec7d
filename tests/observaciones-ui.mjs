import fs from "node:fs";
import vm from "node:vm";
import assert from "node:assert/strict";
import { createRequire } from "node:module";
const require = createRequire(
  new URL("../../concilioapp/package.json", import.meta.url),
);
const { JSDOM, VirtualConsole } = require("jsdom");
const scripts = [
  "admin-ux.js",
  "revision-20261026.js",
  "observaciones-20261027.js",
].map((name) =>
  fs.readFileSync(new URL("../public/assets/" + name, import.meta.url), "utf8"),
);
let passed = 0;
const check = (value, label) => {
  assert.ok(value, label);
  passed++;
  console.log("OK " + label);
};
const tick = () => new Promise((resolve) => setTimeout(resolve, 25));
const opened = [];
function open(name, fetch) {
  const vc = new VirtualConsole();
  const dom = new JSDOM(
    fs.readFileSync(
      new URL("../storage/qa/" + name + ".html", import.meta.url),
      "utf8",
    ),
    {
      url: "http://localhost/concilio/public/?page=" + name,
      runScripts: "outside-only",
      virtualConsole: vc,
    },
  );
  opened.push(dom);
  const w = dom.window;
  w.fetch = fetch;
  w.confirm = () => true;
  w.HTMLElement.prototype.scrollIntoView = () => {};
  w.HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  w.HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new w.Event("close"));
  };
  w.URL.createObjectURL = () => "blob:captura";
  w.URL.revokeObjectURL = () => {};
  for (const code of scripts) vm.runInContext(code, dom.getInternalVMContext());
  return dom;
}
try {
  const personnel = open("personnel", async () => ({
    ok: false,
    json: async () => ({ error: "Selecciona un área o función activa." }),
  }));
  const w = personnel.window,
    d = w.document,
    form = d.querySelector("input[name=action][value=personnel]").form;
  form.elements.first_name.value = "Voluntario";
  form.elements.last_name.value = "Prueba";
  form.dispatchEvent(
    new w.Event("submit", { bubbles: true, cancelable: true }),
  );
  await tick();
  check(
    form.isConnected && form.elements.first_name.value === "Voluntario",
    "Error conserva formulario y valores sin navegar",
  );
  check(
    form
      .querySelector("[data-form-status]")
      .textContent.includes("Selecciona un área") &&
      form.querySelector("[data-form-status]").classList.contains("error"),
    "Error se resalta dentro del formulario",
  );
  const link = d.querySelector('a[href*="page=qr"]');
  link.click();
  check(
    d.querySelector(".qr-modal")?.open &&
      d.querySelector(".qr-modal img").src.includes("page=qr"),
    "QR se abre dentro de un modal",
  );
  d.querySelector(".qr-modal button").click();
  check(!d.querySelector(".qr-modal"), "Cerrar QR conserva el listado");
  check(
    d
      .querySelector(".list-summary strong")
      .textContent.startsWith("Total de registros:"),
    "Total de registros se muestra antes de la tabla",
  );
  check(
    !d.querySelector(".pagination select") &&
      !d.querySelector(".pagination").textContent.includes("registros"),
    "Debajo de la tabla quedan sólo las páginas",
  );
  const registration = open("registrations", async (url) => ({
      ok: true,
      json: async () => ({ id: 1 }),
    })),
    rw = registration.window,
    rd = rw.document,
    rf = rd.querySelector("input[name=action][value=register]").form;
  const amount = rf.elements.namedItem("amount");
  const symbol = new rw.InputEvent("beforeinput", {
    data: "$",
    cancelable: true,
    bubbles: true,
  });
  amount.dispatchEvent(symbol);
  check(symbol.defaultPrevented, "Pago impide introducir el signo de pesos");
  const dot = new rw.InputEvent("beforeinput", {
    data: ".",
    cancelable: true,
    bubbles: true,
  });
  amount.dispatchEvent(dot);
  check(dot.defaultPrevented, "Pago impide introducir decimales");
  const digit = new rw.InputEvent("beforeinput", {
    data: "5",
    cancelable: true,
    bubbles: true,
  });
  amount.dispatchEvent(digit);
  check(!digit.defaultPrevented, "Pago permite dígitos enteros");
  let stopped = 0,
    requested = false;
  Object.defineProperty(rw.navigator, "mediaDevices", {
    value: {
      getUserMedia: async (options) => {
        requested = !!options.video && !options.audio;
        return { getTracks: () => [{ stop: () => stopped++ }] };
      },
    },
  });
  rw.HTMLCanvasElement.prototype.getContext = () => ({ drawImage: () => {} });
  rw.HTMLCanvasElement.prototype.toBlob = function (callback) {
    callback(new rw.Blob(["foto"], { type: "image/jpeg" }));
  };
  rd.querySelector(".camera-button").click();
  await tick();
  const dialog = rd.querySelector(".camera-dialog"),
    video = dialog.querySelector("video");
  check(
    requested && dialog.open,
    "Tomar foto solicita cámara y abre vista de captura",
  );
  Object.defineProperty(video, "videoWidth", { value: 640 });
  Object.defineProperty(video, "videoHeight", { value: 480 });
  [...dialog.querySelectorAll("button")]
    .find((b) => b.textContent === "Tomar fotografía")
    .click();
  await tick();
  check(
    !dialog.querySelector("img").hidden && video.hidden,
    "Captura muestra vista previa antes de adjuntar",
  );
  [...dialog.querySelectorAll("button")]
    .find((b) => b.textContent === "Tomar otra")
    .click();
  check(
    !video.hidden && dialog.querySelector("img").hidden,
    "Permite repetir una fotografía",
  );
  [...dialog.querySelectorAll("button")]
    .find((b) => b.textContent === "Tomar fotografía")
    .click();
  await tick();
  const receipt = rf.elements.namedItem("receipt");
  Object.defineProperty(receipt, "files", { writable: true, value: [] });
  rw.DataTransfer = class {
    files = [];
    items = { add: (file) => this.files.push(file) };
  };
  [...dialog.querySelectorAll("button")]
    .find((b) => b.textContent === "Usar esta fotografía")
    .click();
  check(
    receipt.files[0]?.type === "image/jpeg" &&
      rf.querySelector("[data-receipt-preview] img"),
    "Usar fotografía adjunta JPEG y mantiene vista previa",
  );
  check(
    stopped === 1 && !rd.querySelector(".camera-dialog"),
    "Cerrar captura libera la cámara",
  );
  const photo = rf.elements.namedItem("photo");
  check(
    !photo.closest("label").hidden,
    "Registro permite adjuntar o cambiar fotografía",
  );
  fs.writeFileSync(
    new URL("../storage/observaciones-client-report.json", import.meta.url),
    JSON.stringify(
      {
        passed,
        environment:
          "JSDOM; cámara simulada, sin dispositivo físico ni revisión visual",
        at: new Date().toISOString(),
      },
      null,
      2,
    ),
  );
  console.log("PASS " + passed + " comprobaciones de observaciones");
} finally {
  for (const dom of opened) dom.window.close();
}
