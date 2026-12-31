// producao-cv-trabalho.jsx — Calendário, Pessoas e Tarefas: o mesmo trabalho visto de três jeitos ([W] 2026-12-31).
// Etapa, instalação, tarefa e entrega já têm dono e data cada uma no seu módulo. Aqui nada é copiado nem gravado de novo:
// `itens()` lê AGENDA, INSTALACOES, OS e as tarefas, e as três vistas mostram a mesma lista. Clicar abre a ficha da OS.
//   · a carga da pessoa é o horário já programado contra o turno da empresa. Não é produtividade (LGPD Art. 7º);
//   · férias entram sem o motivo da licença, e só alertam quando a pessoa tem trabalho marcado no período;
//   · a Jana segue pessoal: lá cada um vê só o que é dele (ADR 0516).
// Casos: cowork-inbox/producao/Producao.casos.md, UC-PCV-55..57. Expõe window.PcvTrabalho. Depende de PCVD e PcvTarefas.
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
// Vêm do RH (férias aprovadas e feriados cadastrados). O calendário só lê.
const FERIADOS = { "2026-10-12": "Nossa Senhora Aparecida", "2026-11-02": "Finados" };
const FERIAS = [{ pessoa: "Rafa", de: "2026-10-19", ate: "2026-10-30" }];

// ── Datas (meio-dia evita virar o dia pelo fuso) ──
const dt = (iso) => new Date(iso + "T12:00:00");
const iso = (d) => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
const soma = (i, n) => { const d = dt(i); d.setDate(d.getDate() + n); return iso(d); };
const segunda = (i) => soma(i, -((dt(i).getDay() + 6) % 7));
const SEM = ["dom", "seg", "ter", "qua", "qui", "sex", "sáb"];
const MES = ["janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro"];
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

// Trabalho marcado para quem estará de férias: o motivo de juntar Calendário e Pessoas. Um aviso por pessoa.
const conflitos = () => FERIAS.map((f) => ({ f, lst: itens().filter((x) => !x.feito && (x.inst || x.tar) && x.quem.includes(f.pessoa) && f.de <= x.dia && x.dia <= f.ate).sort((a, b) => a.dia.localeCompare(b.dia)) })).filter((c) => c.lst.length);
function Conflitos({ onAbrir, resolver }) {
  const D = P(); const { Alert, Button } = DS(); const [feito, setFeito] = useState(null);
  const livres = (x, fora) => Object.keys(D.PESSOAS).filter((p) => p !== fora && D.PESSOAS[p] === D.PESSOAS[fora] && !x.quem.includes(p) && !naFerias(p, x.dia) && !D.INSTALACOES.some((i) => i !== x.inst && i.dia === x.dia && i.equipe.includes(p)));
  const trocar = (x, de, por) => {
    if (x.tar) TF().passar(x.tar, por);
    else { x.inst.equipe = x.inst.equipe.filter((y) => y !== de).concat(por); const o = D.osDe(x.os); const e = o && o.etapas.find((y) => y[0] === "instalacao"); if (e) e[2] = por;
      D.registrar({ os: x.os, tipo: "pcp", texto: "Passou a instalação de " + D.d2(x.dia) + " de " + de + " (férias) para " + por }); }
    setFeito("\"" + x.titulo + "\", de " + D.d2(x.dia) + ", passou de " + de + " para " + por + ". " + por + " foi avisado no app.");
  };
  if (!Alert) return null;
  // No Calendário, uma linha só; quem resolve é a aba Pessoas.
  if (resolver) return <>{conflitos().map(({ f, lst }) => <div key={f.pessoa} className="pcv-tb-aviso" role="status"><span>{f.pessoa} tem {lst.length === 1 ? "1 trabalho marcado" : lst.length + " trabalhos marcados"} nas férias, de {D.d2(f.de)} a {D.d2(f.ate)}.</span><button className="pcv-link" onClick={resolver}>Resolver em Pessoas</button></div>)}</>;
  return <>{conflitos().map(({ f, lst }) => <Alert key={f.pessoa} tone="warn" title={f.pessoa + " tem trabalho marcado nas férias (" + D.d2(f.de) + " a " + D.d2(f.ate) + ")"}>
      <ul className="pcv-tb-conf">{lst.map((x) => { const l = livres(x, f.pessoa); return <li key={x.k}><span><b className="mono">{D.d2(x.dia)}</b> {x.titulo}{x.os ? " · " + x.os : ""}{x.cliente ? " · " + x.cliente : ""}</span>
        {l.map((p) => <Button key={p} size="sm" onClick={() => trocar(x, f.pessoa, p)}>Passar para {p}</Button>)}
        {!l.length && (x.os ? <Button size="sm" onClick={() => onAbrir(x.os)}>Ninguém livre: abrir a OS</Button> : <small>Ninguém livre nesse dia</small>)}</li>; })}</ul>
    </Alert>)}
    {feito && <Alert tone="success" title="Trabalho reatribuído" onClose={() => setFeito(null)}>{feito}</Alert>}</>;
}

