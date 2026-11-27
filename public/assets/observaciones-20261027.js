"use strict";
function sirecToast(message, kind = "success") {
  let box = document.querySelector("#sirec-notice");
  if (!box) {
    box = document.createElement("div");
    box.id = "sirec-notice";
    box.setAttribute("role", "status");
    document.querySelector("main")?.prepend(box);
  }
  box.className = "notice " + kind;
  box.textContent = message;
  box.hidden = false;
}
const saved = sessionStorage.getItem("sirec-message");
if (saved && !document.body.classList.contains("login-page")) {
  sessionStorage.removeItem("sirec-message");
  sirecToast(saved);
}
if (document.body.classList.contains("login-page"))
  sessionStorage.removeItem("sirec-message");
document.addEventListener(
  "submit",
  async (event) => {
    const form = event.target,
      action = form.elements?.namedItem("action")?.value;
    if (
      !action ||
      [
        "login",
        "signup",
        "verify",
        "scan",
        "vote",
        "seat",
        "registration_edit",
      ].includes(action) ||
      form.dataset.ownSubmit
    )
      return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (
      window.sirecFormConfirmation &&
      !(await window.sirecFormConfirmation(form, action))
    )
      return;
    const button =
        event.submitter ||
        form.querySelector("button[type=submit],.form-actions button"),
      status = revisionNotice(form);
    status.hidden = true;
    if (button) button.disabled = true;
    try {
      const data = new FormData(form);
      if (event.submitter?.name)
        data.set(event.submitter.name, event.submitter.value);
      const result = await revisionApi(action, data),
        message =
          action === "logout"
            ? ""
            : result.message || "Registro guardado correctamente.";
      if (action === "member") {
        form.closest("dialog")?.close();
        await refreshDirectory();
        sirecToast(message);
        if (!Number(form.elements.namedItem("id")?.value)){form.reset();form.querySelector('[data-member-documents]')?.replaceChildren();}
        return;
      }
      if (action === "logout") sessionStorage.removeItem("sirec-message");
      else sessionStorage.setItem("sirec-message", message);
      const query = new URLSearchParams();
      query.set(
        "page",
        result.page ||
          form.elements.namedItem("return_page")?.value ||
          new URL(location.href).searchParams.get("page") ||
          "dashboard",
      );
      for (const key of ["id", "edition"])
        if (result[key]) query.set(key, result[key]);
      location.assign("?" + query);
    } catch (error) {
      status.className = "full notice error";
      status.textContent = error.message;
      status.hidden = false;
      status.tabIndex = -1;
      status.focus();
      status.scrollIntoView?.({ block: "nearest", behavior: "smooth" });
    } finally {
      if (button) button.disabled = false;
    }
  },
  true,
);
document.addEventListener(
  "click",
  async (event) => {
    const fresh = event.target.closest('[data-open-dialog="member-dialog"]');
    if (
      fresh &&
      Number(document.querySelector("#member-dialog input[name=id]")?.value)
    ) {
      event.preventDefault();
      event.stopImmediatePropagation();
      location.assign("?page=members&new=1");
      return;
    }
    const qr = event.target.closest('a[href*="page=qr"]');
    if (qr) {
      event.preventDefault();
      const dialog = document.createElement("dialog");
      dialog.className = "qr-modal";
      const title = revisionText("h2", "Código QR"),
        image = document.createElement("img"),
        close = revisionText("button", "Cerrar");
      image.src = qr.href;
      image.alt = "Código QR de acreditación";
      image.onload = () => {
        qr.classList.remove("red");
        qr.classList.add("green");
      };
      image.onerror = () => {
        image.hidden = true;
        const error = revisionText(
          "p",
          "No se pudo cargar el QR. Verifica que tu sesión siga abierta y que tengas acceso al registro.",
        );
        error.className = "notice error";
        dialog.append(error);
      };
      close.type = "button";
      close.addEventListener("click", () => dialog.close());
      dialog.append(title, image, close);
      document.body.append(dialog);
      dialog.addEventListener("close", () => dialog.remove());
      dialog.showModal();
      return;
    }
    const archive = event.target.closest("[data-member-archive]");
    if (archive) {
      if (
        !(await window.sirecConfirm({
          title: "Retirar miembro",
          record:archive.dataset.memberInfo?(()=>{const m=JSON.parse(archive.dataset.memberInfo);return{name:m.first_name+' '+m.last_name,com:m.com+' · '+m.grade+' · Distrito '+m.district,photo:m.photo};})():null,
          message:
            "Se enviará a la papelera. Podrás consultar su historial y restaurarlo durante 30 días.",
          danger: true,
          confirmLabel: "Retirar miembro",
        }))
      )
        return;
      try {
        await revisionApi("member_archive", {
          action: "member_archive",
          id: Number(archive.dataset.memberArchive),
        });
        await refreshDirectory();
        sirecToast("Miembro enviado a la papelera. Puedes restaurarlo durante 30 días.");
      } catch (e) {
        sirecToast(e.message, "error");
      }
    }
    const generate = event.target.closest("[data-member-qr]");
    if (generate) {
      try {
        await revisionApi("member_qr", {
          action: "member_qr",
          member_id: Number(generate.dataset.memberQr),
        });
        generate.hidden = true;
        sirecToast("Código QR guardado.");
        await refreshDirectory();
      } catch (e) {
        sirecToast(e.message, "error");
      }
    }
  },
  true,
);
document.querySelectorAll("input[name=amount]").forEach((input) => {
  input.type = "text";
  input.inputMode = "numeric";
  input.pattern = "[0-9]+";
  input.placeholder = "Sólo pesos enteros";
  input.addEventListener("beforeinput", (event) => {
    if (event.data && !/^\d+$/.test(event.data)) event.preventDefault();
  });
  input.addEventListener("paste", (event) => {
    if (!/^\d+$/.test(event.clipboardData.getData("text"))) {
      event.preventDefault();
      input.setCustomValidity(
        "Escribe sólo pesos enteros, sin $ ni decimales.",
      );
      input.reportValidity();
    }
  });
  input.addEventListener("input", () =>
    input.setCustomValidity(
      input.value && !/^\d+$/.test(input.value)
        ? "Escribe sólo pesos enteros, sin $ ni decimales."
        : "",
    ),
  );
});
document
  .querySelectorAll("input[name=action][value=register]")
  .forEach((action) => {
    const form = action.form,
      courtesy = form.elements.namedItem("courtesy");
    const update = () => {
      const discounted = courtesy?.checked;
      const cost = Number(
        discounted
          ? (form.elements.namedItem("display_courtesy_cost_cents")?.value ?? 0)
          : form.elements.namedItem("display_cost_cents").value,
      );
      for (const name of ["amount", "reference", "receipt"]) {
        const field = form.elements.namedItem(name);
        if (field) {
          field.disabled = cost === 0;
          field.required = cost > 0;
        }
      }
    };
    courtesy?.addEventListener("change", update);
    update();
    if (
      form.elements.namedItem("member_id").value &&
      !form.querySelector("[data-member-search]")
    )
      form.dispatchEvent(
        new CustomEvent("sirec-member-selected", {
          bubbles: true,
          detail: { id: form.elements.namedItem("member_id").value },
        }),
      );
  });
