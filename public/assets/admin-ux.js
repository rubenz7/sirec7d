"use strict";
document
  .querySelectorAll("[data-open-seats]")
  .forEach((button) =>
    button.addEventListener("click", () =>
      button.parentElement.querySelector("dialog").showModal(),
    ),
  );
document
  .querySelectorAll("[data-close-seats]")
  .forEach((button) =>
    button.addEventListener("click", () => button.closest("dialog").close()),
  );
document.querySelectorAll("[data-old-seat-config]").forEach((node) =>
  node.addEventListener("dblclick", async () => {
    try {
      const seat = await request("seat&id=" + Number(node.dataset.dragSeat));
      const dialog = document.createElement("dialog");
      dialog.className = "registration-dialog";
      const form = document.createElement("form");
      form.className = "form-grid";
      const title = document.createElement("h2");
      title.className = "full";
      title.textContent = `Mesa ${seat.table_label} · Silla ${seat.label}`;
      form.append(title);
      const label = document.createElement("label");
      label.textContent = "Grado permitido";
      const grade = document.createElement("select");
      grade.name = "grado_permitido";
      for (const [value, text] of Object.entries({
        "": "Cualquier grado",
        ministro: "Ministro",
        diacono: "Diácono",
        obrero: "Obrero",
        misionero: "Misionero",
      })) {
        const option = document.createElement("option");
        option.value = value;
        option.textContent = text;
        grade.append(option);
      }
      grade.value = seat.grado_permitido ?? "";
      label.append(grade);
      form.append(label);
      const disabledLabel = document.createElement("label");
      disabledLabel.className = "check";
      const disabled = document.createElement("input");
      disabled.type = "checkbox";
      disabled.checked = !!Number(seat.disabled);
      disabledLabel.append(disabled, document.createTextNode("Bloquear silla"));
      form.append(disabledLabel);
      const feedback = document.createElement("p");
      feedback.className = "full";
      feedback.setAttribute("role", "status");
      const actions = document.createElement("div");
      actions.className = "form-actions";
      const save = document.createElement("button"),
        close = document.createElement("button");
      save.textContent = "Guardar";
      close.textContent = "Cancelar";
      close.type = "button";
      close.addEventListener("click", () => dialog.close());
      actions.append(save, close);
      form.append(feedback, actions);
      dialog.append(form);
      document.body.append(dialog);
      dialog.showModal();
      dialog.addEventListener("close", () => dialog.remove());
      form.addEventListener("submit", async (event) => {
        event.preventDefault();
        save.disabled = true;
        try {
          await request("seat_config", {
            action: "seat_config",
            edition: seat.edition_id,
            seat_id: seat.id,
            table_label: seat.table_label,
            label: seat.label,
            disabled: disabled.checked ? 1 : 0,
            grado_permitido: grade.value,
          });
          node.classList.toggle(
            "taken",
            disabled.checked || !!Number(seat.occupied),
          );
          node.title = `Mesa ${seat.table_label} · Asiento ${seat.label} · ${grade.value || "Cualquier grado"}`;
          dialog.close();
        } catch (error) {
          feedback.textContent = error.message;
        } finally {
          save.disabled = false;
        }
      });
    } catch (error) {
      window.alert(error.message);
    }
  }),
);
document.querySelectorAll(".auditorium-grid").forEach((grid) => {
  let moving;
  let busy = false;
  const delta = (event, origin) => {
    const box = grid.getBoundingClientRect();
    return [
      Math.round((event.clientX - origin.x) / (box.width / 34)),
      Math.round((event.clientY - origin.y) / (box.height / 55)),
    ];
  };
  const region = (node) => {
    const style = getComputedStyle(node);
    return [style.gridRowStart,style.gridColumnStart,style.gridRowEnd,style.gridColumnEnd].map(Number);
  };
  async function apply(origin, dx, dy) {
    if (busy || (!dx && !dy)) return;
    busy = true;
    const { node, resize } = origin;
    const table = node.dataset.dragTable;
    try {
      if (resize) {
        const [row,column,rowEnd,columnEnd] = region(node);
        const width = Math.max(1,columnEnd-column+dx);
        const height = Math.max(1,rowEnd-row+dy);
        await request('layout_change', {
          action:'layout_change', edition:node.dataset.edition, operation:'resize_table', table, width, height,
        });
        node.style.gridArea = [row,column,row+height,column+width].join(' / ');
      } else {
        await request('seat_move', {
          action:'seat_move', edition:node.dataset.edition, table:table ?? '', seat_id:node.dataset.dragSeat ?? 0, dx, dy,
        });
        const nodes = table ? [node,...grid.querySelectorAll('.seat-table-'+Number(table))] : [node];
        nodes.forEach((item) => {
          const [row,column,rowEnd,columnEnd] = region(item);
          item.style.gridArea = [row+dy,column+dx,rowEnd+dy,columnEnd+dx].join(' / ');
        });
      }
    } catch (error) {
      window.alert(error.message);
    } finally {
      busy = false;
    }
  }
  grid.addEventListener('dragstart', (event) => {
    const node = event.target.closest('[data-drag-table],[data-drag-seat]');
    if (!node || moving?.pointer !== undefined) return event.preventDefault();
    moving = {node,x:event.clientX,y:event.clientY};
    event.dataTransfer.setData('text/plain','sirec-seat-layout');
    event.dataTransfer.effectAllowed = 'move';
  });
  grid.addEventListener('dragover', (event) => { if (moving) event.preventDefault(); });
  grid.addEventListener('drop', (event) => {
    if (!moving) return;
    event.preventDefault();
    const origin = moving;
    moving = null;
    apply(origin,...delta(event,origin));
  });
  grid.addEventListener('dragend', () => { if (moving?.pointer === undefined) moving = null; });
  grid.addEventListener('pointerdown', (event) => {
    const node = event.target.closest('[data-drag-table],[data-drag-seat]');
    const resize = Boolean(event.target.closest('[data-table-resize]'));
    if (!node || (!resize && event.pointerType === 'mouse') || event.button !== 0) return;
    moving = {node,resize,x:event.clientX,y:event.clientY,pointer:event.pointerId};
    grid.setPointerCapture(event.pointerId);
  });
  grid.addEventListener('pointerup', (event) => {
    if (moving?.pointer !== event.pointerId) return;
    const origin = moving;
    moving = null;
    const [dx,dy] = delta(event,origin);
    if (dx || dy) apply(origin,dx,dy);
  });
  grid.addEventListener('pointercancel', () => { moving = null; });
  grid.addEventListener('keydown', (event) => {
    const handle = event.target.closest('[data-table-resize]');
    const direction = {ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[event.key];
    if (!handle || !direction) return;
    event.preventDefault();
    apply({node:handle.closest('[data-drag-table]'),resize:true},...direction);
  });
});
document.querySelectorAll("[data-registration-edit]").forEach((button) =>
  button.addEventListener("click", async () => {
    const dialog = document.createElement("dialog");
    dialog.className = "registration-dialog";
    const form = document.createElement("form");
    form.className = "form-grid";
    const title = document.createElement("h2");
    title.textContent = "Editar inscripción";
    title.className = "full";
    form.append(title);
    const message = document.createElement("p");
    message.className = "full";
    message.setAttribute("role", "status");
    try {
      const data = await request(
        "registration&id=" +
          encodeURIComponent(button.dataset.registrationEdit),
      );
      for (const [name, label] of Object.entries({
        first_name: "Nombre(s)",
        last_name: "Apellidos",
        email: "Correo electrónico",
        phone: "Teléfono",
      })) {
        const field = document.createElement("label");
        field.textContent = label;
        const input = document.createElement("input");
        input.name = name;
        input.value = data[name] ?? "";
        input.type = name === "email" ? "email" : "text";
        input.required = name === "first_name" || name === "last_name";
        field.append(input);
        form.append(field);
      }
      const actions = document.createElement("div");
      actions.className = "form-actions";
      const save = document.createElement("button"),
        close = document.createElement("button");
      save.textContent = "Guardar cambios";
      close.textContent = "Cancelar";
      close.type = "button";
      close.className = "secondary";
      close.addEventListener("click", () => dialog.close());
      actions.append(save, close);
      form.append(message, actions);
      dialog.append(form);
      document.body.append(dialog);
      dialog.addEventListener("close", () => dialog.remove());
      dialog.showModal();
      form.addEventListener("submit", async (event) => {
        event.preventDefault();
        save.disabled = true;
        try {
          const response = await request("registration_edit", {
            action: "registration_edit",
            id: data.id,
            ...Object.fromEntries(new FormData(form)),
          });
          const name = button.closest("tr").cells[1].querySelector("strong");
          name.textContent =
            response.registration.first_name +
            " " +
            response.registration.last_name;
          dialog.close();
        } catch (error) {
          message.textContent = error.message;
        } finally {
          save.disabled = false;
        }
      });
    } catch (error) {
      window.alert(error.message);
      dialog.remove();
    }
  }),
);
document.querySelectorAll("[data-registration-cancel]").forEach((button) =>
  button.addEventListener("click", async () => {
    if (
      !(await window.sirecConfirm({
        title: "Eliminar inscripción",
        message:
          "Se conservarán el historial, los pagos y la auditoría como inscripción cancelada.",
        confirmLabel: "Eliminar inscripción",
      }))
    )
      return;
    try {
      await request("status", {
        action: "status",
        id: button.dataset.registrationCancel,
        status: "cancelled",
      });
      button
        .closest("tr")
        .dispatchEvent(new CustomEvent("sirec-row-removed", { bubbles: true }));
    } catch (error) {
      window.alert(error.message);
    }
  }),
);
document.querySelectorAll("[data-password-toggle]").forEach((toggle) => {
  toggle.addEventListener("change", () =>
    toggle
      .closest("form")
      .querySelectorAll('input[name="password"]')
      .forEach((input) => (input.type = toggle.checked ? "text" : "password")),
  );
});
document.querySelectorAll("[data-member-search]").forEach((input) => {
  const area = input.closest(".member-search"),
    hidden = area.querySelector('[name="member_id"]'),
    results = area.querySelector("[data-member-results]"),
    selected = area.querySelector("[data-member-selected]");
  let timer, controller;
  input.addEventListener("input", () => {
    hidden.value = "";
    selected.textContent = "";
    results.replaceChildren();
    input.setCustomValidity("Selecciona un miembro de los resultados.");
    clearTimeout(timer);
    controller?.abort();
    if (input.value.trim().length < 2) return;
    timer = setTimeout(async () => {
      controller = new AbortController();
      try {
        const form = area.closest("form");
        const edition = form?.elements.namedItem("edition")?.value || "0";
        const isRegistration = form?.elements.namedItem("action")?.value === "register";
        const response = await fetch(
          "index.php?api=members&edition=" + encodeURIComponent(edition) + "&q=" + encodeURIComponent(input.value.trim()),
          { signal: controller.signal },
        );
        const data = await response.json();
        results.replaceChildren();
        if (!response.ok)
          throw new Error(data.error || "No se pudo consultar el directorio.");
        if (!data.length) results.textContent = "No hay coincidencias.";
        data.forEach((member) => {
          const button = document.createElement("button");
          button.type = "button";
          button.className = "member-result secondary";
          button.textContent = `${member.com} · ${member.first_name} ${member.last_name} · ${member.grade} · Distrito ${member.district ?? "—"}`;
          button.addEventListener("click", () => {
            if (isRegistration && Number(member.inscrito_edicion)) {
              hidden.value = "";
              input.setCustomValidity("El conciliar seleccionado ya está inscrito a esta edición del concilio.");
              selected.textContent = "El conciliar seleccionado ya está inscrito a esta edición del concilio.";
              results.replaceChildren();
              return;
            }
            hidden.value = member.id;
            input.value = `${member.com} · ${member.first_name} ${member.last_name}`;
            selected.textContent = area
              .closest("form")
              ?.querySelector("[data-enrollment-preview]")
              ? ""
              : button.textContent;
            area.dispatchEvent(
              new CustomEvent("sirec-member-selected", {
                bubbles: true,
                detail: member,
              }),
            );
            input.setCustomValidity("");
            results.replaceChildren();
          });
          results.append(button);
        });
      } catch (error) {
        if (error.name !== "AbortError") results.textContent = error.message;
      }
    }, 250);
  });
  input.required = true;
  input.setCustomValidity("Selecciona un miembro de los resultados.");
});

// Compact pagination shared by static lists and server-side directory.
window.sirecPages = (container, page, pages, go) => {
  container.replaceChildren();
  const add = (label, value, disabled = false) => {
    const button = document.createElement("button");
    button.type = "button";
    button.className = "page-link";
    button.textContent = label;
    button.disabled = disabled;
    if (value === page && label === String(page)) {
      button.classList.add("active");
      button.setAttribute("aria-current", "page");
    }
    button.addEventListener("click", () => go(value));
    container.append(button);
  };
  add("Anterior", page - 1, page <= 1);
  let last = 0;
  for (let p = 1; p <= pages; p++) {
    if (pages > 8 && p !== 1 && p !== pages && Math.abs(p - page) > 2) continue;
    if (last && p - last > 1) {
      const dots = document.createElement("span");
      dots.textContent = "…";
      container.append(dots);
    }
    add(String(p), p);
    last = p;
  }
  add("Siguiente", page + 1, page >= pages);
};
document.querySelectorAll(".table-wrap").forEach((wrap) => {
  if (
    wrap.hasAttribute("data-server-list") ||
    wrap.hasAttribute("data-no-pagination")
  )
    return;
  const table = wrap.querySelector("table"),
    tbody = table.tBodies[0],
    rows = [...tbody.rows].filter((row) => !row.querySelector(".empty-state"));
  let page = 1,
    pageSize = Number(wrap.dataset.pageSize) || 25,
    direction = 1,
    sortIndex = -1;
  const top = document.createElement("div");
  top.className = "list-summary";
  const total = document.createElement("strong"),
    size = document.createElement("select");
  size.setAttribute("aria-label", "Filas por página");
  for (const n of [...new Set([pageSize, 25, 50, 100])]) {
    const option = document.createElement("option");
    option.value = n;
    option.textContent = n + " por página";
    size.append(option);
  }
  top.append(total, size);
  wrap.before(top);
  const controls = document.createElement("nav");
  controls.className = "pagination";
  controls.setAttribute("aria-label", "Páginas del listado");
  wrap.after(controls);
  const draw = () => {
    const pages = Math.max(1, Math.ceil(rows.length / pageSize));
    page = Math.min(page, pages);
    rows.forEach((row, i) => {
      row.hidden = i < (page - 1) * pageSize || i >= page * pageSize;
      tbody.append(row);
    });
    total.textContent = "Total de registros: " + rows.length;
    window.sirecPages(controls, page, pages, (next) => {
      page = next;
      draw();
    });
  };
  wrap.addEventListener("sirec-row-removed", (event) => {
    const row = event.target.closest("tr"),
      i = rows.indexOf(row);
    if (i >= 0) rows.splice(i, 1);
    row.remove();
    draw();
  });
  size.addEventListener("change", () => {
    pageSize = Number(size.value);
    page = 1;
    draw();
  });
  [...table.tHead.rows[0].cells].forEach((th, index) => {
    if (/acciones|acción|revisar|archivo/i.test(th.textContent)) return;
    const button = document.createElement("button");
    button.type = "button";
    button.className = "sort-button";
    button.textContent = th.textContent + " ";
    const icon = document.createElement("i");
    icon.className = "fa-solid fa-sort";
    button.append(icon);
    th.replaceChildren(button);
    button.addEventListener("click", () => {
      direction = sortIndex === index ? -direction : 1;
      sortIndex = index;
      rows.sort(
        (a, b) =>
          a.cells[index].textContent
            .trim()
            .localeCompare(b.cells[index].textContent.trim(), "es", {
              numeric: true,
              sensitivity: "base",
            }) * direction,
      );
      page = 1;
      draw();
    });
  });
  window.addEventListener("beforeprint", () =>
    rows.forEach((row) => (row.hidden = false)),
  );
  window.addEventListener("afterprint", draw);
  draw();
});

const settingsForm = document.querySelector(
  'form input[name="action"][value="edition"]',
)?.form;
if (settingsForm) {
  const sections = {
    Evento: [
      "title",
      "slogan",
      "kind",
      "starts_on",
      "ends_on",
      "venue",
      "address",
      "contact_phone",
      "contact_email",
      "quorum_minimum",
    ],
    "Registro y pagos": [
      "cost",
      "courtesy_cost",
      "registration_start",
      "registration_end",
      "max_payments",
      "courtesy_label",
      "capacity_obrero",
      "capacity_diacono",
      "capacity_ministro",
      "registration_enabled",
      "self_registration",
      "show_income",
      "participant_print_badge",
      "participant_attendance_meals",
    ],
    "Recinto y asientos": [
      "background_image",
      ...["ministro", "diacono", "obrero"].flatMap((grade) => [
        `range_${grade}_from`,
        `range_${grade}_to`,
        `range_${grade}_color`,
      ]),
    ],
    Elecciones: [
      "allow_deacons",
      "allow_workers",
      "quorum_deacons",
      "allow_null",
      "nonvoter_policy",
      "identity_report",
      "default_max_choices",
      "general_process_name",
      "default_threshold",
      "default_threshold_percentage",
      "duration_seconds",
      "election_process_name",
      "presentation_all_style",
      "presentation_single_style",
    ],
    "Imagen y pie de página": [
      "primary_color",
      "secondary_color",
      "logo",
      "institution_logo",
      "footer_left",
      "footer_right",
      "privacy_url",
    ],
    Correo: [
      "confirmation_message",
      "smtp_host",
      "smtp_user",
      "smtp_from",
      "smtp_port",
      "smtp_encryption",
      "smtp_password",
    ],
  };
  const tabs = document.createElement("div");
  tabs.className = "settings-tabs";
  tabs.setAttribute("role", "tablist");
  settingsForm.before(tabs);
  const panels = [];
  settingsForm
    .querySelectorAll(":scope > .section-title")
    .forEach((node) => node.remove());
  Object.entries(sections).forEach(([name, fields], index) => {
    const panel = document.createElement("div");
    panel.className = "form-grid settings-panel";
    panel.id = "settings-panel-" + index;
    panel.setAttribute("role", "tabpanel");
    fields.forEach((name) => {
      const input = settingsForm.elements.namedItem(name);
      const label = input?.closest("label");
      if (label) panel.append(label);
    });
    if (name === 'Recinto y asientos') {
      for (const grade of ['ministro','diacono','obrero']) {
        const row = document.createElement('div');
        row.className = 'full seat-range-row';
        for (const part of ['from','to','color']) {
          const label = panel.querySelector('[name="range_'+grade+'_'+part+'"]')?.closest('label');
          if (label) row.append(label);
        }
        panel.append(row);
      }
      const seatLink = settingsForm.querySelector('[data-settings-seat-link]');
      if (seatLink) panel.prepend(seatLink);
    }
    const button = document.createElement("button");
    button.type = "button";
    button.textContent = name;
    button.setAttribute("role", "tab");
    button.setAttribute("aria-controls", panel.id);
    button.addEventListener("click", () =>
      panels.forEach((item) => {
        item.panel.hidden = item !== entry;
        item.button.setAttribute("aria-selected", String(item === entry));
      }),
    );
    const entry = { panel, button };
    panels.push(entry);
    tabs.append(button);
    settingsForm.insertBefore(
      panel,
      settingsForm.querySelector(".form-actions"),
    );
    panel.hidden = index !== 0;
    button.setAttribute("aria-selected", String(index === 0));
  });
  const smtpTest = settingsForm.querySelector("[data-smtp-test]");
  if (smtpTest) {
    panels.find((item) => item.button.textContent === "Correo")?.panel.append(smtpTest);
    const recipient = smtpTest.querySelector("[data-smtp-recipient]");
    const send = smtpTest.querySelector("[data-smtp-send]");
    const status = smtpTest.querySelector("[data-smtp-status]");
    const names = ["smtp_host", "smtp_user", "smtp_from", "smtp_port", "smtp_encryption", "smtp_password"];
    const initial = Object.fromEntries(names.map((name) => [name, settingsForm.elements.namedItem(name)?.value ?? ""]));
    send.addEventListener("click", async () => {
      if (!recipient.checkValidity() || !recipient.value.trim()) {
        status.textContent = "Escribe un correo de destino válido.";
        return;
      }
      if (names.some((name) => (settingsForm.elements.namedItem(name)?.value ?? "") !== initial[name])) {
        status.textContent = "Guarda primero los cambios de SMTP para probar la configuración actualizada.";
        return;
      }
      send.disabled = true;
      status.textContent = "Enviando correo de prueba…";
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), 25000);
      try {
        const response = await fetch("?api=smtp_test", {
          method: "POST",
          credentials: "same-origin",
          signal: controller.signal,
          headers: { "Content-Type": "application/json", "X-CSRF-Token": settingsForm.elements.namedItem("csrf").value },
          body: JSON.stringify({ action: "smtp_test", edition: Number(settingsForm.elements.namedItem("id").value), recipient: recipient.value.trim() }),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "No se pudo enviar el correo.");
        status.textContent = result.message;
      } catch (error) {
        status.textContent = error.name === "AbortError" ? "La prueba tardó demasiado. El resultado es incierto: revisa el correo antes de reintentar y verifica la conexión SMTP." : (error.message || "No se pudo contactar al servidor.");
      } finally {
        clearTimeout(timer);
        send.disabled = false;
      }
    });
  }
  settingsForm.addEventListener(
    "invalid",
    (event) => {
      const panel = event.target.closest(".settings-panel");
      if (panel) panels.find((item) => item.panel === panel)?.button.click();
    },
    true,
  );
}

