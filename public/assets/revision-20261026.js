"use strict";
const revisionToken = () =>
  document.querySelector('meta[name="csrf-token"]')?.content;
const revisionApi = async (name, data) => {
  const response = await fetch("index.php?api=" + name, {
    method: data ? "POST" : "GET",
    credentials: "same-origin",
    cache: "no-store",
    headers:
      data instanceof FormData
        ? { "X-CSRF-Token": revisionToken() }
        : data
          ? {
              "Content-Type": "application/json",
              "X-CSRF-Token": revisionToken(),
            }
          : {},
    body:
      data instanceof FormData ? data : data ? JSON.stringify(data) : undefined,
  });
  let result;
  try {
    result = await response.json();
  } catch {
    throw Error("No se pudo leer la respuesta del servidor.");
  }
  if (!response.ok)
    throw Error(result.error || "No se pudo completar la operación.");
  return result;
};
const revisionText = (tag, text) => {
  const node = document.createElement(tag);
  node.textContent = text ?? "";
  return node;
};
const revisionIcon = (name) => {
  const i = document.createElement("i");
  i.className = "fa-solid fa-" + name;
  i.setAttribute("aria-hidden", "true");
  return i;
};
function revisionNotice(form) {
  let node = form.querySelector("[data-form-status]");
  if (!node) {
    node = revisionText("p", "");
    node.dataset.formStatus = "";
    node.className = "full notice warning";
    node.setAttribute("role", "alert");
    form.querySelector(".form-actions")?.before(node);
  }
  return node;
}
document
  .querySelectorAll("[data-open-dialog]")
  .forEach((button) =>
    button.addEventListener("click", () =>
      document.getElementById(button.dataset.openDialog)?.showModal(),
    ),
  );
document.addEventListener("click", (event) => {
  const button = event.target.closest("[data-close-dialog]");
  if (button) button.closest("dialog").close();
});
document
  .querySelectorAll("dialog[data-open-on-load]")
  .forEach((dialog) => dialog.showModal());
document
  .querySelectorAll("form input[name=action][value=personnel]")
  .forEach((action) => {
    const form = action.form;
    form.elements
      .namedItem("person_id")
      ?.addEventListener("change", async (event) => {
        if (!event.target.value) return;
        try {
          const person = await revisionApi(
            "staff_card&id=" + Number(event.target.value),
          );
          for (const name of ["first_name", "last_name", "phone", "email"])
            form.elements.namedItem(name).value = person[name] ?? "";
        } catch (error) {
          const status = revisionNotice(form);
          status.textContent = error.message;
          status.hidden = false;
        }
      });
  });
document
  .querySelectorAll("form input[name=action][value=election]")
  .forEach((action) => {
    const title = action.form.elements.namedItem("title");
    if (title) title.readOnly = true;
  });
document.querySelectorAll("input[name=method_info]").forEach((input) => {
  const form = input.form,
    method = input.value;
  for (const [name, show] of [
    ["ratification_scope", method === "ratification"],
    ["seats", method === "plurality"],
    ["total_winners", method === "majority"],
    ["threshold", method !== "plurality"],
    ["denominator", method !== "plurality"],
    ["max_choices", method === "plurality"],
  ]) {
    const field = form.elements.namedItem(name);
    if (field) field.closest("label").hidden = !show;
  }
  if (method === "plurality") {
    const fixed = form.elements.namedItem("fixed_votes");
    if (fixed) fixed.closest("label").hidden = true;
  }
});
document.querySelectorAll("form").forEach((form) => {
  const action = form.elements.namedItem("action")?.value;
  if (action === "member" || action === "register")
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      const button = form.querySelector(".form-actions button");
      button.disabled = true;
      const status = revisionNotice(form);
      status.hidden = true;
      try {
        const response = await revisionApi(action, new FormData(form));
        if (action === "register")
          location.href = "?page=registration&id=" + Number(response.id);
        else {
          form.closest("dialog")?.close();
          await refreshDirectory();
        }
      } catch (error) {
        status.textContent = error.message;
        status.hidden = false;
        status.scrollIntoView({ block: "nearest" });
      } finally {
        button.disabled = false;
      }
    });
});
function initialPaymentState(form) {
  const courtesy = form.elements.namedItem("courtesy")?.checked;
  const free =
    Number(form.elements.namedItem("display_cost_cents")?.value) === 0;
  for (const name of ["amount", "reference", "receipt"]) {
    const field = form.elements.namedItem(name);
    if (field) {
      field.required = !courtesy && !free;
      field.disabled = courtesy || free;
    }
  }
}
document
  .querySelectorAll("form input[name=action][value=register]")
  .forEach((input) => {
    const form = input.form;
    initialPaymentState(form);
    form.elements
      .namedItem("courtesy")
      ?.addEventListener("change", () => initialPaymentState(form));
  });
