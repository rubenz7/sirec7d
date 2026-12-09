"use strict";
window.sirecConfirm ??= ({
  title = "Confirmar acción",
  message = "",
  confirmLabel = "Confirmar",
} = {}) =>
  new Promise((resolve) => {
    const dialog = document.createElement("dialog");
    dialog.className = "confirmation-dialog operation-dialog";
    const heading = document.createElement("h2"),
      text = document.createElement("p"),
      actions = document.createElement("div"),
      cancel = document.createElement("button"),
      confirmButton = document.createElement("button");
    heading.textContent = title;
    text.textContent = message;
    actions.className = "modal-actions";
    cancel.type = confirmButton.type = "button";
    cancel.textContent = "Cancelar";
    cancel.className = "secondary";
    confirmButton.textContent = confirmLabel;
    confirmButton.className = "danger";
    let result = false;
    cancel.onclick = () => dialog.close();
    confirmButton.onclick = () => {
      result = true;
      dialog.close();
    };
    actions.append(cancel, confirmButton);
    dialog.append(heading, text, actions);
    document.body.append(dialog);
    dialog.addEventListener(
      "close",
      () => {
        dialog.remove();
        resolve(result);
      },
      { once: true },
    );
    dialog.showModal();
    cancel.focus();
  });
const API =
  window.CONCILIO_API ||
  (location.pathname.includes("/concilioapp/")
    ? "/concilio/public/index.php"
    : "index.php");
const el = (tag, text, cls) => {
  const n = document.createElement(tag);
  if (text !== undefined) n.textContent = text;
  if (cls) n.className = cls;
  return n;
};
let csrf = document.querySelector('meta[name="csrf-token"]')?.content;
async function request(api, data) {
  const response = await fetch(API + "?api=" + api, {
    credentials: "same-origin",
    cache: "no-store",
    headers: data
      ? { "Content-Type": "application/json", "X-CSRF-Token": csrf }
      : {},
    method: data ? "POST" : "GET",
    body: data ? JSON.stringify(data) : undefined,
  });
  let result;
  try {
    result = await response.json();
  } catch {
    throw Error("No se pudo leer la respuesta del servidor.");
  }
  if (!response.ok) {
    const error = Error(result.error || "No se pudo completar la operación.");
    error.status = response.status;
    throw error;
  }
  return result;
}
document
  .querySelectorAll("[data-auto-submit]")
  .forEach((n) => n.addEventListener("change", () => n.form.submit()));
document
  .querySelectorAll("[data-print]")
  .forEach((n) => n.addEventListener("click", () => print()));
const scanner = document.querySelector(
  'form input[name="action"][value="scan"]',
)?.form;
if (scanner) {
  scanner.token.autocomplete = "off";
  scanner.token.focus();
  scanner.addEventListener("submit", async (ev) => {
    ev.preventDefault();
    const feedback = document.querySelector("#scan-feedback");
    try {
      const data = Object.fromEntries(new FormData(scanner));
      const r = await request("scan", data);
      feedback.className = "notice scanner-welcome";
      feedback.textContent =
        (data.reader_mode === "attendance" ? "Bienvenido/a, " : "Buen provecho, ") +
        r.name +
        " · " +
        (r.duplicate ? "Ya estaba registrado." : "Registro aceptado.");
      scanner.token.value = "";
      scanner.token.focus();
    } catch (e) {
      feedback.className = "notice warning";
      feedback.textContent = e.message;
    } finally {
      scanner.token.value = "";
      scanner.token.focus();
    }
  });
}
document.querySelector("#start-camera")?.addEventListener("click", async () => {
  try {
    const video = document.querySelector("#qr-video");
    let last = "",
      when = 0;
    const accept = (code) => {
      if (code && (code !== last || Date.now() - when > 4000)) {
        last = code;
        when = Date.now();
        scanner.token.value = code;
        scanner.requestSubmit();
      }
    };
    if (!("BarcodeDetector" in window)) {
      if (!window.ZXingBrowser)
        throw Error(
          "Lector de cámara no disponible. Usa un lector USB o pega el código.",
        );
      const reader = new ZXingBrowser.BrowserQRCodeReader();
      const controls = await reader.decodeFromConstraints(
        { video: { facingMode: "environment" } },
        video,
        (result) => {
          if (result) accept(result.getText());
        },
      );
      addEventListener("pagehide", () => controls.stop(), { once: true });
      return;
    }
    const detector = new BarcodeDetector({ formats: ["qr_code"] });
    const stream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: "environment" },
    });
    video.srcObject = stream;
    await video.play();
    async function read() {
      if (video.readyState >= 2) {
        const codes = await detector.detect(video);
        accept(codes[0]?.rawValue);
      }
      if (!document.hidden) setTimeout(read, 500);
      else {
        stream.getTracks().forEach((t) => t.stop());
      }
    }
    read();
  } catch (e) {
    document.querySelector("#scan-feedback").textContent = e.message;
  }
});