const createElectionForm = document.querySelector('form input[name="action"][value="election"]')?.form;
if (createElectionForm) {
  const kind = createElectionForm.elements.namedItem('process_type');
  const updateProcessType = () => {
    const general = kind?.value === 'general';
    const title = createElectionForm.elements.namedItem('title');
    if (title) {
      title.value = createElectionForm.elements.namedItem(general ? 'general_title_preview' : 'admin_title_preview')?.value || '';
      title.readOnly = true;
    }
    for (const name of ['subject','general_options']) {
      const field = createElectionForm.elements.namedItem(name);
      if (field) field.closest('label').hidden = !general;
      if (field && name === 'subject') field.required = general;
    }
    for (const name of ['position_id','method']) {
      const field = createElectionForm.elements.namedItem(name);
      if (field) field.closest('label').hidden = general;
    }
  };
  kind?.addEventListener('change', updateProcessType);
  updateProcessType();
}

const dualForms = [...document.querySelectorAll('form input[name="action"][value="archive_together"], form input[name="action"][value="minutes_remove"]')].map(input => input.form);
for (const archiveDualForm of dualForms) {
  const purpose = archiveDualForm.elements.namedItem('action')?.value === 'minutes_remove' ? 'minutes' : 'archive';
  for (const name of ['username_first','username_second']) {
    const input = archiveDualForm.elements.namedItem(name);
    if (!input) continue;
    const result = document.createElement('small');
    result.setAttribute('aria-live', 'polite');
    input.closest('label').append(result);
    let timer, controller;
    input.addEventListener('input', () => {
      clearTimeout(timer); controller?.abort(); result.textContent = '';
      if (input.value.trim().length < 2) return;
      timer = setTimeout(async () => {
        controller = new AbortController();
        try {
          const response = await fetch('?api=archive_admin&purpose=' + purpose + '&username=' + encodeURIComponent(input.value.trim()), {signal: controller.signal});
          const data = await response.json();
          result.textContent = response.ok && data.name ? data.name : 'No se encontró un administrador habilitado.';
        } catch (error) { if (error.name !== 'AbortError') result.textContent = 'No se pudo consultar el usuario.'; }
      }, 300);
    });
  }
}