document.addEventListener("sirec-member-selected", async (event) => {
  const form = event.target.closest("form");
  if (form?.elements.namedItem("action")?.value !== "register") return;
  const upload = form.elements.namedItem("photo");
  if (upload) upload.value = "";
  try {
    const member = await revisionApi(
      "member_card&id=" + Number(event.detail.id),
    );
    if (
      Number(form.elements.namedItem("member_id").value) !==
      Number(event.detail.id)
    )
      return;
    const preview = form.querySelector("[data-enrollment-preview]"),
      details = form.querySelector("[data-enrollment-details]"),
      photo = form.querySelector("[data-enrollment-photo]");
    details.replaceChildren(
      revisionText("h3", member.first_name + " " + member.last_name),
      revisionText(
        "p",
        member.com +
          " · " +
          member.grade +
          " · Distrito " +
          (member.district ?? "Invitado"),
      ),
      revisionText(
        "p",
        "Correo: " +
          (member.email || "No registrado") +
          " · Teléfono: " +
          (member.phone || "No registrado"),
      ),
    );
    preview.hidden = false;
    if (form.querySelector("[data-enrollment-com]"))
      form.querySelector("[data-enrollment-com]").value = member.com || "";
    if (form.elements.namedItem("contact_email"))
      form.elements.namedItem("contact_email").value = member.email || "";
    if (form.elements.namedItem("contact_phone"))
      form.elements.namedItem("contact_phone").value = member.phone || "";
    if (member.photo) {
      photo.src = "?page=file&name=" + encodeURIComponent(member.photo);
      photo.hidden = false;
    } else {
      photo.src = "assets/images/design/user-placeholder.svg";
      photo.hidden = false;
    }
    if (upload) upload.closest("label").hidden = false;
  } catch (error) {
    revisionNotice(form).textContent = error.message;
  }
});
document.querySelectorAll("[data-receipt-camera]").forEach((input) =>
  input.addEventListener("change", () => {
    const file = input.files?.[0];
    if (!file) return;
    const receipt = input.closest("form").elements.namedItem("receipt");
    const data = new DataTransfer();
    data.items.add(file);
    receipt.files = data.files;
    input.closest("form").querySelector("[data-receipt-name]").textContent =
      file.name;
    receipt.dispatchEvent(new Event("change"));
  }),
);
document.querySelectorAll("input[name=receipt]").forEach((input) => {
  input.accept = "image/jpeg,image/png,application/pdf";
  input.addEventListener("change", () => {
    const file = input.files?.[0];
    input.setCustomValidity(
      file && file.size >= 4194304
        ? "El comprobante debe pesar menos de 4 MB."
        : "",
    );
    if (!input.checkValidity()) input.reportValidity();
  });
});
document
  .querySelectorAll(
    "input[name=photo],input[name=logo],input[name=institution_logo],input[name=background_image]",
  )
  .forEach((input) => (input.accept = "image/jpeg,image/png,image/webp"));