// Uma linha de trabalho. Com OS, abre a ficha; sem OS (tarefa avulsa, férias), é só leitura.
function Item({ x, onAbrir, comQuem }) {
  const hoje = P().HOJE; const cli = comQuem && x.tipo === "etapa"; /* no calendário quem procura uma OS procura o cliente */ const atr = (x.tipo === "tarefa" || x.tipo === "entrega") && !x.feito && x.dia < hoje;
  const corpo = <>
    <span className="pcv-tb-i-t">{x.ini != null && <time className="mono">{hhmm(x.ini)}</time>}{cli ? x.cliente : x.titulo}</span>
    {cli ? <small><b className="mono">{x.os}</b> · {x.n > 1 ? x.n + " etapas" : x.titulo}</small> : (x.os || x.cliente) && <small>{x.os && <b className="mono">{x.os}</b>}{x.os && x.cliente ? " · " : ""}{x.cliente}</small>}
    {comQuem && x.tipo !== "ausencia" && x.quem.length > 0 && <small>{x.quem.join(" e ")}</small>}
    {x.trava && <small className="pcv-late">Travada: {x.trava.split(":")[0]}</small>}
    {atr && <small className="pcv-late">Atrasada</small>}
  </>;
  const c = "pcv-tb-i" + (x.feito ? " is-feito" : ""); const st = { "--c": TIPOS[x.tipo].cor };
  const nome = TIPOS[x.tipo].um + (x.feito ? " concluída" : "") + ": " + x.titulo + (x.os ? ", abrir " + x.os : "");
  return x.os ? <button className={c} style={st} onClick={() => onAbrir(x.os)} aria-label={nome} title={x.titulo + (x.trava ? " — " + x.trava : "")}>{corpo}</button> : <div className={c} style={st}>{corpo}</div>;
}
// No calendário, as etapas da mesma OS no mesmo dia viram uma linha só: a ordem delas fica na ficha e na Linha do tempo.
const juntar = (lst) => { const v = {}; return lst.reduce((a, x) => { if (x.tipo !== "etapa") return a.concat(x); const g = v[x.os]; if (g) { g.n++; g.quem = [...new Set(g.quem.concat(x.quem))]; g.trava = g.trava || x.trava; g.feito = g.feito && x.feito; return a; } return a.concat(v[x.os] = { ...x, n: 1 }); }, []); };

