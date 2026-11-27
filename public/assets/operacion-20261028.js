"use strict";
document.querySelectorAll("[data-manual-mail-preview]").forEach((preview) => {
  const examples = JSON.parse(preview.dataset.examples),
    form = preview.closest("form");
  const update = () => {
    for (const [name, target] of [
      ["mail_subject", "[data-mail-preview-subject]"],
      ["mail_body", "[data-mail-preview-body]"],
    ])
      preview.querySelector(target).textContent = form.elements
        .namedItem(name)
        .value.replace(/\{([a-z_]+)\}/g, (m, key) => examples[key] ?? m);
  };
  form.addEventListener("input", update);
  update();
});
window.sirecConfirm = ({
  title = "Confirmar acción",
  message = "",
  record = null,
  danger = false,
  confirmLabel = "Confirmar",
} = {}) =>
  new Promise((resolve) => {
    const dialog = document.createElement("dialog");
    dialog.className = "confirmation-dialog operation-dialog";
    const heading = revisionText("h2", title),
      text = revisionText("p", message),
      actions = document.createElement("div"),
      cancel = revisionText("button", "Cancelar"),
      confirmButton = revisionText("button", confirmLabel);
    actions.className = "modal-actions";
    cancel.type = confirmButton.type = "button";
    cancel.className = "secondary";
    confirmButton.className = "danger";
    dialog.append(heading);
    if (record) {
      const box = document.createElement("div");
      box.className = "confirmation-person";
      const image = document.createElement("img");
      image.alt = "Fotografía del registro";
      image.src = record.photo
        ? record.photo.startsWith("?") || record.photo.startsWith("assets/")
          ? record.photo
          : "?page=file&name=" + encodeURIComponent(record.photo)
        : "assets/images/design/user-placeholder.svg";
      const data = document.createElement("div");
      data.append(
        revisionText("strong", record.name || ""),
        revisionText("p", record.com || ""),
      );
      box.append(image, data);
      dialog.append(box);
    }
    dialog.append(text);
    actions.append(cancel, confirmButton);
    dialog.append(actions);
    document.body.append(dialog);
    let result = false;
    cancel.onclick = () => dialog.close();
    confirmButton.onclick = () => {
      result = true;
      dialog.close();
    };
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
const recordContext = () => {
  const box = document.querySelector("[data-record-id]");
  return box
    ? {
        name: box.dataset.recordName,
        com: box.dataset.recordCom,
        photo: box.dataset.recordPhoto,
      }
    : null;
};
window.sirecFormConfirmation = async (form, action) => {
  if (action === "participant_reset")
    return sirecConfirm({
      title: "Restablecer acceso personal",
      message:
        "Se cerrarán las sesiones anteriores y el titular deberá cambiar la contraseña temporal al ingresar.",
      confirmLabel: "Restablecer acceso",
    });
  const value = (name) => form.elements.namedItem(name)?.value || "";
  const record = recordContext();
  let options;
  if (action === "status")
    return sirecConfirm({
      title: "Actualizar estado",
      message:
        value("status") === "cancelled"
          ? "Se cancelará la inscripción y se liberará su asiento. Podrás restaurarla desde la papelera durante 30 días."
          : "El estado cambiará de acuerdo con las validaciones autorizadas. Administración nacional puede reabrir aprobaciones; los sobreveedores no.",
      record,
      danger: value("status") === "cancelled",
      confirmLabel: "Actualizar estado",
    });
  if (action === "receipt_remove")
    options = {
      title: "Eliminar pago " + value("_payment_number"),
      message:
        "Se eliminará este pago por $" +
        value("_payment_amount") +
        " y su comprobante de la inscripción. El saldo y el cupo de abonos se recalcularán. Esta acción no se puede deshacer.",
      record,
      danger: true,
      confirmLabel: "Eliminar pago",
    };
  else if (action === "confirm")
    options = {
      title:
        value("status") === "confirmed"
          ? "Confirmar pago"
          : value("status") === "rejected"
            ? "Rechazar pago"
            : "Reabrir pago",
      message:
        "El pago " +
        value("_payment_number") +
        " por $" +
        value("_payment_amount") +
        " cambiará de estado. Sólo el superadministrador podrá modificar esta decisión posteriormente.",
      record,
      confirmLabel: "Aplicar decisión",
      danger: value("status") === "rejected",
    };
  else if (action === "review")
    options = {
      title:
        value("approved") === "0" ? "Reabrir validación" : "Aprobar validación",
      message:
        value("approved") === "0"
          ? "La inscripción volverá al estado que corresponda según la otra validación."
          : "Una vez aprobada, esta validación no podrá deshacerse por administradores. Sólo el superadministrador podrá cambiarla.",
      record,
      confirmLabel: value("approved") === "0" ? "Reabrir" : "Aprobar",
    };
  else if (action === "document_approve")
    options = {
      title: "Validar documento",
      message: "¿Confirmas la validación de " + value("_document_title") + "?",
      record,
      confirmLabel: "Validar documento",
    };
  else if (action === "document_remove")
    options = {
      title: "Eliminar documento",
      message:
        "Se retirará " +
        value("_document_title") +
        ". Esta acción no se puede deshacer; podrás cargar un nuevo documento.",
      record,
      danger: true,
      confirmLabel: "Eliminar documento",
    };
  else if (action === "cancel_edition")
    options = {
      title: "Cancelar edición",
      message:
        "La edición se cerrará y su historial se conservará. Esta acción no se puede deshacer desde el panel. Después podrás crear una copia extraordinaria.",
      danger: true,
      confirmLabel: "Cancelar edición",
    };
  else if (action === "clone_extra")
    options = {
      title: "Crear edición extraordinaria",
      message:
        "Se copiarán participantes, personal, pagos, documentos, asistencia y distribución. Los votos y rondas se conservarán en la edición original; no se emitirán correos masivos por esta copia.",
      confirmLabel: "Crear copia extraordinaria",
    };
  else if (action === "mail_receipt" || action === "admin_message")
    options = {
      title: "Enviar correo",
      message:
        "El mensaje se enviará al correo registrado del conciliar mediante el servicio SMTP de esta edición.",
      record,
      confirmLabel: "Enviar correo",
    };
  else if (["member_archive", "staff_retire"].includes(action))
    options = {
      title: "Confirmar retiro",
      message:
        "El registro saldrá del listado activo y se conservará su historial. Confirma si deseas continuar.",
      danger: true,
      confirmLabel: "Confirmar retiro",
    };
  return options ? window.sirecConfirm(options) : true;
};
document.addEventListener(
  "click",
  async (event) => {
    const edit = event.target.closest("[data-registration-edit]"),
      remove = event.target.closest("[data-registration-cancel]");
    if (!edit && !remove) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    const button = edit || remove,
      id = Number(
        edit?.dataset.registrationEdit || remove.dataset.registrationCancel,
      );
    button.disabled = true;
    try {
      const data = await revisionApi("registration&id=" + id);
      if (remove) {
        const accepted = await sirecConfirm({
          title: "Eliminar inscripción",
          message:
            "La inscripción de este conciliar quedará cancelada y se liberará su asiento. Podrás restaurarla desde la papelera durante 30 días. El historial se conserva para auditoría.",
          record: {
            name: data.first_name + " " + data.last_name,
            com: data.com,
            photo: data.photo,
          },
          danger: true,
          confirmLabel: "Eliminar inscripción",
        });
        if (!accepted) return;
        await revisionApi("status", {
          action: "status",
          id,
          status: "cancelled",
        });
        if (window.refreshRegistrations) await refreshRegistrations();
        sirecToast(
          "Inscripción cancelada. El registro permanece visible con estado Cancelado.",
        );
        return;
      }
      const dialog = document.createElement("dialog");
      dialog.className = "operation-dialog registration-dialog";
      const form = document.createElement("form");
      form.className = "form-grid";
      form.dataset.ownSubmit = "1";
      form.append(revisionText("h2", "Editar inscripción"));
      for (const [name, label] of Object.entries({
        first_name: "Nombre(s)",
        last_name: "Apellidos",
        email: "Correo electrónico",
        phone: "Teléfono",
      })) {
        const box = revisionText("label", label),
          input = document.createElement("input");
        input.name = name;
        input.type = name === "email" ? "email" : "text";
        input.value = data[name] || "";
        input.required = ["first_name", "last_name"].includes(name);
        box.append(input);
        form.append(box);
      }
      const status = revisionText("p", "");
      status.className = "full notice error";
      status.hidden = true;
      status.setAttribute("role", "alert");
      const actions = document.createElement("div");
      actions.className = "form-actions";
      const save = revisionText("button", "Guardar cambios"),
        cancel = revisionText("button", "Cancelar");
      save.type = "submit";
      cancel.type = "button";
      cancel.className = "secondary";
      cancel.onclick = () => dialog.close();
      actions.append(save, cancel);
      form.append(status, actions);
      dialog.append(form);
      document.body.append(dialog);
      dialog.addEventListener("close", () => dialog.remove());
      dialog.showModal();
      form.addEventListener("submit", async (e) => {
        e.preventDefault();
        save.disabled = true;
        try {
          const payload = Object.fromEntries(new FormData(form));
          await revisionApi("registration_edit", {
            ...payload,
            action: "registration_edit",
            id,
          });
          if (window.refreshRegistrations) await refreshRegistrations();
          dialog.close();
          sirecToast("Datos actualizados.");
        } catch (error) {
          status.textContent = error.message;
          status.hidden = false;
        } finally {
          save.disabled = false;
        }
      });
    } catch (error) {
      sirecToast(error.message, "error");
    } finally {
      button.disabled = false;
    }
  },
  true,
);
const registrationFilters = document.querySelector(
  "[data-registrations-filter]",
);
let registrationsPage = 1,
  registrationAbort;
window.refreshRegistrations = async (page = registrationsPage) => {
  if (!registrationFilters) return;
  registrationsPage = page;
  registrationAbort?.abort();
  registrationAbort = new AbortController();
  const error = document.querySelector("[data-registration-error]");
  try {
    const params = new URLSearchParams(new FormData(registrationFilters));
    params.set("list_page", page);
    params.set(
      "page_size",
      document.querySelector("[data-registration-size]").value,
    );
    const response = await fetch("index.php?api=registrations&" + params, {
      credentials: "same-origin",
      signal: registrationAbort.signal,
    });
    const data = await response.json();
    if (!response.ok) throw Error(data.error || "No se pudo consultar.");
    document.querySelector("[data-registration-results]").innerHTML = data.html;
    document.querySelector("[data-registration-total]").textContent =
      "Total de registros: " + data.total;
    window.sirecPages(
      document.querySelector("[data-registration-pages]"),
      data.page,
      data.pages,
      (next) => refreshRegistrations(next),
    );
    error.hidden = true;
    const url = new URL(location.href);
    for (const name of ["q", "grade", "district", "participation_kind"]) {
      const value = registrationFilters.elements.namedItem(name)?.value;
      if (value) url.searchParams.set(name, value);
      else url.searchParams.delete(name);
    }
    history.replaceState(null, "", url);
  } catch (e) {
    if (e.name !== "AbortError") {
      error.textContent = e.message;
      error.hidden = false;
    }
  }
};
if (registrationFilters) {
  let timer;
  registrationFilters.addEventListener("submit", (event) => {
    event.preventDefault();
    refreshRegistrations(1);
  });
  registrationFilters.addEventListener("input", () => {
    clearTimeout(timer);
    timer = setTimeout(() => refreshRegistrations(1), 230);
  });
  registrationFilters.addEventListener("change", () => refreshRegistrations(1));
  document
    .querySelector("[data-registration-size]")
    .addEventListener("change", () => refreshRegistrations(1));
  document
    .querySelector("[data-clear-registrations]")
    .addEventListener("click", () => {
      for (const name of ["q", "grade", "district", "participation_kind"])
        registrationFilters.elements.namedItem(name).value = "";
      refreshRegistrations(1);
    });
  const pages = document.querySelector("[data-registration-pages]");
  window.sirecPages(
    pages,
    Number(pages.dataset.page),
    Number(pages.dataset.pages),
    (next) => refreshRegistrations(next),
  );
}
document.querySelectorAll("select[name=payment_method]").forEach((select) => {
  const form = select.form;
  const update = () => {
    const cash = select.value === "efectivo",
      courtesy = form.elements.namedItem("courtesy")?.checked,
      cost = form.elements.namedItem(
        courtesy ? "display_courtesy_cost_cents" : "display_cost_cents",
      ),
      free = cost && Number(cost.value) === 0;
    for (const name of ["reference", "receipt"]) {
      const field = form.elements.namedItem(name);
      if (field) {
        field.closest("label").hidden = cash || free;
        field.disabled = cash || free;
        field.required = !cash && !free;
      }
    }
    form
      .querySelectorAll(".cash-payment-info")
      .forEach((note) => (note.hidden = !cash || free));
    form
      .querySelector(".camera-button")
      ?.classList.toggle("hidden", cash || free);
  };
  select.addEventListener("change", update);
  form.elements.namedItem("courtesy")?.addEventListener("change", update);
  update();
});
document.querySelectorAll("[data-photo-editor]").forEach((dialog) => {
  const input = dialog.querySelector("input[type=file]"),
    image = dialog.querySelector("[data-profile-photo-preview]");
  let url;
  input.addEventListener("change", () => {
    if (url) URL.revokeObjectURL(url);
    const file = input.files?.[0];
    if (file) {
      url = URL.createObjectURL(file);
      image.src = url;
    }
  });
  dialog.addEventListener("close", () => {
    if (url) URL.revokeObjectURL(url);
    dialog.querySelector("form").reset();
    image.src = image.dataset.originalSrc;
  });
});
document
  .querySelectorAll("input[name=action][value=seats_bulk]")
  .forEach((action) => {
    const select = action.form.elements.namedItem("mode"),
      update = () =>
        document
          .querySelector(".layout-workbench")
          ?.classList.toggle("show-seat-rows", select.value === "row");
    select.addEventListener("change", update);
    update();
  });
// Keep every settings workshop in one integrated edition form.
const editionForm = document.querySelector(
  "input[name=action][value=edition]",
)?.form;
if (editionForm) {
  const tabs = document.querySelector(".settings-tabs");
  document.querySelectorAll("[data-settings-target]").forEach((section) => {
    let button = [...tabs.querySelectorAll("[role=tab]")].find(
      (b) => b.textContent === section.dataset.settingsTarget,
    );
    let panel = button
      ? document.getElementById(button.getAttribute("aria-controls"))
      : null;
    if (!panel) {
      panel = document.createElement("div");
      panel.className = "settings-panel form-grid";
      panel.id = "settings-extra-" + tabs.children.length;
      panel.setAttribute("role", "tabpanel");
      panel.hidden = true;
      button = revisionText("button", section.dataset.settingsTarget);
      button.type = "button";
      button.setAttribute("role", "tab");
      button.setAttribute("aria-selected", "false");
      button.setAttribute("aria-controls", panel.id);
      tabs.append(button);
      editionForm.insertBefore(
        panel,
        editionForm.querySelector(".form-actions"),
      );
    }
    panel.append(section);
  });
  tabs.addEventListener("click", (event) => {
    const button = event.target.closest("[role=tab]");
    if (!button) return;
    tabs.querySelectorAll("[role=tab]").forEach((b) => {
      const selected = b === button;
      b.setAttribute("aria-selected", String(selected));
      document.getElementById(b.getAttribute("aria-controls")).hidden =
        !selected;
    });
  });
  const old = editionForm.elements.namedItem("confirmation_message");
  if (old) old.closest("label").hidden = true;
}
const documentInput = document.querySelector(
  "input[name=document_definitions]",
);
if (documentInput) {
  let docs = JSON.parse(documentInput.value),
    target = document.querySelector("[data-document-editor]");
  const render = () => {
    target.replaceChildren();
    docs.forEach((doc, index) => {
      const row = document.createElement("div");
      row.className = "document-definition";
      row.append(revisionText("span", String(index + 1)));
      const input = document.createElement("input");
      input.value = doc.title;
      input.maxLength = 120;
      input.setAttribute("aria-label", "Título del documento " + (index + 1));
      input.addEventListener("input", () => {
        doc.title = input.value;
        documentInput.value = JSON.stringify(docs);
      });
      const remove = revisionText("button", "");
      remove.type = "button";
      remove.className = "icon-button secondary danger";
      remove.title = "Quitar de los documentos solicitados";
      remove.append(revisionIcon("trash-can"));
      remove.onclick = () => {
        docs.splice(index, 1);
        render();
      };
      row.append(input, remove);
      target.append(row);
    });
    documentInput.value = JSON.stringify(docs);
  };
  document.querySelector("[data-add-document]").onclick = () => {
    if (docs.length >= 20) return;
    sirecToast(
      "Documento añadido. Escribe su título y guarda los ajustes.",
      "info",
    );
    docs.push({
      id:
        "doc_" +
        Date.now().toString(36) +
        Math.random().toString(36).slice(2, 6),
      title: "Nuevo documento",
    });
    render();
  };
  render();
}
const mailEditor = document.querySelector("[data-mail-editor]");
if (mailEditor) {
  const hidden = document.querySelector("input[name=email_templates]"),
    templates = JSON.parse(hidden.value),
    examples = JSON.parse(mailEditor.dataset.examples),
    picker = mailEditor.querySelector("[data-mail-template]"),
    subject = mailEditor.querySelector("[data-mail-subject]"),
    body = mailEditor.querySelector("[data-mail-body]");
  const substitute = (text) =>
    text.replace(/\{([a-z_]+)\}/g, (match, key) => examples[key] ?? match);
  const show = () => {
    mailEditor.querySelector("[data-mail-preview-subject]").textContent =
      substitute(subject.value);
    mailEditor.querySelector("[data-mail-preview-body]").textContent =
      substitute(body.value);
  };
  const load = () => {
    subject.value = templates[picker.value].subject;
    body.value = templates[picker.value].body;
    show();
  };
  for (const input of [subject, body])
    input.addEventListener("input", () => {
      templates[picker.value] = { subject: subject.value, body: body.value };
      hidden.value = JSON.stringify(templates);
      show();
    });
  picker.addEventListener("change", load);
  mailEditor.querySelectorAll("[data-insert-mail-field]").forEach(
    (button) =>
      (button.onclick = () => {
        const text = "{" + button.dataset.insertMailField + "}",
          start = body.selectionStart,
          end = body.selectionEnd;
        body.setRangeText(text, start, end, "end");
        body.dispatchEvent(new Event("input"));
        body.focus();
      }),
  );
  load();
}
document.querySelectorAll("[data-badge-designer]").forEach((designer) => {
  const hidden = designer
    .closest("section")
    .querySelector("input[data-print-layout]");
  let layout = JSON.parse(hidden.value),
    context = JSON.parse(designer.dataset.context),
    assets = JSON.parse(designer.dataset.assets),
    selected = layout.items[0]?.id || null,
    drag;
  const stage = designer.querySelector("[data-badge-stage]"),
    list = designer.querySelector("[data-badge-items]"),
    properties = designer.querySelector("[data-badge-properties]"),
    error = designer.querySelector("[data-badge-error]");
  const save = () => {
    hidden.value = JSON.stringify(layout);
  };
  const selectedItem = () => layout.items.find((item) => item.id === selected);
  const fields = () => {
    const item = selectedItem();
    properties.hidden = !item;
    if (!item) return;
    for (const input of designer.querySelectorAll("[data-badge-prop]")) {
      if (input.type === "checkbox")
        input.checked = !!item[input.dataset.badgeProp];
      else
        input.value =
          item[input.dataset.badgeProp] ??
          (input.dataset.badgeProp === "fit" ? "contain" : "");
    }
    designer.querySelector("[data-property-text]").hidden =
      item.kind !== "text";
    designer.querySelector("[data-property-field]").hidden =
      item.kind !== "field";
    designer.querySelector("[data-property-image]").hidden =
      item.kind !== "image";
  };
  const paint = () => {
    stage.replaceChildren();
    const canvas = document.createElement("div");
    canvas.className = "badge-canvas";
    canvas.dataset.badgeCanvas = "";
    canvas.style.width = layout.width + "mm";
    canvas.style.height = layout.height + "mm";
    canvas.style.background = layout.background;
    for (const item of layout.items) {
      const node = document.createElement("div");
      node.className = "badge-item" + (item.id === selected ? " selected" : "");
      node.dataset.badgeId = item.id;
      Object.assign(node.style, {
        left: item.x + "%",
        top: item.y + "%",
        width: item.w + "%",
        height: item.h + "%",
        fontSize: item.font + "px",
        fontWeight: item.bold ? "700" : "400",
        textAlign: item.align,
        color: item.color,
        background: item.background,
      });
      if (item.kind === "image") {
        const image = context.images[item.image];
        if (image) {
          const img = document.createElement("img");
          img.src = image.url;
          img.alt = item.image === "foto" ? "Fotografía" : "Imagen del diseño";
          img.draggable = false;
          img.style.objectFit = item.fit || "contain";
          if (item.image === "foto") img.style.objectFit = "cover";
          node.append(img);
          if (
            item.background === "transparent" &&
            image.background !== "transparent"
          )
            node.style.background = image.background;
        }
      } else
        node.append(
          revisionText(
            "span",
            item.kind === "field"
              ? (context.values[item.field] ?? "")
              : item.text,
          ),
        );
      canvas.append(node);
    }
    stage.append(canvas);
    list.replaceChildren();
    for (const item of layout.items) {
      const option = document.createElement("option");
      option.value = item.id;
      option.textContent =
        item.kind === "text"
          ? item.text || "Texto"
          : item.kind === "field"
            ? "Campo: " + item.field
            : "Imagen: " +
              (assets.find((a) => a.file === item.image)?.title || item.image);
      option.selected = item.id === selected;
      list.append(option);
    }
    save();
  };
  const select = (id) => {
    selected = id;
    paint();
    fields();
  };
  list.addEventListener("change", () => select(list.value));
  designer.querySelectorAll("[data-badge-prop]").forEach((input) =>
    input.addEventListener("input", () => {
      const item = selectedItem();
      if (!item) return;
      const prop = input.dataset.badgeProp;
      item[prop] =
        input.type === "checkbox"
          ? input.checked
          : input.type === "number"
            ? Number(input.value)
            : input.value;
      if (["x", "y", "w", "h"].includes(prop)) {
        item.w = Math.max(2, Math.min(100, item.w));
        item.h = Math.max(2, Math.min(100, item.h));
        item.x = Math.max(0, Math.min(100 - item.w, item.x));
        item.y = Math.max(0, Math.min(100 - item.h, item.y));
      }
      paint();
    }),
  );
  for (const key of ["width", "height", "background"])
    designer
      .querySelector("[data-badge-" + key + "]")
      .addEventListener("input", (event) => {
        layout[key] =
          key === "background"
            ? event.target.value
            : Number(event.target.value);
        paint();
      });
  designer.querySelectorAll("[data-add-badge]").forEach(
    (button) =>
      (button.onclick = () => {
        if (layout.items.length >= 60) return;
        const item = {
          id:
            "el_" +
            Date.now().toString(36) +
            Math.random().toString(36).slice(2, 6),
          kind:
            button.dataset.addBadge === "background"
              ? "image"
              : button.dataset.addBadge,
          x: 10,
          y: 10,
          w: 50,
          h: 10,
          font: 18,
          color: "#142134",
          background: "transparent",
          align: "center",
          bold: false,
        };
        if (item.kind === "field") item.field = "nombre";
        if (item.kind === "text") item.text = "Nuevo texto";
        if (item.kind === "image") {
          item.image = "logo_evento";
          item.h = 20;
        }
        if (button.dataset.addBadge === "background") {
          Object.assign(item, { x: 0, y: 0, w: 100, h: 100, fit: "fill" });
          layout.items.unshift(item);
        } else layout.items.push(item);
        select(item.id);
      }),
  );
  designer.querySelector("[data-badge-remove]").onclick = () => {
    layout.items = layout.items.filter((item) => item.id !== selected);
    select(layout.items[0]?.id || null);
  };
  designer.querySelector("[data-badge-up]").onclick = () => {
    const at = layout.items.findIndex((item) => item.id === selected);
    if (at >= 0 && at < layout.items.length - 1) {
      [layout.items[at], layout.items[at + 1]] = [
        layout.items[at + 1],
        layout.items[at],
      ];
      paint();
    }
  };
  stage.addEventListener("pointerdown", (event) => {
    const node = event.target.closest("[data-badge-id]");
    if (!node) return;
    const item = layout.items.find((el) => el.id === node.dataset.badgeId),
      canvas = stage.querySelector("[data-badge-canvas]");
    selected = item.id;
    fields();
    drag = {
      id: item.id,
      x: event.clientX,
      y: event.clientY,
      oldX: item.x,
      oldY: item.y,
      box: canvas.getBoundingClientRect(),
    };
    stage.setPointerCapture(event.pointerId);
    event.preventDefault();
  });
  stage.addEventListener("pointermove", (event) => {
    if (!drag) return;
    const item = layout.items.find((el) => el.id === drag.id);
    item.x = Math.max(
      0,
      Math.min(
        100 - item.w,
        drag.oldX + ((event.clientX - drag.x) * 100) / drag.box.width,
      ),
    );
    item.y = Math.max(
      0,
      Math.min(
        100 - item.h,
        drag.oldY + ((event.clientY - drag.y) * 100) / drag.box.height,
      ),
    );
    const node = stage.querySelector('[data-badge-id="' + item.id + '"]');
    node.style.left = item.x + "%";
    node.style.top = item.y + "%";
    save();
  });
  stage.addEventListener("pointerup", () => {
    if (drag) {
      drag = null;
      paint();
      fields();
    }
  });
  stage.addEventListener("pointercancel", () => {
    drag = null;
    paint();
    fields();
  });
  designer
    .querySelector("[data-badge-sample]")
    .addEventListener("change", async (event) => {
      if (!event.target.value) return;
      try {
        context = await revisionApi(
          "badge_preview&edition=" +
            designer.dataset.edition +
            "&slot=" +
            designer.dataset.slot +
            "&id=" +
            Number(event.target.value),
        );
        paint();
        error.hidden = true;
      } catch (e) {
        error.textContent = e.message;
        error.hidden = false;
      }
    });
  designer
    .querySelector("[data-badge-upload]")
    .addEventListener("change", async (event) => {
      const file = event.target.files?.[0];
      if (!file) return;
      try {
        const data = new FormData();
        data.set("action", "badge_asset");
        data.set("edition", designer.dataset.edition);
        data.set("asset", file);
        const result = await revisionApi("badge_asset", data),
          asset = result.asset;
        assets.push(asset);
        context.images[asset.file] = {
          url: "?page=file&name=" + asset.file,
          background: "transparent",
        };
        const selectImage = designer.querySelector("[data-badge-prop=image]"),
          option = document.createElement("option");
        option.value = asset.file;
        option.textContent = asset.title;
        selectImage.append(option);
        const item = selectedItem();
        if (item && item.kind === "image") item.image = asset.file;
        error.hidden = true;
        paint();
        fields();
      } catch (e) {
        error.textContent = e.message;
        error.hidden = false;
      } finally {
        event.target.value = "";
      }
    });
  designer.querySelector("[data-badge-back]").onclick = () => {
    const at = layout.items.findIndex((item) => item.id === selected);
    if (at > 0) {
      layout.items.unshift(layout.items.splice(at, 1)[0]);
      paint();
    }
  };
  paint();
  fields();
});
