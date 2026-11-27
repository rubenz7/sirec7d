"use strict";
const sidebar = document.querySelector(".sidebar");
if (sidebar) {
  sidebar.classList.add("nav-ready");
  const toggle = sidebar.querySelector(".mobile-nav-toggle");
  toggle?.addEventListener("click", () => {
    const open = sidebar.classList.toggle("nav-open");
    toggle.setAttribute("aria-expanded", String(open));
  });
}
const catalogRoot = document.querySelector("[data-catalog]");
if (catalogRoot) {
  const form = catalogRoot.querySelector("[data-catalog-search]"),
    result = catalogRoot.querySelector("[data-catalog-results]"),
    error = catalogRoot.querySelector("[data-catalog-error]");
  let page = 1,
    abort,
    timer;
  window.refreshCatalog = async (next = page) => {
    page = next;
    abort?.abort();
    abort = new AbortController();
    const q = new URLSearchParams({
      kind: catalogRoot.dataset.catalog,
      edition: catalogRoot.dataset.edition,
      archived: catalogRoot.dataset.archived,
      q: form.elements.q.value,
      list_page: String(page),
    });
    try {
      const response = await fetch("index.php?api=catalog&" + q, {
        credentials: "same-origin",
        signal: abort.signal,
      });
      const data = await response.json();
      if (!response.ok) throw Error(data.error || "No se pudo consultar.");
      result.innerHTML = data.html;
      catalogRoot.querySelector("[data-catalog-total]").textContent =
        "Total de registros: " + data.total;
      window.sirecPages(
        catalogRoot.querySelector("[data-catalog-pages]"),
        data.page,
        data.pages,
        refreshCatalog,
      );
      error.hidden = true;
    } catch (e) {
      if (e.name !== "AbortError") {
        error.textContent = e.message;
        error.hidden = false;
      }
    }
  };
  form.addEventListener("input", () => {
    clearTimeout(timer);
    timer = setTimeout(() => refreshCatalog(1), 230);
  });
  form.addEventListener("submit", (event) => {
    event.preventDefault();
    refreshCatalog(1);
  });
  const pages = catalogRoot.querySelector("[data-catalog-pages]");
  window.sirecPages(
    pages,
    Number(pages.dataset.page),
    Number(pages.dataset.pages),
    refreshCatalog,
  );
}
document.addEventListener("click", async (event) => {
  const button = event.target.closest(
    "[data-catalog-delete],[data-trash-action]",
  );
  if (!button) return;
  const trash = button.dataset.trashAction,
    kind = button.dataset.catalogKind,
    restore = trash === "restore" || button.dataset.restore === "1";
  const message = trash
    ? restore
      ? "El registro volverá a estar disponible. El asiento de una inscripción deberá asignarse nuevamente."
      : "Esta acción no se puede deshacer. Se conservarán los pagos, votos y auditoría como historial."
    : kind === "areas"
      ? "El área dejará de estar disponible para nuevas asignaciones. El personal conserva su área histórica."
      : kind === "guests"
        ? "La inscripción se enviará a la papelera y su asiento quedará libre. Puedes restaurarla durante 30 días."
        : "El personal pasará al equipo retirado; puedes consultarlo y restaurarlo desde Personal.";
  if (
    !(await sirecConfirm({
      title: restore ? "Restaurar registro" : "Eliminar registro",
      message:
        (button.dataset.recordName ? button.dataset.recordName + ". " : "") +
        message,
      confirmLabel: restore ? "Restaurar" : "Eliminar",
    }))
  )
    return;
  button.disabled = true;
  try {
    let action, data;
    if (trash) {
      action = restore ? "trash_restore" : "trash_purge";
      data = { action, id: Number(button.dataset.trashId) };
    } else {
      action =
        kind === "areas"
          ? "area_remove"
          : kind === "personnel"
            ? "staff_retire"
            : "status";
      data = {
        action,
        id: Number(button.dataset.catalogDelete),
        edition: Number(catalogRoot.dataset.edition),
        restore: restore ? 1 : 0,
        status: "cancelled",
      };
    }
    const response = await revisionApi(action, data);
    if (trash) {
      location.reload();
    } else await refreshCatalog();
    sirecToast(response.message || "Registro actualizado.");
  } catch (error) {
    sirecToast(error.message, "error");
    button.disabled = false;
  }
});
const memberFilter = document.querySelector("[data-directory-filter]");
if (memberFilter) {
  for (const [name, value] of [
    ["sort", ""],
    ["direction", "desc"],
  ]) {
    const field = document.createElement("input");
    field.type = "hidden";
    field.name = name;
    field.value = value;
    memberFilter.append(field);
  }
  const keys = ["com", "name", "grade", "district", "email", "consecutivo"];
  document.querySelectorAll("[data-directory-rows]").forEach((body) => {
    [...body.closest("table").querySelectorAll("thead th")]
      .slice(0, 6)
      .forEach((th, index) => {
        const label = th.textContent,
          button = revisionText("button", label + " ");
        button.type = "button";
        button.className = "sort-button";
        button.append(revisionIcon("sort"));
        button.onclick = () => {
          const same = memberFilter.elements.sort.value === keys[index];
          memberFilter.elements.direction.value =
            same && memberFilter.elements.direction.value === "asc"
              ? "desc"
              : "asc";
          memberFilter.elements.sort.value = keys[index];
          th.parentElement
            .querySelectorAll("th")
            .forEach((header) => header.removeAttribute("aria-sort"));
          th.setAttribute(
            "aria-sort",
            memberFilter.elements.direction.value === "asc"
              ? "ascending"
              : "descending",
          );
          refreshDirectory(1);
        };
        th.replaceChildren(button);
      });
  });
}
const memberEditor = document.querySelector("#member-dialog");
if (memberEditor) {
  const clean = () => {
    const url = new URL(location.href);
    if (url.searchParams.get("page") === "members") {
      url.searchParams.delete("edit");
      url.searchParams.delete("new");
      history.replaceState(null, "", url);
    }
  };
  memberEditor.addEventListener("close", clean);
  window.addEventListener("pageshow", (event) => {
    const nav = performance.getEntriesByType?.("navigation") ?? [];
    if (event.persisted || nav[0]?.type === "back_forward") {
      if (memberEditor.open) memberEditor.close();
      clean();
    }
  });
}
const saveEdition = document.querySelector(
  "input[name=action][value=edition]",
)?.form;
if (saveEdition) {
  let showing = false;
  saveEdition.addEventListener(
    "invalid",
    (event) => {
      if (showing) return;
      showing = true;
      queueMicrotask(() => (showing = false));
      const panel = event.target.closest("[role=tabpanel]");
      if (panel)
        document.querySelector('[aria-controls="' + panel.id + '"]')?.click();
      const label =
        event.target.closest("label")?.firstChild?.textContent?.trim() ||
        event.target.name ||
        "campo";
      sirecToast(
        "Revisa «" +
          label +
          "»: " +
          (event.target.validationMessage || "El valor no es válido."),
        "error",
      );
      event.target.scrollIntoView?.({ block: "center" });
    },
    true,
  );
}
// Read-only cards share the same visual grouping as editable forms.
document.addEventListener(
  "click",
  (event) => {
    const button = event.target.closest("[data-account-view]");
    if (!button) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    const data = JSON.parse(button.dataset.accountView),
      dialog = document.createElement("dialog");
    dialog.className = "operation-dialog account-view-dialog";
    dialog.append(
      revisionText("h2", "Consulta de usuario"),
      revisionText("p", data.username, "profile-caption"),
    );
    for (const [title, keys] of [
      ["Identidad", ["username", "nombre_completo", "cargo"]],
      ["Contacto", ["direccion", "phone", "email"]],
      [
        "Acceso y permisos",
        ["role", "tipo_administrador", "district", "active"],
      ],
    ]) {
      const section = document.createElement("section");
      section.className = "profile-section";
      section.append(revisionText("h3", title));
      const list = document.createElement("dl");
      list.className = "detail-grid";
      const labels = {
        username: "Usuario",
        nombre_completo: "Nombre completo",
        cargo: "Cargo",
        direccion: "Dirección",
        phone: "Teléfono",
        email: "Correo electrónico",
        role: "Rol",
        tipo_administrador: "Tipo de administrador",
        district: "Alcance por distrito",
        active: "Estado",
      };
      for (const key of keys) {
        let value = data[key];
        if (key === "role")
          value =
            value === "superadmin" ? "Superadministrador" : "Administrador";
        if (key === "active") value = Number(value) ? "Activa" : "Inactiva";
        if (key === "district" && value == null) value = "Nacional";
        if (key === "tipo_administrador" && !value)
          value =
            data.role === "superadmin" ? "Control integral" : "Personalizado";
        const field = document.createElement("div");
        field.className = "detail-field";
        field.append(
          revisionText("dt", labels[key]),
          revisionText("dd", value ?? "No registrado"),
        );
        list.append(field);
      }
      section.append(list);
      dialog.append(section);
    }
    const actions = document.createElement("div"),
      close = revisionText("button", "Cerrar");
    actions.className = "form-actions";
    close.type = "button";
    close.className = "secondary";
    close.onclick = () => dialog.close();
    actions.append(close);
    dialog.append(actions);
    document.body.append(dialog);
    dialog.addEventListener("close", () => dialog.remove(), { once: true });
    dialog.showModal();
  },
  true,
);
