// forja-page.jsx — casca de dois itens da PLATAFORMA (separação aprovada por [W] em 2026-12-22):
//   Equipe (rota projects) = trabalho interno, com os chamados aceitos no mesmo número (window.CHAMADOS, data.jsx);
//   Manutenção (rota manutencao) = saúde do sistema, MCP e Integrador.
// O que espera decisão do dono fica no canal Chamados da Jana (jana-unica-page.jsx).
// Shell: roteia as 6 views e é dono do estado. Cada tela vive no seu arquivo (forja-*.jsx).
const { useState: useStateF, useMemo: useMemoF, useEffect: useEffectF, useRef: useRefF } = React;

const FJ_TECNICAS = ["saude", "mcp", "integra"];
const fjIr = (rota) => { if (window.__go) window.__go(rota); };
const FJ_LIMITE = 20;
// Tweak "muitos": enche a Equipe para ver a tela com volume e texto longo.
const FJ_MUITOS = Array.from({ length: 160 }, (_, n) => ({ id: "T-" + (2000 + n), exec: ["todo", "doing", "review", "done", "backlog"][n % 5], tipo: "task", prio: "P" + (1 + n % 3), fase: null, assignee: null, ownerNome: ["claude-code", "felipe", "maiara", "luiz", null][n % 5], onda: null, modulo: ["Vendas", "Financeiro", "Estoque", "Fiscal"][n % 4], origem: "equipe", titulo: n % 9 ? "Tarefa de exemplo número " + (n + 1) : "Tarefa de exemplo com um título bem comprido, daqueles que contam a história toda e não cabem em uma linha só da tela, número " + (n + 1), vinculos: [], bloqueado_por: [], desc: "", subtarefas: [], atividade: [], criados: "", atualizado: "" }));
function ForjaPage({ modo = "equipe", estado = "dados", papel = "equipe" }) {
  const podeMudar = papel === "equipe";
  const [refeito, setRefeito] = useStateF(false);
  useEffectF(() => { setRefeito(false); }, [estado]);
  const quadroGeral = estado === "erro" && refeito ? "dados" : estado;
  const tecnico = modo === "manutencao";
  const [viewGuardada, setViewGuardada] = useStateF(() => { try { const v = localStorage.getItem("oimpresso.forja.view") || "hoje"; if (v === "triagem") return "hoje"; if (v === "backlog" || v === "quadro" || v === "tarefas") return "trabalho"; return v; } catch (e) { return "hoje"; } });
  const view = tecnico ? (FJ_TECNICAS.includes(viewGuardada) ? viewGuardada : "saude") : viewGuardada === "changelog" ? "changelog" : "trabalho";
  const setView = (v) => {
    if (v === "hoje") { window.abrirCanalDaJana("cham"); return; }
    setViewGuardada(v);
    const paraTecnica = FJ_TECNICAS.includes(v);
    if (paraTecnica !== tecnico) fjIr(paraTecnica ? "manutencao" : "projects");
  };
  const [groupBy, setGroupBy] = useStateF("status");
  const [origem, setOrigem] = useStateF("tudo"); // tudo · chamados · internas
  const [maisFiltros, setMaisFiltros] = useStateF(false);
  const [query, setQuery] = useStateF("");
  const [sel, setSel] = useStateF(0);
  const [openId, setOpenId] = useStateF(() => { const v = window.__equipeAbrir || null; window.__equipeAbrir = null; return v; });
  const [collapsed, setCollapsed] = useStateF({ backlog: true, done: true });
  const [cheat, setCheat] = useStateF(false);
  const [created, setCreated] = useStateF([]);
  const [patches, setPatches] = useStateF({});
  const [msg, setMsg] = useStateF(null); // { t, rot, faz, erro }
  // número clicado na Saúde do sistema: a Equipe já abre filtrada
  useEffectF(() => { if (!tecnico && window.__equipeFiltro) { setHealthFilter(window.__equipeFiltro); setTrabVis("lista"); setMaisFiltros(true); setGroupBy("status"); window.__equipeFiltro = null; } }, []);
  const [mostra, setMostra] = useStateF({});
  const [composer, setComposer] = useStateF(false);
  const [favOnly, setFavOnly] = useStateF(false);
  const [healthFilter, setHealthFilter] = useStateF(null);
  const [fav, setFav] = useStateF(() => { try { return new Set(JSON.parse(localStorage.getItem("oimpresso.forja.fav") || "[]")); } catch (e) { return new Set(); } });
  const [notifOpen, setNotifOpen] = useStateF(false);
  const [assigneeFilter, setAssigneeFilter] = useStateF(null);
  const [follow, setFollow] = useStateF(() => { try { return new Set(JSON.parse(localStorage.getItem("oimpresso.forja.follow") || "[]")); } catch (e) { return new Set(); } });
  const [notifSeen, setNotifSeen] = useStateF(() => { try { return new Set(JSON.parse(localStorage.getItem("oimpresso.forja.seen") || "[]")); } catch (e) { return new Set(); } });
  const [rules, setRules] = useStateF(() => { try { return JSON.parse(localStorage.getItem("oimpresso.forja.rules") || "null") || { gateBlock: true, reverifyF1: true, prMergeF4: false }; } catch (e) { return { gateBlock: true, reverifyF1: true, prMergeF4: false }; } });
  const [selected, setSelected] = useStateF(() => new Set());
  const [pin, setPin] = useStateF(() => { try { return new Set(JSON.parse(localStorage.getItem("oimpresso.forja.pin") || "[]")); } catch (e) { return new Set(); } });
  const [expanded, setExpanded] = useStateF(() => new Set());
  const searchRef = useRefF(null);
  // Fusão Backlog+Quadro+Tarefas → Trabalho ([W] 2026-08-08): mesma entidade (mcp_tasks), escopo = Frente
  const [trabFrente] = useStateF("todas"); // [W] 2026-08-08: sem filtro de frente — sempre todas; FORJA acha-se por grupo/busca
  const [trabVis, setTrabVis] = useStateF(() => { try { if (localStorage.getItem("oimpresso.forja.view") === "quadro") return "quadro"; return localStorage.getItem("oimpresso.forja.trabvis") || "lista"; } catch (e) { return "lista"; } });
  useEffectF(() => { try { localStorage.setItem("oimpresso.forja.trabvis", trabVis); } catch (e) {} }, [trabVis]);
  const isLista = view === "trabalho" && trabVis === "lista";
  const isQuadro = view === "trabalho" && trabVis === "quadro";
  const aba = tecnico ? view : view === "changelog" ? "changelog" : trabVis;
  const irParaAba = (k) => { if (tecnico || k === "changelog") setView(k); else { setView("trabalho"); setTrabVis(k); } };
  const goLista = () => { setView("trabalho"); setTrabVis("lista"); };
  const [ordemBy, setOrdemBy] = useStateF({ todas: "rank" });

  useEffectF(() => { try { localStorage.setItem("oimpresso.forja.pin", JSON.stringify([...pin])); } catch (e) {} }, [pin]);
  const togglePin = (id) => setPin(s => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
  const toggleExpand = (id) => setExpanded(s => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });

  useEffectF(() => { try { localStorage.setItem("oimpresso.forja.view", viewGuardada); } catch (e) {} }, [viewGuardada]);
  useEffectF(() => { try { localStorage.setItem("oimpresso.forja.fav", JSON.stringify([...fav])); } catch (e) {} }, [fav]);
  const toggleFav = (id) => setFav(s => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
  useEffectF(() => { try { localStorage.setItem("oimpresso.forja.follow", JSON.stringify([...follow])); } catch (e) {} }, [follow]);
  useEffectF(() => { try { localStorage.setItem("oimpresso.forja.seen", JSON.stringify([...notifSeen])); } catch (e) {} }, [notifSeen]);
  const toggleFollow = (id) => setFollow(s => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
  const markSeen = (key) => setNotifSeen(s => new Set(s).add(key));
  useEffectF(() => { try { localStorage.setItem("oimpresso.forja.rules", JSON.stringify(rules)); } catch (e) {} }, [rules]);
  const toggleRule = (id) => setRules(r => ({ ...r, [id]: !r[id] }));
  const toggleSel = (id) => setSelected(s => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
  const bulkFav = () => { setFav(s => { const n = new Set(s); selected.forEach(id => n.add(id)); return n; }); setSelected(new Set()); };
  const bulkPrio = (p) => { const ids = [...selected]; grava(ids.length === 1 ? "Prioridade: " + FJ_PRIO[p].label + "." : ids.length + " tarefas com prioridade " + FJ_PRIO[p].label.toLowerCase() + ".", ids, () => ids.forEach(id => patchIssue(id, { prio: p }, { ator: "W", t: "mudou a prioridade para " + FJ_PRIO[p].label, quando: "agora" }))); setSelected(new Set()); };

  const ISSUES = useMemoF(() => {
    if (estado === "vazio") return created;
    return [...created, ...window.FORJA.ISSUES, ...(estado === "muitos" ? FJ_MUITOS : [])].map(i => {
      const p = patches[i.id];
      if (!p) return i;
      return { ...i, ...p, subtarefas: p.subtarefas || i.subtarefas, atividade: [...(p.atividade || []), ...i.atividade] };
    });
  }, [created, patches, estado]);



  const backlogIssues = useMemoF(() => ISSUES.filter(i => (i.estado || "backlog") === "backlog"), [ISSUES]);
  const [vezChamados, setVezChamados] = useStateF(0);
  useEffectF(() => { const f = () => setVezChamados(n => n + 1); window.addEventListener("oi:chamados", f); return () => window.removeEventListener("oi:chamados", f); }, []);
  const unifiedAll = useMemoF(() => {
    if (estado === "vazio") return backlogIssues;
    const tk = (window.FORJA.TK || []).map(t => ({ id: t.id, frente: t.module, titulo: t.title, tipo: "task", prio: t.priority, fase: null, exec: t.status, assignee: null, ownerNome: t.owner, onda: t.sprint, modulo: t.module, origem: "mcp_tasks", vinculos: [], bloqueado_por: t.blocked_by, desc: t.desc || "", subtarefas: [], atividade: [], estimate_h: t.estimate_h, criados: "", atualizado: "mcp_tasks", ...(patches[t.id] || {}) }));
    const chamados = window.CHAMADOS.lista.filter(c => c.us).map(c => ({ id: c.us, frente: "Chamados", titulo: c.titulo || c.texto, tipo: "chamado", prio: { alta: "P1", "média": "P2", baixa: "P3" }[c.sev] || "P3", fase: null, exec: c.status === "closed" ? "done" : c.espera ? "review" : c.quem && c.quem !== "Equipe" ? "doing" : "todo", assignee: null, ownerNome: { Claude: "claude-code", Equipe: null }[c.quem] === undefined ? (c.quem || "").toLowerCase() : { Claude: "claude-code", Equipe: null }[c.quem], onda: null, modulo: c.modulo, origem: "chamado", vinculos: [], bloqueado_por: [], desc: "Veio do chamado " + c.id + ". O relato completo fica em Chamados.", subtarefas: [], atividade: [], criados: "", atualizado: "Chamados", ...(patches[c.us] || {}) }));
    return [...chamados, ...backlogIssues.map(i => ({ ...i, frente: "Interno" })), ...tk];
  }, [backlogIssues, patches, estado, vezChamados]);
  const open = useMemoF(() => ISSUES.find(i => i.id === openId) || unifiedAll.find(i => i.id === openId) || null, [openId, ISSUES, unifiedAll]);
  const relations = useMemoF(() => {
    if (!open) return null;
    const bloqueia = unifiedAll.filter(i => (i.bloqueado_por || []).includes(open.id)).map(i => i.id);
    const children = (open.children || []).map(id => ISSUES.find(i => i.id === id)).filter(Boolean);
    const titulo = (id) => (unifiedAll.find(i => i.id === id) || {}).titulo;
    return { bloqueia, parent: open.parent || null, children, titulo };
  }, [open, ISSUES, unifiedAll]);
  const notifs = useMemoF(() => ({
    mine: unifiedAll.filter(i => fjQuem(i) === "Wagner" && i.exec !== "done"),
    comments: [...ISSUES, ...unifiedAll.filter(i => !ISSUES.some(x => x.id === i.id))].filter(i => (i.atividade || []).some(a => a.comment)).slice(0, 5),
    follow: unifiedAll.filter(i => follow.has(i.id)),
  }), [ISSUES, unifiedAll, follow]);
  const notifCount = useMemoF(() => {
    let n = 0;
    ["mine", "comments", "follow"].forEach(sec => notifs[sec].forEach(i => { if (!notifSeen.has(sec + ":" + i.id)) n++; }));
    return n;
  }, [notifs, notifSeen]);
  const markAllSeen = () => { const keys = []; ["mine", "comments", "follow"].forEach(sec => notifs[sec].forEach(i => keys.push(sec + ":" + i.id))); setNotifSeen(s => { const n = new Set(s); keys.forEach(k => n.add(k)); return n; }); };

  const patchIssue = (id, partial, act) => setPatches(p => { const cur = p[id] || {}; const next = { ...cur, ...partial }; if (act) next.atividade = [act, ...(cur.atividade || [])]; return { ...p, [id]: next }; });
  const avisoRef = useRefF(null);
  const avisa = (t, faz, rot = "Desfazer", erro) => { clearTimeout(avisoRef.current); setMsg({ t, faz, rot, erro }); avisoRef.current = setTimeout(() => setMsg(null), erro ? 15000 : 8000); };
  // Toda mudança passa por aqui: diz o que aconteceu, deixa desfazer e, se não salvar, não muda nada.
  const grava = (t, ids, fn, insiste) => {
    if (estado === "falha ao salvar" && !insiste) { avisa("Não foi possível salvar. Nada mudou.", () => grava(t, ids, fn, true), "Tentar de novo", true); return; }
    const antes = ids.map(id => [id, patches[id]]), chamados = window.CHAMADOS.lista;
    fn();
    avisa(t, () => { window.CHAMADOS.lista = window.CHAMADOS.lista.map(x => ids.includes("CHAM-" + x.id) && chamados.find(y => y.id === x.id) || x); setPatches(p => { const n = { ...p }; antes.forEach(([id, v]) => { if (v) n[id] = v; else delete n[id]; }); return n; }); });
  };
  const mudar = (id, partial, act, texto) => grava(texto || "Salvo.", [id], () => patchIssue(id, partial, act));
  const addComment = (id, text) => grava("Comentário publicado para a equipe.", [id], () => patchIssue(id, {}, { ator: "W", t: text, quando: "agora", comment: true, cid: "c" + Date.now() }));
  const mudaPrazo = (i, dias) => { const d = fjDiaMes(fjPrazo(i, dias)); grava("Prazo mudou para " + d + ".", [i.id], () => patchIssue(i.id, { prazoDias: (i.prazoDias || 0) + dias }, { ator: "W", t: "mudou o prazo para " + d, quando: "agora" })); };
  const moveExec = (ids, exec) => {
    const deFora = ["done", "review"].includes(exec) ? ids.filter(id => /^CHAM-/.test(id)) : [];
    const vao = ids.filter(id => !deFora.includes(id));
    const porque = exec === "done" ? "Conclua pelo chamado, com a resposta para o cliente." : "Quem pede a sua aprovação é a Jana, quando a correção fica pronta.";
    const nome = window.FORJA.STATUS.find(x => x.id === exec).label;
    if (!vao.length) { if (deFora.length === 1) setOpenId(deFora[0]); avisa(porque); return; }
    grava((vao.length === 1 ? vao[0] : vao.length + " tarefas") + " em " + nome + "." + (deFora.length ? " Os chamados ficaram de fora. " + porque : ""), vao, () => vao.forEach(id => patchIssue(id, { exec }, { ator: "W", t: "mudou para " + nome, quando: "agora" })));
  };
  // Quem faz: no chamado, vale para os dois lados (Chamados e Equipe leem window.CHAMADOS).
  const trocaQuem = (issue, quem) => {
    const nome = (window.FJ_PESSOAS.find(p => p[0] === quem) || [])[1] || quem;
    const t = quem ? "passou para " + nome : "passou para a equipe";
    grava(issue.id + " " + t + ".", [issue.id], () => {
      if (issue.tipo !== "chamado") { patchIssue(issue.id, { assignee: null, ownerNome: quem || null }, { ator: "W", t, quando: "agora" }); return; }
      const n = +issue.id.replace(/\D/g, ""), C = window.CHAMADOS;
      C.lista = C.lista.map(c => c.id === n ? { ...c, quem: quem ? nome : "Equipe", hist: [{ t: quem ? "Passou para " + nome : "Passou para a equipe", q: "Wagner", at: C.AGORA }, ...(c.hist || [])] } : c);
      patchIssue(issue.id, {}, { ator: "W", t, quando: "agora" });
    });
  };
  const criar = (f) => {
    const id = "T-" + (1 + Math.max(0, ...unifiedAll.map(i => +i.id.replace(/\D/g, "") || 0)));
    setCreated(c => [{ id, exec: "todo", tipo: "task", fase: null, assignee: null, onda: null, origem: "equipe", vinculos: [], bloqueado_por: [], subtarefas: [], criados: "hoje", atualizado: "hoje", atividade: [{ ator: "W", t: "criou a tarefa", quando: "agora" }], ...f }, ...c]);
    goLista(); setGroupBy("status"); setOpenId(id);
    avisa("Tarefa criada.", () => { setOpenId(null); setCreated(c => c.filter(x => x.id !== id)); });
  };
  const resolveLink = (val) => {
    const iss = ISSUES.find(i => i.id === val);
    if (iss) { goLista(); setOpenId(val); return; }
    const log = window.FORJA.CHANGELOG.find(e => { const num = e.ref.replace(/[^0-9]/g, ""); return e.ref.includes(val) || (num && val.includes(num)); });
    if (log) { setOpenId(null); setView("changelog"); return; }
    setOpenId(val);
  };
  const limpaFiltros = () => { setHealthFilter(null); setFavOnly(false); setAssigneeFilter(null); setQuery(""); setOrigem("tudo"); };
  const drill = (kind) => { window.__equipeFiltro = kind; limpaFiltros(); setHealthFilter(kind); goLista(); };

  const blocksCount = useMemoF(() => { const m = {}; backlogIssues.forEach(i => (i.bloqueado_por || []).forEach(b => { m[b] = (m[b] || 0) + 1; })); return m; }, [backlogIssues]);

  const filtered = useMemoF(() => {
    const Q = fjParseQuery(query);
    const srcPool = trabFrente === "forja" ? backlogIssues.map(i => ({ ...i, frente: "FORJA" })) : unifiedAll;
    let arr = srcPool.filter(i => {
      if (Q.prio && i.prio !== Q.prio) return false;
      if (Q.assignee && i.assignee !== Q.assignee) return false;
      if (Q.onda && (i.onda || "") !== Q.onda) return false;
      if (Q.tipo && i.tipo !== Q.tipo) return false;
      if (Q.fresco && i.frescor !== Q.fresco) return false;
      if (Q.modulo && !i.modulo.toLowerCase().includes(Q.modulo)) return false;
      if (Q.text.length) { const hay = (i.titulo + " " + i.id + " " + i.modulo).toLowerCase(); if (!Q.text.every(t => hay.includes(t))) return false; }
      return true;
    });
    if (origem !== "tudo") arr = arr.filter(i => (i.tipo === "chamado") === (origem === "chamados"));
    if (assigneeFilter) arr = arr.filter(i => fjQuem(i) === assigneeFilter);
    if (favOnly) arr = arr.filter(i => fav.has(i.id));
    if (healthFilter) arr = arr.filter(i => i.exec !== "done");
    if (healthFilter === "velhas") arr = arr.filter(i => i.frescor === "inferido" || (i.frescorDias || 0) > 7);
    else if (healthFilter === "blocked") arr = arr.filter(i => i.exec === "blocked");
    else if (healthFilter === "urgente") arr = arr.filter(i => i.prio === "P0");
    // L-1 — pin manual no topo, resto por score automático
    const ordem = ordemBy[trabFrente] || (trabFrente === "forja" ? "rank" : "exec");
    const SO = window.FORJA.STATUS.map(s => s.id);
    arr = [...arr].sort((a, b) => {
      const pa = pin.has(a.id), pb = pin.has(b.id);
      if (pa !== pb) return pa ? -1 : 1;
      if (ordem === "exec") {
        const sa = SO.indexOf(a.exec || "backlog"), sb = SO.indexOf(b.exec || "backlog");
        if (sa !== sb) return sa - sb;
        const pd = (FJ_PRIO_W[a.prio] || 0) - (FJ_PRIO_W[b.prio] || 0);
        if (pd) return -pd;
        return a.id.localeCompare(b.id);
      }
      return fjScore(b, blocksCount[b.id]) - fjScore(a, blocksCount[a.id]);
    });
    // L-5 — sub-issue de épico visível aninha sob o pai, não duplica na lista
    const epics = new Set(arr.filter(i => i.tipo === "epico").map(i => i.id));
    if (epics.size && trabVis === "lista" && !healthFilter) arr = arr.filter(i => !(i.parent && epics.has(i.parent)));
    return arr;
  }, [query, backlogIssues, unifiedAll, trabFrente, ordemBy, favOnly, fav, healthFilter, assigneeFilter, pin, blocksCount, origem, trabVis]);


  const kidsOf = useMemoF(() => { const m = {}; ISSUES.forEach(i => { if (i.parent) (m[i.parent] = m[i.parent] || []).push(i); }); return m; }, [ISSUES]);

  const groups = useMemoF(() => {
    const key = (i) => groupBy === "status" ? (i.exec || "backlog") : groupBy === "onda" ? (i.onda || "Sem onda") : groupBy === "frente" ? (i.frente || "FORJA") : groupBy === "fase" ? (i.fase || "Execução (sem fase)") : groupBy === "assignee" ? fjQuem(i) : groupBy === "prio" ? i.prio : i.modulo;
    const map = {};
    filtered.forEach(i => { (map[key(i)] = map[key(i)] || []).push(i); });
    const ordem = window.FORJA.STATUS.map(x => x.id);
    const entradas = Object.entries(map);
    if (groupBy === "status") entradas.sort((a, b) => ordem.indexOf(a[0]) - ordem.indexOf(b[0]));
    return entradas.map(([g, items]) => { const limite = mostra[g] || FJ_LIMITE; return [g, items.slice(0, limite).flatMap(i => {
      const kids = kidsOf[i.id];
      return (kids && kids.length && expanded.has(i.id)) ? [{ i, sub: false }, ...kids.map(k => ({ i: k, sub: true }))] : [{ i, sub: false }];
    }), items.length, items.length - limite]; });
  }, [filtered, groupBy, kidsOf, expanded, mostra]);

  const flat = useMemoF(() => groups.flatMap(([g, items]) => collapsed[g] ? [] : items.map(x => x.i)), [groups, collapsed]);
  useEffectF(() => { if (sel > flat.length - 1) setSel(Math.max(0, flat.length - 1)); }, [flat.length]);

  useEffectF(() => {
    const onKey = (e) => {
      const mod = e.metaKey || e.ctrlKey;
      if (mod && e.key.toLowerCase() === "k") { e.preventDefault(); if (view === "trabalho") searchRef.current?.focus(); return; }
      const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || "");
      if (cheat) return;
      if (e.key === "Escape") { if (openId) { setOpenId(null); return; } }
      if (typing) { if (e.key === "Escape") e.target.blur(); return; }
      if (e.key === "?") { e.preventDefault(); setCheat(true); }
      else if (isLista && e.key === "j") { e.preventDefault(); setSel(s => Math.min(s + 1, flat.length - 1)); }
      else if (isLista && e.key === "k") { e.preventDefault(); setSel(s => Math.max(s - 1, 0)); }
      else if (isLista && (e.key === "Enter" || e.key === "e")) { e.preventDefault(); if (flat[sel]) setOpenId(flat[sel].id); }
      else if (isLista && e.key === "x" && podeMudar) { e.preventDefault(); if (flat[sel]) toggleSel(flat[sel].id); }
      else if (isLista && e.key === "p") { e.preventDefault(); if (flat[sel]) togglePin(flat[sel].id); }
      else if (view === "trabalho" && e.key === "v") { e.preventDefault(); setTrabVis(x => x === "lista" ? "quadro" : "lista"); }
      else if (isLista && (e.key === "ArrowRight" || e.key === "ArrowLeft")) {
        const it = flat[sel]; const kids = it && kidsOf[it.id];
        if (kids && kids.length) { e.preventDefault(); setExpanded(s => { const n = new Set(s); e.key === "ArrowRight" ? n.add(it.id) : n.delete(it.id); return n; }); }
      }
      else if (e.key === "/" || e.key === "c") { e.preventDefault(); searchRef.current?.focus(); }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [flat, sel, openId, cheat, view, trabFrente, trabVis, kidsOf, podeMudar]);

  const totals = useMemoF(() => ({
    n: filtered.length, p0: filtered.filter(i => i.prio === "P0").length,
    blocked: filtered.filter(i => i.exec === "blocked").length,
  }), [filtered]);

  const groupLabel = (g) => {
    if (groupBy === "status") return window.FORJA.STATUS.find(x => x.id === g)?.label || g;
    if (groupBy === "onda" && g !== "Sem onda") { const o = window.FORJA.ONDAS.find(x => x.id === g); return o ? o.nome : g; }
    if (groupBy === "fase") { const p = window.FORJA.PHASES.find(x => x.id === g); return p ? `${g} ${p.label}` : g; }
    if (groupBy === "prio") return { P0: "Urgente", P1: "Alta", P2: "Normal", P3: "Baixa" }[g] || g;
    return g;
  };
  const toggleGroup = (g) => setCollapsed(c => ({ ...c, [g]: !c[g] }));
  const hfLabel = { velhas: "Sem mexer há mais de 7 dias", blocked: "Paradas", urgente: "Urgentes" };
  const nFiltros = [assigneeFilter, favOnly, healthFilter].filter(Boolean).length;

  const vivas = unifiedAll.filter(i => !["done", "backlog"].includes(i.exec || "backlog"));
  const conta = (n, um, varios) => n + " " + (n === 1 ? um : varios);
  const resumo = estado === "carregando" ? "Carregando" : estado === "erro" && !refeito ? "Sem conexão com as tarefas" : !unifiedAll.length ? "Nenhuma tarefa ainda" : [conta(vivas.length, "tarefa em aberto", "tarefas em aberto"), conta(vivas.filter(i => i.tipo === "chamado").length, "veio de chamado", "vieram de chamados"), conta(vivas.filter(i => i.exec === "blocked").length, "parada", "paradas")].join(" · ");

  const Busca = (
    <div className="fj-search">
      <I.search size={12}/>
      <input ref={searchRef} type="search" aria-label="Buscar tarefa ou chamado" placeholder="Buscar tarefa ou chamado" value={query} onChange={e => setQuery(e.target.value)}/>
    </div>
  );

  const ordemAtual = ordemBy[trabFrente] || "exec";
  const Filtros = (
    <div className="fj-filtros">
      <label className="fj-campo"><span>Quem faz</span><select value={assigneeFilter || ""} onChange={e => setAssigneeFilter(e.target.value || null)}><option value="">Todos</option>{[...new Set(unifiedAll.map(fjQuem))].sort().map(r => <option key={r}>{r}</option>)}</select></label>
      <label className="fj-campo"><span>Mostrar só</span><select value={healthFilter || ""} onChange={e => setHealthFilter(e.target.value || null)}><option value="">Todas</option>{Object.entries(hfLabel).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
      {isLista && <label className="fj-campo"><span>Agrupar por</span><select value={groupBy} onChange={e => setGroupBy(e.target.value)}>{FJ_GROUPS.map(g => <option key={g.id} value={g.id}>{g.label}</option>)}</select></label>}
      {isLista && <label className="fj-campo"><span>Ordem</span><select value={ordemAtual} onChange={e => { const v = e.target.value; setOrdemBy(o => ({ ...o, [trabFrente]: v })); }}><option value="rank">Mais urgente primeiro</option><option value="exec">Pela situação</option></select></label>}
      <label className="fj-so-fav"><input type="checkbox" checked={favOnly} onChange={e => setFavOnly(e.target.checked)}/>Só favoritas</label>
      {nFiltros > 0 && <button className="os-btn ghost" onClick={limpaFiltros}>Limpar filtros</button>}
    </div>
  );
  const Vazio = window.AcessosDS && window.AcessosDS.Vazio;
  const Skeleton = (window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {}).Skeleton;
  const vazia = (variant, title, description, rot, faz) => <div className="fj-vazio">{Vazio ? <Vazio variant={variant} title={title} description={description} action={rot && <button className="os-btn primary" onClick={faz}>{rot}</button>}/> : <p>{title}</p>}</div>;
  if (papel === "sem-acesso") return (
    <div className="fj-page"><div className="os-page-h"><div className="os-page-h-l"><h1>{tecnico ? "Manutenção" : "Equipe"}</h1></div></div>
      {vazia("no-perm", tecnico ? "Sua função não abre a Manutenção." : "Sua função não abre as tarefas da equipe.", "Quem administra a empresa pode liberar em Usuários e funções.")}</div>
  );
  const semDados = quadroGeral === "carregando" ? <div className="fj-vazio" aria-busy="true">{Skeleton ? <Skeleton variant="row" count={6}/> : <p>Carregando</p>}</div>
    : quadroGeral === "erro" ? vazia("error", tecnico ? "Não foi possível ler a saúde do sistema." : "Não foi possível ler as tarefas.", "Nada foi perdido. Tente de novo em alguns segundos.", "Tentar de novo", () => setRefeito(true))
    : view === "trabalho" && !unifiedAll.length ? vazia("first", "Nenhuma tarefa ainda.", "O chamado aceito aparece aqui sozinho. O trabalho interno você cria.", podeMudar && "Nova tarefa", () => setComposer(true))
    : view === "trabalho" && !filtered.length ? vazia("filtered", "Nenhuma tarefa com esse filtro.", null, "Limpar filtros", limpaFiltros) : null;

  return (
    <div className="fj-page">
      <div className="os-page-h">
        <div className="os-page-h-l">
          <h1>{tecnico ? "Manutenção" : "Equipe"}</h1>
          <p>{tecnico ? "Saúde do sistema, MCP e Integrador" : resumo}</p>
        </div>
        {!tecnico && <div className="os-page-h-r">
          <button className="fj-bell" onClick={() => setNotifOpen(true)} title="Avisos" aria-label="Avisos">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
            {notifCount > 0 && <span className="fj-bell-badge">{notifCount}</span>}
          </button>
          {podeMudar && <button className="os-btn primary" onClick={() => setComposer(true)}><I.plus size={11}/>Nova tarefa</button>}
        </div>}
      </div>

      <div className="fj-abas">
        <window.CliTabs ariaLabel={tecnico ? "Seções da Manutenção" : "Seções da Equipe"} active={aba} onChange={irParaAba}
          tabs={tecnico
            ? [{ key: "saude", label: "Saúde do sistema" }, { key: "mcp", label: "MCP" }, { key: "integra", label: "Integrador" }]
            : [{ key: "lista", label: "Lista" }, { key: "quadro", label: "Quadro" }, { key: "gantt", label: "Planejamento" }, { key: "changelog", label: "Entregas" }]} />
      </div>

      {view === "trabalho" && unifiedAll.length > 0 && !["carregando", "erro"].includes(quadroGeral) && (
        <div className="fj-barra">
          <nav className="vdc-filtros" aria-label="De onde veio">
            {[["tudo", "Tudo"], ["chamados", "Chamados"], ["internas", "Tarefas internas"]].map(([k, l]) => (
              <button key={k} className={"vdc-f" + (origem === k ? " active" : "")} aria-pressed={origem === k} onClick={() => setOrigem(k)}>{l}</button>
            ))}
          </nav>
          {Busca}
          <button className="os-btn ghost" aria-expanded={maisFiltros} onClick={() => setMaisFiltros(x => !x)}>{(maisFiltros ? "Menos filtros" : "Mais filtros") + (nFiltros ? " (" + nFiltros + ")" : "")}</button>
        </div>
      )}
      {view === "trabalho" && maisFiltros && unifiedAll.length > 0 && !["carregando", "erro"].includes(quadroGeral) && Filtros}
      {semDados || <React.Fragment>
        {isLista && <FjListaView ctx={{ podeMudar, mais: (g) => setMostra(m => ({ ...m, [g]: (m[g] || FJ_LIMITE) + FJ_LIMITE })), groups, collapsed, toggleGroup, groupLabel, groupBy, flat, sel, setSel, setOpenId, fav, toggleFav, selected, toggleSel, pin, togglePin, blocksCount, kidsOf, expanded, toggleExpand, filtered, bulkPrio, bulkFav, setSelected, moveExec, totals }}/>}
        {isQuadro && <FjKanbanView issues={filtered} podeMudar={podeMudar} onOpen={setOpenId} onMoveExec={moveExec} fav={fav} onFav={toggleFav}/>}
        {view === "trabalho" && trabVis === "gantt" && <FjGanttView issues={filtered} podeMudar={podeMudar} onOpen={setOpenId} onPrazo={mudaPrazo}/>}
        {view === "changelog" && <FjChangelogFeed/>}
        {view === "mcp" && <window.ForjaMCPView podeMudar={podeMudar} avisa={avisa}/>}
        {view === "saude" && <FjSaudeView issues={unifiedAll} onDrill={drill} rules={rules} onToggleRule={toggleRule} podeMudar={podeMudar}/>}
        {view === "integra" && <window.ForjaIntegrador/>}
      </React.Fragment>}

      {open && <FjIssueDrawer issue={open} relations={relations} podeMudar={podeMudar} following={follow.has(open.id)} onFollow={toggleFollow} onClose={() => setOpenId(null)} onPatch={mudar} onPrazo={mudaPrazo} onQuem={trocaQuem} onComment={addComment} onLink={resolveLink}/>}
      {cheat && <FjCheatSheet onClose={() => setCheat(false)}/>}
      {composer && <window.ForjaNewIssue falha={estado === "falha ao salvar"} modulos={[...new Set(["Sistema", ...unifiedAll.map(i => i.modulo)])].sort()} onCreate={criar} onClose={() => setComposer(false)}/>}
      {notifOpen && <window.ForjaNotifs notifs={notifs} seen={notifSeen} onSeen={markSeen} onMarkAll={markAllSeen} onOpen={(id) => { setNotifOpen(false); goLista(); setOpenId(id); }} onJana={() => { setNotifOpen(false); setView("hoje"); }} onClose={() => setNotifOpen(false)}/>}
      {msg && <div className={"vdc-toast fj-aviso" + (msg.erro ? " erro" : "")} role={msg.erro ? "alert" : "status"}><span>{msg.t}</span>{msg.faz && <button className="os-btn ghost" onClick={() => { const f = msg.faz; setMsg(null); f(); }}>{msg.rot}</button>}<button className="icon-btn" aria-label="Fechar aviso" onClick={() => setMsg(null)}><I.x size={12}/></button></div>}
    </div>
  );
}

window.ForjaPage = ForjaPage;
