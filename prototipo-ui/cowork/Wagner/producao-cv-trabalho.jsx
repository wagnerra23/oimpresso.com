// producao-cv-trabalho.jsx — abas Pessoas e Tarefas da Produção, somadas às 5 que o sistema tem ([W] 2026-12-31).
// Etapa, instalação, tarefa e entrega já têm dono e data cada uma no seu módulo. Aqui nada é copiado nem gravado de novo:
// `itens()` lê AGENDA, INSTALACOES, OS e as tarefas, e as vistas mostram a mesma lista. Clicar abre a ficha da OS.
//   · a carga da pessoa é o horário já programado contra o turno da empresa. Não é produtividade (LGPD Art. 7º);
//   · férias entram sem o motivo da licença, e só alertam quando a pessoa tem trabalho marcado no período;
//   · a Jana segue pessoal: lá cada um vê só o que é dele (ADR 0516).
// Casos: cowork-inbox/producao/Producao.casos.md, UC-PCV-55..59. Expõe window.PcvTrabalho. Depende de PCVD e PcvTarefas.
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
// Só o que foge do padrão. Sem jornada própria vale o turno da empresa; `TAMBEM` = setores que a pessoa faz além do dela.
const JORNADA = { Larissa: { inicio: 8, fim: 12 } };
const jornadaDe = (p) => JORNADA[p] || P().TURNO;
const SETOR_DE = { Ana: "arte", Diego: "impressao", Paula: "impressao", Felipe: "acabamento", Marcos: "serralheria", Jonas: "instalacao", Rafa: "instalacao", Larissa: "expedicao" };
const TAMBEM = { Diego: ["acabamento"], Paula: ["expedicao"], Rafa: ["acabamento"], Jonas: ["serralheria"] };
// Etapas que a distribuição pôs num dia (UC-PCV-59). As de máquina hoje e amanhã seguem na AGENDA da Linha do tempo.
const PROG = [];

// ── Datas (meio-dia evita virar o dia pelo fuso) ──
const dt = (iso) => new Date(iso + "T12:00:00");
const iso = (d) => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
const soma = (i, n) => { const d = dt(i); d.setDate(d.getDate() + n); return iso(d); };
const segunda = (i) => soma(i, -((dt(i).getDay() + 6) % 7));
const SEM = ["dom", "seg", "ter", "qua", "qui", "sex", "sáb"];
const hhmm = (h) => String(Math.floor(h)).padStart(2, "0") + ":" + String(Math.round((h % 1) * 60)).padStart(2, "0");
const naFerias = (p, d) => FERIAS.find((f) => f.pessoa === p && f.de <= d && d <= f.ate);

// ── A lista única ──
function itens(previa) {
  const D = P(); const out = [];
  PROG.concat(previa || []).forEach((b) => out.push({ k: "g" + b.k, tipo: "etapa", dia: b.dia, ini: b.ini, fim: b.fim, os: b.os, cliente: D.osDe(b.os).cliente, titulo: b.etapa, quem: [b.quem], feito: false, previa: PROG.indexOf(b) < 0 }));
  const bloco = (b, dia) => { const o = D.osDe(b.os); if (!o) return;
    const e = D.etapas(o).find((x) => (b.etapa ? x.nome === b.etapa : x.maq === b.maq));
    out.push({ k: "e" + dia + b.maq + b.os + b.ini, tipo: "etapa", dia, ini: b.ini, fim: b.fim, os: b.os, cliente: o.cliente, titulo: e ? e.nome : D.maqDe(b.maq).nome, quem: [e ? e.resp : D.maqDe(b.maq).operador], feito: b.estado === "feito", trava: b.bloqueio || b.material || null }); };
  D.AGENDA.forEach((b) => bloco(b, D.DIAS.hoje.iso)); D.AGENDA_AMANHA.forEach((b) => bloco(b, D.DIAS.proximo.iso));
  // Etapa já começada que não ocupa máquina (arte, acabamento de bancada): é de hoje, sem hora marcada.
  D.OS.forEach((o) => { const a = D.atual(o); if (a.estado === "andamento" && !a.maq) out.push({ k: "a" + o.id, tipo: "etapa", dia: D.HOJE, ini: null, resta: Math.max(0, a.prev - a.real), os: o.id, cliente: o.cliente, titulo: a.nome, quem: [a.resp], feito: false }); });
  D.INSTALACOES.forEach((i) => { const h = +i.hora.slice(0, 2) + +i.hora.slice(3) / 60; out.push({ k: i.id, inst: i, tipo: "instalacao", dia: i.dia, ini: h, fim: h + i.dur, os: D.osDe(i.os) ? i.os : null, cliente: i.cliente, titulo: "Instalação", quem: i.equipe, feito: i.estado === "concluída" }); });
  TF().todas().forEach((t) => out.push({ k: t.id, tar: t, tipo: "tarefa", dia: t.prazo, ini: null, os: t.os, cliente: t.os && D.osDe(t.os) ? D.osDe(t.os).cliente : null, titulo: t.titulo, quem: TF().gente(t), feito: !!t.feita }));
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
    {x.previa && <small>Prévia</small>}
  </>;
  const c = "pcv-tb-i" + (x.feito ? " is-feito" : "") + (x.previa ? " is-previa" : ""); const st = { "--c": TIPOS[x.tipo].cor };
  const nome = (x.previa ? "Prévia, " : "") + TIPOS[x.tipo].um + (x.feito ? " concluída" : "") + ": " + x.titulo + (x.os ? ", abrir " + x.os : "");
  return x.os ? <button className={c} style={st} onClick={() => onAbrir(x.os)} aria-label={nome} title={x.titulo + (x.trava ? " — " + x.trava : "")}>{corpo}</button> : <div className={c} style={st}>{corpo}</div>;
}
// Na semana, as etapas da mesma OS no mesmo dia viram uma linha só: a ordem delas fica na ficha e na Linha do tempo.
const juntar = (lst) => { const v = {}; return lst.reduce((a, x) => { if (x.tipo !== "etapa" || x.previa) return a.concat(x); const g = v[x.os]; if (g) { g.n++; g.quem = [...new Set(g.quem.concat(x.quem))]; g.trava = g.trava || x.trava; g.feito = g.feito && x.feito; return a; } return a.concat(v[x.os] = { ...x, n: 1 }); }, []); };

