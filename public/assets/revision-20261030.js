"use strict";
const accountEditor = document.querySelector(
  "input[name=action][value=user]",
)?.form;
if (accountEditor) {
  const profile = accountEditor.elements.namedItem("tipo_administrador"),
    role = accountEditor.elements.namedItem("role");
  const update = () => {
    for (const [cap, type] of [
      ["secretariat", "secretaria"],
      ["treasury", "tesoreria"],
    ]) {
      const input = accountEditor.querySelector(
        'input[name="capabilities[]"][value="' + cap + '"]',
      );
      if (input) {
        input.disabled = true;
        input.checked = role.value === "superadmin" || profile.value === type;
        input.title = "Este permiso se determina por el tipo de administrador.";
      }
    }
  };
  profile.addEventListener("change", update);
  role.addEventListener("change", update);
  update();
}
document.querySelectorAll("[data-current-logo]").forEach((data) => {
  const label = document
      .querySelector('input[name="' + data.dataset.currentLogo + '"]')
      .closest("label"),
    image = document.createElement("img");
  image.src = data.dataset.currentLogoSrc;
  image.alt = "Logo actual";
  image.className = "settings-current-logo";
  label.append(image);
  data.remove();
});
// Preserve the existing server validation and progressively enhance catalog forms.
const catalogModals = {
  personnel: ["Agregar personal", "Editar personal"],
  guest: ["Agregar invitado", "Editar invitado"],
  user: ["Nuevo usuario", "Editar usuario"],
  area_personal: ["Agregar área", "Editar área"],
  position: ["Agregar cargo", "Editar cargo"],
};
for (const [action, titles] of Object.entries(catalogModals)) {
  const form = document.querySelector(
    'input[name=action][value="' + action + '"]',
  )?.form;
  if (!form) continue;
  const card = form.closest("section.card");
  if (!card) continue;
  const edit = Number(form.elements.namedItem("id")?.value) > 0;
  const dialog = document.createElement("dialog");
  dialog.className = "operation-dialog catalog-dialog wide-dialog";
  dialog.id = "catalog-" + action;
  const header = document.createElement("header"),
    title = revisionText("h2", edit ? titles[1] : titles[0]),
    close = revisionText("button", "");
  close.type = "button";
  close.className = "secondary";
  close.title = "Cerrar";
  close.append(revisionIcon("xmark"));
  close.onclick = () => dialog.close();
  header.append(title, close);
  dialog.append(header);
  const toolbar = document.createElement("div");
  toolbar.className = "catalog-toolbar";
  const add = revisionText("button", titles[0]);
  add.type = "button";
  add.prepend(revisionIcon("plus"), document.createTextNode(" "));
  add.onclick = () => {
    if (edit) {
      location.assign(
        "?page=" +
          new URL(location.href).searchParams.get("page") +
          "&edition=" +
          (form.elements.edition?.value || "") +
          "&new=1",
      );
      return;
    }
    dialog.showModal();
  };
  toolbar.append(add);
  card.before(toolbar, dialog);
  dialog.append(form);
  card.remove();
  const cancel = revisionText("button", "Cancelar");
  cancel.type = "button";
  cancel.className = "secondary";
  cancel.onclick = () => dialog.close();
  form.querySelector(".form-actions")?.append(cancel);
  if (
    edit ||
    new URL(location.href).searchParams.has("new") ||
    document.querySelector(".notice.error:not([hidden])")
  )
    dialog.showModal();
}
document
  .querySelectorAll("input[name=action][value=candidate]")
  .forEach((action) => {
    const form = action.form,
      editing = !!form.elements.namedItem("candidate_id"),
      details = form.closest("details"),
      dialog = document.createElement("dialog");
    dialog.className = "operation-dialog catalog-dialog";
    const heading = revisionText(
        "h2",
        editing ? "Editar candidatura" : "Agregar candidatura",
      ),
      button = revisionText(
        "button",
        editing ? "Editar" : "Agregar candidatura",
      );
    button.type = "button";
    button.className = "secondary";
    button.prepend(
      revisionIcon(editing ? "pen-to-square" : "plus"),
      document.createTextNode(" "),
    );
    button.onclick = () => dialog.showModal();
    form.before(button);
    dialog.append(heading, form);
    document.body.append(dialog);
    const cancel = revisionText("button", "Cancelar");
    cancel.type = "button";
    cancel.className = "secondary";
    cancel.onclick = () => dialog.close();
    form.querySelector(".form-actions")?.append(cancel);
    if (details) {
      const row = document.createElement("div");
      row.className = "candidate-summary-row row-actions";
      row.append(
        revisionText("strong", details.querySelector("summary").textContent),
        button,
      );
      details.replaceWith(row);
    }
  });
