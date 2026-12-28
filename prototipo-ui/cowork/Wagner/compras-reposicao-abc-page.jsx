// compras-reposicao-abc-page.jsx — Reposição e curva ABC (rota cmp-reposicao).
// Era um HTML solto do protótipo de 27/10/2026 (PR #10006), com tokens e botões próprios numa shadow
// root. Agora é página React com os componentes do DS: PageHeader, Input, Segmented, KpiCard,
// DataTable, Checkbox e Button; o período usa o CmpSelect do módulo (lista no DropdownMenu do DS).
// Mesmos dados de EXEMPLO e a mesma conta.
// Protótipo US-ESTOQUE-003 (curva ABC + sugestão de reposição pelo giro).
// Cálculo real: Modules/Compras/Services/CurvaAbcReposicao.php (PR #9983).
(() => {
const { useState, useMemo } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const brl = (v) => v.toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
const n = (v, d = 0) => v.toLocaleString("pt-BR", { minimumFractionDigits: d, maximumFractionDigits: d });

const ITENS = [
  { p: "Lona fosca 440 g/m²", sku: "LON-440", fat: 18400, cF: "A", mar: 6900, cM: "A", vend: 920, un: "m²", dia: 10.22, est: 140, cam: 0, prazo: 7, r: [1.2, 0.85] },
  { p: "Vinil adesivo branco brilho", sku: "VIN-BR", fat: 9800, cF: "A", mar: 4100, cM: "A", vend: 700, un: "m²", dia: 7.78, est: 300, cam: 100, prazo: 10, r: [0.9, 1.05] },
  { p: "Banner pronto 90 × 120", sku: "BAN-9012", fat: 6250, cF: "A", mar: 1250, cM: "B", vend: 125, un: "un", dia: 1.39, est: 12, cam: 0, prazo: 5, r: [1.5, 0.8] },
  { p: "Placa PS 2 mm", sku: "PS-2", fat: 3700, cF: "A", mar: 1480, cM: "A", vend: 74, un: "chapa", dia: 0.82, est: 6, cam: 10, prazo: 15, r: [1, 1] },
  { p: "Tinta solvente ciano 1 L", sku: "TIN-C1", fat: 4100, cF: "A", mar: null, cM: "C", vend: 41, un: "L", dia: 0.46, est: 3, cam: 0, prazo: 20, r: [1.1, 0.95] },
  { p: "Ilhós latão 10 mm (cento)", sku: "ILH-10", fat: 3150, cF: "B", mar: 1890, cM: "A", vend: 315, un: "cento", dia: 3.5, est: 400, cam: 0, prazo: 3, r: [0.8, 1.1] },
  { p: "Bastão de madeira 1 m", sku: "BST-1", fat: 1520, cF: "B", mar: 610, cM: "B", vend: 190, un: "un", dia: 2.11, est: 20, cam: 0, prazo: null, r: [1.3, 0.9] },
  { p: "Fita dupla face 19 mm", sku: "FIT-19", fat: 860, cF: "C", mar: 300, cM: "C", vend: 86, un: "rolo", dia: 0.96, est: 60, cam: 0, prazo: 7, r: [1, 1] },
  { p: "Cordão de nylon 3 mm", sku: "COR-3", fat: 450, cF: "C", mar: -40, cM: "C", vend: 45, un: "rolo", dia: 0.5, est: 25, cam: 0, prazo: 7, r: [0.6, 1.2] },
];
// Os números acima são dos últimos 90 dias. `r` é o ritmo de venda por dia nos últimos 30 e 180 dias,
// em relação aos 90 (1,2 = vendeu 20% mais por dia). Trocar o período muda o ritmo e, com ele, a sugestão.
const fator = (i, periodo) => (periodo === 30 ? i.r[0] : periodo === 180 ? i.r[1] : 1);
// Comprar = por dia × (prazo + dias a cobrir) − estoque − a caminho, arredondado para cima (sem prazo conta 0).
const sugestao = (i, cobrir) => Math.max(0, Math.ceil(i.dia * ((i.prazo || 0) + cobrir) - i.est - i.cam - 1e-9));

const ESTILO = `
.cmp-abc{padding:0 20px 24px;display:grid;gap:14px;overflow:auto;height:100%;align-content:start;grid-auto-rows:max-content;grid-template-columns:minmax(0,1fr)}
.cmp-abc .filtros{display:flex;flex-wrap:wrap;gap:12px 16px;align-items:start}
.cmp-abc .filtros > div{min-width:150px}
.cmp-abc .rotulo{display:block;font-size:10.5px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:var(--text-mute);margin-bottom:4px}
.cmp-abc .resumo{display:grid;grid-template-columns:repeat(3,minmax(150px,1fr)) minmax(260px,2fr);gap:10px}
.cmp-abc .pareto{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-md,8px);padding:12px 14px;display:grid;gap:6px;align-content:center}
.cmp-abc .barra{display:flex;height:10px;border-radius:5px;overflow:hidden;background:var(--bg-2)}
.cmp-abc .barra i{display:block;height:100%}
.cmp-abc .cA{background:var(--accent)} .cmp-abc .cB{background:color-mix(in oklch,var(--accent) 45%,var(--surface))} .cmp-abc .cC{background:var(--border)}
.cmp-abc .leg{display:flex;flex-wrap:wrap;gap:4px 12px;color:var(--text-mute);font-size:11.5px}
.cmp-abc .barra-acoes{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
.cmp-abc .painel{border:1px solid var(--border);border-radius:var(--radius-md,8px);overflow-x:auto;min-width:0}
.cmp-abc .curva{display:inline-grid;place-items:center;width:22px;height:20px;border-radius:4px;font-weight:600;font-size:11.5px}
.cmp-abc .curva.A{background:var(--accent);color:var(--accent-fg)}
.cmp-abc .curva.B{background:var(--accent-soft);color:var(--accent)}
.cmp-abc .curva.C{background:var(--bg-2);color:var(--text-dim)}
.cmp-abc .sug{font-weight:600;color:var(--color-warning-fg)}
.cmp-abc .mute{color:var(--text-mute)}
.cmp-abc .neg{color:var(--color-destructive-fg)}
.cmp-abc .comprar{display:inline-flex;align-items:center;gap:8px;justify-content:flex-end}
/* O input do Checkbox do DS é absolute: sem ancestral posicionado ele escapa da rolagem da tabela e alarga a página. */
.cmp-abc label{position:relative}
.cmp-abc .rodape{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;padding:10px 14px;color:var(--text-mute);font-size:12px;border-top:1px solid var(--border)}
.cmp-abc .nota{color:var(--text-mute);font-size:12px;line-height:1.5;max-width:90ch;margin:0}
@media (max-width:900px){.cmp-abc .resumo{grid-template-columns:1fr 1fr}}
`;

function ComprasReposicaoAbcPage() {
  const { PageHeader, Input, Segmented, KpiCard, DataTable, Checkbox, Button } = DS();
  const CmpSelect = window.CmpSelect;
  const ic = (nome) => window.I && window.I[nome] ? React.createElement(window.I[nome], { size: 18 }) : undefined;
  const [periodo, setPeriodo] = useState("90");
  const [cobrir, setCobrir] = useState("30");
  const [por, setPor] = useState("fat");
  const [filtro, setFiltro] = useState("todos");
  const [sel, setSel] = useState([]);
  const [aviso, setAviso] = useState("");
  const porMargem = por === "mar";
  const dias = Math.max(0, Number(cobrir) || 0);
  const p = Number(periodo);
  const itens = useMemo(() => ITENS.map((i) => {
    const dia = i.dia * fator(i, p);
    const vend = Math.round(dia * p);
    const k = vend / i.vend;
    const it = { ...i, dia, vend, fat: Math.round(i.fat * k), mar: i.mar === null ? null : Math.round(i.mar * k) };
    return { ...it, sug: sugestao(it, dias) };
  }), [dias, p]);
  const total = itens.reduce((t, i) => t + i.fat, 0);
  const peso = ["A", "B", "C"].map((c) => {
    const doGrupo = itens.filter((i) => i.cF === c);
    return { c, pct: (doGrupo.reduce((t, i) => t + i.fat, 0) / total) * 100, qtd: doGrupo.length };
  });
  const REPOR = itens.filter((i) => i.sug > 0);
  const curva = (i) => (porMargem ? i.cM : i.cF);

  const lista = useMemo(() => {
    let l = [...itens].sort((a, b) => (porMargem ? (b.mar ?? -1e9) - (a.mar ?? -1e9) : b.fat - a.fat));
    if (filtro === "repor") l = l.filter((i) => i.sug > 0);
    else if (filtro !== "todos") l = l.filter((i) => curva(i) === filtro);
    return l;
  }, [itens, porMargem, filtro]);

  const marca = (sku, on) => { setSel((s) => (on ? [...s, sku] : s.filter((x) => x !== sku))); setAviso(""); };
  const todosMarcados = REPOR.length > 0 && REPOR.every((i) => sel.includes(i.sku));
  const levar = () => {
    setAviso(`${sel.length} ${sel.length === 1 ? "item levado" : "itens levados"} para a requisição de compra. No protótipo a requisição não muda.`);
    setSel([]);
  };

  const colunas = [
    { key: "prod", label: "Produto" },
    { key: "curva", label: "Curva" },
    { key: "fat", label: "Faturamento", align: "right", mono: true, sortable: true, sortValue: (r) => r.i.fat },
    { key: "mar", label: "Margem", align: "right", mono: true, sortable: true, sortValue: (r) => r.i.mar ?? -1e9 },
    { key: "vend", label: "Vendido", align: "right", mono: true },
    { key: "dia", label: "Por dia", align: "right", mono: true },
    { key: "est", label: "Estoque", align: "right", mono: true },
    { key: "cam", label: "A caminho", align: "right", mono: true },
    { key: "prazo", label: "Prazo fornecedor", align: "right", mono: true },
    { key: "dura", label: "Dura", align: "right", mono: true },
    { key: "comprar", label: "Comprar", align: "right" },
  ];
  const linhas = lista.map((i) => ({
    id: i.sku, i,
    state: sel.includes(i.sku) ? "selected" : undefined,
    cells: {
      prod: { primary: i.p, sub: i.sku },
      curva: <span className={"curva " + curva(i)}>{curva(i)}</span>,
      fat: brl(i.fat),
      mar: i.mar === null ? <span className="mute" title="Venda sem lote amarrado">sem lote</span> : <span className={i.mar < 0 ? "neg" : ""}>{brl(i.mar)}</span>,
      vend: n(i.vend) + " " + i.un,
      dia: n(i.dia, 2),
      est: n(i.est),
      cam: i.cam ? n(i.cam) : <span className="mute">—</span>,
      prazo: i.prazo === null ? <span className="mute" title="Sem prazo cadastrado: conta 0">sem prazo</span> : i.prazo + " d",
      dura: i.dia > 0 ? Math.round(i.est / i.dia) + " d" : "—",
      comprar: i.sug > 0
        ? <span className="comprar"><span className="sug">{n(i.sug)} {i.un}</span>
            <Checkbox checked={sel.includes(i.sku)} onChange={(on) => marca(i.sku, on)} ariaLabel={"Levar " + i.p + " para a requisição"} /></span>
        : <span className="mute">—</span>,
    },
  }));

  return (
    <div className="cmp-abc">
      <style>{ESTILO}</style>
      <PageHeader context="Estoque › Reposição e curva ABC" title="Reposição e curva ABC"
        subtitle="Quanto comprar para não faltar, pelo ritmo de venda."
        actions={<Button variant="primary" disabled={!sel.length} onClick={levar}>
          {sel.length ? `Levar ${sel.length} para a requisição de compra` : "Levar para a requisição de compra"}</Button>} />

      <div className="filtros">
        <div>{CmpSelect && <CmpSelect id="abc-periodo" label="Período de venda" value={periodo} onChange={setPeriodo}
          options={[{ value: "30", label: "Últimos 30 dias" }, { value: "90", label: "Últimos 90 dias" }, { value: "180", label: "Últimos 180 dias" }]} />}</div>
        <div style={{ width: 170 }}><Input label="Cobrir quantos dias" type="number" value={cobrir} onChange={(e) => setCobrir(e.target.value)} help="dias além do prazo" /></div>
        <div><span className="rotulo">Curva por</span>
          <Segmented ariaLabel="Curva por" value={por} onChange={setPor} options={[{ value: "fat", label: "Faturamento" }, { value: "mar", label: "Margem" }]} /></div>
      </div>

      <section className="resumo" aria-label="Resumo do período">
        {/* KpiCard variant="filter", como a lista de Compras: clicar filtra a lista abaixo. */}
        <KpiCard variant="filter" label="Faturamento no período" value={brl(total)} tone="primary" icon={ic("chart")}
          sub={"últimos " + p + " dias · todos os produtos"} selected={filtro === "todos"} onClick={() => setFiltro("todos")} />
        <KpiCard variant="filter" label="Itens curva A" value={itens.filter((i) => curva(i) === "A").length + " de " + itens.length} tone="violet" icon={ic("tag")}
          sub={porMargem ? "pela margem" : "pelo faturamento"} selected={filtro === "A"} onClick={() => setFiltro(filtro === "A" ? "todos" : "A")} />
        <KpiCard variant="filter" label="Para repor" value={REPOR.length + " itens"} tone="amber" icon={ic("inbox")}
          sub={"cobrindo " + dias + " dias além do prazo"} selected={filtro === "repor"} onClick={() => setFiltro(filtro === "repor" ? "todos" : "repor")} />
        <div className="pareto">
          <span className="rotulo" style={{ margin: 0 }}>Peso de cada curva no faturamento</span>
          <div className="barra" aria-hidden="true">{peso.map((g) => <i key={g.c} className={"c" + g.c} style={{ width: g.pct + "%" }} />)}</div>
          <div className="leg">{peso.map((g) => <span key={g.c}>{g.c} {n(g.pct, 1)}% · {g.qtd} itens</span>)}</div>
        </div>
      </section>

      <div className="barra-acoes">
        <Segmented ariaLabel="Filtrar lista" value={filtro} onChange={setFiltro}
          options={[{ value: "todos", label: "Todos" }, { value: "repor", label: "Para repor" }, { value: "A", label: "Curva A" }, { value: "B", label: "Curva B" }, { value: "C", label: "Curva C" }]} />
        <Checkbox checked={todosMarcados} indeterminate={sel.length > 0 && !todosMarcados} label={`Marcar os ${REPOR.length} para repor`}
          onChange={(on) => { setSel(on ? REPOR.map((i) => i.sku) : []); setAviso(""); }} />
      </div>
      {aviso && <p className="nota" role="status">{aviso}</p>}

      <section className="painel">
        <DataTable columns={colunas} rows={linhas} caption="Produtos vendidos no período" emptyLabel="Nenhum produto com esse filtro." />
        <div className="rodape"><span>{lista.length} de {ITENS.length} produtos vendidos no período</span>
          <span>Comprar = por dia × (prazo + {dias}) − estoque − a caminho, arredondado para cima.</span></div>
      </section>

      <p className="nota">Margem pelo custo do lote de cada venda, o mesmo do relatório de lucro. Quando a venda não tem lote amarrado, a margem do item fica sem valor e ele cai na curva C de margem. As OS e o estoque mínimo continuam na tela de requisições (MRP); esta lista olha só o ritmo de venda. Dados de exemplo.</p>
    </div>
  );
}

window.ComprasReposicaoAbcPage = ComprasReposicaoAbcPage;
})();