document.querySelectorAll("input[name=photo]").forEach((input) =>
  input.addEventListener("change", () => {
    const file = input.files?.[0];
    if (!file) return;
    const image = input.form.querySelector("[data-enrollment-photo]");
    if (image) {
      image.src = URL.createObjectURL(file);
      image.hidden = false;
      image.onload = () => URL.revokeObjectURL(image.src);
    }
  }),
);
function paymentPreview(input) {
  const file = input.files?.[0];
  let preview = input.closest("form").querySelector("[data-receipt-preview]");
  if (!preview) {
    preview = document.createElement("div");
    preview.dataset.receiptPreview = "";
    preview.className = "receipt-preview full";
    input.closest("label").after(preview);
  }
  preview.replaceChildren();
  if (!file) return;
  preview.append(revisionText("strong", file.name));
  if (file.type.startsWith("image/")) {
    const image = document.createElement("img");
    image.alt = "Vista previa del comprobante";
    image.src = URL.createObjectURL(file);
    image.onload = () => URL.revokeObjectURL(image.src);
    preview.append(image);
  } else
    preview.append(
      revisionText("p", "PDF adjunto. Verifica el documento antes de guardar."),
    );
}
document
  .querySelectorAll("input[name=receipt]")
  .forEach((input) =>
    input.addEventListener("change", () => paymentPreview(input)),
  );
