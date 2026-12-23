// oficina-forms.jsx — Sprint paridade CRUD Oficina Auto (2026-05-26 [CC]).
// Escopo aprovado (m0193): SÓ destravar o que existe na tela aceita.
//   ▸ OsCreateDrawer  → controller create/store + edit/update reaproveita
//   ▸ ItemsEditor     → CRUD inline de items no drawer (Wave 1.3 US-027)
//   ▸ DviEditor       → CRUD inline DVI no drawer (Wave 3 US-035)
//   ▸ StageGate       → checklist de bloqueio por etapa (cliente curtiu m0193)
// FORA DE ESCOPO: Veículos CRUD, Caçambas, Aprovação pública UI, Show full-page.
//
// IIFE expõe window.OficinaForms.
(() => {
const { useState, useMemo } = React;

const fmtBRL = (n) => "R$ " + (n || 0).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const uid = () => Math.random().toString(36).slice(2, 8);

const I = {
  x:     <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M6 6l12 12M6 18L18 6"/></svg>,
  plus:  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round"><path d="M12 5v14M5 12h14"/></svg>,
  trash: <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg>,
  edit:  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M14 4l6 6-11 11H3v-6z"/></svg>,
  check: <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round"><path d="M5 13l4 4 10-10"/></svg>,
  arrow: <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>,
  msg:   <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10Z"/></svg>,
  search:<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>,
  lock:  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>,
};

function Plate({ value }) { return <span className="ofm-placa" translate="no">{value || "Sem placa"}</span>; }

// ──────────────────────────────────────────────────────────────
// CHECKLIST DE BLOQUEIO POR ETAPA — gate canônico do fluxo
// Cliente aprovou esse conceito em m0193. Define o que TEM que estar
// feito antes da OS poder avançar pra próxima coluna do kanban.
// ──────────────────────────────────────────────────────────────
const STAGE_GATES = {
  recepcao: { next: "diagnostico", nextLabel: "Iniciar diagnóstico", items: [
    { id: "sint",  label: "Relato do cliente anotado",      auto: (os) => !!os.symptom?.trim() },
    { id: "km",    label: "Quilometragem conferida",        auto: (os) => !!os.km },
    { id: "mech",  label: "Mecânico definido",              auto: (os) => !!os.mech },
    { id: "box",   label: "Box ou elevador definido",       auto: (os) => !!os.recurso },
    { id: "fotoIn",label: "Foto da chegada",                manual: true },
  ] },
  diagnostico: { next: "aprovacao", nextLabel: "Enviar orçamento", items: [
    { id: "dvi",   label: "Vistoria com 5 itens ou mais",   auto: (os, ctx) => (ctx.dviCount || 0) >= 5 },
    { id: "orca",  label: "Orçamento com peças e mão de obra", auto: (os, ctx) => (ctx.itemsCount || 0) > 0 },
    { id: "fotoDiag", label: "Foto do problema",            manual: true },
  ] },
  aprovacao: { next: "pecas", nextLabel: "Separar peças", items: [
    { id: "envio", label: "Orçamento enviado ao cliente",   auto: (os, ctx) => ["pending", "approved", "declined"].includes(ctx.aprovacao) },
    { id: "aprov", label: "Cliente aprovou",                auto: (os, ctx) => ctx.aprovacao === "approved" },
  ] },
  pecas: { next: "execucao", nextLabel: "Iniciar serviço", items: [
    { id: "pecas", label: "Todas as peças no balcão",       auto: (os) => os.pecas === "balcao" },
    { id: "mech",  label: "Mecânico definido",              auto: (os) => !!os.mech },
    { id: "box",   label: "Box ou elevador definido",       auto: (os) => !!os.recurso },
  ] },
  execucao: { next: "pronto", nextLabel: "Concluir serviço", items: [
    { id: "itens",  label: "Todos os itens da OS marcados como feitos", auto: (os, ctx) => (ctx.itemsDone || 0) === (ctx.itemsCount || 0) && (ctx.itemsCount || 0) > 0 },
    { id: "teste",  label: "Teste de rodagem feito",        manual: true },
    { id: "fotoOut",label: "Foto do serviço pronto",        manual: true },
  ] },
  pronto: { next: "entregue", nextLabel: "Entregar veículo", items: [
    { id: "pago",   label: "Pagamento registrado",          auto: (os) => !!os.paid },
    { id: "avisa",  label: "Cliente avisado",               manual: true },
    { id: "fotoSai",label: "Foto da entrega",               manual: true },
    { id: "chave",  label: "Chaves devolvidas e entrega assinada", manual: true },
  ] },
};

// Hook: persiste checks manuais em localStorage por OS
function useManualChecks(osId) {
  const key = `ofc:manualChecks:${osId}`;
  const [m, setM] = useState(() => {
    try { return JSON.parse(localStorage.getItem(key) || "{}"); } catch { return {}; }
  });
  const set = (id, v) => {
    const next = { ...m, [id]: v };
    setM(next);
    (window.__ofcChecks = window.__ofcChecks || {})[osId] = next;
    try { localStorage.setItem(key, JSON.stringify(next)); } catch {}
  };
  return [m, set];
}

function evalGate(os, ctx) {
  const gate = STAGE_GATES[os.stage];
  if (!gate) return { gate: null, done: 0, total: 0, pct: 100, items: [] };
  let manualChecks = (window.__ofcChecks || {})[os.id] || {};
  try { manualChecks = JSON.parse(localStorage.getItem(`ofc:manualChecks:${os.id}`)) || manualChecks; } catch {}
  const items = gate.items.map(it => ({
    ...it,
    ok: it.manual ? !!manualChecks[it.id] : !!it.auto(os, ctx || {}),
  }));
  const done = items.filter(x => x.ok).length;
  return { gate, items, done, total: items.length, pct: items.length ? Math.round((done / items.length) * 100) : 100 };
}

// Lista "o que falta para avançar", usada no detalhe da OS.
function StageGate({ os, ctx, onAdvance, extra }) {
  const [, setManual] = useManualChecks(os.id);
  const { gate, items, done, total } = evalGate(os, ctx);
  if (!gate) return null;
  const falta = total - done;
  // Marcar um item muda a contagem nos cartões: avisa o módulo para redesenhar.
  const marcar = (id, v) => { setManual(id, v); window.OficinaPage && window.OficinaPage.partes.mudar({}); };
  return (
    <section className={"ofd-proximo" + (falta ? "" : " ok")}>
      <h3>{falta ? (falta === 1 ? "Falta 1 item para " : "Faltam " + falta + " itens para ") + gate.nextLabel.toLowerCase() : "Tudo certo para " + gate.nextLabel.toLowerCase()}</h3>
      <div className="ofd-barra" aria-hidden="true">{items.map((it, i) => <i key={it.id} className={i < done ? "ok" : ""}/>)}</div>
      <ul>
        {items.map(it => (
          <li key={it.id} className={it.ok ? "ok" : ""}>
            {it.manual ? <label><input type="checkbox" checked={it.ok} onChange={e => marcar(it.id, e.target.checked)}/><span>{it.label}</span></label>
              : <div><i aria-hidden="true">{it.ok ? I.check : null}</i><span>{it.label}<span className="sr-only">{it.ok ? ", feito" : ", falta"}</span></span></div>}
          </li>
        ))}
      </ul>
      <div className="ofd-linha"><button type="button" className={"os-btn " + (falta ? "ghost" : "primary")} disabled={!!falta} onClick={() => onAdvance?.(gate.next)}>{gate.nextLabel}</button>{extra}</div>
    </section>
  );
}

// ──────────────────────────────────────────────────────────────
// FORMULÁRIOS — Nova OS / editar OS e cadastro de veículo.
// Ficam DENTRO da moldura do módulo (abas visíveis), uma página só, em grupos.
// ──────────────────────────────────────────────────────────────
function Campo({ rotulo, obrig, dica, erro, larg, children }) {
  return <label className={"ofv-campo " + (larg || "")}><span>{rotulo}{obrig && <em> obrigatório</em>}</span>{children}{erro ? <small className="erro" role="alert">{erro}</small> : dica ? <small>{dica}</small> : null}</label>;
}
function Grupo({ titulo, sub, children }) {
  return <fieldset className="ofv-grupo"><legend>{titulo}</legend>{sub && <p>{sub}</p>}<div>{children}</div></fieldset>;
}

const AVARIAS = ["Risco na lataria", "Amassado", "Vidro trincado", "Farol ou lanterna quebrada", "Pneu ruim"];
function OsFormulario({ inicial, placa, onSalvar, onCancelar }) {
  const REF = window.OFICINA_REF || {}, U = window.OficinaPage.partes, VEIC = REF.VEICULOS || [];
  const deCadastro = (v) => ({ plate: v.plate, veh: U.nomeVeic(v), km: v.km, client: v.client });
  const [veic, setVeic] = useState(() => { const p = inicial ? inicial.plate : placa, v = VEIC.find(x => x.plate === p); return inicial ? { plate: inicial.plate, veh: inicial.veh, km: inicial.km, client: inicial.client } : v ? deCadastro(v) : null; });
  const [busca, setBusca] = useState("");
  const [f, setF] = useState({ symptom: inicial?.symptom || "", km: inicial?.km || veic?.km || "", comb: "", avarias: [], recurso: inicial?.recurso || "", mech: inicial?.mech || "", deadline: inicial?.deadline || "", urgent: !!inicial?.urgent });
  const [tentou, setTentou] = useState(false);
  const por = (k) => (e) => setF({ ...f, [k]: e && e.target ? (e.target.type === "checkbox" ? e.target.checked : e.target.value) : e });
  const q = busca.trim().toLowerCase();
  const achados = VEIC.filter(v => !q || [v.plate, v.plate.replace("-", ""), U.nomeVeic(v), v.client].some(t => t.toLowerCase().includes(q))).slice(0, 5);
  const aberta = !inicial && veic && (REF.OS_LIST || []).find(o => o.plate === veic.plate && o.stage !== "entregue");
  const erros = { veic: !veic && "Escolha o veículo", symptom: !f.symptom.trim() && "Anote o que o cliente relatou" };
  const enviar = (e) => { e.preventDefault(); setTentou(true); if (erros.veic || erros.symptom) return; onSalvar({ ...veic, km: f.km || veic.km, symptom: f.symptom.trim(), recurso: f.recurso || null, mech: f.mech || null, deadline: f.deadline || "Sem prazo", urgent: f.urgent }); };
  return (
    <form className="ofv" onSubmit={enviar} noValidate>
      <h2>{inicial ? "Editar OS #" + inicial.id : "Nova OS"}</h2>
      <Grupo titulo="Veículo">
        {veic ? <div className="ofv-veic"><Plate value={veic.plate}/><span><b>{veic.veh}</b><small>{veic.client}</small></span><button type="button" className="os-btn ghost" onClick={() => setVeic(null)}>Trocar</button></div> : (
          <div className="ofv-escolha">
            <Campo rotulo="Buscar por placa, modelo ou cliente" larg="cheio" erro={tentou && erros.veic}><input autoFocus value={busca} onChange={e => setBusca(e.target.value)} placeholder="Ex.: MLK-6J40"/></Campo>
            <ul>{achados.map(v => <li key={v.plate}><button type="button" onClick={() => { setVeic(deCadastro(v)); setF({ ...f, km: v.km }); }}><Plate value={v.plate}/><span><b>{U.nomeVeic(v)}</b><small>{v.client}</small></span></button></li>)}</ul>
            {!achados.length && <p className="ofm-mudo">Nenhum veículo com essa busca.</p>}
            <button type="button" className="os-btn ghost" onClick={() => { U.mudar({ veicEditar: null }); U.ir("ofi-veiculo-form"); }}>{I.plus} Cadastrar veículo novo</button>
          </div>)}
        {aberta && <p className="ofv-alerta">Este veículo já tem a OS #{aberta.id} aberta. <button type="button" onClick={() => U.acoes.tela(aberta)}>Ver OS #{aberta.id}</button></p>}
      </Grupo>
      <Grupo titulo="O que o cliente relatou">
        <Campo rotulo="Relato" obrig larg="cheio" erro={tentou && erros.symptom}><textarea rows={3} value={f.symptom} onChange={por("symptom")} placeholder="Ex.: barulho na roda dianteira quando faz curva"/></Campo>
        <div className="ofv-atalhos" role="group" aria-label="Relatos comuns">{["Revisão", "Troca de óleo", "Freio com barulho", "Luz no painel", "Vazamento", "Suspensão"].map(t => <button key={t} type="button" onClick={() => setF({ ...f, symptom: f.symptom ? f.symptom + ", " + t.toLowerCase() : t })}>{t}</button>)}</div>
      </Grupo>
      <Grupo titulo="Estado na chegada" sub="Protege a oficina e o cliente se houver dúvida na entrega.">
        <Campo rotulo="Quilometragem"><input inputMode="numeric" value={f.km} onChange={por("km")}/></Campo>
        <Campo rotulo="Combustível"><select value={f.comb} onChange={por("comb")}><option value="">Não anotado</option><option>Reserva</option><option>1/4</option><option>1/2</option><option>3/4</option><option>Cheio</option></select></Campo>
        <div className="ofv-atalhos" role="group" aria-label="Avarias na chegada">{AVARIAS.map(a => { const on = f.avarias.includes(a); return <button key={a} type="button" aria-pressed={on} onClick={() => setF({ ...f, avarias: on ? f.avarias.filter(x => x !== a) : [...f.avarias, a] })}>{a}</button>; })}</div>
      </Grupo>
      <Grupo titulo="Quem faz e para quando" sub="Pode ficar em branco e ser definido no pátio.">
        <Campo rotulo="Prazo combinado"><input value={f.deadline} onChange={por("deadline")} placeholder="Ex.: Amanhã 17h"/></Campo>
        <Campo rotulo="Mecânico"><select value={f.mech} onChange={por("mech")}><option value="">Definir depois</option>{(REF.MECANICOS || []).map(m => <option key={m.id} value={m.id}>{m.nome}</option>)}</select></Campo>
        <Campo rotulo="Box ou elevador"><select value={f.recurso} onChange={por("recurso")}><option value="">Definir depois</option>{(REF.RECURSOS || []).map(r => <option key={r.id} value={r.id}>{r.label}</option>)}</select></Campo>
        <label className="ofv-marca"><input type="checkbox" checked={f.urgent} onChange={por("urgent")}/><span>Urgente, passa à frente na fila</span></label>
      </Grupo>
      <div className="ofv-pe"><button type="button" className="os-btn ghost" onClick={onCancelar}>Cancelar</button><button type="submit" className="os-btn primary">{inicial ? "Salvar" : "Abrir OS"}</button></div>
    </form>
  );
}

function VeiculoFormulario({ inicial, onSalvar, onCancelar }) {
  const VAZIO = { plate: "", marca: "", modelo: "", ano: "", cor: "", km: "", client: "", fone: "", motor: "", comb: "", chassi: "", renavam: "", plate2: "", chassi2: "", prox: "", proxData: "", obs: "", ult: "22/12/2026", falta: 0 };
  const [f, setF] = useState({ ...VAZIO, ...inicial });
  const [tentou, setTentou] = useState(false);
  const [mais, setMais] = useState(!!(inicial && (inicial.chassi || inicial.plate2)));
  const por = (k) => (e) => setF({ ...f, [k]: k.startsWith("plate") ? e.target.value.toUpperCase() : e.target.value });
  const num = (t) => parseInt(String(t || "").replace(/\D/g, ""), 10) || 0;
  const repetida = f.plate && f.plate !== inicial?.plate && (window.OFICINA_REF?.VEICULOS || []).some(v => v.plate === f.plate);
  const erros = { plate: !f.plate.trim() ? "Informe a placa" : repetida ? "Esta placa já está cadastrada" : null, modelo: !f.modelo.trim() && "Informe o modelo", client: !f.client.trim() && "Informe o cliente" };
  const T = (k, rotulo, extra = {}) => <Campo rotulo={rotulo} obrig={extra.obrig} larg={extra.larg} dica={extra.dica} erro={tentou && erros[k]}><input value={f[k] || ""} onChange={por(k)} placeholder={extra.ph} inputMode={extra.num ? "numeric" : undefined} autoFocus={extra.foco}/></Campo>;
  const enviar = (e) => { e.preventDefault(); setTentou(true); if (erros.plate || erros.modelo || erros.client) return; onSalvar({ ...f, km: f.km || "0", prox: f.prox || null, proxData: f.proxData || "31/12/2027", falta: num(f.prox) - num(f.km) }); };
  return (
    <form className="ofv" onSubmit={enviar} noValidate>
      <h2>{inicial ? "Editar " + inicial.plate : "Novo veículo"}</h2>
      <Grupo titulo="Veículo">{T("plate", "Placa", { obrig: true, ph: "ABC-1D23", foco: true })}{T("marca", "Marca")}{T("modelo", "Modelo", { obrig: true })}{T("ano", "Ano", { num: true })}{T("cor", "Cor")}{T("km", "Km atual", { num: true })}</Grupo>
      <Grupo titulo="Dono">{T("client", "Cliente", { obrig: true, ph: "Nome ou empresa", larg: "dois" })}{T("fone", "Telefone", { ph: "(00) 00000-0000" })}</Grupo>
      <Grupo titulo="Próxima revisão" sub="Com esses dados o veículo entra sozinho na aba Revisões quando estiver na hora.">{T("prox", "Quilometragem", { ph: "Ex.: 85.000 km" })}{T("proxData", "Ou na data", { ph: "dd/mm/aaaa" })}</Grupo>
      {mais ? <Grupo titulo="Motor e documentos">{T("motor", "Motor")}{T("comb", "Combustível")}{T("renavam", "Renavam", { num: true })}{T("chassi", "Chassi", { larg: "dois" })}{T("plate2", "Segunda placa", { dica: "Para carreta ou implemento" })}{T("chassi2", "Segundo chassi", { larg: "dois" })}<Campo rotulo="Observações" larg="cheio"><textarea rows={2} value={f.obs || ""} onChange={por("obs")}/></Campo></Grupo>
        : <button type="button" className="os-btn ghost ofv-mais" onClick={() => setMais(true)}>{I.plus} Motor, chassi e documentos</button>}
      <div className="ofv-pe"><button type="button" className="os-btn ghost" onClick={onCancelar}>Cancelar</button><button type="submit" className="os-btn primary">Salvar veículo</button></div>
    </form>
  );
}

// ──────────────────────────────────────────────────────────────
// ITEMS EDITOR — CRUD inline de peça/MO/terceiro
// ──────────────────────────────────────────────────────────────
function ItemsEditor({ items, onChange, veiculo }) {
  const [adding, setAdding] = useState(false);
  const [draft, setDraft] = useState({ tipo: "peca", nome: "", qty: 1, unit: 0, stat: "ok", done: false, compat: false });
  // US-AUTO-008 — catálogo por marca/modelo em texto: peças que a empresa marcou como "serve em <marca modelo>".
  const PECAS = window.OFICINA_REF?.PECAS_COMPAT || [];
  const vLow = (veiculo || "").toLowerCase();
  const compativeis = vLow ? PECAS.filter(p => p.serve.some(s => vLow.startsWith(s.toLowerCase()))) : [];

  const total = items.reduce((s, it) => s + (it.qty * it.unit), 0);
  const doneCount = items.filter(it => it.done).length;

  const add = () => {
    if (!draft.nome.trim()) return;
    onChange([...items, { ...draft, id: uid() }]);
    setDraft({ tipo: "peca", nome: "", qty: 1, unit: 0, stat: "ok", done: false, compat: false });
    setAdding(false);
  };
  const patch = (id, p) => onChange(items.map(it => it.id === id ? { ...it, ...p } : it));
  const remove = (id) => onChange(items.filter(it => it.id !== id));

  const tipoLabel = { peca: "Peça", mao_obra: "Serviço", terceiro: "Terceiro" };

  return (
    <div className="ofc-items-editor">
      <div className="ofc-items-head">
        <span>{doneCount} de {items.length} {items.length === 1 ? "feito" : "feitos"}<b>{fmtBRL(total)}</b></span>
        {!adding && <button className="os-btn ghost sm" onClick={() => setAdding(true)}>{I.plus} Adicionar</button>}
      </div>

      {items.length === 0 && !adding && (
        <div className="ofc-items-empty">Nenhum item lançado. <button className="link" onClick={()=>setAdding(true)}>Adicionar agora</button></div>
      )}

      <ul className="ofc-items-list">
        {items.map(it => (
          <li key={it.id} className={it.done ? "done" : ""}>
            <input type="checkbox" className="ofc-items-done" checked={it.done} onChange={e => patch(it.id, { done: e.target.checked })} title="marcar como feito"/>
            <span className={"ofc-items-tipo t-" + it.tipo}>{tipoLabel[it.tipo]}</span>
            <input className="ofc-items-nome" value={it.nome} onChange={e => patch(it.id, { nome: e.target.value })}/>
            <input className="ofc-items-qty mono" type="number" min="0" step="0.1" value={it.qty} onChange={e => patch(it.id, { qty: parseFloat(e.target.value) || 0 })}/>
            <span className="ofc-items-x">×</span>
            <input className="ofc-items-unit mono" type="number" min="0" step="0.01" value={it.unit} onChange={e => patch(it.id, { unit: parseFloat(e.target.value) || 0 })}/>
            <span className="ofc-items-sub mono">{fmtBRL(it.qty * it.unit)}</span>
            {it.tipo === "peca"
              ? <select className={"ofc-items-stat ofc-items-stat-" + (it.stat || "ok")} value={it.stat || "ok"} onChange={e => patch(it.id, { stat: e.target.value })}>
                  <option value="ok">em estoque</option>
                  <option value="warn">encomendada</option>
                  <option value="wait">a aprovar</option>
                </select>
              : <span/>}
            <button className="ofc-items-del" onClick={() => remove(it.id)} title="Remover">{I.trash}</button>
          </li>
        ))}
      </ul>

      {adding && (
        <div className="ofc-items-add">
          <select value={draft.tipo} onChange={e => { const t = e.target.value; setDraft({...draft, tipo: t, stat: t === "peca" ? "ok" : null}); }}>
            <option value="peca">Peça</option>
            <option value="mao_obra">Mão de obra</option>
            <option value="terceiro">Terceiro</option>
          </select>
          <input autoFocus placeholder={draft.tipo === "mao_obra" ? "serviço (ex: troca de pastilha)" : draft.tipo === "terceiro" ? "serviço terceirizado" : "descrição da peça"} value={draft.nome} onChange={e => setDraft({...draft, nome: e.target.value})}/>
          <input type="number" min="0" step="0.1" className="mono" placeholder={draft.tipo === "mao_obra" ? "horas" : "qtd"} value={draft.qty} onChange={e => setDraft({...draft, qty: parseFloat(e.target.value) || 0})}/>
          <span>×</span>
          <input type="number" min="0" step="0.01" className="mono" placeholder={draft.tipo === "mao_obra" ? "R$/h" : "R$ unit"} value={draft.unit} onChange={e => setDraft({...draft, unit: parseFloat(e.target.value) || 0})}/>
          {draft.tipo === "peca"
            ? <select value={draft.stat || "ok"} onChange={e => setDraft({...draft, stat: e.target.value})}>
                <option value="ok">em estoque</option>
                <option value="warn">encomendada</option>
                <option value="wait">a aprovar</option>
              </select>
            : <span className="ofc-items-stat ofc-items-stat-na">{draft.tipo === "mao_obra" ? "serviço" : "terceiro"}</span>}
          <button className="os-btn primary sm" onClick={add}>{I.check}</button>
          <button className="os-btn ghost sm" onClick={()=>setAdding(false)}>{I.x}</button>
        </div>
      )}

      {adding && draft.tipo === "peca" && veiculo && (
        <div className="ofc-items-compat" aria-label={"Peças que servem em " + veiculo}>
          <div className="ofc-items-compat-h">Servem neste veículo · <b>{veiculo}</b></div>
          {compativeis.length > 0 ? (
            <div className="ofc-items-compat-list">
              {compativeis.map(p => (
                <button key={p.id} type="button" className="ofc-items-compat-chip"
                  onClick={() => setDraft({ ...draft, nome: p.nome, unit: p.preco, stat: p.estoque > 0 ? "ok" : "warn" })}>
                  <span>{p.nome}</span>
                  <span className="mono">{fmtBRL(p.preco)}</span>
                  <span className={"ofc-items-compat-est" + (p.estoque > 0 ? "" : " zero")}>{p.estoque > 0 ? p.estoque + " em estoque" : "sem estoque"}</span>
                </button>
              ))}
            </div>
          ) : (
            <div className="ofc-items-compat-vazio">Nenhuma peça marcada para este veículo ainda.</div>
          )}
          <label className="ofc-items-compat-marcar">
            <input type="checkbox" checked={!!draft.compat} onChange={e => setDraft({ ...draft, compat: e.target.checked })}/>
            <span>Marcar esta peça como compatível com <b>{veiculo}</b></span>
          </label>
        </div>
      )}
    </div>
  );
}

// ──────────────────────────────────────────────────────────────
// MECÂNICOS DA OS — vários mecânicos, horas digitadas (US-AUTO-006)
// Horas alimentam a comissão do papel técnico (dividida pela fração de horas).
// Não mudam total, preço nem estoque da OS.
// ──────────────────────────────────────────────────────────────
function MecanicosEditor({ value, onChange }) {
  const TODOS = window.OFICINA_REF?.MECANICOS || [];
  const linhas = value || [];
  const total = linhas.reduce((s, l) => s + (Number(l.horas) || 0), 0);
  const livres = TODOS.filter(m => !linhas.some(l => l.id === m.id));
  const patch = (id, horas) => onChange(linhas.map(l => l.id === id ? { ...l, horas } : l));
  const remove = (id) => onChange(linhas.filter(l => l.id !== id));
  const add = (id) => id && onChange([...linhas, { id, horas: 1 }]);

  return (
    <div className="ofc-mec">
      <div className="ofc-items-head">
        <span>{linhas.length} {linhas.length === 1 ? "mecânico" : "mecânicos"} · <b className="mono">{total.toLocaleString("pt-BR", { maximumFractionDigits: 2 })} h</b></span>
      </div>
      {linhas.length === 0 && <div className="ofc-items-empty">— nenhum mecânico lançado nesta OS.</div>}
      <ul className="ofc-mec-list">
        {linhas.map(l => {
          const m = TODOS.find(x => x.id === l.id) || { nome: l.id, ini: "?" };
          const pct = total > 0 ? Math.round((Number(l.horas) || 0) / total * 100) : 0;
          return (
            <li key={l.id}>
              <span className="ofc-mec-ini" aria-hidden="true">{m.ini}</span>
              <span className="ofc-mec-nome">{m.nome}</span>
              <label className="ofc-mec-horas">
                <span className="sr-only">Horas de {m.nome}</span>
                <input type="number" min="0.25" max="999.99" step="0.25" className="mono" value={l.horas}
                  onChange={e => patch(l.id, parseFloat(e.target.value) || 0)}/>
                <span>h</span>
              </label>
              <span className="ofc-mec-pct mono" title="parte das horas da OS">{pct}%</span>
              <button className="ofc-items-del" onClick={() => remove(l.id)} title={"Tirar " + m.nome} aria-label={"Tirar " + m.nome}>{I.trash}</button>
            </li>
          );
        })}
      </ul>
      {livres.length > 0 && (
        <label className="ofc-mec-add">
          <span className="sr-only">Adicionar mecânico</span>
          <select value="" onChange={e => add(e.target.value)}>
            <option value="">+ Adicionar mecânico</option>
            {livres.map(m => <option key={m.id} value={m.id}>{m.nome}</option>)}
          </select>
        </label>
      )}
      <p className="ofc-mec-nota">A comissão do técnico é dividida pela parte das horas de cada um.</p>
    </div>
  );
}

// ──────────────────────────────────────────────────────────────
// DVI EDITOR — CRUD inline de itens da Vistoria Digital
// ──────────────────────────────────────────────────────────────
const DVI_SISTEMAS = [
  "Motor · óleo + filtro", "Motor · arrefecimento", "Freios dianteiros · pastilhas",
  "Freios traseiros · lonas/discos", "Correia dentada", "Bateria + sistema elétrico",
  "Pneus · dianteiros", "Pneus · traseiros", "Suspensão dianteira", "Suspensão traseira",
  "Direção · alinhamento", "Embreagem", "Câmbio", "Injeção", "Escapamento",
  "Iluminação", "Ar-condicionado", "Limpadores",
];

// Semáforo de severidade — 1 toque por estado (padrão canon Shop-Ware/Tekmetric;
// persona Técnico Repair: tablet, mãos sujas — nada de <select> nativo).
// F1 OS-V2-2 (fila 2026-06-09).
function DviTraffic({ value, onChange, name }) {
  const OPTS = [["ok", "OK"], ["warn", "Aten\u00e7\u00e3o"], ["bad", "Cr\u00edtico"]];
  return (
    <div className="ofc-traffic" role="radiogroup" aria-label={"Severidade de " + (name || "item")}>
      {OPTS.map(([v, lab]) => (
        <button key={v} type="button" role="radio" aria-checked={value === v}
          className={"t-" + v + (value === v ? " on" : "")}
          title={lab} aria-label={lab}
          onClick={() => onChange(v)} />
      ))}
    </div>
  );
}

// Gate de aprovação hero (F1 OS-V2-3) — barra de total + CTA com ciclo de estados:
// none → pending (WhatsApp enviado) → approved | declined → reopen.
// Estado vive no pai (osApproval por OS); aqui só render + ações.
function gateRel(ts) {
  if (!ts) return "";
  const m = Math.max(1, Math.round((Date.now() - ts) / 60000));
  return m < 60 ? "há " + m + " min" : "há " + Math.round(m / 60) + "h";
}
function DviGateFoot({ total, approval, onApproval, fallback }) {
  const st = (approval && approval.status) || "none";
  const tot = approval && approval.total != null ? approval.total : total;
  if (!onApproval) {
    return (
      <div className="ofc-dvi-foot">
        <div><small>Total recomendado · cliente</small><b>{fmtBRL(total)}</b></div>
        <button className="os-btn primary sm" onClick={fallback}>{I.msg} Pedir aprovação</button>
      </div>
    );
  }
  if (st === "pending") {
    return (
      <div className="ofc-dvi-foot pending">
        <div><small>Aguardando aprovação · WhatsApp {approval.sentLabel || gateRel(approval.sentAt)}</small><b>{fmtBRL(tot)}</b></div>
        <div className="gate-actions">
          <button className="os-btn sm" onClick={() => onApproval("cobrar")}>Cobrar</button>
          <span className="gate-sim">demo:
            <button onClick={() => onApproval("sim-approve")} title="Simular: cliente aprovou">✓</button>
            <button onClick={() => onApproval("sim-decline")} title="Simular: cliente recusou">✕</button>
          </span>
        </div>
      </div>
    );
  }
  if (st === "approved") {
    return (
      <div className="ofc-dvi-foot approved">
        <div><small>Aprovado pelo cliente {approval.decidedLabel || gateRel(approval.decidedAt)}</small><b>{fmtBRL(tot)}</b></div>
        <span className="gate-ok">{I.check} Autorizado</span>
      </div>
    );
  }
  if (st === "declined") {
    return (
      <div className="ofc-dvi-foot declined">
        <div><small>Cliente recusou {approval.decidedLabel || gateRel(approval.decidedAt)}</small><b>{fmtBRL(tot)}</b></div>
        <button className="os-btn sm" onClick={() => onApproval("reopen")}>Revisar e reenviar</button>
      </div>
    );
  }
  return (
    <div className="ofc-dvi-foot">
      <div><small>Total recomendado · cliente</small><b>{fmtBRL(total)}</b></div>
      <button className="os-btn primary sm" disabled={total <= 0} onClick={() => onApproval("request")}>{I.msg} Pedir aprovação</button>
    </div>
  );
}

function DviEditor({ items, onChange, onAprovarWhats, approval, onApproval, semRodape }) {
  const [adding, setAdding] = useState(false);
  const [draft, setDraft] = useState({ sistema: DVI_SISTEMAS[0], status: "ok", obs: "", valor: 0 });
  const sums = items.reduce((acc, it) => { acc[it.status] = (acc[it.status] || 0) + 1; return acc; }, {});
  const total = items.reduce((s, i) => s + (parseFloat(i.valor) || 0), 0);

  const add = () => {
    if (!draft.sistema.trim()) return;
    onChange([...items, { ...draft, id: uid() }]);
    setDraft({ sistema: DVI_SISTEMAS[0], status: "ok", obs: "", valor: 0 });
    setAdding(false);
  };

  return (
    <>
      <div className="ofc-dvi-summary">
        <span className="ofc-dvi-pill ok"><b>{sums.ok || 0}</b> ok</span>
        <span className="ofc-dvi-pill warn"><b>{sums.warn || 0}</b> atenção</span>
        <span className="ofc-dvi-pill bad"><b>{sums.bad || 0}</b> crítico</span>
        {!adding && <button className="os-btn ghost sm" style={{marginLeft:"auto"}} onClick={()=>setAdding(true)}>{I.plus} Item</button>}
      </div>

      {items.length === 0 && !adding && (
        <div className="ofc-items-empty">— vistoria ainda não iniciada. <button className="link" onClick={()=>setAdding(true)}>Adicionar primeiro item</button></div>
      )}

      <ul className="ofc-dvi-list ofc-dvi-editable">
        {items.map(it => (
          <li key={it.id} className={it.status}>
            <DviTraffic value={it.status} name={it.sistema}
              onChange={(s) => onChange(items.map(x => x.id === it.id ? {...x, status: s} : x))}/>
            <div className="meta">
              <select value={DVI_SISTEMAS.includes(it.sistema) ? it.sistema : ""} onChange={e => onChange(items.map(x => x.id === it.id ? {...x, sistema: e.target.value} : x))}>
                {!DVI_SISTEMAS.includes(it.sistema) && <option value="">{it.sistema}</option>}
                {DVI_SISTEMAS.map(s => <option key={s}>{s}</option>)}
              </select>
              <input value={it.obs} placeholder="observação · recomendação" onChange={e => onChange(items.map(x => x.id === it.id ? {...x, obs: e.target.value} : x))}/>
            </div>
            <input className="vlr mono" type="number" min="0" step="0.01" value={it.valor} onChange={e => onChange(items.map(x => x.id === it.id ? {...x, valor: parseFloat(e.target.value) || 0} : x))}/>
            <button className="del" onClick={() => onChange(items.filter(x => x.id !== it.id))} title="Remover">{I.trash}</button>
          </li>
        ))}
      </ul>

      {adding && (
        <div className="ofc-dvi-add">
          <select value={draft.sistema} onChange={e => setDraft({...draft, sistema: e.target.value})}>
            {DVI_SISTEMAS.map(s => <option key={s}>{s}</option>)}
          </select>
          <DviTraffic value={draft.status} name="novo item" onChange={(s) => setDraft({...draft, status: s})}/>
          <input placeholder="observação" value={draft.obs} onChange={e => setDraft({...draft, obs: e.target.value})} autoFocus/>
          <input type="number" min="0" step="0.01" placeholder="R$" className="mono" value={draft.valor} onChange={e => setDraft({...draft, valor: parseFloat(e.target.value) || 0})}/>
          <button className="os-btn primary sm" onClick={add}>{I.check}</button>
          <button className="os-btn ghost sm" onClick={()=>setAdding(false)}>{I.x}</button>
        </div>
      )}

      {!semRodape && <DviGateFoot total={total} approval={approval} onApproval={onApproval} fallback={onAprovarWhats}/>}
    </>
  );
}

// ──────────────────────────────────────────────────────────────
// Export
// ──────────────────────────────────────────────────────────────
window.OficinaForms = {
  OsFormulario, VeiculoFormulario, ItemsEditor, DviEditor, MecanicosEditor,
  StageGate, evalGate,
  Plate,
};
})();