document
  .querySelectorAll("input[name=action][value=staff_retire]")
  .forEach((action) => {
    const form = action.form,
      cell = form.closest("td");
    if (!cell) return;
    let group = cell.querySelector(".entity-actions");
    if (!group) {
      group = document.createElement("div");
      group.className = "row-actions entity-actions";
      for (const child of [...cell.childNodes]) {
        if (child.nodeType === 3) child.remove();
        else group.append(child);
      }
      cell.append(group);
    }
    group
      .querySelectorAll("a")
      .forEach((a) => a.classList.add("button", "secondary"));
    const button = form.querySelector("button[type=submit],button");
    if (button) {
      button.replaceChildren(
        revisionIcon(
          form.elements.restore.value === "1" ? "rotate-left" : "trash-can",
        ),
      );
      button.className = "secondary icon-button danger";
      button.title =
        form.elements.restore.value === "1"
          ? "Restaurar al equipo"
          : "Retirar del equipo";
      button.setAttribute("aria-label", button.title);
    }
  });
document
  .querySelectorAll('a[href*="page=guests&"][href*="edit="]')
  .forEach((a) => a.classList.add("button", "secondary"));
document
  .querySelectorAll(".staff-record+section input[name=action][value=photo]")
  .forEach((action) => action.form.classList.add("staff-photo-form"));
const directoryFilter = document.querySelector("[data-directory-filter]");
if (directoryFilter && !document.querySelector("[data-directory-total]")) {
  const total = revisionText("strong", "Total de registros: …");
  total.dataset.directoryTotal = "";
  const box = document.createElement("div");
  box.className = "list-summary";
  box.append(total);
  directoryFilter.closest(".registration-toolbar").after(box);
}
let memberDocumentCounter = 0;
document
  .querySelector("[data-add-member-document]")
  ?.addEventListener("click", () => {
    const target = document.querySelector("[data-member-documents]");
    if (target.children.length >= 20) return;
    const key = memberDocumentCounter++,
      row = document.createElement("div");
    row.className = "member-document-upload";
    for (const [name, label, type] of [
      ["member_document_title_" + key, "Nombre del documento", "text"],
      ["member_document_" + key, "Archivo (menos de 4 MB)", "file"],
    ]) {
      const box = revisionText("label", label),
        input = document.createElement("input");
      input.name = name;
      input.type = type;
      input.required = true;
      if (type === "file")
        input.accept = "image/jpeg,image/png,image/webp,application/pdf";
      box.append(input);
      row.append(box);
    }
    const remove = revisionText("button", "");
    remove.type = "button";
    remove.className = "secondary danger icon-button";
    remove.title = "Quitar documento de esta carga";
    remove.append(revisionIcon("trash-can"));
    remove.onclick = () => row.remove();
    row.append(remove);
    target.append(row);
  });