let electionId = 0,
  publicToken = "",
  lastFingerprint = "",
  choices = new Set(),
  kind = "valid",
  requestKey = "",
  busy = false,
  focusCandidate = -1,
  followedLive = 0;
const screen = document.querySelector("#election-screen");
// randomUUID is unavailable on HTTP LAN origins. getRandomValues also works there.
function voteRequestKey() {
  if (typeof globalThis.crypto?.randomUUID === "function")
    return globalThis.crypto.randomUUID();
  if (typeof globalThis.crypto?.getRandomValues !== "function")
    throw Error(
      "Este navegador no puede preparar el envío. Abre el acceso web en un navegador actualizado.",
    );
  const bytes = new Uint8Array(24);
  globalThis.crypto.getRandomValues(bytes);
  return Array.from(bytes, (n) => n.toString(16).padStart(2, "0")).join("");
}
let pendingVote = null;
function pendingStorageKey() {
  return "concilio_pending_vote:" + (screen?.dataset.account || "session");
}
function savePendingVote(body) {
  pendingVote = body;
  try {
    if (body) sessionStorage.setItem(pendingStorageKey(), JSON.stringify(body));
    else sessionStorage.removeItem(pendingStorageKey());
  } catch {
    /* Private browsing/storage limits must not interrupt a vote. */
  }
}
function pendingForRound(round) {
  try {
    pendingVote ||= JSON.parse(
      sessionStorage.getItem(pendingStorageKey()) || "null",
    );
  } catch {}
  return pendingVote?.action === "vote" &&
    Number(pendingVote.round_id) === Number(round)
    ? pendingVote
    : null;
}
function imageUrl(photo) {
  let url = API + "?page=file&name=" + encodeURIComponent(photo);
  if (publicToken)
    url +=
      "&election=" + electionId + "&token=" + encodeURIComponent(publicToken);
  return url;
}
function resultSummary(r) {
  const s = el("div", undefined, "stats");
  for (const [label, value] of [
    ["Padrón habilitado", r.eligible],
    ["Votos emitidos", r.cast],
    ["Nulos / abstenciones", r.null + " / " + r.abstain],
    ["No emitieron voto", r.not_cast],
  ]) {
    const b = el("article", undefined, "stat");
    b.append(el("span", label), el("strong", String(value)));
    s.append(b);
  }
  return s;
}
function draw(s) {
  screen.replaceChildren();
  const participantView = !!document.querySelector("#voter-elections");
  if (!participantView) screen.append(el("h2", s.title, "projection-title"));
  if (!participantView && s.position_title)
    screen.append(el("h3", s.position_title, "projection-subtitle"));
  const r = s.round;
  if (!r) {
    screen.append(el("p", "Esperando el inicio de una ronda."));
    return;
  }
  if (participantView && r.status === "closed") {
    screen.append(el("p", "La elección ya ha sido cerrada.", "notice"));
    return;
  }
  if (!participantView && s.elected?.length) {
    const elected = el("section", undefined, "card");
    elected.append(el("h2", "Integrantes electos en este proceso"));
    const grid = el("div", undefined, "candidate-grid");
    for (const c of s.elected) {
      const card = el("article", undefined, "candidate winner");
      if (c.photo) {
        const img = el("img");
        img.src = imageUrl(c.photo);
        img.alt = c.first_name;
        card.append(img);
      } else {
        const img = el("img");
        img.src = "/concilio/public/assets/images/design/user-placeholder.svg";
        img.alt = "Candidato electo sin fotografía";
        card.append(img);
      }
      card.append(
        el("h3", c.first_name + " " + c.last_name),
        el("span", "ELECTO", "green"),
      );
      grid.append(card);
    }
    elected.append(grid);
    screen.append(elected);
  }
  screen.append(
    el(
      "p",
      r.status === "presentation"
        ? "Presentación de candidaturas · aún no se reciben votos"
        : "Ronda " +
            r.number +
            " · " +
            (r.status === "open" ? "Votación abierta" : "Votación cerrada") +
            (participantView
              ? ""
              : " · " + r.voted + " de " + r.eligible + " han votado"),
      "connection",
    ),
  );
  if (r.status === "open") {
    const time = el("p", "", "participant-clock");
    time.dataset.closesAt = r.closes_at;
    screen.append(time);
    updateParticipantClock();
  }
  if (r.privacy === "identifiable" && !publicToken)
    screen.append(
      el(
        "div",
        "Voto identificable. La consulta nominal está restringida a administradores autorizados y queda auditada.",
        "notice warning",
      ),
    );
  const toolbar = el("div", undefined, "projection-toolbar");
  if (publicToken || screen.dataset.readonly) {
    r.candidates.forEach((c, i) => {
      const b = el("button", "Presentar " + c.first_name);
      b.type = "button";
      b.onclick = () => {
        focusCandidate = i;
        draw(s);
      };
      toolbar.append(b);
    });
    const all = el("button", "Ver todas las candidaturas");
    all.onclick = () => {
      focusCandidate = -1;
      draw(s);
    };
    toolbar.append(all);
    screen.append(toolbar);
  }
  if (r.result && !participantView) {
    screen.append(resultSummary(r.result));
    screen.append(
      el(
        "p",
        "Base: " +
          r.result.base +
          " · Umbral aprobado: " +
          r.result.threshold +
          " · " +
          ({
            elected: "Elección resuelta",
            ratified: "Planilla ratificada",
            rejected: "Ratificación rechazada",
            tie: "Empate: se requiere una ronda entre empatados",
            next_round: "Sin mayoría: se requiere siguiente ronda",
          }[r.result.outcome] || r.result.outcome),
        "notice",
      ),
    );
  }
  const grid = el("div", undefined, "candidate-grid");
  r.candidates.forEach((c, i) => {
    if (publicToken && focusCandidate >= 0 && focusCandidate !== i) return;
    const winner = !participantView && r.result?.winners.map(Number).includes(Number(c.id));
    const card = el(
      "article",
      undefined,
      "candidate" +
        (winner ? " winner" : "") +
        (focusCandidate === i ? " focused" : ""),
    );
    if (c.photo) {
      const img = el("img");
      img.src = imageUrl(c.photo);
      img.alt = "Fotografía de " + c.first_name;
      card.append(img);
    } else {
      const img = el("img");
      img.src = "/concilio/public/assets/images/design/user-placeholder.svg";
      img.alt = "Candidato sin fotografía";
      card.append(img);
    }
    card.append(
      el("h3", c.first_name + " " + c.last_name),
      el("span", c.grade, "tag"),
      el("p", c.bio),
    );
    if (winner) {
      const label = el("strong", " ELECTO / RATIFICADO", "green");
      const icon = document.createElement("i");
      icon.className = "fa-solid fa-circle-check";
      icon.setAttribute("aria-hidden", "true");
      label.prepend(icon);
      card.append(label);
    }
    if (r.result && s.method !== "ratification")
      card.append(
        el("strong", String(r.result.tally[c.id] || 0) + " votos", "count"),
      );
    if (r.can_vote && !publicToken && s.method !== "ratification") {
      const label = el("label", undefined, "check");
      const check = el("input");
      check.type = "checkbox";
      check.value = c.id;
      check.checked = choices.has(String(c.id));
      check.onchange = () => {
        if (check.checked) {
          if (choices.size >= r.max_choices) {
            check.checked = false;
            alert(
              "Puedes seleccionar hasta " + r.max_choices + " candidatura(s).",
            );
            return;
          }
          choices.add(String(c.id));
          kind = "valid";
        } else choices.delete(String(c.id));
      };
      label.append(check, el("span", "Seleccionar candidato"));
      card.append(label);
    }
    grid.append(card);
  });
  screen.append(grid);
  if (r.result && s.method === "ratification")
    screen.append(el("p", (s.general_options === "favor_contra" ? "A favor: " : "Sí: ") + r.result.yes + (s.general_options === "favor_contra" ? " · En contra: " : " · No: ") + r.result.no));
  if (r.has_voted) {
    savePendingVote(null);
    screen.append(
      el("div", "Tu voto está registrado en esta ronda.", "notice"),
    );
    if (r.receipt) screen.append(el("p", "Comprobante: " + r.receipt, "hash"));
    return;
  }
  if (r.can_vote && !publicToken) {
    const actions = el("div", undefined, "voting-actions");
    if (s.method === "ratification") kind = kind === "valid" ? "yes" : kind;
    const options =
      s.method === "ratification"
        ? [
            ["yes", s.process_type === "general" ? (s.general_options === "favor_contra" ? "A favor" : "Sí") : "Sí, ratificar"],
            ["no", s.process_type === "general" ? (s.general_options === "favor_contra" ? "En contra" : "No") : "No ratificar"],
          ]
        : [["valid", "Votar candidaturas seleccionadas"]];
    if (r.allow_abstain) options.push(["abstain", "Abstención"]);
    if (r.allow_null) options.push(["null", "Anular mi voto"]);
    for (const [value, label] of options) {
      const b = el("button", label, "secondary");
      b.type = "button";
      if (kind === value) b.classList.add("selected");
      b.onclick = () => {
        kind = value;
        if (value !== "valid") choices.clear();
        draw(s);
      };
      actions.append(b);
    }
    const pending = pendingForRound(r.id);
    const send = el(
      "button",
      pending ? "Reintentar el mismo voto" : "Confirmar y emitir voto",
    );
    if (pending)
      screen.append(
        el(
          "p",
          "Hay un envío pendiente de confirmación. El reintento conserva exactamente tu selección anterior.",
          "notice warning",
        ),
      );
    send.onclick = async () => {
      if (busy) return;
      if (
        !(await window.sirecConfirm({
          title: pending ? "Confirmar envío pendiente" : "Emitir voto",
          message: pending
            ? "Se consultará y reintentará el mismo voto, sin duplicarlo."
            : "El voto será definitivo. ¿Confirmas tu selección?",
          confirmLabel: pending ? "Reintentar" : "Confirmar voto",
        }))
      )
        return;
      busy = true;
      send.disabled = true;
      let body;
      try {
        requestKey = requestKey || voteRequestKey();
        body = pending || {
          action: "vote",
          round_id: r.id,
          kind,
          choices: kind === "valid" ? [...choices] : [],
          request_key: requestKey,
        };
        savePendingVote(body);
        const out = await request("vote", body);
        if (!out.receipt)
          throw Error(
            "El servidor no confirmó el voto. Reintenta la misma solicitud.",
          );
        screen.replaceChildren(
          el(
            "div",
            "Voto recibido. Comprobante: " + out.receipt,
            "vote-confirmation",
          ),
        );
        choices.clear();
        savePendingVote(null);
        lastFingerprint = "";
      } catch (e) {
        if (e.status >= 400 && e.status < 500) {
          savePendingVote(null);
          body = null;
          lastFingerprint = "";
        }
        screen
          .querySelectorAll(".vote-error, .vote-retry")
          .forEach((n) => n.remove());
        screen.append(
          el(
            "p",
            e.message +
              (body
                ? " Usa Reintentar para consultar o enviar exactamente el mismo voto."
                : " Revisa el mensaje y vuelve a intentarlo."),
            "notice warning vote-error",
          ),
        );
        if (body) {
          const retry = el("button", "Reintentar el mismo voto", "vote-retry");
          retry.type = "button";
          retry.onclick = async () => {
            if (busy) return;
            busy = true;
            retry.disabled = true;
            try {
              const out = await request("vote", body);
              if (!out.receipt) throw Error("El servidor no confirmó el voto.");
              screen.replaceChildren(
                el(
                  "p",
                  "Voto registrado. Comprobante: " + out.receipt,
                  "notice vote-confirmation",
                ),
              );
              savePendingVote(null);
              lastFingerprint = "";
            } catch (error) {
              screen.querySelector(".vote-error").textContent = error.message;
            } finally {
              busy = false;
              retry.disabled = false;
            }
          };
          screen.append(retry);
        }
      } finally {
        busy = false;
        send.disabled = !!body && !!pendingForRound(r.id);
      }
    };
    screen.append(
      el(
        "p",
        "Selecciona hasta " +
          r.max_choices +
          " candidato(s). Tu voto es definitivo al confirmarlo.",
      ),
    );
    screen.append(actions, el("br"), send);
  }
}
function updateParticipantClock() {
  const time = screen?.querySelector(".participant-clock");
  if (!time) return;
  const deadline = Date.parse(time.dataset.closesAt.replace(" ", "T"));
  if (!Number.isFinite(deadline)) { time.textContent = "Tiempo de cierre no disponible"; return; }
  const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
  time.textContent = seconds === 0 ? "Tiempo de votación terminado" : "Tiempo restante para votar: " + [Math.floor(seconds / 3600),Math.floor(seconds % 3600 / 60),seconds % 60].map(n => String(n).padStart(2, "0")).join(":");
}
if (screen) setInterval(updateParticipantClock, 1000);
async function update() {
  if (!screen || !electionId || document.hidden || busy) return;
  try {
    const s = await request(
      publicToken
        ? "public&id=" +
            electionId +
            "&token=" +
            encodeURIComponent(publicToken)
        : "state&id=" + electionId,
    );
    const fingerprint = JSON.stringify(s);
    if (screen.dataset.readonly && s.round) s.round.can_vote = false;
    if (fingerprint !== lastFingerprint) {
      const oldRound = screen.dataset.round;
      if (String(s.round?.id) !== oldRound) {
        choices.clear();
        kind = "valid";
        requestKey = "";
        focusCandidate = -1;
        screen.dataset.round = String(s.round?.id);
      }
      lastFingerprint = fingerprint;
      draw(s);
    }
  } catch (e) {
    if (!screen.querySelector(".connection-error"))
      screen.append(el("p", e.message, "connection-error notice warning"));
  }
}
if (screen?.dataset.election) {
  electionId = Number(screen.dataset.election);
  publicToken = screen.dataset.publicToken || "";
  update();
  setInterval(update, 2000);
}
const list = document.querySelector("#voter-elections");
async function loadList() {
  if (
    !list ||
    !Number(list.dataset.edition) ||
    document.querySelector("#mobile-dashboard")?.hidden
  )
    return;
  try {
    const rows = await request("elections&edition=" + list.dataset.edition);
    list.replaceChildren();
    for (const row of rows) {
      const b = el("button", row.title);
      b.onclick = () => {
        electionId = Number(row.id);
        publicToken = "";
        lastFingerprint = "";
        update();
      };
      list.append(b);
    }
    if (!rows.length) {
      list.append(el("p", "No hay votaciones abiertas en esta edición."));
      if (electionId && screen) screen.replaceChildren(el("p", "La elección ya ha sido cerrada.", "notice"));
      electionId = 0;
      followedLive = 0;
      lastFingerprint = "";
      return;
    }
    const live = rows.find((row) => row.status === "active");
    if (live && Number(live.id) !== followedLive) {
      followedLive = Number(live.id);
      electionId = followedLive;
      lastFingerprint = "";
      update();
    } else if (!electionId && rows.length) {
      electionId = Number(rows[0].id);
      update();
    }
  } catch (e) {
    list.textContent = e.message;
  }
}
if (list) {
  if (!document.querySelector("#mobile-login")) loadList();
  setInterval(loadList, 4000);
  setInterval(update, 2000);
}
if (document.querySelector("[data-participation]"))
  setInterval(() => {
    if (!document.hidden) location.reload();
  }, 5000);
