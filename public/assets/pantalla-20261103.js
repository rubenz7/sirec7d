"use strict";
(() => {
  const api = "index.php?api=",
    audience = document.querySelector("#audience-screen"),
    control = document.querySelector("#presentation-console");
  const node = (tag, text, cls) => {
    const e = document.createElement(tag);
    if (text !== undefined && text !== null) e.textContent = String(text);
    if (cls) e.className = cls;
    return e;
  };
  const icon = (name, cls = "") => {
    const i = node("i", null, "fa-solid fa-" + name + " " + cls);
    i.setAttribute("aria-hidden", "true");
    return i;
  };
  async function get(query) {
    const r = await fetch(api + query, {
      credentials: "same-origin",
      cache: "no-store",
    });
    const d = await r.json();
    if (!r.ok) throw Error(d.error || "No se pudo consultar la pantalla.");
    return d;
  }
  async function post(data) {
    const r = await fetch(api + "screen_command", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token":
          document.querySelector("meta[name=csrf-token]")?.content || "",
      },
      body: JSON.stringify({ action: "screen_command", ...data }),
    });
    const d = await r.json();
    if (!r.ok) throw Error(d.error || "No se pudo actualizar la pantalla.");
    return d;
  }
  const image = (name, edition, token) =>
    name
      ? "?page=file&name=" +
        encodeURIComponent(name) +
        "&screen_edition=" +
        edition +
        "&screen_token=" +
        encodeURIComponent(token)
      : "assets/images/design/user-placeholder.svg";
  function photo(candidate, edition, token, cls) {
    const img = node("img", null, cls);
    img.src = image(candidate.photo, edition, token);
    img.alt = [candidate.first_name, candidate.last_name].join(" ");
    return img;
  }
  const title = (s) => {
    const h = node("header", null, "viewer-heading");
    const kicker = node("div", "SIREC 7D  ·  CONCILIO MINISTERIAL", "viewer-kicker");
    h.append(kicker, node("h1", s.title), node("h2", s.position_title));
    return h;
  };
  function candidateCard(c, edition, token, single = false, showBio = true) {
    const card = node(
      "article",
      null,
      "viewer-candidate" + (single ? " viewer-single" : ""),
    );
    card.append(photo(c, edition, token, "viewer-photo"));
    const details = node("div", null, "viewer-candidate-details");
    details.append(
      node("h3", c.first_name + " " + c.last_name),
      node(
        "p",
        {
          ministro: "Ministro",
          diacono: "Diácono",
          obrero: "Obrero",
          misionero: "Misionero",
        }[c.grade] || c.grade,
        "viewer-grade",
      ),
    );
    if (showBio) details.append(node("p", c.bio || "", "viewer-bio"));
    card.append(details);
    return card;
  }
  function candidateCards(candidates, edition, token, single, style) {
    const cards = node("section", null, "viewer-candidates");
    if (single) cards.classList.add("single-candidate");
    if (["1","2","3"].includes(String(style))) cards.classList.add((single ? "single-style-" : "all-style-") + style);
    for (const candidate of candidates) cards.append(candidateCard(candidate, edition, token, single, single));
    return cards;
  }
  const previews = document.querySelector("[data-election-previews]");
  if (previews) {
    const form = previews.closest("form");
    const samples = ["A","B","C","D"].map((letter, index) => ({
      first_name:"Candidatura", last_name:letter, grade:["ministro","diacono","obrero","misionero"][index],
      bio:"Reseña de ejemplo. En este espacio se presenta la trayectoria de la persona candidata.",
    }));
    const process = form.elements.namedItem("election_process_name");
    for (const [key,items] of [["all",samples],["single",samples.slice(0,1)]]) {
      const field = form.elements.namedItem("presentation_"+key+"_style");
      const target = previews.querySelector('[data-election-preview="'+key+'"]');
      const update = () => target.replaceChildren(
        title({title:process.value || "Elección de Administradores",position_title:"Cargo de ejemplo"}),
        candidateCards(items, null, null, key === "single", field.value),
      );
      field.addEventListener("change",update);
      process.addEventListener("input",update);
      update();
    }
  }
  function results(data, edition, token) {
    const s = data.election,
      r = s.round.result,
      area = node("section", null, "viewer-results");
    const stats = node("div", null, "viewer-stats");
    for (const [label, value] of [
      ["Emitidos", r.cast],
      ["Válidos", r.valid],
      ["Nulos", r.null],
      ["Abstenciones totales", r.abstain_total ?? r.abstain],
      ["No votaron", r.not_cast],
      [
        "Mínimo para ganar",
        s.method === "plurality" ? "Pluralidad" : r.threshold,
      ],
    ]) {
      const item = node("article");
      item.append(node("span", label), node("strong", value));
      stats.append(item);
    }
    area.append(stats);
    const winners = s.round.candidates.filter((c) =>
      (r.winners || []).map(String).includes(String(c.id)),
    );
    if (winners.length) {
      const spot = node(
        "section",
        null,
        "winner-spotlights" + (winners.length > 1 ? " multiple" : ""),
      );
      for (const c of winners) {
        const card = candidateCard(c, edition, token, true);
        card.classList.add("viewer-winner");
        card
          .querySelector("h3")
          .after(
            node(
              "p",
              (s.method === "ratification" ? r.yes : r.tally[c.id] || 0) +
                " votos",
              "winner-votes",
            ),
          );
        card.prepend(node("div", "ELECTO", "winner-label"));
        spot.append(card);
      }
      area.append(spot);
    }
    const messages = {
      elected: "Elección resuelta",
      ratified: s.process_type === "general" ? "Propuesta aprobada" : "Planilla ratificada",
      rejected: s.process_type === "general" ? "Propuesta rechazada" : "Planilla no ratificada",
      tie: "Empate: quedan puestos por resolver en otra ronda",
      next_round: "No se alcanzó la mayoría requerida",
    };
    area.append(
      node(
        "p",
        messages[r.outcome] || "Resultado de la ronda",
        "viewer-outcome",
      ),
    );
    const graph = node("div", null, "viewer-graph");
    graph.append(node("h3", s.process_type === "general" ? "Resultado de la votación" : "Resultados por candidatura", "graph-heading"));
    let bars;
    if (s.method === "ratification")
      bars = [
        [s.general_options === "favor_contra" ? "A favor" : "Sí", r.yes, false],
        [s.general_options === "favor_contra" ? "En contra" : "No", r.no, false],
      ];
    else
      bars = s.round.candidates
        .map((c) => [
          c.first_name + " " + c.last_name,
          r.tally[c.id] || 0,
          (r.winners || []).map(String).includes(String(c.id)),
        ])
        .sort((a, b) => b[1] - a[1]);
    for (const [label, count, won] of bars) {
      const row = node("div", null, "graph-row" + (won ? " is-winner" : "")),
        p = node("progress");
      p.max = Math.max(1, r.cast);
      p.value = count;
      p.setAttribute("aria-label", label + ": " + count + " votos");
      const candidate = s.method === "ratification" ? null : s.round.candidates.find(c => c.first_name + " " + c.last_name === label);
      if (candidate) row.append(photo(candidate, edition, token, "graph-photo"));
      else row.append(node("span", "", "graph-placeholder"));
      row.append(node("span", label + (won ? " · ELECTO" : "")), p, node("strong", count + " votos"));
      graph.append(row);
    }
    area.append(graph);
    area.append(
      node(
        "p",
        "Abstenciones expresas: " + r.abstain + " · Por no votar: " + (r.abstain_implicit ?? 0) + " · Base de cálculo: " +
          r.base +
          " · Padrón habilitado: " +
          r.eligible,
        "viewer-calculation",
      ),
    );
    return area;
  }
  function drawAudience(data) {
    audience.replaceChildren();
    const edition = audience.dataset.edition,
      token = audience.dataset.token;
    if (data.mode === "acceso") {
      const area = node("section", null, "viewer-access");
      const qr = node("img");
      qr.src = "?page=web_access_qr";
      qr.alt = "Código QR para acceder a SIREC 7D";
      area.append(node("span", "SIREC 7D · ACCESO DIGITAL", "viewer-kicker"), node("h1", "Acceso para conciliares"), qr, node("p", "Escanea el código e inicia sesión con tu cuenta personal."));
      audience.append(area);
      return;
    }
    if (data.mode === "logo" || !data.election) {
      const logo = node("section", null, "viewer-logo"),
        img = node("img");
      img.src = data.edition.logo
        ? image(data.edition.logo, edition, token)
        : "assets/images/logos/sirec-7d.png";
      img.alt = data.edition.title;
      logo.append(
        node("span", "SIREC 7D · ENCUENTRO MINISTERIAL", "viewer-kicker"),
        img,
        node("h1", data.edition.title),
        node("p", data.edition.slogan || ""),
      );
      audience.append(logo);
      return;
    }
    const s = data.election;
    audience.append(title(s));
    if (s.round?.id) {
      const clock = node("p", "", "viewer-clock");
      const deadline = Date.parse((s.round.closes_at || "").replace(" ", "T"));
      clock.dataset.deadline = Number.isFinite(deadline) ? String(deadline) : "";
      clock.dataset.closed = s.round.status === "closed" ? "1" : "0";
      audience.append(clock);
      updateClock();
    }
    if (data.mode === "participacion") {
      const r = s.round;
      audience.append(
        node(
          "p",
          r.voted +
            " de " +
            r.eligible +
            " votantes habilitados han emitido su voto",
          "participation-total",
        ),
      );
      const legend = node("div", null, "participation-legend");
      for (const [cls, label] of [["legend-voted", "Ya votó"],["legend-pending", "Pendiente"],["legend-ineligible", "No habilitado"]]) {
        const item = node("span", label, cls);
        legend.append(item);
      }
      audience.append(legend);
      const list = node("ol", null, "viewer-participation");
      for (const p of data.participation) {
        const row = node("li", null, p.eligible ? (p.voted ? "participant-voted" : "participant-pending") : "participant-ineligible");
        const status = node("span", null, "participant-symbol");
        if (!p.eligible) status.append(icon("ban"));
        status.title = p.voted
          ? "Ya votó"
          : p.eligible
            ? "Aún no ha votado"
            : "No habilitado en esta ronda";
        status.setAttribute("aria-label", status.title);
        const name = p.last_name + " " + p.first_name;
        const nameNode = node("span", name);
        nameNode.title = name;
        if (name.length > 30) nameNode.style.fontSize = Math.max(9, 15 - (name.length - 30) * 0.18) + "px";
        row.append(status, nameNode);
        list.append(row);
      }
      audience.append(list);
      return;
    }
    if (data.mode === "resultados" && s.round.result) {
      audience.append(results(data, edition, token));
      return;
    }
    const single = data.mode === "candidato";
    audience.append(candidateCards(s.round.candidates, edition, token, single, single ? data.edition.single_style : data.edition.all_style));
    if (!s.round.candidates.length && s.process_type !== "general")
      audience.append(node("p", "Esperando candidaturas.", "viewer-empty"));
  }
  function updateClock() {
      const clock = audience.querySelector(".viewer-clock");
      if (!clock) return;
      const seconds = Math.max(0, Math.ceil((Number(clock.dataset.deadline) - Date.now()) / 1000));
      if (clock.dataset.closed === "1" || !seconds) {
        clock.textContent = "La elección ya ha sido cerrada.";
      } else {
        const hours = Math.floor(seconds / 3600), minutes = Math.floor(seconds % 3600 / 60), remaining = seconds % 60;
        clock.textContent = "Tiempo restante para votar: " + [hours, minutes, remaining].map(n => String(n).padStart(2, "0")).join(":");
      }
  }
  if (audience) {
    let busy = false,
      last = "",
      revision = -1;
    const refresh = async () => {
      if (busy || document.hidden) return;
      busy = true;
      try {
        const d = await get(
          "screen&edition=" +
            audience.dataset.edition +
            "&token=" +
            encodeURIComponent(audience.dataset.token),
        );
        if (d.revision < revision) return;
        revision = d.revision;
        const fingerprint = JSON.stringify(d);
        if (fingerprint !== last) {
          last = fingerprint;
          drawAudience(d);
        }
      } catch (e) {
        let error = audience.querySelector(".viewer-error");
        if (!error) {
          error = node("p", null, "viewer-error");
          audience.append(error);
        }
        error.textContent = e.message + " · Reintentando conexión…";
      } finally {
        busy = false;
      }
    };
    refresh();
    setInterval(refresh, 2000);
    setInterval(updateClock, 1000);
  }
  if (control) {
    let busy = false,
      lastRevision = -1,
      lastDraw = "",
      current = null;
    const status = node("p", null, "screen-control-status");
    async function publish(mode, candidate) {
      if (busy) return;
      busy = true;
      try {
        await post({
          edition: Number(control.dataset.edition),
          id: Number(control.dataset.election),
          mode,
          candidate_id: candidate || null,
          revision: current?.display.revision,
        });
        await refresh(true);
      } catch (e) {
        await refresh(true);
        status.textContent = e.message;
        if (!status.isConnected) control.prepend(status);
      } finally {
        busy = false;
      }
    }
    const button = (label, mode, candidate, disabled = false) => {
      const b = node("button", label, "secondary");
      b.type = "button";
      b.disabled = disabled;
      b.onclick = () => publish(mode, candidate);
      return b;
    };
    async function refresh(force = false) {
      if ((busy && !force) || document.hidden) return;
      try {
        const d = await get("screen_console&id=" + control.dataset.election);
        if (d.display.revision < lastRevision) return;
        lastRevision = d.display.revision;
        current = d;
        const signature = JSON.stringify({
          display: d.display,
          round: d.state.round?.id,
          status: d.state.round?.status,
          candidates: d.state.round?.candidates,
          url: d.viewer_url,
        });
        if (signature === lastDraw) return;
        lastDraw = signature;
        control.replaceChildren();
        const toolbar = node("div", null, "screen-control-toolbar"),
          link = node("a", "Abrir pantalla de conciliares", "button secondary");
        link.href = d.viewer_url;
        link.target = "_blank";
        link.rel = "noopener";
        const manage = node(
          "a",
          "Administrar elección / iniciar ronda",
          "button secondary",
        );
        manage.href =
          "?page=election&edition=" +
          d.edition_id +
          "&id=" +
          control.dataset.election;
        manage.target = "_blank";
        manage.rel = "noopener";
        toolbar.append(
          link,
          manage,
          button(d.state.process_type === "general" ? "Presentar propuesta" : "Ver todas las candidaturas", "candidatos"),
          button("Mostrar QR de acceso", "acceso"),
          button(
            "Mostrar votaciones",
            "participacion",
            null,
            !d.state.round?.id,
          ),
          button(
            "Mostrar resultados",
            "resultados",
            null,
            d.state.round?.status !== "closed",
          ),
          button("Iniciar nueva elección · mostrar logo", "logo"),
        );
        control.append(
          toolbar,
          node(
            "p",
            "Pantalla actual: " +
              (d.display.election_id &&
              Number(d.display.election_id) !== Number(control.dataset.election)
                ? "Otra elección · "
                : "") +
              {
                logo: "Logo del evento",
                acceso: "QR de acceso",
                candidatos: "Todas las candidaturas",
                candidato: "Candidato individual",
                participacion: "Votaciones",
                resultados: "Resultados",
              }[d.display.mode],
            "screen-control-status",
          ),
        );
        if (d.state.round?.status !== "closed")
          control.append(
            node(
              "p",
              "Mostrar resultados se habilita al cerrar la ronda: por tiempo, todos los votos o cierre autorizado.",
              "muted",
            ),
          );
        const grid = node("div", null, "control-candidates");
        for (const c of d.state.round?.candidates || []) {
          const card = node("article", null, "control-candidate"),
            img = node("img");
          img.src = c.photo
            ? "?page=file&name=" + encodeURIComponent(c.photo)
            : "assets/images/design/user-placeholder.svg";
          img.alt = c.first_name;
          card.append(
            img,
            node("h3", c.first_name + " " + c.last_name),
            node("p", c.bio || ""),
            button("PRESENTAR " + c.first_name, "candidato", Number(c.id)),
          );
          if (
            d.display.mode === "candidato" &&
            Number(d.display.election_id) ===
              Number(control.dataset.election) &&
            Number(d.display.candidate_id) === Number(c.id)
          )
            card.classList.add("is-presented");
          grid.append(card);
        }
        control.append(grid);
        if (!grid.children.length && d.state.process_type === "general")
          control.append(node("p", "Asunto de la votación: " + d.state.position_title));
        else if (!grid.children.length)
          control.append(
            node("p", "Registra candidatos en la elección para presentarlos."),
          );
      } catch (e) {
        status.textContent = e.message;
        if (!status.isConnected) control.prepend(status);
      }
    }
    refresh();
    setInterval(refresh, 2000);
  }
  document.querySelectorAll("[data-new-election-screen]").forEach((b) => {
    b.addEventListener("click", async () => {
      b.disabled = true;
      try {
        await post({
          edition: Number(b.dataset.newElectionScreen),
          id: 0,
          mode: "logo",
        });
        const p = node(
          "p",
          "La pantalla muestra el logo. Crea o selecciona la siguiente elección para cargar sus candidaturas.",
          "notice success",
        );
        b.after(p);
      } catch (e) {
        b.after(node("p", e.message, "notice error"));
      } finally {
        b.disabled = false;
      }
    });
  });
})();
