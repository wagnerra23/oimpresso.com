// hrm-page.jsx — /hrm · módulo HRM (Essentials) no app único.
// Espelha o topnav de nav_hrm.blade (main tree b719732f3188). Ondas aplicadas:
// O1 mecânica (ordenar, paginar, selecionar em lote, atalhos, skeleton, vazio com
// motivo) · O2 formulários (hrm-forms.jsx) · O3 profundidade (fila do dia, saldo
// por tipo) · O4 DS vivo (hrm-ui.jsx). Expõe window.HrmPage.
(() => {
const { useState, useMemo, useRef } = React;
const H = window.HRM;
const U = window.HrmUI;
const F = window.HrmForms;
const X = window.HrmExtras;
const { Badge, Card, Row, Seg, Nota, Kpis, Busca, Drawer, Sec, KV, Tabela, Paginacao, Bulk, Skel, Vazio, Aviso, Grafico, Ambiente, useAmbiente, SemPermissao, usePagina, useAviso, useAtalhos, useCarga, usePersist, limparDados, ErroCarga, Confirmar } = U;

const TABS = [
  { id:"hrm",           label:"Painel" },
  { id:"hrm-licencas",  label:"Licenças",   n:(s) => s.pend },
  { id:"hrm-folha",     label:"Folha de pagamento" },
  { id:"hrm-feriados",  label:"Feriados",   n:(s) => s.dados.fer.length },
  { id:"hrm-metas",     label:"Metas de venda" },
  { id:"hrm-departamentos", label:"Departamentos", n:(s) => new Set(s.dados.emp.map((e) => e.setor)).size },
  { id:"hrm-cargos",    label:"Cargos",     n:(s) => new Set(s.dados.emp.map((e) => e.cargo)).size },
  { id:"hrm-config",    label:"Configurações" },
];
const tipoNome = (id) => (H.TIPOS.find((t) => t.id === id) || {}).nome || "—";

// ═══════════════════════ PAINEL ═══════════════════════
function Painel({ lic }) {
  const A = useAmbiente();
  const eu = A.eu;
  const carregando = useCarga();
  const verTodos = A.pode("ver_todos");
  const pend = (verTodos ? lic : lic.filter((l) => l.emp === eu)).filter((l) => l.status === "pending");
  const minhas = lic.filter((l) => l.emp === eu);
  const porSetor = useMemo(() => {
    const m = {};
    H.EMP.forEach((e) => { m[e.setor] = (m[e.setor] || 0) + 1; });
    return Object.entries(m).sort((a, b) => b[1] - a[1]);
  }, []);
  const proximos = H.FER.filter((f) => f.ini >= H.HOJE).sort((a, b) => a.ini.localeCompare(b.ini)).slice(0, 4);

  // O3 — fila: o que precisa de decisão humana, com o motivo e para onde ir
  const fila = [
    ...(A.pode("aprovar") ? pend : []).map((l) => ({
      id:"lic" + l.id, urg:l.ini <= H.somaDias(H.HOJE, 7),
      t:`Licença de ${H.emp(l.emp).nome} sem resposta`,
      s:`${tipoNome(l.tipo)} · começa em ${H.dt(l.ini)} · ${H.plural(H.dias(l.ini, l.fim), "1 dia", "{n} dias")}`,
      go:"hrm-licencas", cta:"Analisar",
    })),
    // Presença é do Ponto (D1): sem contagem aqui — igual ao vivo (Painel.tsx, "Marcações e jornada").
    ...(verTodos ? [{
      id:"pre", urg:false,
      t:"Marcações e jornada",
      s:"a jornada é do Ponto — feche lá as marcações em aberto",
      go:"ponto", cta:"Abrir no Ponto",
    }] : []),
    ...(A.pode("gerir_meta") ? H.EMP.filter((e) => e.comissao > 0 && !(H.METAS[e.id] || []).length) : []).map((e) => ({
      id:"meta" + e.id, urg:false,
      t:`${e.nome} tem comissão mas nenhuma faixa de meta`,
      s:`comissão fixa de ${e.comissao}% sem meta cadastrada — comissão de meta fica zero`,
      go:"hrm-metas", cta:"Definir meta",
    })),
  ].sort((a, b) => (b.urg ? 1 : 0) - (a.urg ? 1 : 0));

  // Folha 08/2026 e Custo por setor saíram do Painel: valor em R$ sem motor (folha bloqueada, _saida-10) —
  // o vivo (Painel.tsx) não os tem. A aba Folha segue como desenho do projeto Folha. [W] 2026-09-29.

  if (carregando) return <Skel n={8}/>;

  return (
    <>
      <Kpis items={[
        ...(verTodos ? [{ l:"Colaboradores", v:A.dados.emp.length, sub:`${porSetor.length} setores`, tone:"info" }] : []),
        { l:verTodos ? "Licenças pendentes" : "Minhas licenças pendentes", v:pend.length, sub:"esperando aprovação", tone:pend.length ? "warning" : "default" },
        ...(verTodos ? [{ l:"Presença de hoje", v:"—", sub:"a jornada é do Ponto" }] : []),
      ]}/>

      <div className="hrm-grid">
        <Card title="O que fazer primeiro" aside={`${fila.length} pendências`} sub="Fila derivada do próprio dado — licença sem resposta e meta faltando. Marcações ficam no Ponto.">
          <div className="hrm-list">
            {fila.map((f) => (
              <div className={`hrm-row ${f.urg ? "urg" : ""}`} key={f.id}>
                <span className="hrm-row-l"><span className="hrm-row-t">{f.urg && <i className="hrm-dot"></i>}{f.t}</span><span className="hrm-row-s">{f.s}</span></span>
                <span className="hrm-row-v"><button className="os-btn ghost" onClick={() => window.__go && window.__go(f.go)}>{f.cta}</button></span>
              </div>))}
            {!fila.length && <Vazio variante="done" titulo="Nada esperando decisão" desc="Licenças respondidas e metas definidas. Marcações ficam no Ponto."/>}
          </div>
        </Card>

        <Card title="Minhas licenças" sub={H.emp(eu).nome}>
          <div className="hrm-list">
            {minhas.map((l) => (
              <div className="hrm-row" key={l.id}>
                <span className="hrm-row-l">
                  <span className="hrm-row-t">{H.dt(l.ini)} – {H.dt(l.fim)} <span className="hrm-meta">({H.plural(H.dias(l.ini, l.fim), "1 dia", "{n} dias")})</span></span>
                  <span className="hrm-row-s">{tipoNome(l.tipo)}</span>
                </span>
                <Badge tone={H.ST_LIC[l.status].t}>{H.ST_LIC[l.status].l}</Badge>
              </div>))}
            {!minhas.length && <p className="hrm-empty">Nenhuma licença registrada.</p>}
          </div>
        </Card>

        <Card title="Minhas metas de venda">
          <div className="hrm-list">
            {(H.METAS[eu] || []).map((f) => <Row key={f.id} t={`${H.brl(f.ini)} – ${H.brl(f.fim)}`} v={`${f.pct}%`}/>)}
            {!(H.METAS[eu] || []).length && <p className="hrm-empty">Nenhuma faixa de meta cadastrada.</p>}
          </div>
        </Card>

        <Card title="Próximos feriados" aside={`${H.FER.length} no ano`}>
          <div className="hrm-list">
            {proximos.map((f) => (
              <Row key={f.id} t={f.nome} s={f.local ? `só ${f.local}` : "todas as localidades"}
                v={f.ini === f.fim ? H.dt(f.ini) : `${H.dt(f.ini)} – ${H.dt(f.fim)}`}/>))}
          </div>
        </Card>

        {verTodos && <Card title="Colaboradores por setor">
          <div className="hrm-list">
            {porSetor.map(([s, n]) => (
              <div className="hrm-row" key={s}>
                <span className="hrm-row-l"><span className="hrm-row-t">{s}</span></span>
                <span className="hrm-row-v" style={{ display:"flex", alignItems:"center", gap:8 }}>
                  <span className="hrm-bar" style={{ width:80 }}><i style={{ width:`${n / H.EMP.length * 100}%` }}></i></span>{n}
                </span>
              </div>))}
          </div>
        </Card>}
      </div>

      <Card title="Achados desta leitura do main" sub="O que a tela precisa dizer antes de virar produção — cada item tem origem no código, não é opinião.">
        <div className="hrm-achados">
          {H.ACHADOS.map((a) => (
            <div className={`hrm-achado ${a.tom}`} key={a.id}>
              <div className="hrm-achado-t"><i>{a.id}</i>{a.t}</div>
              <p className="hrm-achado-d">{a.d}</p>
            </div>))}
        </div>
      </Card>
    </>
  );
}

// ═══════════════════════ LICENÇAS ═══════════════════════
function Licencas({ lic, setLic }) {
  const A = useAmbiente();
  const [subview, setSub] = useState("lic");
  const [q, setQ] = useState("");
  const [fSt, setFSt] = useState("all");
  const [fTipo, setFTipo] = useState("all");
  const [sel, setSel] = useState(null);
  const [marcadas, setMarcadas] = useState([]);
  const [form, setForm] = useState(false);
  const [tipos, setTipos] = useState(A.dados.tipos);
  const [formTipo, setFormTipo] = useState(null);
  const [cancelar, setCancelar] = useState(null); // ids a cancelar — confirma antes, porque notifica o colaborador
  const [aviso, setAviso] = useAviso();
  const buscaRef = useRef(null);
  const carregando = useCarga();
  useAtalhos({ busca:buscaRef, onNovo:() => setForm(true), onEsc:() => { if (sel) setSel(null); else if (formTipo) setFormTipo(null); else if (form) setForm(false); else if (q) setQ(""); } });

  const visiveis = A.pode("ver_todos") ? lic : lic.filter((l) => l.emp === A.eu);
  const filtradas = visiveis.filter((l) => {
    if (fSt !== "all" && l.status !== fSt) return false;
    if (fTipo !== "all" && String(l.tipo) !== fTipo) return false;
    if (!q) return true;
    // O motivo fica fora da busca: buscar por texto que a lista não mostra revelaria o motivo (LGPD art. 11).
    return [l.ref, H.emp(l.emp).nome, tipoNome(l.tipo)].join(" ").toLowerCase().includes(q.toLowerCase());
  });
  const pg = usePagina(filtradas, 8);
  const mesRef = H.HOJE.slice(0, 7);
  const diasMes = lic.filter((l) => l.status === "approved" && l.ini.slice(0, 7) === mesRef).reduce((s, l) => s + H.dias(l.ini, l.fim), 0);

  const mudar = (ids, status) => {
    setLic((ls) => ls.map((x) => ids.includes(x.id) ? { ...x, status } : x));
    setSel((s) => s && ids.includes(s.id) ? { ...s, status } : s);
    setMarcadas([]);
    setAviso(status === "approved"
      ? H.plural(ids.length, "1 licença aprovada. O colaborador recebe a notificação.", "{n} licenças aprovadas. Os colaboradores recebem a notificação.")
      : H.plural(ids.length, "1 licença cancelada. O colaborador recebe a notificação.", "{n} licenças canceladas. Os colaboradores recebem a notificação."));
  };
  const criar = ({ tipo, quem, ini, fim, motivo }) => {
    const base = Math.max(...lic.map((l) => l.id)) + 1;
    const novas = quem.map((emp, i) => ({ id:base + i, ref:`${H.CFG.leave_ref_no_prefix}${String(10 + i).padStart(4, "0")}`, tipo, emp, ini, fim, status:"pending", motivo, nota:"" }));
    setLic((ls) => [...novas, ...ls]);
    setForm(false);
    setAviso(H.plural(novas.length, "Pedido registrado — administradores notificados.", "{n} pedidos registrados — administradores notificados."));
  };

  const salvarTipo = (item) => {
    setTipos((ts) => item.id && ts.some((t) => t.id === item.id) ? ts.map((t) => t.id === item.id ? item : t) : [...ts, { ...item, id:Math.max(0, ...ts.map((t) => t.id)) + 1, usadas:0 }]);
    setFormTipo(null);
    setAviso(`Tipo “${item.nome}” salvo.`);
  };

  // O3 — saldo por tipo × colaborador
  const saldo = useMemo(() => H.TIPOS.map((t) => {
    const usados = lic.filter((l) => l.tipo === t.id && l.status === "approved").reduce((s, l) => s + H.dias(l.ini, l.fim), 0);
    const pedidos = lic.filter((l) => l.tipo === t.id && l.status === "pending").reduce((s, l) => s + H.dias(l.ini, l.fim), 0);
    return { ...t, usados, pedidos, estouro: t.max ? usados + pedidos > t.max : false };
  }), [lic]);

  const cols = [
    { key:"ref", label:"Ref.", sortable:true, width:"96px" },
    { key:"tipo", label:"Tipo", sortable:true },
    { key:"quem", label:"Colaborador", sortable:true },
    { key:"periodo", label:"Período", sortable:true, sortValue:(r) => r.raw.ini },
    { key:"status", label:"Situação", sortable:true, sortValue:(r) => r.raw.status },
    { key:"acao", label:"", width:"160px", resizable:false },
  ];
  const rows = pg.fatia.map((l) => {
    const e = H.emp(l.emp);
    return {
      id:String(l.id), raw:l, state:l.status === "pending" && l.ini <= H.somaDias(H.HOJE, 7) ? "urgent" : l.status === "cancelled" ? "archived" : undefined,
      cells:{
        ref:<span className="hrm-mono">{l.ref}</span>,
        tipo:tipoNome(l.tipo),
        quem:{ primary:e.nome, sub:`${e.cargo} · ${e.setor}` },
        periodo:{ primary:`${H.dt(l.ini)} – ${H.dt(l.fim)}`, sub:H.plural(H.dias(l.ini, l.fim), "1 dia", "{n} dias") },
        status:<Badge tone={H.ST_LIC[l.status].t}>{H.ST_LIC[l.status].l}</Badge>,
        acao:l.status === "pending" && A.pode("aprovar")
          ? <span className="hrm-acoes" onClick={(e2) => e2.stopPropagation()}>
              <button className="os-btn ghost" onClick={() => mudar([l.id], "approved")}>Aprovar</button>
              <button className="os-btn ghost" onClick={() => setCancelar([l.id])}>Cancelar</button>
            </span>
          : <span className="hrm-meta">{l.nota ? "com observação" : "—"}</span>,
      },
    };
  });

  return (
    <>
      <Kpis items={[
        { l:A.pode("ver_todos") ? "Pendentes" : "Minhas pendentes", v:visiveis.filter((l) => l.status === "pending").length, sub:A.pode("aprovar") ? "aprovar ou cancelar" : "esperando o RH", tone:"warning" },
        { l:"Aprovadas", v:visiveis.filter((l) => l.status === "approved").length, sub:"no período carregado", tone:"success" },
        { l:`Dias de licença em ${H.competencia()}`, v:diasMes, sub:"soma dos períodos aprovados" },
        { l:"Tipos cadastrados", v:A.dados.tipos.length, sub:"com limite por ano ou mês" },
      ]}/>

      <Seg value={subview} onChange={setSub} options={[{ id:"lic", label:"Licenças" }, { id:"saldo", label:"Saldo por tipo" }, { id:"tipos", label:"Tipos de licença" }]}/>

      {subview === "lic" && <>
        <div className="hrm-toolbar">
          <Busca value={q} onChange={setQ} inputRef={buscaRef} placeholder="Buscar por referência, colaborador ou tipo…"/>
          <select className="hrm-sel" value={fSt} onChange={(e) => setFSt(e.target.value)} aria-label="Filtrar por situação">
            <option value="all">Todas as situações</option>
            {Object.entries(H.ST_LIC).map(([k, v]) => <option key={k} value={k}>{v.l}</option>)}
          </select>
          <select className="hrm-sel" value={fTipo} onChange={(e) => setFTipo(e.target.value)} aria-label="Filtrar por tipo">
            <option value="all">Todos os tipos</option>
            {H.TIPOS.map((t) => <option key={t.id} value={String(t.id)}>{t.nome}</option>)}
          </select>
          <span className="usr-count">{filtradas.length} de {visiveis.length}</span>
          <span className="hrm-spacer"></span>
          <span className="hrm-kbd"><kbd>/</kbd> buscar{!A.demo && <> · <kbd>n</kbd> novo</>}</span>
          <button className="os-btn primary" disabled={A.demo} title={A.demo ? "Indisponível em demonstração" : null} onClick={() => setForm(true)}>Pedir licença</button>
        </div>

        {carregando ? <Skel n={8}/> : filtradas.length ? <>
          <Tabela cols={cols} rows={rows} selecionavel={A.pode("aprovar")} onSelecao={(ids) => setMarcadas((ids || []).map(Number))} onLinha={(r) => setSel(r.raw)} altura={420} ordem={{ key:"periodo", dir:"desc" }}/>
          <Paginacao pagina={pg.pagina} paginas={pg.paginas} onMudar={pg.setPagina} total={pg.total} porPagina={pg.porPagina}/>
        </> : A.primeira
          ? <Vazio variante="first" titulo="Nenhuma licença registrada ainda"
              desc="Licença é todo afastamento combinado: férias, atestado, falta justificada. O pedido nasce pendente, o administrador aprova ou cancela, e o colaborador é avisado por e-mail."
              acao={<button className="os-btn primary" disabled={A.demo} onClick={() => setForm(true)}>Registrar o primeiro pedido</button>}/>
          : <Vazio variante="no-results"
          titulo={q ? `Nada casa com “${q}”` : "Nenhuma licença nesse filtro"}
          desc={q ? "A busca cobre referência, colaborador e tipo." : "Ajuste situação e tipo, ou registre o primeiro pedido."}
          acao={<button className="os-btn ghost" onClick={() => { setQ(""); setFSt("all"); setFTipo("all"); }}>Limpar busca e filtros</button>}/>}

      </>}

      {subview === "saldo" && <>
        <div className="os-table-wrap"><table className="os-table">
          <thead><tr><th scope="col">Tipo</th><th scope="col" className="hrm-num">Limite</th><th scope="col" className="hrm-num">Aprovado</th><th scope="col" className="hrm-num">Em análise</th><th scope="col">Consumo</th><th scope="col">Risco</th></tr></thead>
          <tbody>{saldo.map((t) => (
            <tr key={t.id}>
              <td className="hrm-name">{t.nome}<div className="hrm-meta">{t.intervalo === "year" ? "por ano" : "por mês"}</div></td>
              <td className="hrm-num">{t.max ? `${t.max} d` : "sem limite"}</td>
              <td className="hrm-num">{t.usados} d</td>
              <td className="hrm-num">{t.pedidos ? `${t.pedidos} d` : "—"}</td>
              <td>{t.max
                ? <div className="hrm-bar" style={{ width:140 }}><i className={t.usados + t.pedidos > t.max ? "" : "ok"} style={{ width:`${Math.min(100, (t.usados + t.pedidos) / t.max * 100)}%` }}></i></div>
                : <span className="hrm-meta">—</span>}</td>
              <td>{t.estouro ? <Badge tone="danger">aprovar estoura o limite</Badge> : <Badge tone="ok">dentro</Badge>}</td>
            </tr>))}</tbody>
        </table></div>
        <p className="hrm-card-sub" style={{ marginTop:10 }}>O saldo é <b>calculado aqui</b>, não no servidor: aprovar uma licença que estoura o limite é possível hoje e ninguém avisa.</p>
      </>}

      {subview === "tipos" && <>
        <Nota tone="info" title="Tipo em uso não pode ser excluído">
          Tipo com licença registrada fica: o servidor recusa a exclusão e diz por quê. O limite do tipo é conferido no pedido — o que passa dele é recusado.
        </Nota>
        <div className="hrm-toolbar"><span className="usr-count">{tipos.length} tipos</span><span className="hrm-spacer"></span><button className="os-btn primary" disabled={!A.pode("gerir_licenca") || A.demo} onClick={() => setFormTipo({})}>Novo tipo</button></div>
        {tipos.length ? <div className="os-table-wrap"><table className="os-table">
          <thead><tr><th scope="col">Tipo</th><th scope="col" className="hrm-num">Limite</th><th scope="col">Intervalo</th><th scope="col" className="hrm-num">Pedidos no ano</th><th scope="col"></th></tr></thead>
          <tbody>{tipos.map((t) => (
            <tr key={t.id}>
              <td className="hrm-name">{t.nome}</td>
              <td className="hrm-num">{t.max ? `${t.max} dias` : "sem limite"}</td>
              <td>{!t.intervalo ? "—" : t.intervalo === "year" ? "por ano" : "por mês"}</td>
              <td className="hrm-num">{lic.filter((l) => l.tipo === t.id).length}</td>
              <td style={{ textAlign:"right" }}><button className="os-btn ghost" disabled={!A.pode("gerir_licenca")} onClick={() => setFormTipo(t)} aria-label={`Editar ${t.nome}`}>Editar</button></td>
            </tr>))}</tbody>
        </table></div>
        : <Vazio variante="first" titulo="Nenhum tipo de licença cadastrado" desc="Sem tipo não dá para pedir licença — comece por Férias (30 dias/ano) e Licença médica." acao={<button className="os-btn primary" disabled={A.demo} onClick={() => setFormTipo({})}>Cadastrar o primeiro tipo</button>}/>}
      </>}

      <Bulk n={marcadas.length} rotulo="licenças selecionadas" onFechar={() => setMarcadas([])} acoes={[
        { label:"Aprovar", onClick:() => mudar(marcadas, "approved") },
        { label:"Cancelar licenças", tone:"danger", onClick:() => setCancelar(marcadas) },
      ]}/>

      {cancelar && <Confirmar titulo={H.plural(cancelar.length, "Cancelar esta licença?", "Cancelar {n} licenças?")}
        sub={lic.filter((l) => cancelar.includes(l.id)).map((l) => `${l.ref} · ${H.emp(l.emp).nome}`).join(", ")}
        rotulo={H.plural(cancelar.length, "Cancelar licença", "Cancelar licenças")} onConfirmar={() => mudar(cancelar, "cancelled")} onClose={() => setCancelar(null)}>
        <p className="hrm-achado-d">{H.plural(cancelar.length, "O colaborador recebe a notificação da mudança.", "Cada colaborador recebe a notificação da mudança.")} A licença cancelada continua no histórico.</p>
      </Confirmar>}
      {form && <F.FormLicenca onClose={() => setForm(false)} onSalvar={criar}/>}
      {formTipo && <F.FormTipo item={formTipo.id ? formTipo : null} onClose={() => setFormTipo(null)} onSalvar={salvarTipo}/>}

      {sel && (() => { const e = H.emp(sel.emp); const t = H.TIPOS.find((x) => x.id === sel.tipo) || {}; return (
        <Drawer title={`${sel.ref} · ${tipoNome(sel.tipo)}`} sub={`${e.nome} · ${H.dt(sel.ini)} – ${H.dt(sel.fim)} (${H.dias(sel.ini, sel.fim)} dias)`} onClose={() => setSel(null)}
          footer={sel.status === "pending" && A.pode("aprovar")
            ? <><button className="os-btn ghost" onClick={() => setCancelar([sel.id])}>Cancelar licença</button><button className="os-btn primary" onClick={() => mudar([sel.id], "approved")}>Aprovar</button></>
            : <button className="os-btn ghost" onClick={() => setSel(null)}>Fechar</button>}>
          <Sec title="Pedido">
            {/* Motivo pode trazer dado de saúde (LGPD art. 11): só o próprio colaborador e quem aprova o leem. */}
            <KV pairs={[["Colaborador", `${e.nome} — ${e.cargo}`], ["Setor", e.setor], ["Situação", H.ST_LIC[sel.status].l],
              ["Motivo", sel.emp === A.eu || A.pode("aprovar") ? sel.motivo : "Restrito — visível ao colaborador e a quem aprova"],
              ["Observação do RH", sel.emp === A.eu || A.pode("aprovar") ? (sel.nota || "—") : "Restrito"]]}/>
          </Sec>
          <Sec title="Saldo do tipo">
            <div className="hrm-list">
              <Row t="Limite do tipo" v={t.max ? `${t.max} dias ${t.intervalo === "year" ? "por ano" : "por mês"}` : "sem limite"}/>
              <Row t="Consumido" v={`${t.usadas} dias`}/>
              <Row t="Este pedido" v={`${H.dias(sel.ini, sel.fim)} dias`}/>
            </div>
          </Sec>
          <Sec title="Conflitos no período">
            {(() => {
              const fer = H.FER.filter((f) => f.ini <= sel.fim && f.fim >= sel.ini);
              return (
                <div className="hrm-list">
                  <Row t="Feriados dentro do período" s={fer.length ? fer.map((f) => f.nome).join(", ") : "nenhum"} v={fer.length}/>
                </div>);
            })()}
          </Sec>
          <Sec title="Histórico">
            <div className="hrm-list">
              <Row t="Pedido criado" s={`${e.nome} · referência com prefixo ${H.CFG.leave_ref_no_prefix}`} v={H.dt(sel.ini)}/>
              {sel.status !== "pending" && <Row t={`Situação alterada para ${H.ST_LIC[sel.status].l.toLowerCase()}`} s="registrado no log de atividade (spatie/activitylog)" v="—"/>}
            </div>
          </Sec>
        </Drawer>); })()}

      <Aviso msg={aviso} tone="ok"/>
    </>
  );
}

// ═══════════════════════ FERIADOS ═══════════════════════
function Feriados() {
  const A = useAmbiente();
  const [fer, setFer] = usePersist("fer", A.dados.fer);
  const [fLocal, setFLocal] = useState("all");
  const [fDe, setFDe] = useState("");
  const [fAte, setFAte] = useState("");
  const [ordem, setOrdem] = useState({ col:"ini", dir:"desc" });
  const filtrando = fLocal !== "all" || !!fDe || !!fAte;
  const limpar = () => { setFLocal("all"); setFDe(""); setFAte(""); };
  const [form, setForm] = useState(null);
  const [aviso, setAviso] = useAviso();
  const carregando = useCarga();

  const rows = fer.filter((f) => fLocal === "all" || (fLocal === "todas" ? !f.local : f.local === fLocal))
    .filter((f) => (!fDe || f.fim >= fDe) && (!fAte || f.ini <= fAte))
    .slice().sort((a, b) => {
      const s = ordem.dir === "asc" ? 1 : -1;
      if (ordem.col === "nome") return a.nome.localeCompare(b.nome, "pt-BR") * s;
      if (ordem.col === "dias") return (H.dias(a.ini, a.fim) - H.dias(b.ini, b.fim)) * s;
      return a.ini.localeCompare(b.ini) * s;
    });
  const ord = (col) => setOrdem((o) => o.col === col ? { col, dir:o.dir === "asc" ? "desc" : "asc" } : { col, dir:"asc" });
  const marca = (col) => ordem.col === col ? (ordem.dir === "asc" ? " ↑" : " ↓") : "";
  const maior = fer.reduce((m, f) => !m || H.dias(f.ini, f.fim) > H.dias(m.ini, m.fim) ? f : m, null);
  const totalDias = rows.reduce((s, f) => s + H.dias(f.ini, f.fim), 0);
  const pg = usePagina(rows, 10);
  const podeGerir = A.pode("gerir_feriado") && !A.demo;

  const salvar = (item) => {
    setFer((fs) => item.id && fs.some((f) => f.id === item.id) ? fs.map((f) => f.id === item.id ? item : f) : [...fs, { ...item, id:Math.max(0, ...fs.map((f) => f.id)) + 1 }]);
    setForm(null);
    setAviso(`Feriado “${item.nome}” salvo.`);
  };
  const [apagar, setApagar] = useState(null);
  const excluir = (f) => {
    setFer((fs) => fs.filter((x) => x.id !== f.id));
    setAviso(`Feriado “${f.nome}” excluído.`);
  };

  return (
    <>
      <Kpis items={[
        { l:"Feriados no ano", v:fer.length, sub:`${totalDias} dias no filtro`, tone:"info" },
        { l:"Só de uma localidade", v:fer.filter((f) => f.local).length, sub:"as outras operam normal" },
        { l:"Maior parada", v:maior ? H.plural(H.dias(maior.ini, maior.fim), "1 dia", "{n} dias") : "—", sub:maior ? maior.nome : "nenhum feriado" },
      ]}/>
      <div className="hrm-toolbar">
        <select className="hrm-sel" value={fLocal} onChange={(e) => setFLocal(e.target.value)} aria-label="Filtrar por localidade">
          <option value="all">Todas as localidades</option>
          <option value="todas">Vale para o negócio inteiro</option>
          <option value="Matriz">Matriz</option>
          <option value="Filial Norte">Filial Norte</option>
        </select>
        <input className="hrm-sel" type="date" value={fDe} max={fAte || undefined} onChange={(e) => setFDe(e.target.value)} aria-label="De" title="De"/>
        <input className="hrm-sel" type="date" value={fAte} min={fDe || undefined} onChange={(e) => setFAte(e.target.value)} aria-label="Até" title="Até"/>
        {filtrando && <button className="os-btn ghost" onClick={limpar}>Limpar</button>}
        <span className="usr-count">{rows.length} feriados</span>
        <span className="hrm-spacer"></span>
        {podeGerir && <button className="os-btn primary" onClick={() => setForm({})}>Novo feriado</button>}
      </div>
      {carregando ? <Skel n={6}/> : rows.length ? <><div className="os-table-wrap"><table className="os-table">
        <thead><tr>
          <th scope="col"><button className="mod-sort" onClick={() => ord("nome")}>Feriado{marca("nome")}</button></th>
          <th scope="col"><button className="mod-sort" onClick={() => ord("ini")}>Início{marca("ini")}</button></th>
          <th scope="col">Fim</th>
          <th scope="col" className="hrm-num"><button className="mod-sort" onClick={() => ord("dias")}>Dias{marca("dias")}</button></th>
          <th scope="col">Localidade</th><th scope="col">Nota</th>{podeGerir && <th scope="col"><span className="sr-only">Ações</span></th>}
        </tr></thead>
        <tbody>{pg.fatia.map((f) => (
          <tr key={f.id}>
            <td className="hrm-name">{f.nome}</td>
            <td className="hrm-mono">{H.dt(f.ini)}</td>
            <td className="hrm-mono">{H.dt(f.fim)}</td>
            <td className="hrm-num">{H.dias(f.ini, f.fim)}</td>
            <td>{f.local ? <Badge tone="accent">{f.local}</Badge> : <span className="hrm-meta">negócio inteiro</span>}</td>
            <td><span className="hrm-meta hrm-clamp">{f.nota || "—"}</span></td>
            {podeGerir && <td style={{ textAlign:"right" }}>
              <span className="hrm-acoes">
                <button className="os-btn ghost" onClick={() => setForm(f)} aria-label={`Editar ${f.nome}`}>Editar</button>
                <button className="os-btn ghost" onClick={() => setApagar(f)} aria-label={`Excluir ${f.nome}`}>Excluir</button>
              </span>
            </td>}
          </tr>))}</tbody>
      </table></div>
      <Paginacao pagina={pg.pagina} paginas={pg.paginas} onMudar={pg.setPagina} total={pg.total} porPagina={pg.porPagina}/></>
      : A.primeira
        ? <Vazio variante="first" titulo="Nenhum feriado cadastrado" desc="Feriado sem localidade vale para o negócio inteiro; com localidade, só a unidade escolhida para. O cadastro é do RH; o Ponto passa a considerar esta lista na apuração (integração em andamento)." acao={podeGerir ? <button className="os-btn primary" onClick={() => setForm({})}>Cadastrar o primeiro</button> : null}/>
        : <Vazio variante="filtered" titulo="Nenhum feriado nesse filtro" desc="Feriado sem localidade vale para o negócio inteiro." acao={<button className="os-btn ghost" onClick={limpar}>Limpar filtros</button>}/>}
      <p className="hrm-card-sub" style={{ marginTop:10 }}>Criar, editar e excluir é <b>só do administrador</b> — os demais veem a lista filtrada pelas localidades a que têm acesso.</p>
      {apagar && <Confirmar titulo="Excluir feriado?" sub={apagar.nome} rotulo="Excluir" onConfirmar={() => excluir(apagar)} onClose={() => setApagar(null)}>
        <p className="hrm-achado-d">O Ponto deixa de considerar este feriado na apuração (integração em andamento); marcações já lançadas não mudam. Não dá para desfazer.</p>
      </Confirmar>}
      {form && <F.FormFeriado item={form.id ? form : null} onClose={() => setForm(null)} onSalvar={salvar}/>}
      <Aviso msg={aviso} tone="ok"/>
    </>
  );
}

// ═══════════════════════ DEPARTAMENTOS · CARGOS ═══════════════════════
// Taxonomia do core (TaxonomyController?type=hrm_department | hrm_designation), como no nav_hrm do main.
// Lista inicial = os setores/cargos que os colaboradores já usam; nada inventado além disso.
function Taxonomia({ tipo }) {
  const A = useAmbiente();
  const dep = tipo === "departamento";
  const campo = dep ? "setor" : "cargo";
  const rot = dep ? { um:"departamento", uns:"departamentos", Um:"Departamento" } : { um:"cargo", uns:"cargos", Um:"Cargo" };
  const podeGerir = A.pode(dep ? "gerir_departamento" : "gerir_cargo") && !A.demo;
  const base = [...new Set(A.dados.emp.map((e) => e[campo]))].map((nome, i) => ({ id:i + 1, nome, desc:"" }));
  const [itens, setItens] = usePersist(dep ? "deptos" : "cargos", base);
  const [novo, setNovo] = useState("");
  const [edit, setEdit] = useState(null);
  const [aviso, setAviso] = useAviso();
  const carregando = useCarga();
  const pg = usePagina(itens, 10);
  const uso = (nome) => A.dados.emp.filter((e) => e[campo] === nome).length;
  const existe = (nome, id) => itens.some((x) => x.id !== id && x.nome.toLowerCase() === nome.toLowerCase());
  const adicionar = (e) => {
    e.preventDefault();
    const nome = novo.trim();
    if (!nome || existe(nome)) { setAviso(nome ? `Já existe um ${rot.um} “${nome}”.` : `Dê um nome ao ${rot.um}.`); return; }
    setItens((xs) => [...xs, { id:Math.max(0, ...xs.map((x) => x.id)) + 1, nome, desc:"" }]);
    setNovo(""); setAviso(`${rot.Um} “${nome}” criado.`);
  };
  const salvar = (e) => {
    e.preventDefault();
    const nome = edit.nome.trim();
    if (!nome || existe(nome, edit.id)) { setAviso(nome ? `Já existe um ${rot.um} “${nome}”.` : "O nome não pode ficar vazio."); return; }
    setItens((xs) => xs.map((x) => x.id === edit.id ? { ...edit, nome } : x));
    setEdit(null); setAviso(`${rot.Um} “${nome}” salvo.`);
  };
  const [apagar, setApagar] = useState(null);
  const excluir = (x) => {
    setItens((xs) => xs.filter((y) => y.id !== x.id)); setAviso(`${rot.Um} “${x.nome}” excluído.`);
  };
  return (
    <>
      <form className="hrm-toolbar" onSubmit={adicionar}>
        <input className="hrm-sel" value={novo} onChange={(e) => setNovo(e.target.value)} placeholder={`Nome do novo ${rot.um}`} aria-label={`Nome do novo ${rot.um}`} disabled={!podeGerir}/>
        <button className="os-btn primary" type="submit" disabled={!podeGerir} title={podeGerir ? null : `Só o administrador cadastra ${rot.um}`}>Adicionar</button>
        <span className="hrm-spacer"></span>
        <span className="usr-count">{itens.length} {rot.uns}</span>
      </form>
      {carregando ? <Skel n={5}/> : itens.length ? <><div className="os-table-wrap"><table className="os-table">
        <thead><tr><th scope="col">{rot.Um}</th><th scope="col">Descrição</th><th scope="col" className="hrm-num">Colaboradores</th><th scope="col"><span className="sr-only">Ações</span></th></tr></thead>
        <tbody>{pg.fatia.map((x) => { const n = uso(x.nome); return (
          <tr key={x.id}>
            <td className="hrm-name">{edit && edit.id === x.id
              ? <form onSubmit={salvar} style={{ display:"flex", gap:6 }}>
                  <input className="hrm-sel" autoFocus value={edit.nome} onChange={(e) => setEdit({ ...edit, nome:e.target.value })} aria-label={`Novo nome do ${rot.um}`}/>
                  <button className="os-btn primary" type="submit">Salvar</button>
                  <button className="os-btn ghost" type="button" onClick={() => setEdit(null)}>Cancelar</button>
                </form>
              : x.nome}</td>
            <td><span className="hrm-meta">{x.desc || "—"}</span></td>
            <td className="hrm-num">{n}</td>
            <td style={{ textAlign:"right" }}>
              <span className="hrm-acoes">
                <button className="os-btn ghost" disabled={!podeGerir} onClick={() => setEdit(x)} aria-label={`Editar ${x.nome}`}>Editar</button>
                <button className="os-btn ghost" disabled={!podeGerir || n > 0} title={n > 0 ? `${n} colaborador${n === 1 ? "" : "es"} usa${n === 1 ? "" : "m"} este ${rot.um} — troque antes de excluir` : null} onClick={() => setApagar(x)} aria-label={`Excluir ${x.nome}`}>Excluir</button>
              </span>
            </td>
          </tr>); })}</tbody>
      </table></div>
      <Paginacao pagina={pg.pagina} paginas={pg.paginas} onMudar={pg.setPagina} total={pg.total} porPagina={pg.porPagina}/></>
      : <Vazio variante="first" titulo={`Nenhum ${rot.um} cadastrado`} desc={dep ? "Departamento agrupa colaboradores por área — Comercial, Produção, Financeiro." : "Cargo é a função do colaborador — aparece no contracheque e nos relatórios."}/>}
      <p className="hrm-card-sub" style={{ marginTop:10 }}>{rot.Um} em uso não se exclui — mude os colaboradores antes.</p>
      {apagar && <Confirmar titulo={`Excluir ${rot.um}?`} sub={apagar.nome} rotulo="Excluir" onConfirmar={() => excluir(apagar)} onClose={() => setApagar(null)}>
        <p className="hrm-achado-d">Nenhum colaborador usa este {rot.um}. Não dá para desfazer.</p>
      </Confirmar>}
      <Aviso msg={aviso} tone="ok"/>
    </>
  );
}

// ═══════════════════════ SHELL ═══════════════════════
function HrmPage({ view = "hrm" }) {
  const [papel, setPapel] = usePersist("papel", "admin");
  const [estado, setEstado] = usePersist("estado", "normal");
  const [lic, setLic] = usePersist("lic", H.LIC);
  const trocar = (setter) => (e) => { limparDados(); setter(e.target.value); };
  const go = (id) => window.__go && window.__go(id);
  const cur = TABS.find((t) => t.id === view) || TABS[0];

  const primeira = estado === "primeira";
  const demo = estado === "demo";
  const licAmb = primeira ? [] : lic;
  const ambiente = {
    papel, estado, eu:"e-1", demo, primeira,
    pode:(acao) => H.PAPEIS[papel].pode.includes(acao),
    din:(v) => demo ? "R$ ••••" : H.brl(v),
    dados:{
      lic:licAmb,
      emp:primeira ? [] : H.EMP,
      fer:primeira ? [] : H.FER,
      lotes:primeira ? [] : H.LOTES,
      folha:primeira ? [] : H.FOLHA,
      tipos:primeira ? [] : H.TIPOS,
      gd:primeira ? [] : H.GD,
      metas:primeira ? {} : H.METAS,
    },
  };
  const pend = (ambiente.pode("ver_todos") ? licAmb : licAmb.filter((l) => l.emp === "e-1")).filter((l) => l.status === "pending").length;

  const rascunho = ambiente.dados.lotes.find((l) => l.status === "draft");
  const body = estado === "erro" ? <ErroCarga oque={cur.label.toLowerCase()} onTentar={() => setEstado("normal")}/> :
    view === "hrm-licencas" ? <Licencas lic={licAmb} setLic={setLic} /> :
    // Dono por papel (proposta [CC] 2026-09-29, aguarda [W]): jornada/escala = Ponto (ponto_escalas é a FK real do
    // escala_atual_id). Link antigo de Turnos cai aqui e aponta pras Escalas do Ponto, como o 301 da presença.
    view === "hrm-turnos" ? <Vazio variante="done" titulo="Escalas agora ficam no Ponto" desc="O horário de trabalho de cada colaborador é definido nas escalas do Ponto, dono único da jornada." acao={<button className="os-btn primary" onClick={() => go("pt-escalas")}>Abrir escalas do Ponto</button>}/> :
    view === "hrm-folha" ? <X.Folha /> :
    view === "hrm-feriados" ? <Feriados /> :
    view === "hrm-metas" ? <X.Metas /> :
    view === "hrm-config" ? <X.Config /> :
    view === "hrm-departamentos" ? <Taxonomia tipo="departamento" /> :
    view === "hrm-cargos" ? <Taxonomia tipo="cargo" /> :
    <Painel lic={licAmb} />;

  return (
    <Ambiente valor={ambiente}>
    <div className="os-page hrm-page" data-screen-label={`HRM · ${cur.label}`}>
      <window.OiPageHead titulo={"HRM"} sub={<>{H.plural(ambiente.dados.emp.length, "1 colaborador", "{n} colaboradores")} · {H.plural(pend, "1 licença a aprovar", "{n} licenças a aprovar")}{rascunho ? ` · folha gerencial ${rascunho.mes} em rascunho` : ""}</>} acoes={<><span className="hrm-sim" title="Afordância de protótipo — não vai pro F3">
            <select className="hrm-sel" value={papel} onChange={trocar(setPapel)} aria-label="Papel simulado">
              {Object.entries(H.PAPEIS).map(([k, v]) => <option key={k} value={k}>{v.l}</option>)}
            </select>
            <select className="hrm-sel" value={estado} onChange={trocar(setEstado)} aria-label="Estado da tela">
              {Object.entries(H.ESTADOS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
          </span>
          <span className="hrm-scope">Essentials · /hrm</span>
          <button className="os-btn ghost" onClick={() => go("ponto")}>Ponto</button></>} />

      <window.CliTabs className="hrm-tabs" ariaLabel="Telas de RH" active={view} onChange={go}
        tabs={TABS.map((t) => ({ key: t.id, label: t.label, n: t.n ? t.n({ pend, dados: ambiente.dados }) : null }))} />

      {(demo || papel !== "admin") && (
        <div className="hrm-note-ds">
          <Nota tone={demo ? "warn" : "info"} title={demo ? "Modo demonstração" : `Visão de ${H.PAPEIS[papel].l.toLowerCase()}`}>
            {demo
              ? <>Ambiente de demonstração (<code>APP_ENV=demo</code>): criar, importar e excluir ficam indisponíveis, o atalho <kbd>n</kbd> desliga e valor de salário não aparece.</>
              : <>Permissões simuladas: <code>{H.PAPEIS[papel].d}</code>. O que este papel não pode fazer aparece bloqueado <b>com motivo</b>, nunca escondido sem explicação.</>}
          </Nota>
        </div>)}

      <div className="hrm-body" key={papel + estado}>{body}</div>
    </div>
    </Ambiente>
  );
}

window.HrmPage = HrmPage;
})();