const appLogin = document.querySelector("#mobile-login");
if (appLogin) {
  (async () => {
    const feedback = document.querySelector("#mobile-feedback");
    const codeRequest = document.querySelector("#mobile-code-request");
    const codeVerify = document.querySelector("#mobile-code-verify");
    const go = (page) =>
      location.assign(
        "/concilio/public/?page=" + (page === "account" ? "account" : "portal"),
      );
    try {
      const session = await request("session");
      csrf = session.csrf;
      if (session.user) {
        go(session.user.must_reset ? "account" : "portal");
        return;
      }
      appLogin.onsubmit = async (event) => {
        event.preventDefault();
        const submit = appLogin.querySelector('button[type="submit"]');
        submit.disabled = true;
        feedback.textContent = "";
        try {
          const result = await request("login", {
            action: "login",
            username: appLogin.elements.username.value,
            password: appLogin.elements.password.value,
          });
          go(result.page);
        } catch (error) {
          feedback.textContent = error.message;
          submit.disabled = false;
        }
      };
      codeRequest.onsubmit = async (event) => {
        event.preventDefault();
        const submit = codeRequest.querySelector('button[type="submit"]');
        submit.disabled = true;
        feedback.textContent = "";
        try {
          const result = await request("code_request", {
            action: "code_request",
            email: codeRequest.elements.email.value,
          });
          feedback.textContent = result.message;
          codeVerify.hidden = false;
          codeVerify.elements.code.focus();
        } catch (error) {
          feedback.textContent = error.message;
        } finally {
          submit.disabled = false;
        }
      };
      codeVerify.onsubmit = async (event) => {
        event.preventDefault();
        const submit = codeVerify.querySelector('button[type="submit"]');
        submit.disabled = true;
        feedback.textContent = "";
        try {
          await request("code_verify", {
            action: "code_verify",
            code: codeVerify.elements.code.value,
          });
          go("portal");
        } catch (error) {
          feedback.textContent = error.message;
          submit.disabled = false;
        }
      };
    } catch (error) {
      feedback.textContent = error.message;
    }
  })();
}