document.querySelectorAll("[data-com-preview]").forEach((input) => {
  if (Number(input.dataset.existing)) return;
  const form = input.form;
  const update = () => {
    const clean = (name) =>
      (form.elements.namedItem(name)?.value ?? "")
        .trim()
        .normalize("NFD")
        .replace(/\p{Diacritic}/gu, "")
        .toUpperCase();
    const [paternal, maternal] = clean("last_name").split(/\s+/, 2),
      first = clean("first_name"),
      birth = form.elements.namedItem("fecha_nacimiento")?.value.match(/^(\d{2})-(\d{2})-(\d{4})$/);
    if (!paternal || !first || !birth) {
      input.value = "Se calculará automáticamente";
      return;
    }
    const vowels = (paternal.match(/[AEIOU]/g) ?? [])
      .slice(0, 2)
      .join("")
      .padEnd(2, "X");
    input.value =
      vowels +
      (maternal[0] ?? "X") +
      first[0] +
      birth[3].slice(2) + birth[2] + birth[1] +
      String(input.dataset.consecutive).padStart(4, "0");
  };
  for (const name of [
    "first_name",
    "last_name",
    "fecha_nacimiento",
  ])
    form.elements.namedItem(name)?.addEventListener("input", update);
});
document.querySelectorAll('#member-dialog select[name="pastor"]').forEach((pastor) => {
  const controls = ["numero_iglesia", "nombre_iglesia"].map(name => pastor.form.elements.namedItem(name));
  const requiredMark = document.createElement("span");
  requiredMark.className = "required-mark";
  requiredMark.setAttribute("aria-hidden", "true");
  requiredMark.textContent = " *";
  controls[0].closest("label").querySelector("span").append(requiredMark);
  let request, timer;
  const clear = () => {
    clearTimeout(timer);
    request?.abort();
    controls.forEach(input => input.closest("[data-member-church-field]").querySelector("[data-church-results]").replaceChildren());
  };
  const sync = () => {
    const enabled = pastor.value === "1";
    clear();
    controls.forEach(input => {
      input.closest("[data-member-church-field]").hidden = !enabled;
      input.disabled = !enabled;
    });
    controls[0].required = enabled;
    requiredMark.hidden = !enabled;
  };
  pastor.addEventListener("change", sync);
  controls.forEach(input => input.addEventListener("input", () => {
    clear();
    const other = controls.find(field => field !== input);
    other.value = "";
    const q = input.value.trim();
    if (!q) return;
    const results = input.closest("[data-member-church-field]").querySelector("[data-church-results]");
    timer = setTimeout(async () => {
      request = new AbortController();
      try {
        const response = await fetch("index.php?api=church_search&q=" + encodeURIComponent(q), { signal: request.signal });
        if (!response.ok) throw new Error("No se pudo consultar el directorio.");
        const churches = await response.json();
        for (const church of churches) {
          const button = document.createElement("button");
          button.type = "button";
          button.className = "secondary";
          button.textContent = church.numero_iglesia + " · " + church.nombre + " · Distrito " + (church.distrito ?? "—");
          button.addEventListener("click", () => {
            controls[0].value = church.numero_iglesia;
            controls[1].value = church.nombre;
            clear();
          });
          results.append(button);
        }
        if (!churches.length) results.textContent = "Sin iglesias activas que coincidan.";
      } catch (error) {
        if (error.name !== "AbortError") results.textContent = error.message;
      }
    }, 180);
  }));
  sync();
});
document.querySelectorAll('#member-dialog input[name="finado"]').forEach((checkbox) => {
  const date = checkbox.form.elements.namedItem("fecha_fallecimiento");
  const sync = () => {
    date.closest("label").hidden = !checkbox.checked;
    date.required = checkbox.checked;
  };
  checkbox.addEventListener("change", sync);
  sync();
});
let directoryPage = 1,
  directoryAbort;