document.addEventListener("click", async (event) => {
  const photo = event.target.closest(
    ".record-photo,.staff-record .portrait,[data-photo-view]",
  );
  if (photo?.src) {
    const dialog = document.createElement("dialog");
    dialog.className = "operation-dialog photo-view-dialog";
    const image = document.createElement("img");
    image.src = photo.src;
    image.alt = photo.alt;
    const close = revisionText("button", "Cerrar");
    close.type = "button";
    close.className = "secondary";
    close.onclick = () => dialog.close();
    dialog.append(image, close);
    document.body.append(dialog);
    dialog.addEventListener("close", () => dialog.remove(), { once: true });
    dialog.showModal();
    return;
  }
  const account = event.target.closest("[data-account-view]");
  if (account) {
    const data = JSON.parse(account.dataset.accountView),
      dialog = document.createElement("dialog");
    dialog.className = "operation-dialog";
    dialog.append(revisionText("h2", "Consulta de usuario"));
    const list = document.createElement("dl");
    list.className = "readonly-grid";
    for (const [key, label] of Object.entries({
      username: "Usuario",
      nombre_completo: "Nombre",
      direccion: "Dirección",
      phone: "Teléfono",
      email: "Correo",
      cargo: "Cargo",
      role: "Rol",
      tipo_administrador: "Tipo",
      district: "Distrito",
      active: "Activo",
    })) {
      const item = document.createElement("div");
      let value = data[key];
      if (key === "active") value = Number(value) ? "Sí" : "No";
      if (key === "role")
        value = value === "superadmin" ? "Superadministrador" : "Administrador";
      item.append(
        revisionText("dt", label),
        revisionText("dd", value ?? "No registrado"),
      );
      list.append(item);
    }
    const close = revisionText("button", "Cerrar");
    close.type = "button";
    close.className = "secondary";
    close.onclick = () => dialog.close();
    dialog.append(list, close);
    document.body.append(dialog);
    dialog.addEventListener("close", () => dialog.remove(), { once: true });
    dialog.showModal();
    return;
  }
  const remove = event.target.closest(
    "[data-account-remove],[data-member-document-remove]",
  );
  if (remove) {
    const isAccount = remove.hasAttribute("data-account-remove");
    if (
      !(await sirecConfirm({
        title: isAccount ? "Eliminar usuario" : "Eliminar documento",
        message: isAccount
          ? "Se desactivará " +
            remove.dataset.accountName +
            ", perderá el acceso y desaparecerá del listado. Se conservará su historial de auditoría."
          : "El documento se retirará del expediente del miembro.",
        confirmLabel: "Eliminar",
      }))
    )
      return;
    remove.disabled = true;
    try {
      await revisionApi(
        isAccount ? "account_remove" : "member_document_remove",
        isAccount
          ? {
              action: "account_remove",
              id: Number(remove.dataset.accountRemove),
            }
          : {
              action: "member_document_remove",
              id: Number(remove.dataset.member),
              document_id: Number(remove.dataset.memberDocumentRemove),
            },
      );
      if (isAccount) remove.closest("tr").remove();
      else remove.closest(".row-actions").remove();
      sirecToast(isAccount ? "Usuario eliminado." : "Documento retirado.");
    } catch (error) {
      sirecToast(error.message, "error");
      remove.disabled = false;
    }
  }
});
// These independent forms belong exclusively to the Evento tab; do not nest them.
const settingsTabs = document.querySelector(".settings-tabs");
if (settingsTabs) {
  const edition =
      document.querySelector("input[name=action][value=edition]").form.elements
        .id?.value || "new",
    key = "sirec-settings-tab-" + edition;
  const eventCards = [...document.querySelectorAll("main>section.card")].filter(
    (card) =>
      ["Cancelación y edición extraordinaria", "Horarios de comidas"].includes(
        card.querySelector("h2")?.textContent,
      ),
  );
  const update = (button) => {
    const name = button.textContent;
    eventCards.forEach((card) => (card.hidden = name !== "Evento"));
    sessionStorage.setItem(key, name);
  };
  settingsTabs.addEventListener("click", (event) => {
    const tab = event.target.closest("[role=tab]");
    if (tab) update(tab);
  });
  const stored = sessionStorage.getItem(key);
  const selected =
    [...settingsTabs.querySelectorAll("[role=tab]")].find(
      (tab) => tab.textContent === stored,
    ) || settingsTabs.querySelector("[role=tab]");
  selected.click();
  update(selected);
}
document.querySelectorAll("[data-row-ruler] span").forEach((span, index) => {
  span.dataset.planRowNumber = String(index + 1);
  span.tabIndex = 0;
  span.title = "Fila " + (index + 1);
});
const highlightRow = (target, active) => {
  const parent = target.closest(".auditorium");
  if (!parent) return;
  const row = target.dataset.planRow || target.dataset.planRowNumber;
  parent
    .querySelectorAll("[data-plan-row]")
    .forEach((seat) =>
      seat.classList.toggle(
        "row-highlight",
        active && seat.dataset.planRow === row,
      ),
    );
  parent
    .querySelectorAll("[data-plan-row-number]")
    .forEach((n) =>
      n.classList.toggle(
        "row-highlight",
        active && n.dataset.planRowNumber === row,
      ),
    );
};
for (const eventName of ["pointerover", "pointerout", "focusin", "focusout"])
  document.addEventListener(eventName, (event) => {
    const target = event.target.closest(
      "[data-plan-row],[data-plan-row-number]",
    );
    if (target)
      highlightRow(
        target,
        eventName === "pointerover" || eventName === "focusin",
      );
  });