// Rules and opening are separate operations; never silently open with unsaved rules.
const rulesForm = document.querySelector(
  'form input[name="action"][value="rules"]',
)?.form;
const openingForm = document.querySelector(
  'form input[name="action"][value="open"]',
)?.form;
if (rulesForm && openingForm) {
  rulesForm.classList.add("election-rules-form");
  let dirtyRules = false;
  for (const event of ["change", "input"])
    rulesForm.addEventListener(event, () => {
      dirtyRules = true;
      const button = openingForm.querySelector('button[type="submit"], .form-actions button');
      if (button) button.disabled = true;
      const hint = openingForm.querySelector('[data-open-rules-hint]');
      if (hint) { hint.hidden = false; hint.textContent = 'Guarda las reglas modificadas antes de iniciar la elección.'; }
    });
  openingForm.addEventListener("submit", (event) => {
    if (!dirtyRules) return;
    event.preventDefault();
    let message = openingForm.querySelector("[data-unsaved-rules]");
    if (!message) {
      message = document.createElement("p");
      message.dataset.unsavedRules = "";
      message.className = "notice warning full";
      openingForm.prepend(message);
    }
    message.textContent =
      "Hay cambios sin guardar en Reglas y publicación. Pulsa «Guardar reglas» antes de iniciar la elección.";
    message.scrollIntoView({ behavior: "smooth", block: "center" });
  });
}