document.querySelectorAll("[data-receipt-camera]").forEach((input) => {
  const form = input.form,
    label = input.closest("label"),
    button = revisionText("button", " Tomar foto del comprobante");
  button.type = "button";
  button.className = "button camera-button";
  button.prepend(revisionIcon("camera"));
  label.replaceWith(button);
  button.addEventListener("click", () => openReceiptCamera(form));
});
async function openReceiptCamera(form) {
  const dialog = document.createElement("dialog");
  dialog.className = "camera-dialog";
  const title = revisionText("h2", "Fotografiar comprobante"),
    video = document.createElement("video"),
    image = document.createElement("img"),
    status = revisionText("p", "Permite el acceso a la cámara."),
    take = revisionText("button", "Tomar fotografía"),
    again = revisionText("button", "Tomar otra"),
    attach = revisionText("button", "Usar esta fotografía"),
    close = revisionText("button", "Cancelar");
  video.autoplay = true;
  video.muted = true;
  video.playsInline = true;
  image.alt = "Fotografía capturada";
  image.hidden = true;
  again.hidden = attach.hidden = true;
  let stream, blob;
  for (const b of [take, again, attach, close]) b.type = "button";
  dialog.append(title, video, image, status, take, again, attach, close);
  document.body.append(dialog);
  dialog.showModal();
  const stop = () => {
    stream?.getTracks().forEach((track) => track.stop());
    if (image.src.startsWith("blob:")) URL.revokeObjectURL(image.src);
  };
  dialog.addEventListener("close", () => {
    stop();
    dialog.remove();
  });
  close.onclick = () => dialog.close();
  try {
    if (!navigator.mediaDevices?.getUserMedia)
      throw Error(
        "La cámara requiere HTTPS o localhost y un dispositivo compatible. Puedes adjuntar el archivo del comprobante.",
      );
    stream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: "environment" }, width: { ideal: 1600 } },
      audio: false,
    });
    if (!dialog.open) {
      stop();
      return;
    }
    video.srcObject = stream;
    status.textContent =
      "Encuadra el comprobante completo y pulsa Tomar fotografía.";
  } catch (error) {
    status.textContent = "No se pudo abrir la cámara: " + error.message;
    take.disabled = true;
    return;
  }
  take.onclick = () => {
    if (!video.videoWidth) {
      status.textContent = "Espera a que la cámara muestre la imagen.";
      return;
    }
    const canvas = document.createElement("canvas");
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    canvas.getContext("2d").drawImage(video, 0, 0);
    canvas.toBlob(
      (value) => {
        blob = value;
        if (!blob) {
          status.textContent = "No se pudo capturar la imagen.";
          return;
        }
        image.src = URL.createObjectURL(blob);
        image.hidden = false;
        video.hidden = true;
        take.hidden = true;
        again.hidden = attach.hidden = false;
        status.textContent =
          "Revisa la nitidez. Puedes usar esta fotografía o tomar otra.";
      },
      "image/jpeg",
      0.88,
    );
  };
  again.onclick = () => {
    if (image.src.startsWith("blob:")) URL.revokeObjectURL(image.src);
    video.hidden = false;
    image.hidden = true;
    take.hidden = false;
    again.hidden = attach.hidden = true;
  };
  attach.onclick = () => {
    if (!blob || blob.size >= 4194304) {
      status.textContent = "La fotografía debe pesar menos de 4 MB. Toma otra.";
      return;
    }
    const data = new DataTransfer();
    data.items.add(
      new File([blob], "comprobante-" + Date.now() + ".jpg", {
        type: "image/jpeg",
      }),
    );
    const target = form.elements.namedItem("receipt");
    target.files = data.files;
    target.dispatchEvent(new Event("change"));
    dialog.close();
  };
}
document.querySelectorAll("[data-table-draw]").forEach((svg) => {
  const form = svg.closest("form"),
    rect = svg.querySelector("rect"),
    point = (event) => {
      const box = svg.getBoundingClientRect();
      return {
        x: Math.max(
          1,
          Math.min(
            34,
            Math.floor(((event.clientX - box.left) * 34) / box.width) + 1,
          ),
        ),
        y: Math.max(
          1,
          Math.min(
            54,
            Math.floor(((event.clientY - box.top) * 54) / box.height) + 1,
          ),
        ),
      };
    };
  let start;
  const draw = () => {
    const x = Number(form.elements.column.value),
      y = Number(form.elements.row.value),
      width = Number(form.elements.width.value),
      height =
        form.elements.shape.value === "cuadrada"
          ? width
          : Number(form.elements.height.value);
    rect.setAttribute("x", x - 1);
    rect.setAttribute("y", y - 1);
    rect.setAttribute("width", width);
    rect.setAttribute("height", height);
  };
  svg.addEventListener("pointerdown", (event) => {
    start = point(event);
    svg.setPointerCapture(event.pointerId);
    event.preventDefault();
  });
  svg.addEventListener("pointermove", (event) => {
    if (!start) return;
    const end = point(event);
    form.elements.column.value = Math.min(start.x, end.x);
    form.elements.row.value = Math.min(start.y, end.y);
    form.elements.width.value = Math.abs(end.x - start.x) + 1;
    form.elements.height.value = Math.abs(end.y - start.y) + 1;
    draw();
  });
  svg.addEventListener("pointerup", () => {
    start = null;
  });
  form.addEventListener("input", draw);
  draw();
});
document
  .querySelectorAll("input[name=action][value=seats_bulk]")
  .forEach((action) => {
    const form = action.form,
      mode = form.elements.namedItem("mode");
    const update = () => {
      const visible =
        {
          range: ["from", "to"],
          list: ["numbers"],
          table: ["table"],
          row: ["row"],
        }[mode.value] || [];
      for (const name of ["from", "to", "numbers", "table", "row"]) {
        const field = form.elements.namedItem(name);
        field.closest("label").hidden = !visible.includes(name);
        field.disabled = !visible.includes(name);
      }
    };
    mode.addEventListener("change", update);
    update();
  });
document.querySelectorAll("form[method=get]").forEach((form) => {
  form.addEventListener("submit", (event) => {
    if (form.elements.namedItem("period")?.value !== "range") return;
    const from = form.elements.namedItem("date_from"),
      to = form.elements.namedItem("date_to");
    if (!from.value || !to.value || from.value > to.value) {
      event.preventDefault();
      const error = revisionNotice(form);
      error.className = "full notice error";
      error.textContent =
        "Indica un período válido: fecha inicial y final en orden.";
      error.hidden = false;
      (from.value ? to : from).focus();
    }
  });
});
