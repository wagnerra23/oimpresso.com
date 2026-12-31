// producao-cv-trabalho.jsx — abas Pessoas e Tarefas da Produção, somadas às 5 que o sistema tem ([W] 2026-12-31).
// Etapa, instalação, tarefa e entrega já têm dono e data cada uma no seu módulo. Aqui nada é copiado nem gravado de novo:
// `itens()` lê AGENDA, INSTALACOES, OS e as tarefas, e as vistas mostram a mesma lista. Clicar abre a ficha da OS.
//   · a carga da pessoa é o horário já programado contra o turno da empresa. Não é produtividade (LGPD Art. 7º);
//   · férias entram sem o motivo da licença, e só alertam quando a pessoa tem trabalho marcado no período;
//   · a Jana segue pessoal: lá cada um vê só o que é dele (ADR 0516).
// Casos: cowork-inbox/producao/Producao.casos.md, UC-PCV-55..58. Expõe window.PcvTrabalho. Depende de PCVD e PcvTarefas.
(() => {
const { useState } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const P = () => window.PCVD;
const TF = () => window.PcvTarefas;
const B = (p) => (window.PcvBadge ? <window.PcvBadge par={p} /> : null);

const TIPOS = {
  etapa: { nome: "Etapas", um: "Etapa", cor: "oklch(0.6 0.13 240)" },
  instalacao: { nome: "Instalações", um: "Instalação", cor: "oklch(0.6 0.12 160)" },
  tarefa: { nome: "Tarefas", um: "Tarefa", cor: "oklch(0.62 0.13 295)" },
  entrega: { nome: "Entregas", um: "Entrega ao cliente", cor: "oklch(0.65 0.13 75)" },
  ausencia: { nome: "Férias e feriados", um: "Férias", cor: "oklch(0.58 0.04 250)" },
};
// Vêm do RH (férias aprovadas e feriados cadastrados). A aba Pessoas só lê.
const FERIADOS = { "2026-10-12": "Nossa Senhora Aparecida", "2026-11-02": "Finados" };
const FERIAS = [{ pessoa: "Rafa", de: "2026-10-19", ate: "2026-10-30" }];

// ── Datas (meio-dia evita virar o dia pelo fuso) ──
const dt = (iso) => new Date(iso + "T12:00:00");
const iso = (d) => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
const soma = (i, n) => { const d = dt(i); d.setDate(d.getDate() + n); return iso(d); };
const segunda = (i) => soma(i, -((dt(i).getDay() + 6) % 7));
const SEM = ["dom", "seg", "ter", "qua", "qui", "sex", "sáb"];
const hhmm = (h) => String(Math.floor(h)).padStart(2, "0") + ":" + String(Math.round((h % 1) * 60)).padStart(2, "0");
const naFerias = (p, d) => FERIAS.find((f) => f.pessoa === p && f.de <= d && d <= f.ate);

// ── A lista única ──
function itens() {
  const D = P(); const out = [];
  const bloco = (b, dia) => { const o = D.osDe(b.os); if (!o) return;
    const e = D.etapas(o).find((x) => (b.etapa ? x.nome === b.etapa : x.maq === b.maq));
    out.push({ k: "e" + dia + b.maq + b.os + b.ini, tipo: "etapa", dia, ini: b.ini, fim: b.fim, os: b.os, cliente: o.cliente, titulo: e ? e.nome : D.maqDe(b.maq).nome, quem: [e ? e.resp : D.maqDe(b.maq).operador], feito: b.estado === "feito", trava: b.bloqueio || b.material || null }); };
  D.AGENDA.forEach((b) => bloco(b, D.DIAS.hoje.iso)); D.AGENDA_AMANHA.forEach((b) => bloco(b, D.DIAS.proximo.iso));
  // Etapa já começada que não ocupa máquina (arte, acabamento de bancada): é de hoje, sem hora marcada.
  D.OS.forEach((o) => { const a = D.atual(o); if (a.estado === "andamento" && !a.maq) out.push({ k: "a" + o.id, tipo: "etapa", dia: D.HOJE, ini: null, resta: Math.max(0, a.prev - a.real), os: o.id, cliente: o.cliente, titulo: a.nome, quem: [a.resp], feito: false }); });
  D.INSTALACOES.forEach((i) => { const h = +i.hora.slice(0, 2) + +i.hora.slice(3) / 60; out.push({ k: i.id, inst: i, tipo: "instalacao", dia: i.dia, ini: h, fim: h + i.dur, os: D.osDe(i.os) ? i.os : null, cliente: i.cliente, titulo: "Instalação", quem: i.equipe, feito: i.estado === "concluída" }); });
  TF().todas().forEach((t) => out.push({ k: t.id, tar: t, tipo: "tarefa", dia: t.prazo, ini: null, os: t.os, cliente: t.os && D.osDe(t.os) ? D.osDe(t.os).cliente : null, titulo: t.titulo, quem: t.resp ? [t.resp] : [], feito: !!t.feita }));
  D.OS.forEach((o) => out.push({ k: "p" + o.id, tipo: "entrega", dia: o.prazo, ini: null, os: o.id, cliente: o.cliente, titulo: "Entrega ao cliente", quem: [], feito: false }));
  FERIAS.forEach((f) => { for (let d = f.de; d <= f.ate; d = soma(d, 1)) out.push({ k: "f" + f.pessoa + d, tipo: "ausencia", dia: d, ini: null, titulo: f.pessoa + " de férias", quem: [f.pessoa], feito: false }); });
  return out.sort((a, b) => (a.ini == null ? 99 : a.ini) - (b.ini == null ? 99 : b.ini));
}

// Trabalho marcado para quem estará de férias. Um aviso por pessoa.
const conflitos = () => FERIAS.map((f) => ({ f, lst: itens().filter((x) => !x.feito && (x.inst || x.tar) && x.quem.includes(f.pessoa) && f.de <= x.dia && x.dia <= f.ate).sort((a, b) => a.dia.localeCompare(b.dia)) })).filter((c) => c.lst.length);
function Conflitos({ onAbrir }) {
  const D = P(); const { Alert, Button } = DS(); const [feito, setFeito] = useState(null);
  const livres = (x, fora) => Object.keys(D.PESSOAS).filter((p) => p !== fora && D.PESSOAS[p] === D.PESSOAS[fora] && !x.quem.includes(p) && !naFerias(p, x.dia) && !D.INSTALACOES.some((i) => i !== x.inst && i.dia === x.dia && i.equipe.includes(p)));
  const trocar = (x, de, por) => {
    if (x.tar) TF().passar(x.tar, por);
    else { x.inst.equipe = x.inst.equipe.filter((y) => y !== de).concat(por); const o = D.osDe(x.os); const e = o && o.etapas.find((y) => y[0] === "instalacao"); if (e) e[2] = por;
      D.registrar({ os: x.os, tipo: "pcp", texto: "Passou a instalação de " + D.d2(x.dia) + " de " + de + " (férias) para " + por }); }
    setFeito("\"" + x.titulo + "\", de " + D.d2(x.dia) + ", passou de " + de + " para " + por + ". " + por + " foi avisado no app.");
  };
  if (!Alert) return null;
  return <>{conflitos().map(({ f, lst }) => <Alert key={f.pessoa} tone="warn" title={f.pessoa + " tem trabalho marcado nas férias (" + D.d2(f.de) + " a " + D.d2(f.ate) + ")"}>
      <ul className="pcv-tb-conf">{lst.map((x) => { const l = livres(x, f.pessoa); return <li key={x.k}><span><b className="mono">{D.d2(x.dia)}</b> {x.titulo}{x.os ? " · " + x.os : ""}{x.cliente ? " · " + x.cliente : ""}</span>
        {l.map((p) => <Button key={p} size="sm" onClick={() => trocar(x, f.pessoa, p)}>Passar para {p}</Button>)}
        {!l.length && (x.os ? <Button size="sm" onClick={() => onAbrir(x.os)}>Ninguém livre: abrir a OS</Button> : <small>Ninguém livre nesse dia</small>)}</li>; })}</ul>
    </Alert>)}
    {feito && <Alert tone="success" title="Trabalho reatribuído" onClose={() => setFeito(null)}>{feito}</Alert>}</>;
}

// Uma linha de trabalho. Com OS, abre a ficha; sem OS (tarefa avulsa, férias), é só leitura.
function Item({ x, onAbrir, cliente }) {
  const hoje = P().HOJE; const cli = cliente && x.tipo === "etapa"; /* na semana quem procura uma OS procura o cliente */ const atr = (x.tipo === "tarefa" || x.tipo === "entrega") && !x.feito && x.dia < hoje;
  const corpo = <>
    <span className="pcv-tb-i-t">{x.ini != null && <time className="mono">{hhmm(x.ini)}</time>}{cli ? x.cliente : x.titulo}</span>
    {cli ? <small><b className="mono">{x.os}</b> · {x.n > 1 ? x.n + " etapas" : x.titulo}</small> : (x.os || x.cliente) && <small>{x.os && <b className="mono">{x.os}</b>}{x.os && x.cliente ? " · " : ""}{x.cliente}</small>}
    {x.trava && <small className="pcv-late">Travada: {x.trava.split(":")[0]}</small>}
    {atr && <small className="pcv-late">Atrasada</small>}
  </>;
  const c = "pcv-tb-i" + (x.feito ? " is-feito" : ""); const st = { "--c": TIPOS[x.tipo].cor };
  const nome = TIPOS[x.tipo].um + (x.feito ? " concluída" : "") + ": " + x.titulo + (x.os ? ", abrir " + x.os : "");
  return x.os ? <button className={c} style={st} onClick={() => onAbrir(x.os)} aria-label={nome} title={x.titulo + (x.trava ? " — " + x.trava : "")}>{corpo}</button> : <div className={c} style={st}>{corpo}</div>;
}
// Na semana, as etapas da mesma OS no mesmo dia viram uma linha só: a ordem delas fica na ficha e na Linha do tempo.
const juntar = (lst) => { const v = {}; return lst.reduce((a, x) => { if (x.tipo !== "etapa") return a.concat(x); const g = v[x.os]; if (g) { g.n++; g.quem = [...new Set(g.quem.concat(x.quem))]; g.trava = g.trava || x.trava; g.feito = g.feito && x.feito; return a; } return a.concat(v[x.os] = { ...x, n: 1 }); }, []); };

// ── Pessoas ── a semana de cada um, no formato da Agenda de instalação que o sistema já tem (ComunicacaoVisual/Agenda.tsx):
// uma linha por pessoa, uma coluna por dia e a folga em cada célula. Aqui entram também a fábrica, as tarefas e as férias.
// Horas ocupadas = união dos horários marcados (duas máquinas ao mesmo tempo contam uma vez) + o que falta do que já começou.
const ocupado = (lst) => { let t = 0, ate = 0; lst.filter((x) => x.ini != null && x.tipo !== "tarefa").sort((a, b) => a.ini - b.ini).forEach((x) => { const i = Math.max(x.ini, ate); if (x.fim > i) { t += x.fim - i; ate = x.fim; } }); return t + lst.reduce((s, x) => s + (x.resta || 0), 0); };
const cargaDe = (l) => { const D = P(); const turno = D.TURNO.fim - D.TURNO.inicio; const h = ocupado(l); const fim = Math.max(0, ...l.filter((x) => x.fim).map((x) => x.fim));
  return { h, fim, passa: fim > D.TURNO.fim, par: fim > D.TURNO.fim ? ["Passa do turno", "danger"] : h >= turno * 0.8 ? ["Dia cheio", "warning"] : [h ? D.h1(turno - h) + " h livres" : "Livre", "success"] }; };
function Pessoas({ onAbrir, verTarefas, ir }) {
  const D = P(); const { Select, Button } = DS();
  if (window.PcvEventos) window.PcvEventos.useEventos();
  const [ref, setRef] = useState(D.HOJE); const [sel, setSel] = useState(D.HOJE); const [cheio, setCheio] = useState({});
  const ini = segunda(ref); const todos = itens().filter((x) => x.quem.length); const pessoas = Object.keys(D.PESSOAS);
  // Sábado e domingo só ocupam coluna quando alguém tem trabalho neles.
  const dias = Array.from({ length: 7 }, (_, i) => soma(ini, i)).filter((d, i) => i < 5 || todos.some((x) => x.dia === d && x.tipo !== "ausencia"));
  const irPara = (r) => { setRef(r); setSel(segunda(r) === segunda(D.HOJE) ? D.HOJE : segunda(r)); };
  const sem = TF().todas().filter((t) => !t.resp && !t.feita); const MAX = 3;
  const linhas = pessoas.map((p) => ({ p, l: todos.filter((x) => x.quem.includes(p)) })).map((r) => ({ ...r, tar: r.l.filter((x) => x.tipo === "tarefa" && !x.feito), hoje: cargaDe(r.l.filter((x) => x.dia === D.HOJE)) }));
  const util = (d) => { const n = dt(d).getDay(); return n > 0 && n < 6 && !FERIADOS[d]; };
  return (
    <div className="pcv-body">
      <Conflitos onAbrir={onAbrir} />
      {sem.length > 0 && <section className="pcv-tb-sem" aria-label="Tarefas sem responsável"><h2>Sem responsável <b>{sem.length}</b></h2>
        <ul>{sem.map((t) => <li key={t.id}><div><b>{t.titulo}</b><small>{t.os ? t.os + " · " : ""}prazo {D.d2(t.prazo)}</small></div><div className="pcv-filtro-r"><Select aria-label={"Responsável por " + t.titulo} value="" onChange={(e) => TF().passar(t, e.target.value)} options={[{ value: "", label: "Escolher quem faz" }, ...linhas.map((r) => ({ value: r.p, label: r.p + (naFerias(r.p, t.prazo) ? " · de férias" : " · hoje: " + r.hoje.par[0].toLowerCase()) }))]} /></div></li>)}</ul></section>}
      <div className="pcv-bar">
        <Button size="sm" onClick={() => irPara(soma(ini, -7))}>Semana anterior</Button>
        <Button size="sm" onClick={() => irPara(D.HOJE)}>Hoje</Button>
        <Button size="sm" onClick={() => irPara(soma(ini, 7))}>Próxima semana</Button>
        <h2 className="pcv-tb-tit" aria-live="polite">{D.d2(ini)} a {D.d2(soma(ini, 6))}</h2>
        <span className="pcv-help">Horas já marcadas contra o turno das {D.TURNO.rotulo}.</span>
      </div>
      <div className="pcv-tb-dias" role="group" aria-label="Dia">{dias.map((d) => <button key={d} aria-pressed={sel === d} onClick={() => setSel(d)}><small>{SEM[dt(d).getDay()]}</small>{D.d2(d)}</button>)}</div>
      <table className="pcv-tb-sema" aria-label="A semana de cada pessoa">
        <thead><tr><th scope="col">Pessoa</th>{dias.map((d) => <th key={d} scope="col" className={(d === D.HOJE ? "is-hoje" : d < D.HOJE && ini === segunda(D.HOJE) ? "is-passado" : "") + (d === sel ? "" : " is-outro")} aria-current={d === D.HOJE ? "date" : undefined}>{SEM[dt(d).getDay()]} <b>{D.d2(d)}</b>{d === D.HOJE && " · hoje"}{FERIADOS[d] && <small>Feriado</small>}</th>)}</tr></thead>
        <tbody>{linhas.map((r) => <tr key={r.p}>
          <th scope="row"><b>{r.p}</b><small>{D.PESSOAS[r.p]}</small>{r.tar.length > 0 && <button className="pcv-link" onClick={() => verTarefas(r.p)}>{r.tar.length === 1 ? "1 tarefa" : r.tar.length + " tarefas"}</button>}{r.tar.some((x) => x.dia < D.HOJE) && <small className="pcv-late">{r.tar.filter((x) => x.dia < D.HOJE).length} atrasada</small>}</th>
          {dias.map((d) => { const crus = r.l.filter((x) => x.dia === d && x.tipo !== "ausencia"); const l = juntar(crus); const k = r.p + d; const fer = naFerias(r.p, d); const c = cargaDe(crus);
            return <td key={d} className={(d === D.HOJE ? "is-hoje" : "") + (d === sel ? "" : " is-outro") + (util(d) ? "" : " is-folga")}><div>
              {fer ? <span className="pcv-tb-nada">Férias</span> : d >= D.HOJE && (util(d) || crus.length > 0) ? B(c.par) : null}
              {!fer && c.passa && d >= D.HOJE && <small className="pcv-late">Termina {hhmm(c.fim)} <button className="pcv-link" onClick={() => ir("linha")}>Reprogramar</button></small>}
              {l.slice(0, cheio[k] ? 99 : MAX).map((x) => <Item key={x.k} x={x} onAbrir={onAbrir} cliente />)}
              {l.length > MAX && <button className="pcv-link" aria-expanded={!!cheio[k]} onClick={() => setCheio({ ...cheio, [k]: !cheio[k] })}>{cheio[k] ? "Mostrar menos" : "Mais " + (l.length - MAX)}</button>}
            </div></td>; })}
        </tr>)}</tbody>
      </table>
    </div>
  );
}

// ── Meu dia ── a aba Pessoas de quem não coordena: só o que é da própria pessoa, na ordem da hora (UC-PCV-58).
function MeuDia({ onAbrir, eu, ir }) {
  const D = P(); const { Segmented, Button } = DS();
  if (window.PcvEventos) window.PcvEventos.useEventos();
  const [dia, setDia] = useState("hoje"); const d = D.DIAS[dia].iso; const hoje = d === D.HOJE;
  const meus = itens().filter((x) => x.quem.includes(eu)); const agenda = meus.filter((x) => x.dia === d && x.tipo !== "tarefa" && x.tipo !== "ausencia");
  const tar = meus.filter((x) => x.tipo === "tarefa" && !x.feito && (hoje ? x.dia <= d : x.dia === d)); const prox = agenda.find((x) => !x.feito && !x.trava);
  return (
    <div className="pcv-body pcv-tb-meu">
      <div className="pcv-bar">{Segmented && <Segmented size="sm" value={dia} onChange={setDia} options={[{ value: "hoje", label: D.DIAS.hoje.rotulo }, { value: "proximo", label: "Amanhã, sex 16/10" }]} />}
        {Button && hoje && <span className="pcv-dir"><Button variant="primary" onClick={() => ir("apontamento")}>Abrir apontamento</Button></span>}</div>
      {!agenda.length && <p className="pcv-help">Nenhuma etapa sua neste dia.</p>}
      <ol className="pcv-tb-lin">{agenda.map((x) => <li key={x.k} className={(x.feito ? "is-feito" : "") + (hoje && x === prox ? " is-agora" : "")}>
        <time className="mono">{x.ini == null ? "sem hora" : hhmm(x.ini) + "–" + hhmm(x.fim)}</time>
        <div className="pcv-tb-tx"><b>{x.titulo}</b>{x.os ? <button className="pcv-link" onClick={() => onAbrir(x.os)}><span className="mono">{x.os}</span>&nbsp;· {x.cliente}</button> : <small>{x.cliente}</small>}{x.trava && <small className="pcv-late">Travada: {x.trava}</small>}</div>
        {x.feito ? B(["Feita", "success"]) : hoje && x === prox ? B(["É a vez desta", "info"]) : null}</li>)}</ol>
      <section className="pcv-tb-gr" aria-label="Minhas tarefas"><h2>Tarefas <b>{tar.length}</b></h2>{tar.length ? <ul className="pcv-tb-curta">{tar.map((x) => <li key={x.k}><label className="pcv-tb-ck"><input className="pcv-tf-ck" type="checkbox" checked={false} onChange={() => TF().concluir(x.tar)} aria-label={"Concluir " + x.titulo} /></label><div className="pcv-tb-tx"><b>{x.titulo}</b>{x.os && <small>{x.os} · {x.cliente}</small>}</div></li>)}</ul> : <p className="pcv-help">Nenhuma tarefa sua para este dia.</p>}</section>
    </div>
  );
}

// ── Tarefas ──
function Tarefas({ onAbrir, quem: filtro, setQuem, eu }) {
  const quem = eu || filtro;
  const D = P(); const { Segmented, Select, Input, Button, EmptyState } = DS();
  if (window.PcvEventos) window.PcvEventos.useEventos();
  const [so, setSo] = useState("todas"); const [nova, setNova] = useState(null);
  const passa = (t, s) => (s === "os" ? !!t.os : s === "avulsas" ? !t.os : true);
  const base = TF().todas().filter((t) => !quem || t.resp === quem); const lst = base.filter((t) => passa(t, so)).sort((a, b) => a.prazo.localeCompare(b.prazo));
  const ab = lst.filter((t) => !t.feita);
  const grupos = [["Atrasadas", ab.filter((t) => t.prazo < D.HOJE)], ["Para hoje", ab.filter((t) => t.prazo === D.HOJE)], ["Próximas", ab.filter((t) => t.prazo > D.HOJE)], ["Concluídas", lst.filter((t) => t.feita)]].filter((g) => g[1].length);
  const pessoas = [{ value: "", label: "Sem responsável" }, ...Object.keys(D.PESSOAS).map((p) => ({ value: p, label: p + " · " + D.PESSOAS[p] }))];
  const criar = () => { TF().criar({ os: nova.os || null, titulo: nova.titulo.trim(), resp: nova.resp || null, prazo: nova.prazo }); setNova(null); setSo("todas"); setQuem(""); };
  return (
    <div className="pcv-body">
      <div className="pcv-bar">
        {Segmented && <Segmented size="sm" value={so} onChange={setSo} options={[["todas", "Todas"], ["os", "De uma OS"], ["avulsas", "Sem OS"]].map(([value, label]) => ({ value, label, count: base.filter((t) => !t.feita && passa(t, value)).length }))} />}
        {Select && !eu && <div className="pcv-filtro-r"><Select aria-label="Responsável" value={quem} onChange={(e) => setQuem(e.target.value)} options={[{ value: "", label: "Qualquer responsável" }, ...pessoas.slice(1)]} /></div>}
        {!nova && <span className="pcv-dir"><Button size="sm" variant={eu ? "primary" : undefined} onClick={() => setNova({ titulo: "", os: "", resp: quem, prazo: D.HOJE })}>Nova tarefa</Button></span>}
      </div>
      {nova && <form className="pcv-tb-nova" aria-label="Nova tarefa" onSubmit={(e) => { e.preventDefault(); if (nova.titulo.trim().length > 2 && nova.prazo) criar(); }}>
        <Input label="O que precisa ser feito" value={nova.titulo} placeholder="Ex.: separar as chapas" onChange={(e) => setNova({ ...nova, titulo: e.target.value })} />
        <Select label="OS (se for de uma)" value={nova.os} onChange={(e) => setNova({ ...nova, os: e.target.value })} options={[{ value: "", label: "Nenhuma: tarefa avulsa" }, ...D.OS.map((o) => ({ value: o.id, label: o.id + " · " + o.cliente }))]} />
        {!eu && <Select label="Responsável" value={nova.resp} onChange={(e) => setNova({ ...nova, resp: e.target.value })} options={pessoas} />}
        <Input label="Prazo" type="date" value={nova.prazo} onChange={(e) => setNova({ ...nova, prazo: e.target.value })} />
        <div className="pcv-bar"><Button type="button" onClick={() => setNova(null)}>Cancelar</Button><Button type="submit" variant="primary" disabled={nova.titulo.trim().length < 3 || !nova.prazo}>Criar tarefa</Button></div>
      </form>}
      {eu && TF().todas().some((t) => !t.resp && !t.feita) && <section className="pcv-tb-sem" aria-label="Tarefas sem responsável"><h2>Sem responsável</h2><ul>{TF().todas().filter((t) => !t.resp && !t.feita).map((t) => <li key={t.id}><div><b>{t.titulo}</b><small>prazo {D.d2(t.prazo)}</small></div><Button size="sm" onClick={() => TF().passar(t, eu)}>Eu faço</Button></li>)}</ul></section>}
      {!grupos.length && EmptyState && <EmptyState variant="first" title="Nenhuma tarefa aqui" description={quem ? quem + " não tem tarefa com esse filtro." : "Crie uma tarefa solta ou ligada a uma OS."} />}
      {grupos.map(([g, l]) => <section key={g} className="pcv-tb-gr" aria-label={g}><h2 className={g === "Atrasadas" ? "pcv-late" : ""}>{g} <b>{l.length}</b></h2>
        <ul>{l.map((t) => { const o = t.os && D.osDe(t.os); return <li key={t.id}>
          <label className="pcv-tb-ck"><input className="pcv-tf-ck" type="checkbox" checked={!!t.feita} onChange={() => (t.feita ? TF().reabrir(t) : TF().concluir(t))} aria-label={(t.feita ? "Reabrir " : "Concluir ") + t.titulo} /></label>
          <div className="pcv-tb-tx"><b className={t.feita ? "pcv-tf-feita" : ""}>{t.titulo}</b>{o ? <button className="pcv-link" onClick={() => onAbrir(o.id)}><span className="mono">{o.id}</span>&nbsp;· {o.cliente}</button> : <small>Tarefa avulsa</small>}</div>
          {t.feita ? <small className="pcv-tb-q">{t.feita.quem} · {t.feita.quando}</small> : <><div className="pcv-tb-q">{eu ? <small>Você</small> : <Select size="sm" aria-label={"Responsável por " + t.titulo} value={t.resp || ""} onChange={(e) => TF().passar(t, e.target.value)} options={pessoas} />}</div>
            <label className={"pcv-tb-prazo" + (t.prazo < D.HOJE ? " pcv-late" : "")}><span className="mono" aria-hidden="true">{t.prazo === D.HOJE ? "hoje" : D.d2(t.prazo)}</span><input type="date" value={t.prazo} aria-label={"Mudar o prazo de " + t.titulo} onClick={(e) => { try { e.target.showPicker(); } catch (_) { /* o campo abre sozinho */ } }} onChange={(e) => TF().adiar(t, e.target.value)} /></label></>}
        </li>; })}</ul></section>)}
    </div>
  );
}

window.PcvTrabalho = { Pessoas, MeuDia, Tarefas, itens };
})();