// ── Pessoas ── a semana de cada um, no formato da Agenda de instalação que o sistema já tem (ComunicacaoVisual/Agenda.tsx):
// uma linha por pessoa, uma coluna por dia e a folga em cada célula. Aqui entram também a fábrica, as tarefas e as férias.
// Horas ocupadas = união dos horários marcados (duas máquinas ao mesmo tempo contam uma vez) + o que falta do que já começou.
const ocupado = (lst) => { let t = 0, ate = 0; lst.filter((x) => x.ini != null && x.tipo !== "tarefa").sort((a, b) => a.ini - b.ini).forEach((x) => { const i = Math.max(x.ini, ate); if (x.fim > i) { t += x.fim - i; ate = x.fim; } }); return t + lst.reduce((s, x) => s + (x.resta || 0), 0); };
const cargaDe = (l, p) => { const D = P(); const j = jornadaDe(p); const turno = j.fim - j.inicio; const h = ocupado(l); const fim = Math.max(0, ...l.filter((x) => x.fim).map((x) => x.fim));
  return { h, fim, passa: fim > j.fim, par: fim > j.fim ? ["Passa do turno", "danger"] : h >= turno * 0.8 ? ["Dia cheio", "warning"] : [h ? D.h1(turno - h) + " h livres" : "Livre", "success"] }; };

// ── Distribuir a semana (UC-PCV-59) ── propõe quem faz e quando para cada etapa sem dia marcado. Só propõe: nada muda antes
// de Confirmar, e o que já tem hora não sai do lugar. Regra, na ordem: a OS que vence antes; a etapa anterior pronta; quem
// faz aquele setor e tem espaço na jornada; o dia mais cedo; no empate, quem é do setor.
const AGORA = 11.3, DIAS_UTEIS = 5;
const util = (d) => { const n = dt(d).getDay(); return n > 0 && n < 6 && !FERIADOS[d]; };
const quarto = (h) => Math.ceil(h * 4 - 1e-9) / 4;
const horizonte = () => { const l = []; for (let d = P().HOJE; l.length < DIAS_UTEIS; d = soma(d, 1)) if (util(d)) l.push(d); return l; };
const sabe = (e) => { const D = P(); const m = e.maq && D.maqDe(e.maq); if (m) return m.operadores;
  const nomes = Object.keys(D.PESSOAS); const dono = nomes.filter((p) => SETOR_DE[p] === e.setor); return [e.resp].filter((p) => dono.includes(p)).concat(dono.filter((p) => p !== e.resp), nomes.filter((p) => (TAMBEM[p] || []).includes(e.setor))); };
const naAgenda = (o, e) => { const D = P(); const de = (l, dia) => l.filter((b) => b.os === o.id && (b.etapa ? b.etapa === e.nome : b.maq === e.maq)).map((b) => ({ dia, fim: b.fim }));
  return de(D.AGENDA, D.DIAS.hoje.iso).concat(de(D.AGENDA_AMANHA, D.DIAS.proximo.iso), PROG.filter((b) => b.k === o.id + e.nome)); };
const parada = (o) => { const s = P().sinalDe(o);
  if (o.arte === "ajuste") return "O cliente pediu ajuste na arte"; if (o.arte !== "aprovada") return "Arte esperando o cliente aprovar";
  if (o.liberada === false) return s && !s.ok ? "Falta o sinal da venda" : "OS ainda não liberada"; return null; };
