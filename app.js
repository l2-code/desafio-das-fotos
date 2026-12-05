// Desafio das Fotos · Encontro L2. Conversa com api.php (mesma pasta).
(() => {
  "use strict";
  const CIDADES = { pelotas: "Pelotas", poa: "Porto Alegre", sp: "São Paulo" };
  const CHAVE = "l2-encontro-token";
  const POLL_MS = 30000; // com a leitura do album a cada 30 s no servidor, foto nova aparece em ate 1 min
  const $ = (s, el = document) => el.querySelector(s);
  const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch {} },
    del(k) { try { localStorage.removeItem(k); } catch {} },
  };
  const state = { token: store.get(CHAVE), tab: "desafios", view: null, ranking: null, rankCity: null, busy: new Set(), seq: 0, fresh: [], timer: null,
    feed: { itens: [], mais: false, cidade: null, carregando: false, totais: null, erro: null } };
  const ABAS = ["desafios", "feed", "ranking"];
  const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;
  const midia = (f, v) => `${plural(f, "foto", "fotos")} · ${plural(v, "vídeo", "vídeos")}`;
  const num = (n) => Number(n || 0).toLocaleString("pt-BR");
  const pct = (n) => `${Number(n || 0).toLocaleString("pt-BR", { maximumFractionDigits: 1 })}%`;
  // tamanho das imagens do Google Fotos vai no fim da URL; "-c" corta quadrado
  const img = (url, px, quadrado) => `${url}=w${px}-h${px}${quadrado ? "-c" : ""}`;
  const checkSvg = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>`;

  // ---------- servidor ----------
  async function api(a, body) {
    let r;
    try {
      r = await fetch(`api.php?a=${a}`, body === undefined ? { cache: "no-store" } : { method: "POST", body: JSON.stringify(body) });
    } catch {
      throw Object.assign(new Error("Sem conexão. Tente de novo."), { code: 0 });
    }
    let d = null;
    try { d = await r.json(); } catch {}
    if (!d) throw Object.assign(new Error("O servidor não respondeu. Tente de novo."), { code: r.status });
    if (d.error) throw Object.assign(new Error(d.error), { code: d.code || r.status });
    return d;
  }
  // nova tentativa so para falha de rede ou do servidor (5xx), nunca para erro de validacao
  async function retry(fn, vezes = 3) {
    for (let i = 0; ; i++) {
      try { return await fn(); } catch (e) {
        if ((e.code >= 400 && e.code < 500) || i >= vezes - 1) throw e;
        await new Promise((r) => setTimeout(r, 800 * (i + 1)));
      }
    }
  }

  // ---------- utilidades ----------
  function toast(msg, ms = 2800) {
    const t = document.createElement("div"); t.className = "toast"; t.textContent = msg; t.setAttribute("role", "status");
    document.body.appendChild(t); setTimeout(() => t.remove(), ms);
  }
  function sheet(html) {
    const bg = document.createElement("div"); bg.className = "sheet-bg";
    bg.innerHTML = `<div class="sheet" role="dialog" aria-modal="true"><div class="grab"></div>${html}</div>`;
    bg.addEventListener("click", (e) => { if (e.target === bg) bg.remove(); });
    document.body.appendChild(bg); return bg;
  }
  function ocupado(sel, texto) { const b = $(sel); b.dataset.txt ??= b.textContent; b.disabled = !!texto; b.textContent = texto || b.dataset.txt; }
  function apply(v) {
    state.view = v;
    $("#pts").textContent = v.pontos ?? 0;
    if (v.album) $("#album").href = v.album;
  }

  // ---------- entrada: 1) e-mail  2) nome e cidade ----------
  function renderWelcome() {
    $("#app").classList.add("hidden"); $("#welcome").classList.remove("hidden");
    passoEmail();
  }
  function passoEmail(prefill) {
    $("#f-perfil").classList.add("hidden"); $("#f-email").classList.remove("hidden");
    const inp = $("#j-email"), err = $("#e-err");
    if (prefill) inp.value = prefill;
    err.textContent = "";
    $("#f-email").onsubmit = async (e) => {
      e.preventDefault();
      const email = inp.value.trim().toLowerCase();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { err.textContent = "Digite um e-mail válido."; return; }
      err.textContent = ""; ocupado("#e-btn", "Procurando…");
      try {
        const r = await retry(() => api("entrar", { email }), 2);
        if (r.novo) passoPerfil(email); else entrar(r);
      } catch (x) { err.textContent = x.message; }
      ocupado("#e-btn");
    };
  }
  function passoPerfil(email) {
    $("#f-email").classList.add("hidden"); $("#f-perfil").classList.remove("hidden");
    $("#p-email").textContent = email;
    $("#p-trocar").onclick = () => passoEmail(email);
    const err = $("#j-err"); err.textContent = "";
    const pre = new URLSearchParams(location.search).get("c");
    let escolhida = CIDADES[pre] ? pre : null;
    const box = $("#j-cities");
    box.innerHTML = Object.entries(CIDADES).map(([k, v]) =>
      `<button type="button" class="city-opt c-${k}" data-city="${k}" aria-pressed="${k === escolhida}"><span class="dot"></span>${v}</button>`).join("");
    box.onclick = (e) => {
      const b = e.target.closest("[data-city]"); if (!b) return;
      escolhida = b.dataset.city;
      box.querySelectorAll("[data-city]").forEach((x) => x.setAttribute("aria-pressed", String(x === b)));
    };
    $("#j-name").focus();
    $("#f-perfil").onsubmit = async (e) => {
      e.preventDefault();
      const nome = $("#j-name").value.trim();
      if (nome.length < 2) { err.textContent = "Digite seu nome."; return; }
      if (!escolhida) { err.textContent = "Escolha de onde você está participando."; return; }
      err.textContent = ""; ocupado("#j-btn", "Sorteando seus desafios…");
      try {
        const r = await retry(() => api("cadastrar", { email, nome, cidade: escolhida }), 2);
        entrar(r);
        if (r.novos) setTimeout(() => toast(`Seus ${r.novos} desafios foram sorteados. Bora!`), 300);
      } catch (x) { err.textContent = x.message; }
      ocupado("#j-btn");
    };
  }
  function entrar(r) {
    state.token = r.token; store.set(CHAVE, r.token);
    apply(r); startApp();
  }
  function logout() {
    store.del(CHAVE);
    Object.assign(state, { token: null, view: null, fresh: [], tab: "desafios" });
    renderWelcome();
  }

  // ---------- app ----------
  function startApp() {
    $("#welcome").classList.add("hidden"); $("#app").classList.remove("hidden");
    $("#tabs").onclick = (e) => { const b = e.target.closest("[data-tab]"); if (b) go(b.dataset.tab); };
    go(ABAS.includes(location.hash.slice(1)) ? location.hash.slice(1) : "desafios");
    if (!state.timer) state.timer = setInterval(poll, POLL_MS);
  }
  function go(tab) {
    state.tab = tab;
    history.replaceState(null, "", `${location.pathname}${location.search}#${tab}`);
    document.querySelectorAll("#tabs [data-tab]").forEach((b) => b.dataset.tab === tab ? b.setAttribute("aria-current", "page") : b.removeAttribute("aria-current"));
    window.scrollTo({ top: 0 });
    if (tab === "ranking") { drawRanking(); loadRanking(); }
    else if (tab === "feed") { drawFeed(); loadFeed(true); }
    else viewTasks();
  }
  async function refresh() { apply(await api("me", { token: state.token })); }
  async function poll() {
    if (document.hidden || !state.token || state.busy.size) return;
    try {
      await refresh();
      if (state.tab === "ranking") await loadRanking();
      else if (state.tab === "feed") await novidadesFeed();
      else viewTasks();
    } catch (e) { if (e.code === 401) logout(); }
  }
  // volta do album (outra aba/app): atualiza na hora
  document.addEventListener("visibilitychange", () => { if (!document.hidden && state.view) poll(); });

  function falhaInicial(msg) {
    $("#view").innerHTML = `<div class="empty"><h3>Sem conexão.</h3>${esc(msg)}<br><button class="btn ghost" id="again">Tentar de novo</button></div>`;
    $("#again").onclick = () => { $("#view").innerHTML = `<div class="empty">Carregando…</div>`; boot(); };
  }

  // ---------- desafios ----------
  function viewTasks() {
    if (state.tab !== "desafios") return;
    const el = $("#view"), v = state.view;
    if (!v) { el.innerHTML = `<div class="empty">Carregando seus desafios…</div>`; return; }
    const list = v.desafios, feitos = list.filter((c) => c.feito).length, pend = list.length - feitos;
    const cidade = CIDADES[v.participante.cidade] || v.participante.cidade;
    // obrigatorio sempre no topo; depois os que faltam e, por ultimo, os feitos
    const sorted = [...list].sort((a, b) => (b.obrigatorio - a.obrigatorio) || (a.feito - b.feito));
    const m = v.midias || { fotos: 0, videos: 0 };
    let linha;
    if (!v.aberto) linha = "";
    else if (pend > 0 && v.libera > 0) linha = `Faltam ${pend} para liberar +${v.libera} desafios`;
    else if (pend === 0) linha = "Todos feitos! Continue postando no álbum.";
    else linha = "Todos os desafios já foram liberados.";
    el.innerHTML = `
      <div class="section-head"><h2>Seus desafios</h2><span class="mono">${feitos}/${list.length} feitos</span></div>
      <div class="stats"><div><b>${v.pontos}</b><span class="mono">pontos</span></div>
        <div><b>${m.fotos}</b><span class="mono">${m.fotos === 1 ? "foto" : "fotos"}</span></div>
        <div><b>${m.videos}</b><span class="mono">${m.videos === 1 ? "vídeo" : "vídeos"}</span></div></div>
      ${m.fotos + m.videos === 0 ? `<p class="stats-nota">As fotos e vídeos que você postar no álbum contam aqui em até um minuto, pelo seu nome na conta Google.</p>` : ""}
      ${v.aberto
        ? `<div class="how"><b>Como funciona:</b> tire a foto, poste no álbum do encontro (botão verde) e marque o desafio aqui. Cada check vale pontos para você e para ${esc(cidade)}.</div>`
        : `<div class="how closed"><b>Desafios encerrados.</b> Valeu por participar! Confira o resultado na aba Ranking.</div>`}
      <div class="progress"><i style="width:${list.length ? (feitos / list.length) * 100 : 0}%"></i></div>
      <p class="mono" style="margin:0 0 14px">${linha}</p>
      <div class="tasks">${sorted.map((c) => `
        <button class="task ${c.feito ? "done" : ""} ${c.obrigatorio ? "obrig" : ""} ${state.fresh.includes(c.id) ? "new" : ""}" data-id="${c.id}" aria-pressed="${c.feito}" ${v.aberto ? "" : "disabled"}>
          <span class="emoji" aria-hidden="true">${esc(c.emoji)}</span>
          <span><span class="t">${esc(c.titulo)}</span><span class="d">${esc(c.descricao)}</span></span>
          <span class="right"><span class="check">${checkSvg}</span><span class="pts">+${c.pontos}</span></span>
        </button>`).join("")}
        ${v.aberto && pend > 0 && v.libera > 0 ? `<div class="locked-card">🔒 +${v.libera} desafios surpresa ao completar ${pend === 1 ? "o último" : `os ${pend} que faltam`}</div>` : ""}
      </div>
      <p class="foot">${esc(v.participante.nome)} · ${esc(cidade)} · <button class="link-btn" id="out">não é você?</button></p>`;
    $("#out").onclick = () => { if (confirm("Sair deste perfil? Para voltar, é só entrar de novo com o mesmo e-mail.")) logout(); };
    el.querySelector(".tasks").onclick = marcar;
  }

  async function marcar(e) {
    const b = e.target.closest(".task[data-id]");
    if (!b || !state.view?.aberto) return;
    const id = Number(b.dataset.id);
    if (state.busy.has(id)) return;
    const c = state.view.desafios.find((x) => x.id === id); if (!c) return;
    const next = !c.feito;
    if (!next && !confirm("Desmarcar este desafio? Você perde os pontos dele.")) return;
    // mostra na hora; o servidor confirma em seguida
    state.busy.add(id);
    const meu = ++state.seq;
    c.feito = next; state.view.pontos += next ? c.pontos : -c.pontos;
    b.classList.toggle("done", next); b.setAttribute("aria-pressed", String(next));
    $("#pts").textContent = state.view.pontos;
    try {
      const r = await retry(() => api("check", { token: state.token, desafio: id, feito: next }));
      if (meu === state.seq) apply(r); // so a resposta mais recente redesenha tudo
      if (r.liberados?.length) { state.fresh = r.liberados.map((x) => x.id); mostrarLiberados(r.liberados); }
      else if (next) toast(`+${c.pontos} pts para você e ${CIDADES[state.view.participante.cidade]}!`);
    } catch (err) {
      if (err.code === 401) { state.busy.delete(id); return logout(); }
      toast(err.message);
      try { await refresh(); } catch { c.feito = !next; state.view.pontos += next ? -c.pontos : c.pontos; }
    }
    state.busy.delete(id);
    if (!state.busy.size) viewTasks(); else $("#pts").textContent = state.view.pontos;
  }

  function mostrarLiberados(list) {
    const s = sheet(`
      <span class="kind">desbloqueado</span>
      <h2>Novos desafios liberados!</h2>
      <p class="sub">Você completou todos. Aqui vão mais ${list.length}:</p>
      <div class="tasks">${list.map((c) => `<div class="task"><span class="emoji" aria-hidden="true">${esc(c.emoji)}</span><span><span class="t">${esc(c.titulo)}</span><span class="d">${esc(c.descricao)}</span></span><span class="pts">+${c.pontos}</span></div>`).join("")}</div>
      <button class="btn block" id="go-new" style="margin-top:16px">Bora</button>`);
    if (navigator.vibrate) navigator.vibrate([40, 60, 40]);
    s.querySelector("#go-new").onclick = () => s.remove();
  }

  // ---------- ranking ----------
  async function loadRanking() {
    try { state.ranking = await api("ranking"); }
    catch (e) { if (!state.ranking && state.tab === "ranking") $("#view").innerHTML = `<div class="empty">${esc(e.message)}</div>`; return; }
    drawRanking();
  }
  function drawRanking() {
    if (state.tab !== "ranking") return;
    const el = $("#view"), r = state.ranking;
    if (!r) { el.innerHTML = `<div class="section-head"><h2>Ranking</h2></div><div class="empty">Carregando…</div>`; return; }
    // sedes: % dos pontos possiveis pelos cadastrados de cada uma (o servidor ja manda ordenado)
    const max = Math.max(0.1, ...r.cidades.map((c) => c.pct || 0));
    const lider = r.cidades[0]?.pontos > 0 ? r.cidades[0].cidade : null;
    const cmap = Object.fromEntries(r.cidades.map((c) => [c.cidade, c]));
    const lista = state.rankCity ? r.top.filter((p) => p.cidade === state.rankCity) : r.top;
    const meId = state.view?.participante?.id;
    el.innerHTML = `
      <div class="section-head"><h2>${r.aberto ? "Ranking" : "Ranking final"}</h2><span class="mono">${r.participantes} participante${r.participantes === 1 ? "" : "s"}</span></div>
      <p class="mono" style="margin:0">Disputa das cidades</p>
      <p class="mono regra">% = pontos ÷ (cadastrados × ${r.teto || 0})</p>
      <div class="cities-board">${Object.keys(CIDADES).map((k) => { const c = cmap[k] || { pct: 0, pontos: 0, pessoas: 0, fotos: 0, videos: 0 };
        return `<div class="city-card c-${k} ${lider === k ? "lead" : ""}"><span class="chip"><span class="dot"></span>${CIDADES[k]}</span>
          <div class="n">${pct(c.pct || 0)}</div><span class="mono linha">${num(c.pontos)} pts</span><span class="mono linha">${plural(c.pessoas || 0, "cadastrado", "cadastrados")}</span><span class="mono midia">${midia(c.fotos || 0, c.videos || 0)}</span><span class="bar" style="width:${((c.pct || 0) / max) * 100}%"></span></div>`; }).join("")}</div>
      <div class="tabs-city" id="r-cities"><button data-c="" aria-pressed="${!state.rankCity}">Geral</button>
        ${Object.entries(CIDADES).map(([k, n]) => `<button data-c="${k}" aria-pressed="${state.rankCity === k}">${n}</button>`).join("")}</div>
      ${lista.length ? `<ol class="rank">${lista.map((p, i) => `<li class="${p.id === meId ? "me" : ""}"><span class="pos">${i + 1}</span>
        <span class="who"><b>${esc(p.nome)}</b><span class="mono">${esc(CIDADES[p.cidade] || p.cidade)} · ${p.feitos} desafio${p.feitos === 1 ? "" : "s"}${p.fotos || p.videos ? ` · ${midia(p.fotos, p.videos)}` : ""}</span></span><span class="score">${p.pontos}</span></li>`).join("")}</ol>`
        : `<div class="empty"><h3>Ninguém pontuou ainda.</h3>Marque o primeiro desafio e apareça aqui.</div>`}
      <p class="mono" style="text-align:center;margin-top:16px">${r.aberto ? "atualiza a cada 30 s" : "desafios encerrados"}</p>`;
    // filtro por cidade: so redesenha, sem ir ao servidor
    $("#r-cities").onclick = (e) => { const b = e.target.closest("[data-c]"); if (!b) return; state.rankCity = b.dataset.c || null; drawRanking(); };
  }

  // ---------- feed do album ----------
  async function loadFeed(reset) {
    const f = state.feed;
    if (f.carregando) return;
    f.carregando = true;
    if (!reset) drawFeed();
    try {
      const r = await api(`feed&c=${f.cidade || ""}&de=${reset ? 0 : f.itens.length}`);
      const vistos = new Set(reset ? [] : f.itens.map((x) => x.id));
      f.itens = reset ? r.itens : f.itens.concat(r.itens.filter((x) => !vistos.has(x.id)));
      Object.assign(f, { mais: r.mais, totais: r.album, erro: null });
    } catch (e) { f.erro = e.message; }
    f.carregando = false;
    drawFeed();
  }
  // a cada POLL_MS: poe as novas no topo sem perder o que ja foi carregado
  async function novidadesFeed() {
    const f = state.feed;
    if (f.carregando || !f.totais) return loadFeed(true);
    const r = await api(`feed&c=${f.cidade || ""}&de=0`);
    const vistos = new Set(f.itens.map((x) => x.id));
    const novas = r.itens.filter((x) => !vistos.has(x.id));
    const mudou = novas.length || r.album.fotos !== f.totais.fotos || r.album.videos !== f.totais.videos;
    f.itens = novas.concat(f.itens); f.totais = r.album;
    if (mudou) drawFeed();
  }
  function drawFeed() {
    if (state.tab !== "feed") return;
    const el = $("#view"), f = state.feed, t = f.totais;
    let corpo;
    if (f.itens.length) {
      corpo = `<div class="feed">${f.itens.map((x, i) => `<button class="tile" data-i="${i}" aria-label="${x.video ? "Vídeo" : "Foto"}${x.autor ? ` de ${esc(x.autor)}` : ""}">
          <img src="${esc(img(x.url, 400, true))}" alt="" loading="lazy" referrerpolicy="no-referrer">
          ${x.video ? `<span class="play" aria-hidden="true">▶</span>` : ""}
          ${x.autor ? `<span class="cap">${x.cidade ? `<span class="dot c-${x.cidade}"></span>` : ""}${esc(x.autor)}</span>` : ""}</button>`).join("")}</div>
        ${f.mais ? `<button class="btn ghost block" id="f-mais" ${f.carregando ? "disabled" : ""}>${f.carregando ? "Carregando…" : "Ver mais"}</button>` : ""}`;
    } else if (f.erro && !f.carregando) {
      corpo = `<div class="empty">${esc(f.erro)}<br><button class="btn ghost" id="f-again">Tentar de novo</button></div>`;
    } else if (f.carregando || !t) {
      corpo = `<div class="empty">Carregando…</div>`;
    } else {
      corpo = `<div class="empty"><h3>${f.cidade ? "Nada dessa sede ainda." : "O álbum está vazio."}</h3>Poste no álbum (botão verde) e a foto aparece aqui em até um minuto.</div>`;
    }
    el.innerHTML = `
      <div class="section-head"><h2>Feed</h2><span class="mono">${t ? midia(t.fotos, t.videos) : ""}</span></div>
      <div class="tabs-city" id="f-cities"><button data-c="" aria-pressed="${!f.cidade}">Todas</button>
        ${Object.entries(CIDADES).map(([k, n]) => `<button data-c="${k}" aria-pressed="${f.cidade === k}">${n}</button>`).join("")}</div>
      ${corpo}
      <p class="mono" style="text-align:center;margin-top:16px">fotos do álbum do encontro · atualiza a cada 30 s</p>`;
    $("#f-cities").onclick = (e) => {
      const b = e.target.closest("[data-c]"); if (!b) return;
      Object.assign(f, { cidade: b.dataset.c || null, itens: [], mais: false });
      loadFeed(true); drawFeed();
    };
    const mais = $("#f-mais"); if (mais) mais.onclick = () => loadFeed(false);
    const again = $("#f-again"); if (again) again.onclick = () => loadFeed(true);
    const grade = el.querySelector(".feed");
    if (grade) grade.onclick = (e) => { const b = e.target.closest(".tile"); if (b) abrirItem(f.itens[Number(b.dataset.i)]); };
  }
  function abrirItem(x) {
    if (!x) return;
    const quem = x.autor ? `${esc(x.autor)}${x.cidade ? ` · ${esc(CIDADES[x.cidade] || x.cidade)}` : ""}` : "Álbum do encontro";
    sheet(`
      <span class="kind">${x.video ? "vídeo" : "foto"}</span>
      <h2>${quem}</h2>
      <div class="media"><img src="${esc(img(x.url, 1200, false))}" alt="" referrerpolicy="no-referrer">${x.video ? `<span class="play" aria-hidden="true">▶</span>` : ""}</div>
      <a class="btn block" href="${esc(x.link)}" target="_blank" rel="noopener">${x.video ? "Assistir no Google Fotos" : "Abrir no Google Fotos"}</a>`);
  }

  // ---------- inicio ----------
  async function boot() {
    try { await retry(refresh, 2); if (state.tab === "ranking") drawRanking(); else if (state.tab === "feed") drawFeed(); else viewTasks(); }
    catch (e) { if (e.code === 401) logout(); else if (state.tab === "desafios") falhaInicial(e.message); }
  }
  if (state.token) { startApp(); boot(); } else renderWelcome();
})();