async function refreshDirectory(page = directoryPage) {
  const form = document.querySelector("[data-directory-filter]");
  if (!form) return;
  directoryPage = page;
  directoryAbort?.abort();
  directoryAbort = new AbortController();
  const status = document.querySelector("[data-directory-status]");
  try {
    const query = new URLSearchParams(new FormData(form));
    query.set("list_page", String(page));
    const response = await fetch("index.php?api=directory&" + query, {
      signal: directoryAbort.signal,
      credentials: "same-origin",
    });
    const result = await response.json();
    if (!response.ok) throw Error(result.error);
    const body = document.querySelector("[data-directory-rows]");
    body.replaceChildren();
    for (const member of result.rows) {
      const row = document.createElement("tr");
      for (const text of [
        member.com,
        member.first_name + " " + member.last_name,
        member.grade_label ?? member.grade,
        member.district ?? "Invitado",
        member.email || "—",
        member.consecutivo ?? "—",
        member.estatus_miembro || "Sin especificar",
      ])
        row.append(revisionText("td", text));
      const qr = document.createElement("a");
      qr.href = "?page=qr&member=" + member.id;
      qr.className = member.has_qr ? "green" : "red";
      qr.title = member.has_qr ? "Ver QR" : "QR pendiente de generar";
      qr.append(revisionIcon("qrcode"));
      row.cells[0].prepend(qr, document.createTextNode(" "));
      const photoIcon = revisionIcon("image");
      photoIcon.classList.add(member.photo ? "green" : "red");
      row.cells[1].prepend(photoIcon, document.createTextNode(" "));
      const cell = document.createElement("td"),
        link = document.createElement("a");
      link.href = "?page=members&edit=" + member.id;
      link.append(
        revisionIcon("pen-to-square"),
        document.createTextNode(" Editar"),
      );
      link.className = "button secondary";
      cell.className = "row-actions";
      const view = revisionText("a", " Ver");
      view.href = "?page=member_view&id=" + member.id;
      view.className = "button secondary";
      view.prepend(revisionIcon("eye"));
      cell.append(view, link);
      const remove = revisionText("button", " Eliminar");
      remove.type = "button";
      remove.className = "secondary";
      remove.dataset.memberArchive = member.id;
      remove.dataset.memberInfo = JSON.stringify(member);
      remove.prepend(revisionIcon("trash-can"));
      cell.append(remove);
      row.append(cell);
      body.append(row);
    }
    const pagination = document.querySelector("[data-directory-pagination]");
    window.sirecPages(pagination, result.page, result.pages, (page) =>
      refreshDirectory(page),
    );
    const total = document.querySelector("[data-directory-total]");
    if (total) total.textContent = "Total de registros: " + result.total;
    status.textContent = result.total ? "" : "No hay coincidencias.";
  } catch (error) {
    if (error.name !== "AbortError" && status)
      status.textContent = error.message;
  }
}
const directoryForm = document.querySelector("[data-directory-filter]");
if (directoryForm) {
  let timer;
  directoryForm.addEventListener("submit", (event) => {
    event.preventDefault();
    refreshDirectory(1);
  });
  directoryForm.addEventListener("input", () => {
    clearTimeout(timer);
    timer = setTimeout(() => refreshDirectory(1), 250);
  });
  directoryForm.addEventListener("change", () => refreshDirectory(1));
  refreshDirectory(1);
}
const quorumScreen = document.querySelector("#quorum-screen");
if (quorumScreen) {
  let running = false,
    lastRows = "";
  const update = async () => {
    if (running || document.hidden) return;
    running = true;
    try {
      const state = await revisionApi(
        "quorum&edition=" +
          quorumScreen.dataset.edition +
          "&date=" +
          quorumScreen.dataset.day,
      );
      for (const key of ["expected", "attended", "minimum"])
        quorumScreen.querySelector("[data-quorum-" + key + "]").textContent =
          state[key];
      quorumScreen.querySelector("[data-quorum-percentage]").textContent =
        state.percentage === null
          ? "Configurar mínimo"
          : state.percentage.toFixed(2) + "%";
      quorumScreen.querySelector("[data-quorum-signal]").className =
        "quorum-signal " + state.signal;
      quorumScreen.querySelector("[data-quorum-label]").textContent = {
        verde: "Quórum alcanzado",
        amarillo: "Cerca del quórum",
        rojo: "Quórum insuficiente",
        sin_configurar: "No se ha definido el quórum",
      }[state.signal];
      quorumScreen.querySelector("[data-quorum-updated]").textContent =
        "Última actualización: " + state.updated;
      const hash = JSON.stringify(state.rows);
      if (hash !== lastRows) {
        const body = quorumScreen.querySelector("[data-quorum-rows]");
        body.replaceChildren();
        for (const person of state.rows) {
          const row = document.createElement("tr");
          const time = new Date(
            person.created_at.replace(" ", "T") + "Z",
          ).toLocaleTimeString("es-MX", {
            timeZone: "America/Mexico_City",
            hour12: false,
          });
          for (const text of [
            time,
            person.com,
            person.first_name + " " + person.last_name,
            person.grade,
            person.district ?? "Invitado",
          ])
            row.append(revisionText("td", text));
          body.append(row);
        }
        lastRows = hash;
      }
    } catch (error) {
      quorumScreen.querySelector("[data-quorum-updated]").textContent =
        "No se pudo actualizar: " + error.message;
    } finally {
      running = false;
    }
  };
  update();
  setInterval(update, 2000);
}
async function updateSeatButton(id) {
  const state = await revisionApi("seat_assignment&id=" + Number(id));
  const button = document.querySelector(
    '[data-seat-picker="' + Number(id) + '"]',
  );
  if (button) {
    const fixed = document.createElement("span");
    fixed.className = "seat-value";
    fixed.dataset.seatFixed = id;
    fixed.replaceChildren(
      revisionIcon("chair"),
      document.createTextNode(
        " Mesa " + state.table_label + " / " + state.label,
      ),
    );
    (button.closest("td") ?? button.parentElement)
      .querySelector('[data-random-seat="' + Number(id) + '"]')
      ?.remove();
    button.replaceWith(fixed);
  }
}
document.addEventListener("click", async (event) => {
  const button = event.target.closest("[data-seat-picker],[data-random-seat]");
  if (!button) return;
  button.disabled = true;
  try {
    if (button.dataset.randomSeat) {
      if (
        !(await window.sirecConfirm({
          title: "Asignar asiento al azar",
          message:
            "Se elegirá un asiento disponible del grado correspondiente. Una vez asignado no podrá cambiarse.",
          confirmLabel: "Asignar asiento",
        }))
      )
        return;
      await revisionApi("seat_random", {
        action: "seat_random",
        id: Number(button.dataset.randomSeat),
      });
      await updateSeatButton(button.dataset.randomSeat);
    } else {
      const dialog = document.querySelector("#seat-picker-dialog");
      const response = await revisionApi(
        "seat_map&id=" + Number(button.dataset.seatPicker),
      );
      dialog.querySelector("[data-seat-content]").innerHTML = response.html;
      dialog.dataset.registration = button.dataset.seatPicker;
      dialog.showModal();
    }
  } catch (error) {
    alert(error.message);
  } finally {
    button.disabled = false;
  }
});
document.addEventListener("submit", async (event) => {
  const form = event.target;
  if (form.elements?.namedItem("action")?.value !== "seat") return;
  event.preventDefault();
  if (
    !(await window.sirecConfirm({
      title: "Asignar asiento",
      message:
        "Confirma el lugar elegido. Una vez asignado no podrá cambiarse.",
      confirmLabel: "Asignar asiento",
    }))
  )
    return;
  const data = new FormData(form);
  if (event.submitter?.name)
    data.set(event.submitter.name, event.submitter.value);
  try {
    await revisionApi("seat", data);
    const outer = form.closest("#seat-picker-dialog");
    if (outer) {
      await updateSeatButton(outer.dataset.registration);
      outer.close();
    } else location.reload();
  } catch (error) {
    alert(error.message);
  }
});
document.addEventListener("dblclick", async (event) => {
  const node = event.target.closest("[data-config-seat]");
  if (!node || node.closest("#seat-picker-dialog")) return;
  try {
    const seat = await revisionApi("seat&id=" + node.dataset.configSeat);
    const dialog = document.createElement("dialog");
    dialog.className = "registration-dialog";
    const form = document.createElement("form");
    form.className = "form-grid";
    const title = revisionText(
      "h2",
      "Mesa " + seat.table_label + " · Silla " + seat.label,
    );
    title.className = "full";
    const label = revisionText("label", "");
    label.className = "check";
    const input = document.createElement("input");
    input.type = "checkbox";
    input.checked = !!Number(seat.disabled);
    label.append(input, document.createTextNode("Bloquear esta silla"));
    const note = revisionText(
      "p",
      "Grado: " + (seat.grado_permitido ?? "Fuera de rango"),
    );
    note.className = "full";
    const save = revisionText("button", "Guardar bloqueo"),
      close = revisionText("button", "Cerrar");
    close.type = "button";
    close.className = "secondary";
    close.addEventListener("click", () => dialog.close());
    const feedback = revisionText("p", "");
    feedback.className = "full";
    form.append(title, note, label, save, close, feedback);
    const root =
      document.querySelector("[data-layout-editor]")?.dataset.layoutEditor ===
      "superadmin";
    if (root) {
      const remove = revisionText("button", "Retirar silla");
      remove.type = "button";
      remove.className = "secondary";
      remove.addEventListener("click", async () => {
        if (
          !(await window.sirecConfirm({
            title: "Retirar silla",
            message: "La silla saldrá del plano y se conservará su historial.",
            confirmLabel: "Retirar silla",
          }))
        )
          return;
        try {
          await revisionApi("layout_change", {
            action: "layout_change",
            edition: seat.edition_id,
            operation: "remove_seat",
            seat_id: seat.id,
          });
          location.reload();
        } catch (error) {
          feedback.textContent = error.message;
        }
      });
      form.append(remove);
    }
    dialog.append(form);
    document.body.append(dialog);
    dialog.addEventListener("close", () => dialog.remove());
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      try {
        await revisionApi("seat_config", {
          action: "seat_config",
          edition: seat.edition_id,
          seat_id: seat.id,
          table_label: seat.table_label,
          label: seat.label,
          disabled: input.checked ? 1 : 0,
          grado_permitido: seat.grado_permitido ?? "",
        });
        node.classList.toggle(
          "taken",
          input.checked ||
            !!Number(seat.occupied) ||
            !!Number(seat.bloqueo_fuera_rango),
        );
        dialog.close();
      } catch (error) {
        feedback.textContent = error.message;
      }
    });
    dialog.showModal();
  } catch (error) {
    alert(error.message);
  }
});
document.querySelectorAll("select[name=threshold]").forEach((select) => {
  const field = select.form.elements.namedItem("fixed_votes");
  const percentage = select.form.elements.namedItem("threshold_percentage");
  const update = () => {
    if (field) field.closest("label").hidden = select.value !== "fixed";
    if (percentage) percentage.closest("label").hidden = select.value !== "percentage";
  };
  select.addEventListener("change", update);
  update();
});
document.querySelectorAll("select[name=period]").forEach((select) => {
  const update = () => {
    const form = select.form;
    for (const name of ["date", "date_from", "date_to"]) {
      const field = form.elements.namedItem(name);
      if (field)
        field.closest("label").hidden =
          name === "date" ? select.value === "range" : select.value !== "range";
    }
  };
  select.addEventListener("change", update);
  update();
});
document.querySelectorAll("[data-church-directory]").forEach((directory) => {
  const form = directory.querySelector("[data-church-search]");
  const results = directory.querySelector("[data-church-list]");
  const error = directory.querySelector("[data-church-error]");
  const sectors = JSON.parse(form.elements.sector.dataset.churchSectors || "{}");
  let pending;
  let debounce;
  function url() {
    const target = new URL(location.href);
    target.search = new URLSearchParams(new FormData(form)).toString();
    return target;
  }
  async function load(target) {
    pending?.abort();
    const request = new AbortController();
    pending = request;
    error.hidden = true;
    try {
      const response = await fetch(target, {signal: request.signal});
      if (!response.ok) throw new Error("No se pudo consultar el directorio.");
      const documentCopy = new DOMParser().parseFromString(await response.text(), "text/html");
      const list = documentCopy.querySelector("[data-church-list]");
      if (!list) throw new Error("No se pudo consultar el directorio.");
      if (request.signal.aborted) return;
      results.replaceChildren(...list.childNodes);
      history.replaceState(history.state, "", target);
    } catch (failure) {
      if (failure.name === "AbortError") return;
      error.textContent = failure.message;
      error.hidden = false;
    }
  }
  function refresh() {
    clearTimeout(debounce);
    load(url());
  }
  form.addEventListener("submit", (event) => {
    event.preventDefault();
    refresh();
  });
  form.addEventListener("change", (event) => {
    if (event.target === form.elements.district) {
      const district = event.target.value;
      const select = form.elements.sector;
      select.replaceChildren(new Option("Todos", ""));
      for (const [id, label] of sectors[district] ?? []) select.add(new Option(label,id));
      select.disabled = !district;
    }
    refresh();
  });
  form.elements.q.addEventListener("input", () => {
    clearTimeout(debounce);
    pending?.abort();
    debounce = setTimeout(refresh,240);
  });
  results.addEventListener("click", (event) => {
    const action = event.target.closest("[data-church-action]");
    if (action && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
      event.preventDefault();
      const dialog = directory.querySelector("[data-church-confirm]");
      const form = dialog.querySelector("form");
      const {churchAction,churchVerb,churchName,churchId,churchActive} = action.dataset;
      const deleting = churchAction === "church_trash";
      form.elements.namedItem("action").value = churchAction;
      form.elements.namedItem("id").value = churchId;
      form.elements.namedItem("church_active").value = churchActive;
      dialog.querySelector("[data-church-confirm-title]").textContent = churchVerb + " iglesia";
      dialog.querySelector("[data-church-confirm-message]").textContent = deleting
        ? "¿Enviar «" + churchName + "» a la papelera? Puedes recuperarla durante 30 días."
        : "¿" + churchVerb + " «" + churchName + "»?";
      const confirm = dialog.querySelector("[data-church-confirm-submit]");
      confirm.textContent = churchVerb + " iglesia";
      confirm.classList.toggle("danger",deleting || churchActive === "0");
      dialog.showModal();
      dialog.querySelector("[data-close-dialog]").focus();
      return;
    }
    const link = event.target.closest(".pagination a");
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    clearTimeout(debounce);
    load(link.href);
  });
});