function distribuir(fixos, tirados) {
  const D = P(); const dias = horizonte(); const plano = [], fora = [];
  const antes = (a, b) => a.dia < b.dia || (a.dia === b.dia && a.fim <= b.fim); const maior = (l) => l.reduce((a, b) => (a && antes(b, a) ? a : b), null);
  D.OS.slice().sort((a, b) => a.prazo.localeCompare(b.prazo)).forEach((o) => {
    const es = D.etapas(o); const fim = {}; const falta = [];
    es.forEach((e) => { if (e.estado === "feito" || e.estado === "pronto") fim[e.nome] = { dia: D.HOJE, fim: 0 };
      else { const b = naAgenda(o, e); if (b.length) fim[e.nome] = maior(b); else if (e.estado === "andamento") fim[e.nome] = { dia: D.HOJE, fim: AGORA + Math.max(0, e.prev - e.real) }; else if (e.setor !== "instalacao") falta.push(e); } });
    if (!falta.length) return;
    const nada = (e, motivo, volta) => fora.push({ k: o.id + e.nome, os: o.id, cliente: o.cliente, etapa: e.nome, motivo, volta });
    const p = parada(o); if (p) { fora.push({ k: o.id, os: o.id, cliente: o.cliente, etapa: falta.length === 1 ? falta[0].nome : falta.length + " etapas", motivo: p }); return; }
    // Material a caminho: a OS começa no dia útil depois da chegada. Sem compra a caminho, fica de fora.
    const mat = o.material === "aguardando" ? D.faltaDe(o.id) : []; if (mat.some((m) => !m.caminho.length)) { nada(falta[0], "Falta " + mat[0].insumo + " e não há compra a caminho"); return; }
    const chega = mat.flatMap((m) => m.caminho.map((c) => c.chega)).sort().pop();
    falta.forEach((e) => {
      const k = o.id + e.nome, i = es.indexOf(e); if (tirados[k]) { nada(e, "Você tirou da prévia", true); return; }
      const dep = es.slice(0, i).filter((x) => !e.trilha || !x.trilha || x.trilha === e.trilha); const sem = dep.find((x) => !fim[x.nome]);
      if (sem) { nada(e, "Espera " + sem.nome + ", que está sem dia"); return; }
      const de = maior(dep.map((x) => fim[x.nome])) || { dia: D.HOJE, fim: 0 }; const dur = Math.max(0.25, quarto(e.prev)); const lista = itens(plano); const gente = sabe(e);
      const vaga = (q) => { const j = jornadaDe(q);
        for (const d of dias) { if (d < de.dia || (chega && d <= chega) || naFerias(q, d)) continue;
          let h = quarto(Math.max(j.inicio, d === de.dia ? de.fim : 0, d === D.HOJE ? AGORA : 0));
          const cheio = lista.filter((x) => x.dia === d && !x.feito && x.tipo !== "tarefa" && x.quem.includes(q)).map((x) => (x.ini != null ? [x.ini, x.fim] : [AGORA, AGORA + (x.resta || 0)]))
            .concat(e.maq ? (d === D.HOJE ? D.AGENDA : d === D.DIAS.proximo.iso ? D.AGENDA_AMANHA : PROG.concat(plano).filter((b) => b.dia === d)).filter((b) => b.maq === e.maq).map((b) => [b.ini, b.fim]) : []).sort((a, b) => a[0] - b[0]);
          cheio.forEach(([a, b]) => { if (a < h + dur && b > h) h = quarto(b); });
          if (h + dur <= j.fim) return { quem: q, dia: d, ini: h, fim: h + dur }; }
        return null; };
      const v = (fixos[k] ? [fixos[k]] : gente).map(vaga).filter(Boolean).sort((a, b) => a.dia.localeCompare(b.dia))[0]; /* a ordenação mantém a ordem de `gente` no empate */
      if (!v) { nada(e, (fixos[k] || "Ninguém que faz isso") + " não tem espaço até " + D.d2(dias[dias.length - 1]), !!fixos[k]); return; }
      const um = gente[0]; const j = jornadaDe(um);
      const motivo = fixos[k] ? "Escolha sua" : v.quem !== um ? um + (naFerias(um, v.dia) ? " está de férias" : JORNADA[um] ? " trabalha das " + hhmm(j.inicio) + " às " + hhmm(j.fim) : " está sem espaço") + "; " + v.quem + " também faz" : chega ? "Depois que o material chegar, " + D.d2(chega) : i && dep.length ? "Depois de " + dep[dep.length - 1].nome : "Primeiro horário livre";
      const b = { ...v, k, os: o.id, etapa: e.nome, maq: e.maq, gente, motivo, tarde: v.dia > o.prazo ? o.prazo : null }; plano.push(b); fim[e.nome] = b;
    });
  });
  return { plano: plano.sort((a, b) => a.dia.localeCompare(b.dia) || a.ini - b.ini), fora, ate: dias[dias.length - 1] };
}
const trocaResp = (b, quem) => { const e = P().osDe(b.os).etapas.find((x) => x[1] === b.etapa); const era = e[2]; e[2] = quem; return era; };
function Previa({ r, onAbrir, fixar, tirar, por, cancelar, confirmar }) {
  const D = P(); const { Button, Select } = DS(); const tit = React.useRef(null); React.useEffect(() => { if (tit.current) tit.current.focus(); }, []);
  const dias = [...new Set(r.plano.map((b) => b.dia))]; const n = r.plano.length;
  return <section className="pcv-tb-prev" aria-label="Prévia da distribuição">
    <h2 ref={tit} tabIndex={-1}>{n ? "Prévia: " + (n === 1 ? "1 etapa" : n + " etapas") + " para distribuir até " + D.d2(r.ate) : "Nenhuma etapa pode ser distribuída agora"}</h2>
    <p className="pcv-help">Nada muda até você confirmar. O que já tem hora marcada fica onde está.</p>
    {dias.map((d) => <div key={d} className="pcv-tb-prev-d"><h3>{SEM[dt(d).getDay()]} {D.d2(d)}{d === D.HOJE ? " · hoje" : ""}</h3>
      <ul>{r.plano.filter((b) => b.dia === d).map((b) => <li key={b.k}>
        <time className="mono">{hhmm(b.ini)}–{hhmm(b.fim)}</time>
        <div className="pcv-tb-tx"><b>{b.etapa}</b><button className="pcv-link" onClick={() => onAbrir(b.os)}><span className="mono">{b.os}</span>&nbsp;· {D.osDe(b.os).cliente}</button>{b.tarde && <small className="pcv-late">Passa do prazo, {D.d2(b.tarde)}</small>}</div>
        <div className="pcv-tb-prev-q"><Select size="sm" aria-label={"Quem faz " + b.etapa + " da " + b.os} value={b.quem} onChange={(e) => fixar(b.k, e.target.value)} options={b.gente.map((p) => ({ value: p, label: p + " · " + D.PESSOAS[p] }))} /><small>{b.motivo}</small></div>
        <button className="pcv-link" aria-label={"Tirar " + b.etapa + " da " + b.os} onClick={() => tirar(b.k)}>Tirar</button>{/* o Button do DS descarta aria-label */}</li>)}</ul></div>)}
    {r.fora.length > 0 && <div className="pcv-tb-prev-d"><h3>Ficam sem dia</h3><ul className="is-fora">{r.fora.map((f) => <li key={f.k}>
      <div className="pcv-tb-tx"><b>{f.etapa}</b><button className="pcv-link" onClick={() => onAbrir(f.os)}><span className="mono">{f.os}</span>&nbsp;· {f.cliente}</button></div><small>{f.motivo}</small>
      {f.volta && <button className="pcv-link" aria-label={"Pôr de volta " + f.etapa + " da " + f.os} onClick={() => por(f.k)}>Pôr de volta</button>}</li>)}</ul></div>}
    <div className="pcv-bar pcv-tb-prev-f"><Button onClick={cancelar}>{n ? "Cancelar" : "Fechar"}</Button>{n > 0 && <Button variant="primary" onClick={() => confirmar(r.plano)}>Confirmar {n === 1 ? "1 etapa" : n + " etapas"}</Button>}</div>
  </section>;
}
function Pessoas({ onAbrir, verTarefas, ir }) {
  const D = P(); const { Select, Button, Alert } = DS();
  if (window.PcvEventos) window.PcvEventos.useEventos();
  const [prev, setPrev] = useState(null); const [ok, setOk] = useState(null); /* prev = { fixos, tirados } com a prévia aberta */
  const [ref, setRef] = useState(D.HOJE); const [sel, setSel] = useState(D.HOJE); const [cheio, setCheio] = useState({});
  const r = distribuir(prev ? prev.fixos : {}, prev ? prev.tirados : {});
  const fixar = (k, v) => setPrev({ ...prev, fixos: { ...prev.fixos, [k]: v } }); const tirar = (k) => setPrev({ ...prev, tirados: { ...prev.tirados, [k]: true } });
  const por = (k) => { const f = { ...prev.fixos }, t = { ...prev.tirados }; delete f[k]; delete t[k]; setPrev({ fixos: f, tirados: t }); };
  const confirmar = (plano) => { const l = plano.map((b) => ({ ...b, era: trocaResp(b, b.quem) })); PROG.push(...l); setPrev(null); setOk(l);
    l.forEach((b) => D.registrar({ os: b.os, tipo: "pcp", texto: "Programou " + b.etapa + " com " + b.quem + ", " + D.d2(b.dia) + " às " + hhmm(b.ini) })); };
  const desfazer = () => { ok.forEach((b) => { PROG.splice(PROG.indexOf(b), 1); trocaResp(b, b.era); D.registrar({ os: b.os, tipo: "pcp", texto: "Desfez a programação de " + b.etapa }); }); setOk(null); };
  const ini = segunda(ref); const todos = itens(prev ? r.plano : null).filter((x) => x.quem.length); const pessoas = Object.keys(D.PESSOAS);
  // Sábado e domingo só ocupam coluna quando alguém tem trabalho neles.
  const dias = Array.from({ length: 7 }, (_, i) => soma(ini, i)).filter((d, i) => i < 5 || todos.some((x) => x.dia === d && x.tipo !== "ausencia"));
  const irPara = (r) => { setRef(r); setSel(segunda(r) === segunda(D.HOJE) ? D.HOJE : segunda(r)); };
  const sem = TF().todas().filter((t) => !t.resp && !t.feita); const MAX = 3;
  const linhas = pessoas.map((p) => ({ p, l: todos.filter((x) => x.quem.includes(p)) })).map((r) => ({ ...r, tar: r.l.filter((x) => x.tipo === "tarefa" && !x.feito), hoje: cargaDe(r.l.filter((x) => x.dia === D.HOJE), r.p) }));
  return (
    <div className="pcv-body">
      {ok && Alert && <Alert tone="success" title={(ok.length === 1 ? "1 etapa programada" : ok.length + " etapas programadas")} onClose={() => setOk(null)}>{[...new Set(ok.map((b) => b.quem))].join(", ") + (new Set(ok.map((b) => b.quem)).size > 1 ? " foram avisados" : " recebeu o aviso") + " no app. "}<Button size="sm" onClick={desfazer}>Desfazer</Button></Alert>}
      {prev && <Previa r={r} onAbrir={onAbrir} fixar={fixar} tirar={tirar} por={por} cancelar={() => setPrev(null)} confirmar={confirmar} />}
      <Conflitos onAbrir={onAbrir} />
      {sem.length > 0 && <section className="pcv-tb-sem" aria-label="Tarefas sem responsável"><h2>Sem responsável <b>{sem.length}</b></h2>
        <ul>{sem.map((t) => <li key={t.id}><div><b>{t.titulo}</b><small>{t.os ? t.os + " · " : ""}prazo {D.d2(t.prazo)}</small></div><div className="pcv-filtro-r"><Select aria-label={"Responsável por " + t.titulo} value="" onChange={(e) => TF().passar(t, e.target.value)} options={[{ value: "", label: "Escolher quem faz" }, ...linhas.map((r) => ({ value: r.p, label: r.p + (naFerias(r.p, t.prazo) ? " · de férias" : " · hoje: " + r.hoje.par[0].toLowerCase()) }))]} /></div></li>)}</ul></section>}
      <div className="pcv-bar">
        <Button size="sm" onClick={() => irPara(soma(ini, -7))}>Semana anterior</Button>
        <Button size="sm" onClick={() => irPara(D.HOJE)}>Hoje</Button>
        <Button size="sm" onClick={() => irPara(soma(ini, 7))}>Próxima semana</Button>
        <h2 className="pcv-tb-tit" aria-live="polite">{D.d2(ini)} a {D.d2(soma(ini, 6))}</h2>
        <span className="pcv-help">Horas já marcadas contra a jornada de cada um.</span>
        {!prev && <span className="pcv-dir">{r.plano.length + r.fora.length > 0 ? <Button size="sm" variant="primary" onClick={() => { setOk(null); setPrev({ fixos: {}, tirados: {} }); }}>Distribuir a semana</Button> : <span className="pcv-help">Todas as etapas têm dia.</span>}</span>}
      </div>
      <div className="pcv-tb-dias" role="group" aria-label="Dia">{dias.map((d) => <button key={d} aria-pressed={sel === d} onClick={() => setSel(d)}><small>{SEM[dt(d).getDay()]}</small>{D.d2(d)}</button>)}</div>
      <table className="pcv-tb-sema" aria-label="A semana de cada pessoa">
        <thead><tr><th scope="col">Pessoa</th>{dias.map((d) => <th key={d} scope="col" className={(d === D.HOJE ? "is-hoje" : d < D.HOJE && ini === segunda(D.HOJE) ? "is-passado" : "") + (d === sel ? "" : " is-outro")} aria-current={d === D.HOJE ? "date" : undefined}>{SEM[dt(d).getDay()]} <b>{D.d2(d)}</b>{d === D.HOJE && " · hoje"}{FERIADOS[d] && <small>Feriado</small>}</th>)}</tr></thead>
        <tbody>{linhas.map((r) => <tr key={r.p}>
          <th scope="row"><b>{r.p}</b><small>{D.PESSOAS[r.p]}</small>{JORNADA[r.p] && <small>{hhmm(JORNADA[r.p].inicio)} às {hhmm(JORNADA[r.p].fim)}</small>}{r.tar.length > 0 && <button className="pcv-link" onClick={() => verTarefas(r.p)}>{r.tar.length === 1 ? "1 tarefa" : r.tar.length + " tarefas"}</button>}{r.tar.some((x) => x.dia < D.HOJE) && <small className="pcv-late">{r.tar.filter((x) => x.dia < D.HOJE).length} atrasada</small>}</th>
          {dias.map((d) => { const crus = r.l.filter((x) => x.dia === d && x.tipo !== "ausencia"); const l = juntar(crus); const k = r.p + d; const fer = naFerias(r.p, d); const c = cargaDe(crus, r.p);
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

// ── Tarefas ── tudo o que não é etapa de máquina, com ou sem OS (UC-PCV-57, 60, 61). É a mesma tarefa do cadastro que já
// existe: a lista responde "o que vence antes" ou "o que falta nesta OS", e clicar no nome abre a tarefa ao lado.
// Quem não coordena vê só as dele: muda a situação e comenta; prazo, pessoas e prioridade ficam com quem coordena.
const semAcento = (v) => v.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
// O Select, o Input e o Textarea do DS descartam o aria-label: o nome vai no grupo em volta.
const Nome = ({ de, children }) => <span role="group" aria-label={de} className="pcv-tt-g">{children}</span>;
const Prazo = ({ t, trava }) => { const D = P(); const cls = t.prazo < D.HOJE ? " pcv-late" : ""; const txt = t.prazo === D.HOJE ? "hoje" : D.d2(t.prazo);
  return trava ? <span className={"pcv-tb-prazo is-fixo" + cls}><span className="mono">{txt}</span></span>
    : <label className={"pcv-tb-prazo" + cls}><span className="mono" aria-hidden="true">{txt}</span><input type="date" value={t.prazo} aria-label={"Mudar o prazo de " + t.titulo} onClick={(e) => { try { e.target.showPicker(); } catch (_) { /* o campo abre sozinho */ } }} onChange={(e) => TF().adiar(t, e.target.value)} /></label>; };

function LinhaTarefa({ t, eu, pessoas, comOs, abrir, onAbrir, marcar }) {
  const D = P(); const { Select } = DS(); const o = t.os && D.osDe(t.os); const a = TF().andamento(t); const tarde = TF().depoisDaOs(t); const mais = (t.outros || []).length;
  return <li>
    <label className="pcv-tb-ck"><input className="pcv-tf-ck" type="checkbox" checked={!!t.feita} onChange={() => marcar(t)} aria-label={(t.feita ? "Reabrir " : "Concluir ") + t.titulo} /></label>
    <div className="pcv-tb-tx">
      <button className={"pcv-tt-nome" + (t.feita ? " pcv-tf-feita" : "")} onClick={() => abrir(t.id)}>{t.titulo}</button>
      <span className="pcv-tt-sub">{comOs && (o ? <button className="pcv-link" onClick={() => onAbrir(o.id)}><span className="mono">{o.id}</span>&nbsp;· {o.cliente}</button> : <small>Sem OS</small>)}
        {(a === "fazendo" || a === "parada") && B(TF().ANDA[a])}{!t.feita && t.prio === "urgente" && B(["Urgente", "danger"])}
        {(t.notas || []).length > 0 && <small>{t.notas.length === 1 ? "1 comentário" : t.notas.length + " comentários"}</small>}</span>
      {tarde && <small className="pcv-late">Vence depois da data da produção, {D.d2(tarde)}</small>}
    </div>
    {t.feita ? <small className="pcv-tb-q">{t.feita.quem} · {t.feita.quando}</small> : <><div className="pcv-tb-q">{eu ? <small>{TF().gente(t).map((p) => (p === eu ? "Você" : p)).join(" e ")}</small> : <><Nome de={"Responsável por " + t.titulo}><Select size="sm" value={t.resp || ""} onChange={(e) => TF().passar(t, e.target.value)} options={pessoas} /></Nome>{mais > 0 && <small>e {t.outros.join(", ")}</small>}</>}</div>
      <Prazo t={t} trava={!!eu} /></>}
  </li>;
}

// A tarefa aberta, ao lado da lista. "Parada" pede o motivo e o guarda como comentário: não existe campo de motivo.
function FichaTarefa({ t, eu, onClose, onAbrir }) {
  const D = P(); const { Drawer, Select, Button, Textarea } = DS(); const [txt, setTxt] = useState(""); const [parar, setParar] = useState(false);
  const o = t.os && D.osDe(t.os); const a = TF().andamento(t); const quem = TF().gente(t); const tarde = TF().depoisDaOs(t); const irmas = o ? TF().todas().filter((x) => x.os === t.os && x !== t) : [];
  const livres = Object.keys(D.PESSOAS).filter((p) => !quem.includes(p)); const nada = !txt.trim();
  const enviar = () => { if (parar) { TF().andar(t, "parada"); TF().comentar(t, "Parou: " + txt.trim()); } else TF().comentar(t, txt.trim()); setTxt(""); setParar(false); };
  return <Drawer open width={560} onClose={onClose} title={t.titulo} subtitle={t.id + (o ? " · " + o.id + " · " + o.cliente : " · sem OS")}>
    <div className="pcv-tt">
      <div className="pcv-tt-anda" role="group" aria-label="Situação">{Object.entries(TF().ANDA).map(([k, [nome]]) => <button key={k} aria-pressed={parar ? k === "parada" : a === k} onClick={() => { if (k === "parada" && a !== "parada") return setParar(true); setParar(false); TF().andar(t, k); }}>{nome}</button>)}</div>
      {parar && <div className="pcv-tt-parar"><Textarea label="Por que parou?" rows={2} value={txt} placeholder="Ex.: o cliente só libera a entrada na sexta" onChange={(e) => setTxt(e.target.value)} />
        <div className="pcv-bar"><Button size="sm" onClick={() => { setParar(false); setTxt(""); }}>Cancelar</Button><Button size="sm" variant="primary" disabled={nada} onClick={enviar}>Marcar como parada</Button></div></div>}
      <dl className="pcv-tt-dl">
        <dt>Prazo</dt><dd><Prazo t={t} trava={!!eu} />{tarde && <small className="pcv-late">Vence depois da data da produção, {D.d2(tarde)}</small>}</dd>
        <dt>Quem faz</dt><dd className="pcv-tt-quem">{quem.map((p) => <span key={p} className="pcv-chip">{p === eu ? "Você" : p}{!eu && <button aria-label={"Tirar " + p} onClick={() => TF().tirarPessoa(t, p)}>×</button>}</span>)}{!quem.length && <small>Ninguém ainda</small>}
          {!eu && <Nome de="Pôr mais alguém"><Select size="sm" value="" onChange={(e) => e.target.value && TF().somarPessoa(t, e.target.value)} options={[{ value: "", label: quem.length ? "Pôr mais alguém" : "Escolher quem faz" }, ...livres.map((p) => ({ value: p, label: p + " · " + D.PESSOAS[p] }))]} /></Nome>}</dd>
        <dt>Prioridade</dt><dd>{eu ? TF().PRIO[t.prio || "media"] : <Nome de="Prioridade"><Select size="sm" value={t.prio || "media"} onChange={(e) => TF().priorizar(t, e.target.value)} options={Object.entries(TF().PRIO).map(([value, label]) => ({ value, label }))} /></Nome>}</dd>
        {o && <><dt>OS</dt><dd><button className="pcv-link" onClick={() => { onClose(); onAbrir(o.id); }}><span className="mono">{o.id}</span>&nbsp;· {o.cliente}</button><small>Produção termina {TF().PRAZO_PRODUCAO[o.id] ? D.d2(TF().PRAZO_PRODUCAO[o.id]) : "sem data"} · cliente espera {D.d2(o.prazo)}{irmas.length ? " · mais " + (irmas.length === 1 ? "1 tarefa" : irmas.length + " tarefas") + " nesta OS" : ""}</small></dd></>}
        {t.desc && <><dt>Descrição</dt><dd>{t.desc}</dd></>}
      </dl>
      <section aria-label="Comentários"><h3>Comentários</h3>
        {(t.notas || []).length ? <ul className="pcv-tt-notas">{t.notas.map((n, i) => <li key={i}><small><b>{n.quem}</b> · {n.quando}</small><p>{n.texto}</p></li>)}</ul> : <p className="pcv-help">Nenhum comentário.</p>}
        {!parar && <><Nome de="Escrever um comentário"><Textarea rows={2} value={txt} placeholder="Escreva para quem está na tarefa" onChange={(e) => setTxt(e.target.value)} /></Nome><div className="pcv-bar"><Button size="sm" disabled={nada} onClick={enviar}>Comentar</Button></div></>}
      </section>
    </div>
  </Drawer>;
}

function Tarefas({ onAbrir, quem: filtro, setQuem, eu }) {
  const quem = eu || filtro;
  const D = P(); const { Segmented, Select, Input, Button, EmptyState } = DS();
  if (window.PcvEventos) window.PcvEventos.useEventos();
  const [por, setPor] = useState("prazo"); const [q, setQ] = useState(""); const [nova, setNova] = useState(null); const [aberta, setAberta] = useState(null); const [ok, setOk] = useState(null); const [feitas, setFeitas] = useState(false);
  const acha = (t) => { const o = t.os && D.osDe(t.os); return semAcento([t.id, t.titulo, t.os, o && o.cliente].filter(Boolean).join(" ")).includes(semAcento(q.trim())); };
  const lst = TF().todas().filter((t) => (!quem || TF().gente(t).includes(quem)) && acha(t)).sort((a, b) => a.prazo.localeCompare(b.prazo) || TF().PESO[a.prio || "media"] - TF().PESO[b.prio || "media"]);
  const ab = lst.filter((t) => !t.feita); const prontas = lst.filter((t) => t.feita);
  const porOs = () => { const ids = [...new Set(ab.map((t) => t.os).filter(Boolean))].sort((a, b) => D.osDe(a).prazo.localeCompare(D.osDe(b).prazo));
    return ids.map((id) => { const o = D.osDe(id); const all = TF().todas().filter((t) => t.os === id); return { k: id, os: o, l: ab.filter((t) => t.os === id), nota: all.filter((t) => t.feita).length + " de " + all.length + " concluídas · cliente espera " + D.d2(o.prazo) }; }).concat({ k: "Sem OS", l: ab.filter((t) => !t.os) }); };
  const grupos = (por === "os" ? porOs() : [["Atrasadas", (t) => t.prazo < D.HOJE], ["Para hoje", (t) => t.prazo === D.HOJE], ["Próximas", (t) => t.prazo > D.HOJE]].map(([k, f]) => ({ k, l: ab.filter(f), late: k === "Atrasadas" }))).filter((g) => g.l.length);
  const pessoas = [{ value: "", label: "Sem responsável" }, ...Object.keys(D.PESSOAS).map((p) => ({ value: p, label: p + " · " + D.PESSOAS[p] }))];
  const criar = () => { TF().criar({ os: nova.os || null, titulo: nova.titulo.trim(), resp: eu || nova.resp || null, prazo: nova.prazo }); setNova(null); setQ(""); if (!eu) setQuem(""); };
  const marcar = (t) => { if (t.feita) { TF().reabrir(t); setOk(null); } else { TF().concluir(t); setOk(t); } };
  const tarefa = aberta && TF().todas().find((t) => t.id === aberta); const orfas = eu ? TF().todas().filter((t) => !t.resp && !t.feita) : [];
  const linha = (t, comOs) => <LinhaTarefa key={t.id} t={t} eu={eu} pessoas={pessoas} comOs={comOs} abrir={setAberta} onAbrir={onAbrir} marcar={marcar} />;
  return (
    <div className="pcv-body">
      <div className="pcv-bar">
        {Segmented && <Segmented size="sm" value={por} onChange={setPor} options={[{ value: "prazo", label: "Por prazo" }, { value: "os", label: "Por OS" }]} />}
        <div className="pcv-tt-busca" role="group" aria-label="Buscar tarefa"><Input size="sm" type="search" placeholder="Buscar tarefa, OS ou cliente" value={q} onChange={(e) => setQ(e.target.value)} /></div>
        {Select && !eu && <div className="pcv-filtro-r" role="group" aria-label="Responsável"><Select value={quem} onChange={(e) => setQuem(e.target.value)} options={[{ value: "", label: "Qualquer responsável" }, ...pessoas.slice(1)]} /></div>}
        {!nova && <span className="pcv-dir"><Button size="sm" variant={eu ? "primary" : undefined} onClick={() => setNova({ titulo: "", os: "", resp: quem, prazo: D.HOJE })}>Nova tarefa</Button></span>}
      </div>
      {nova && <form className="pcv-tb-nova" aria-label="Nova tarefa" onSubmit={(e) => { e.preventDefault(); if (nova.titulo.trim().length > 2 && nova.prazo) criar(); }}>
        <Input label="O que precisa ser feito" value={nova.titulo} placeholder="Ex.: separar as chapas" onChange={(e) => setNova({ ...nova, titulo: e.target.value })} />
        <Select label="OS (se for de uma)" value={nova.os} onChange={(e) => setNova({ ...nova, os: e.target.value })} options={[{ value: "", label: "Nenhuma" }, ...D.OS.map((o) => ({ value: o.id, label: o.id + " · " + o.cliente }))]} />
        {!eu && <Select label="Responsável" value={nova.resp} onChange={(e) => setNova({ ...nova, resp: e.target.value })} options={pessoas} />}
        <Input label="Prazo" type="date" value={nova.prazo} onChange={(e) => setNova({ ...nova, prazo: e.target.value })} />
        <div className="pcv-bar"><Button type="button" onClick={() => setNova(null)}>Cancelar</Button><Button type="submit" variant="primary" disabled={nova.titulo.trim().length < 3 || !nova.prazo}>Criar tarefa</Button></div>
      </form>}
      {orfas.length > 0 && <section className="pcv-tb-sem" aria-label="Tarefas sem responsável"><h2>Sem responsável <b>{orfas.length}</b></h2><ul>{orfas.map((t) => <li key={t.id}><div><b>{t.titulo}</b><small>prazo {D.d2(t.prazo)}</small></div><Button size="sm" onClick={() => TF().passar(t, eu)}>Eu faço</Button></li>)}</ul></section>}
      {!grupos.length && EmptyState && <EmptyState variant={q || quem ? "no-results" : "first"} title={q ? "Nada com \"" + q.trim() + "\"" : "Nenhuma tarefa em aberto"} description={q ? "Busque pelo nome da tarefa, pelo número da OS ou pelo cliente." : eu ? "Você não tem tarefa para fazer agora." : quem ? quem + " não tem tarefa em aberto." : "Crie uma tarefa solta ou ligada a uma OS."} />}
      {grupos.map((g) => <section key={g.k} className="pcv-tb-gr" aria-label={g.k}>
        <h2 className={g.late ? "pcv-late" : ""}>{g.os ? <button className="pcv-link" onClick={() => onAbrir(g.k)}><span className="mono">{g.k}</span>&nbsp;· {g.os.cliente}</button> : g.k} <b>{g.nota || g.l.length}</b></h2>
        <ul>{g.l.map((t) => linha(t, por !== "os"))}</ul></section>)}
      {prontas.length > 0 && <section className="pcv-tb-gr" aria-label="Concluídas"><h2><button className="pcv-link" aria-expanded={feitas} onClick={() => setFeitas(!feitas)}>{feitas ? "Esconder" : "Mostrar"} concluídas</button> <b>{prontas.length}</b></h2>{feitas && <ul>{prontas.map((t) => linha(t, true))}</ul>}</section>}
      {tarefa && <FichaTarefa key={tarefa.id} t={tarefa} eu={eu} onClose={() => setAberta(null)} onAbrir={onAbrir} />}
      {ok && ok.feita && <div className="pcv-toast" role="status">Tarefa concluída: {ok.titulo}<button className="pcv-link" onClick={() => { TF().reabrir(ok); setOk(null); }}>Desfazer</button><button className="pcv-link" onClick={() => setOk(null)}>Fechar</button></div>}
    </div>
  );
}

window.PcvTrabalho = { Pessoas, MeuDia, Tarefas, itens, distribuir };
})();
