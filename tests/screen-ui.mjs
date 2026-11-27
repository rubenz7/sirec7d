import fs from "node:fs";
import vm from "node:vm";
import assert from "node:assert/strict";
import { createRequire } from "node:module";
const require = createRequire(
  new URL("../../concilioapp/package.json", import.meta.url),
);
const { JSDOM } = require("jsdom");
const code = fs.readFileSync(
  new URL("../public/assets/pantalla-20261103.js", import.meta.url),
  "utf8",
);
const fixture = (name) =>
  JSON.parse(
    fs.readFileSync(
      new URL("../storage/qa/screen-" + name + ".json", import.meta.url),
      "utf8",
    ),
  );
let passed = 0;
const ok = (value, label) => {
  assert.ok(value, label);
  passed++;
  console.log("OK " + label);
};
const tick = () => new Promise((resolve) => setTimeout(resolve, 30));
const audience = new JSDOM(
  '<main id="audience-screen" data-edition="1" data-token="token"></main>',
  {
    url: "http://localhost/concilio/public/?page=screen",
    runScripts: "outside-only",
    pretendToBeVisual: true,
  },
);
const publicTimers = [];
audience.window.setInterval = (fn) => publicTimers.push(fn);
let packet = fixture("candidate");
audience.window.fetch = async () => ({ ok: true, json: async () => packet });
vm.runInContext(code, audience.getInternalVMContext());
await tick();
ok(
  audience.window.document.querySelectorAll(".viewer-candidate").length === 1,
  "Pantalla muestra únicamente al candidato presentado",
);
ok(
  audience.window.document.querySelectorAll("button,input,form,nav").length ===
    0,
  "Vista de conciliares no contiene controles administrativos",
);
packet = fixture("participation");
packet.revision += 10;
await publicTimers[0]();
ok(
  audience.window.document.querySelectorAll(".viewer-participation li")
    .length === 3,
  "Modo votaciones presenta todos los conciliares incluidos",
);
ok(
  audience.window.document.querySelectorAll(".participant-voted").length === 1 &&
    audience.window.document.querySelectorAll(".participant-pending, .participant-ineligible").length === 2,
  "Votaciones distingue participación mediante colores y muestra inhabilitados",
);
ok(
  [...audience.window.document.querySelectorAll(".viewer-participation li")]
    .map((row) => row.textContent)
    .join("|")
    .startsWith("Alfa José|Bravo Ana"),
  "Nombres conservan orden alfabético ascendente del servidor",
);
packet = fixture("results");
packet.revision += 20;
await publicTimers[0]();
ok(
  audience.window.document.querySelectorAll("progress").length === 2,
  "Resultados incluyen gráficas por candidatura",
);
ok(
  audience.window.document
    .querySelector(".viewer-winner")
    ?.textContent.includes("ELECTO"),
  "Ganador aparece destacado en grande",
);
ok(
  audience.window.document
    .querySelector(".viewer-stats")
    .textContent.includes("Mínimo para ganar2"),
  "Resultados muestran el mínimo requerido aprobado",
);
packet = fixture("logo");
packet.revision += 30;
await publicTimers[0]();
ok(
  audience.window.document.querySelector(".viewer-logo img") &&
    !audience.window.document.querySelector(".viewer-candidate"),
  "Nueva elección vuelve al logo y retira las candidaturas anteriores",
);
packet = {...packet, mode: "acceso", revision: packet.revision + 1};
await publicTimers[0]();
ok(audience.window.document.querySelector('.viewer-access img')?.getAttribute('src') === '?page=web_access_qr', 'Pantalla muestra el QR de acceso sin credenciales');
audience.window.close();
const admin = new JSDOM(
  '<meta name="csrf-token" content="csrf"><section id="presentation-console" data-election="1" data-edition="1"></section>',
  {
    url: "http://localhost/concilio/public/?page=presentation",
    runScripts: "outside-only",
    pretendToBeVisual: true,
  },
);
const adminTimers = [];
admin.window.setInterval = (fn) => adminTimers.push(fn);
let consolePacket = fixture("control-open"),
  sent;
admin.window.fetch = async (url, options = {}) => {
  if (options.method === "POST") {
    sent = JSON.parse(options.body);
    return {
      ok: true,
      json: async () => ({ revision: consolePacket.display.revision }),
    };
  }
  return { ok: true, json: async () => consolePacket };
};
vm.runInContext(code, admin.getInternalVMContext());
await tick();
const resultsButton = () =>
  [...admin.window.document.querySelectorAll("button")].find(
    (b) => b.textContent === "Mostrar resultados",
  );
ok(
  resultsButton().disabled,
  "Mostrar resultados permanece deshabilitado durante la ronda",
);
const present = [...admin.window.document.querySelectorAll("button")].find(
  (b) => b.textContent.startsWith("PRESENTAR "),
);
present.click();
await tick();
await tick();
ok(
  sent.action === "screen_command" &&
    sent.mode === "candidato" &&
    sent.candidate_id === Number(consolePacket.state.round.candidates[0].id),
  "Presentar transmite al servidor el candidato seleccionado",
);
consolePacket = fixture("control-closed");
await adminTimers[0]();
ok(
  !resultsButton().disabled,
  "Cierre habilita Mostrar resultados en Administración",
);
resultsButton().click();
await tick();
await tick();
ok(
  sent.mode === "resultados",
  "Publicación de resultados requiere pulsar su botón administrativo",
);
ok(
  admin.window.document
    .querySelector('a[target="_blank"]')
    ?.getAttribute("href")
    .includes("page=screen"),
  "Administración abre una pantalla pública independiente",
);
admin.window.close();
fs.writeFileSync(
  new URL("../storage/screen-client-report.json", import.meta.url),
  JSON.stringify(
    {
      passed,
      environment:
        "JSDOM con estados PHP reales; sin revisión visual en navegador",
      at: new Date().toISOString(),
    },
    null,
    2,
  ),
);
console.log("PASS " + passed + " comprobaciones de pantalla");