const churchNumber = document.querySelector("[data-church-number]");
if (churchNumber) {
  const numbers = JSON.parse(churchNumber.dataset.churchNumbers || "{}");
  const district = churchNumber.form.elements.church_district;
  if (Object.keys(numbers).length) {
    const preview = () => { churchNumber.value = numbers[district.value] || "Sin números disponibles"; };
    district.addEventListener("change",preview);
    preview();
  }
}

const gradeDialog = document.querySelector("[data-grade-confirm]");
if (gradeDialog) {
  document.querySelectorAll("[data-confirm-grade]").forEach((button) =>
    button.addEventListener("click", () => {
      gradeDialog.querySelector("[name=grade_key]").value = button.dataset.confirmGrade;
      gradeDialog.querySelector("[data-grade-confirm-message]").textContent =
        "¿Eliminar «" + button.dataset.gradeName + "» del catálogo? Sus referencias se conservarán en el historial.";
      gradeDialog.showModal();
    }),
  );
}

document.querySelectorAll("[data-pastor-picker]").forEach((picker) => {
  const field = picker.querySelector("[name=pastor_com]");
  const results = picker.querySelector("[data-pastor-results]");
  const selected = picker.querySelector("[data-pastor-selected]");
  const status = picker.querySelector("[data-pastor-status]");
  let timer;
  let revision = 0;
  field.autocomplete = "off";
  field.addEventListener("input", () => {
    const query = field.value.trim();
    const current = ++revision;
    clearTimeout(timer);
    results.replaceChildren();
    selected.textContent = "";
    status.textContent = "";
    if (query.length < 2) return;
    timer = setTimeout(async () => {
      try {
        const pastors = await request("pastor_search&q=" + encodeURIComponent(query));
        if (current !== revision) return;
        status.textContent = pastors.length ? "Selecciona un pastor de los resultados." : "No se encontraron pastores con esa clave COM.";
        for (const pastor of pastors) {
          const button = document.createElement("button");
          button.type = "button";
          button.className = "secondary action-button";
          button.textContent = pastor.com + " · " + pastor.nombre + (pastor.district ? " · Distrito " + pastor.district : "");
          button.addEventListener("click", () => {
            field.value = pastor.com;
            selected.textContent = pastor.nombre;
            results.replaceChildren();
            status.textContent = "";
            field.focus();
          });
          results.append(button);
        }
      } catch (error) {
        if (current === revision) status.textContent = error.message;
      }
    }, 200);
  });
});