// ── Calendário ──
function Calendario({ onAbrir, eu, ir }) {
  const D = P(); const { Segmented, Button, Select } = DS();
  if (window.PcvEventos) window.PcvEventos.useEventos();
  const [modo, setModo] = useState("semana"); const [ref, setRef] = useState(D.HOJE); const [filtro, setQuem] = useState(""); const quem = eu || filtro;
  const [antes, setAntes] = useState(false);
  const [fora, setFora] = useState([]); const [cheio, setCheio] = useState({});
  const todos = itens().filter((x) => !fora.includes(x.tipo) && (!quem || x.quem.includes(quem)));
  const doDia = (d) => juntar(todos.filter((x) => x.dia === d));
  const andar = (n) => { if (modo === "semana") return setRef(soma(ref, 7 * n)); const d = dt(ref.slice(0, 8) + "01"); d.setMonth(d.getMonth() + n); setRef(iso(d)); };
  const ini = segunda(modo === "semana" ? ref : ref.slice(0, 8) + "01");
  const nDias = modo === "semana" ? 7 : (() => { const d = dt(ref); const fim = iso(new Date(d.getFullYear(), d.getMonth() + 1, 0, 12)); return (Math.floor(D.dias(ini, fim) / 7) + 1) * 7; })();
  const dias = Array.from({ length: nDias }, (_, i) => soma(ini, i));
  const titulo = modo === "mes" ? MES[dt(ref).getMonth()] + " de " + dt(ref).getFullYear() : D.d2(ini) + " a " + D.d2(soma(ini, 6));
  const MAX = 6;
  // No celular a semana de hoje abre em hoje; os dias que passaram ficam a um toque.
  const passou = modo === "semana" && !antes ? dias.filter((d) => d < D.HOJE && ini === segunda(D.HOJE)) : [];
  return (
    <div className="pcv-body">
      {!eu && <Conflitos onAbrir={onAbrir} resolver={() => ir("pessoas")} />}
      <div className="pcv-bar pcv-tb-barra">
        <Button size="sm" onClick={() => andar(-1)} aria-label={modo === "semana" ? "Semana anterior" : "Mês anterior"}>‹</Button>
        <Button size="sm" onClick={() => setRef(D.HOJE)}>Hoje</Button>
        <Button size="sm" onClick={() => andar(1)} aria-label={modo === "semana" ? "Próxima semana" : "Próximo mês"}>›</Button>
        <h2 className="pcv-tb-tit" aria-live="polite">{titulo}</h2>
        {Select && !eu && <div className="pcv-filtro-r"><Select aria-label="Pessoa" value={quem} onChange={(e) => setQuem(e.target.value)} options={[{ value: "", label: "Todas as pessoas" }, ...Object.keys(D.PESSOAS).map((p) => ({ value: p, label: p }))]} /></div>}
        {Segmented && <Segmented size="sm" value={modo} onChange={setModo} options={[{ value: "semana", label: "Semana" }, { value: "mes", label: "Mês" }]} />}
      </div>
      <div className="pcv-tb-tipos" role="group" aria-label="O que aparece no calendário">{Object.keys(TIPOS).map((t) => { const on = !fora.includes(t); return <button key={t} aria-pressed={on} style={{ "--c": TIPOS[t].cor }} onClick={() => setFora(on ? [...fora, t] : fora.filter((y) => y !== t))}><span className="pcv-dot" />{TIPOS[t].nome}</button>; })}</div>
      {passou.length > 0 && <button className="pcv-link pcv-tb-antes" onClick={() => setAntes(true)}>{"Ver os dias anteriores (" + passou.length + ")"}</button>}
      <div className={"pcv-tb-cal is-" + modo}>
        {dias.map((d) => { const l = doDia(d); const fer = !fora.includes("ausencia") && FERIADOS[d]; const n = dt(d).getDay(); const max = cheio[d] ? 99 : MAX;
          return <section key={d} className={"pcv-tb-dia" + (d === D.HOJE ? " is-hoje" : "") + (n === 0 || n === 6 || fer ? " is-folga" : "") + (modo === "mes" && d.slice(0, 7) !== ref.slice(0, 7) ? " is-fora" : "") + (!l.length && !fer ? " is-vazio" : "") + (passou.includes(d) ? " is-passou" : "")} aria-label={SEM[n] + " " + D.d2(d)}>
            <header>{modo === "mes" ? <button className="pcv-tb-num" aria-label={"Ver a semana de " + D.d2(d)} onClick={() => { setRef(d); setModo("semana"); }}><span className="pcv-tb-sm">{SEM[n]}</span> {dt(d).getDate()}</button> : <><span className="pcv-tb-sm">{SEM[n]}</span> <b>{D.d2(d)}</b>{d === D.HOJE && <em>hoje</em>}</>}</header>
            {fer && <p className="pcv-tb-fer">Feriado: {fer}</p>}
            {modo === "semana" ? <>{l.slice(0, max).map((x) => <Item key={x.k} x={x} onAbrir={onAbrir} comQuem />)}
              {l.length > MAX && <button className="pcv-link" aria-expanded={!!cheio[d]} onClick={() => setCheio({ ...cheio, [d]: !cheio[d] })}>{cheio[d] ? "Mostrar menos" : "Mais " + (l.length - MAX)}</button>}
              {!l.length && !fer && <span className="pcv-tb-nada">Livre</span>}</>
              : <ul className="pcv-tb-cont">{Object.keys(TIPOS).map((t) => { const q = l.filter((x) => x.tipo === t); return q.length ? <li key={t} style={{ "--c": TIPOS[t].cor }}><span className="pcv-dot" />{t === "ausencia" ? q.map((x) => x.titulo).join(", ") : t === "etapa" ? q.length + " OS na fábrica" : q.length + " " + (q.length === 1 ? { instalacao: "instalação", tarefa: "tarefa", entrega: "entrega" }[t] : { instalacao: "instalações", tarefa: "tarefas", entrega: "entregas" }[t])}</li> : null; })}</ul>}
          </section>; })}
      </div>
    </div>
  );
}

// ── Pessoas ──
// Horas ocupadas = união dos horários marcados (duas máquinas ao mesmo tempo contam uma vez) + o que falta do que já começou.
const ocupado = (lst) => { let t = 0, ate = 0; lst.filter((x) => x.ini != null && x.tipo !== "tarefa").sort((a, b) => a.ini - b.ini).forEach((x) => { const i = Math.max(x.ini, ate); if (x.fim > i) { t += x.fim - i; ate = x.fim; } }); return t + lst.reduce((s, x) => s + (x.resta || 0), 0); };
function Pessoas({ onAbrir, verTarefas, ir }) {
  const D = P(); const { Progress, Select, Segmented } = DS();
  if (window.PcvEventos) window.PcvEventos.useEventos();
  const [dia, setDia] = useState("hoje");
  const d = D.DIAS[dia].iso; const turno = D.TURNO.fim - D.TURNO.inicio; const todos = itens();
  const sem = TF().todas().filter((t) => !t.resp && !t.feita);
  const linhas = Object.keys(D.PESSOAS).map((p) => { const l = todos.filter((x) => x.quem.includes(p)); const h = ocupado(l.filter((x) => x.dia === d));
    return { p, setor: D.PESSOAS[p], agenda: l.filter((x) => x.dia === d && x.tipo !== "tarefa" && x.tipo !== "ausencia"), tar: l.filter((x) => x.tipo === "tarefa" && !x.feito), h, pct: Math.round(h / turno * 100), fer: naFerias(p, d), prox: FERIAS.find((f) => f.pessoa === p && f.de > d), fim: Math.max(0, ...l.filter((x) => x.dia === d && x.fim).map((x) => x.fim)) }; })
    .sort((a, b) => (a.fer ? 1 : 0) - (b.fer ? 1 : 0) || b.pct - a.pct); // quem precisa de ajuda primeiro, quem está de férias por último
  const sit = (l) => l.fer ? ["De férias", "neutral"] : l.fim > D.TURNO.fim ? ["Passa do turno", "danger"] : l.pct >= 80 ? ["Dia cheio", "warning"] : l.h === 0 ? ["Livre", "success"] : ["Tem espaço", "success"];
  return (
    <div className="pcv-body">
      <Conflitos onAbrir={onAbrir} />
      <div className="pcv-bar">
        {Segmented && <Segmented size="sm" value={dia} onChange={setDia} options={[{ value: "hoje", label: D.DIAS.hoje.rotulo }, { value: "proximo", label: "Amanhã, sex 16/10" }]} />}
        <span className="pcv-help">Horas já marcadas para cada pessoa no turno das {D.TURNO.rotulo}.</span>
      </div>
      {sem.length > 0 && <section className="pcv-tb-sem" aria-label="Tarefas sem responsável"><h2>Sem responsável <b>{sem.length}</b></h2>
        <ul>{sem.map((t) => <li key={t.id}><div><b>{t.titulo}</b><small>{t.os ? t.os + " · " : ""}prazo {D.d2(t.prazo)}</small></div><div className="pcv-filtro-r"><Select aria-label={"Responsável por " + t.titulo} value="" onChange={(e) => TF().passar(t, e.target.value)} options={[{ value: "", label: "Escolher quem faz" }, ...linhas.map((l) => ({ value: l.p, label: l.p + " · " + sit(l)[0].toLowerCase() }))]} /></div></li>)}</ul></section>}
      <ul className="pcv-tb-pes">{linhas.map((l) => <li key={l.p}>
        <div className="pcv-tb-quem"><b>{l.p}</b><small>{l.setor}</small>{B(sit(l))}</div>
        <div className="pcv-tb-carga">{l.fer ? <small>até {D.d2(l.fer.ate)}</small> : <>{Progress && <Progress value={Math.min(100, l.pct)} size={6} tone={l.fim > D.TURNO.fim ? "danger" : "default"} label={D.h1(l.h) + " de " + turno + " h"} />}{l.fim > D.TURNO.fim && <><small>Termina {hhmm(l.fim)}, o turno fecha {hhmm(D.TURNO.fim)}</small><button className="pcv-link" onClick={() => ir("linha")}>Reprogramar</button></>}</>}{l.prox && <small>Férias de {D.d2(l.prox.de)} a {D.d2(l.prox.ate)}</small>}</div>
        <div className="pcv-tb-faz">{l.agenda.map((x) => <Item key={x.k} x={x} onAbrir={onAbrir} />)}{!l.agenda.length && <span className="pcv-tb-nada">Nada marcado</span>}</div>
        <div className="pcv-tb-ta">{l.tar.length ? <button className="pcv-link" onClick={() => verTarefas(l.p)}>{l.tar.length === 1 ? "1 tarefa" : l.tar.length + " tarefas"}</button> : <span className="pcv-tb-nada">Sem tarefa</span>}{l.tar.some((x) => x.dia < D.HOJE) && <small className="pcv-late">{l.tar.filter((x) => x.dia < D.HOJE).length} atrasada</small>}</div>
      </li>)}</ul>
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

window.PcvTrabalho = { Calendario, Pessoas, MeuDia, Tarefas, itens };
})();
