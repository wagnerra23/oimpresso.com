// dash-legacy-page.jsx — Visão geral (`/dashboard-legacy` → Inertia Home/Index). O Blade saiu no charter v5 (2026-08-28).
// Fonte: resources/views/home/index.blade.php + home/partials/* + public/js/home.js + HomeController@indexLegacy.
// Arquétipo PT-05 · persona Wagner. Alinhado 2026-09-23 às decisões do charter v6: 8 abas, sem CSV, sem "Lançar pagamento" no drawer, sem link pro Blade.
// Decisões aplicadas: hero = Líquido · período default = mês corrente · 4 grades no topo, resto em abas.
(() => {
const { useState, useMemo } = React;
const NS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};

const brl = (n) => "R$ " + Number(n || 0).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
// métricas onde subir é ruim ficam sem o delta colorido do DS (a cor sai do sinal, não do sentido)
const sinal = (n) => (n >= 0 ? "+" : "") + n + "%";
const brlK = (n) => "R$ " + (n / 1000).toLocaleString("pt-BR", { maximumFractionDigits: 1 }) + "k";

// ── KPIs por período (getTotals) — NET = vendas − a receber − despesas ──
const TOTAIS = {
  hoje:   { total_sell: 14820, invoice_due: 3240, total_expense: 1180, total_purchase: 6420, purchase_due: 2100, total_sell_return: 380, total_purchase_return: 0 },
  semana: { total_sell: 78450, invoice_due: 19870, total_expense: 8240, total_purchase: 31200, purchase_due: 12480, total_sell_return: 1920, total_purchase_return: 640 },
  mes:    { total_sell: 312480, invoice_due: 68420, total_expense: 41870, total_purchase: 128340, purchase_due: 37600, total_sell_return: 7480, total_purchase_return: 2140 },
};
const kpiSet = (p) => { const t = TOTAIS[p] || TOTAIS.mes; return { ...t, net: t.total_sell - t.invoice_due - t.total_expense }; };

const SERIE_30 = [8.2,11.4,9.6,14.2,12.8,6.1,0,10.4,13.6,12.2,15.8,14.1,7.4,0,11.9,16.2,14.8,13.1,17.4,15.2,8.8,0,12.6,18.1,16.4,15.9,19.2,17.8,9.4,14.8];
const SERIE_FY = [186,204,241,228,262,254,289,276,312,298,334,312].map((v, i) => ({ label: ["jan","fev","mar","abr","mai","jun","jul","ago","set","out","nov","dez"][i], value: v }));

// ── Grades (8 abas — "Fluxo de caixa" saiu: sem fonte no Blade, decisão registrada no charter v4) ──
const COL_VENC_VENDA = [
  { key: "nf", label: "Nota", mono: true, sortable: true, width: 110 },
  { key: "cliente", label: "Cliente", sortable: true },
  { key: "venc", label: "Vencimento", mono: true, sortable: true, width: 120 },
  { key: "status", label: "Situação", width: 120 },
  { key: "devido", label: "Devido", align: "right", sortable: true, width: 130 },
];
const COL_VENC_COMPRA = [
  { key: "nf", label: "Referência", mono: true, sortable: true, width: 120 },
  { key: "fornecedor", label: "Fornecedor", sortable: true },
  { key: "venc", label: "Vencimento", mono: true, sortable: true, width: 120 },
  { key: "status", label: "Situação", width: 120 },
  { key: "devido", label: "Devido", align: "right", sortable: true, width: 130 },
];
const COL_ESTOQUE = [
  { key: "produto", label: "Produto", sortable: true },
  { key: "loja", label: "Loja", width: 140 },
  { key: "atual", label: "Estoque", align: "right", mono: true, sortable: true, width: 110 },
  { key: "minimo", label: "Mínimo", align: "right", mono: true, width: 100 },
];
const COL_VALIDADE = [
  { key: "produto", label: "Produto", sortable: true },
  { key: "lote", label: "Lote", mono: true, width: 110 },
  { key: "saldo", label: "Saldo", align: "right", mono: true, width: 100 },
  { key: "vence", label: "Vence em", mono: true, sortable: true, width: 130 },
];
const COL_PEDIDOS = [
  { key: "num", label: "Pedido", mono: true, sortable: true, width: 120 },
  { key: "cliente", label: "Cliente", sortable: true },
  { key: "data", label: "Data", mono: true, width: 110 },
  { key: "status", label: "Situação", width: 130 },
  { key: "total", label: "Total", align: "right", sortable: true, width: 130 },
];
const COL_OC = [
  { key: "num", label: "Ordem", mono: true, sortable: true, width: 120 },
  { key: "fornecedor", label: "Fornecedor", sortable: true },
  { key: "data", label: "Data", mono: true, width: 110 },
  { key: "status", label: "Situação", width: 130 },
  { key: "total", label: "Total", align: "right", sortable: true, width: 130 },
];
const COL_REQ = [
  { key: "num", label: "Requisição", mono: true, sortable: true, width: 120 },
  { key: "setor", label: "Setor solicitante", sortable: true },
  { key: "data", label: "Data", mono: true, width: 110 },
  { key: "status", label: "Situação", width: 130 },
  { key: "total", label: "Estimado", align: "right", sortable: true, width: 130 },
];
const COL_EXPEDICAO = [
  { key: "nf", label: "Nota", mono: true, width: 110 },
  { key: "cliente", label: "Cliente" },
  { key: "entrega", label: "Entrega", mono: true, width: 120 },
  { key: "status", label: "Situação", width: 140 },
];

const B = (kind, value) => { const S = NS().StatusBadge; return S ? React.createElement(S, { kind, value }) : value; };

const GRADES = {
  "venc-venda": { label: "Vencimentos de venda", count: 7, cols: COL_VENC_VENDA, perm: "sell.view",
    rows: () => [
      { id: "vv-1240", nf: "NF 1240", cliente: "Acme Comércio", venc: "19/08/2026", status: B("payment", "overdue"), devido: brl(12480), state: "urgent" },
      { id: "vv-1236", nf: "NF 1236", cliente: "Padaria Estrela", venc: "20/08/2026", status: B("payment", "partial"), devido: brl(3240) },
      { id: "vv-1231", nf: "NF 1231", cliente: "TechPro Sistemas", venc: "21/08/2026", status: B("payment", "pending"), devido: brl(8760) },
      { id: "vv-1229", nf: "NF 1229", cliente: "Mercado União", venc: "22/08/2026", status: B("payment", "pending"), devido: brl(2180) },
      { id: "vv-1224", nf: "NF 1224", cliente: "Posto BR Centro", venc: "23/08/2026", status: B("payment", "partial"), devido: brl(15900) },
      { id: "vv-1220", nf: "NF 1220", cliente: "Clínica Vida", venc: "24/08/2026", status: B("payment", "pending"), devido: brl(1340) },
      { id: "vv-1218", nf: "NF 1218", cliente: "Auto Center RS", venc: "25/08/2026", status: B("payment", "pending"), devido: brl(24520) },
    ] },
  "venc-compra": { label: "Vencimentos de compra", count: 5, cols: COL_VENC_COMPRA, perm: "purchase.view",
    rows: () => [
      { id: "vc-4521", nf: "NF-e 4521", fornecedor: "Lonas & Vinis Ltda", venc: "19/08/2026", status: B("payment", "overdue"), devido: brl(8420), state: "urgent" },
      { id: "vc-0998", nf: "NF-e 0998", fornecedor: "Tintas Coral", venc: "21/08/2026", status: B("payment", "pending"), devido: brl(3240) },
      { id: "vc-7711", nf: "NF-e 7711", fornecedor: "Papel & Cia Atacado", venc: "22/08/2026", status: B("payment", "pending"), devido: brl(1180) },
      { id: "vc-0234", nf: "NF-e 0234", fornecedor: "Lonas & Vinis Ltda", venc: "24/08/2026", status: B("payment", "partial"), devido: brl(4620) },
      { id: "vc-1102", nf: "NF-e 1102", fornecedor: "Importadora Têxtil RH", venc: "25/08/2026", status: B("payment", "pending"), devido: brl(12450) },
    ] },
  "estoque": { label: "Estoque mínimo", count: 12, cols: COL_ESTOQUE, perm: "stock_report.view",
    rows: () => [
      { id: "est-200", produto: "Lona 380gr brilho (PROD-200)", loja: "Matriz", atual: "18 m²", minimo: "120 m²", state: "urgent" },
      { id: "est-022", produto: "Vinil adesivo brilho (PROD-022)", loja: "Matriz", atual: "42 m²", minimo: "150 m²" },
      { id: "est-i022", produto: "Tinta solvente CMYK 5L (INS-022)", loja: "Matriz", atual: "1 un", minimo: "4 un", state: "urgent" },
      { id: "est-i014", produto: "Ilhós metálico nº 12 (INS-014)", loja: "Filial Norte", atual: "820 un", minimo: "2.000 un" },
      { id: "est-201", produto: "Lona blackout 440gr (PROD-201)", loja: "Matriz", atual: "26 m²", minimo: "80 m²" },
      { id: "est-118", produto: "Papel fotográfico 260g (PROD-118)", loja: "Filial Norte", atual: "9 fl", minimo: "50 fl" },
    ] },
  "validade": { label: "Lotes a vencer", count: 4, cols: COL_VALIDADE, perm: "stock_report.view",
    rows: () => [
      { id: "val-2851", produto: "Tinta solvente ciano", lote: "L2851", saldo: "2 un", vence: "27/08/2026", state: "urgent" },
      { id: "val-2790", produto: "Cola de contato 1L", lote: "L2790", saldo: "6 un", vence: "04/09/2026" },
      { id: "val-2744", produto: "Verniz UV brilho", lote: "L2744", saldo: "3 un", vence: "12/09/2026" },
      { id: "val-2712", produto: "Fita dupla-face 3M", lote: "L2712", saldo: "14 un", vence: "16/09/2026" },
    ] },
  "pedidos": { label: "Pedidos de venda", count: 6, cols: COL_PEDIDOS, perm: "so.view",
    rows: () => [
      { id: "pv-2291", num: "PV-2291", cliente: "Acme Comércio", data: "17/08", status: B("documento", "aprovado"), total: brl(18400) },
      { id: "pv-2290", num: "PV-2290", cliente: "TechPro Sistemas", data: "17/08", status: B("documento", "rascunho"), total: brl(6240) },
      { id: "pv-2288", num: "PV-2288", cliente: "Mercado União", data: "16/08", status: B("documento", "aprovado"), total: brl(3180) },
      { id: "pv-2284", num: "PV-2284", cliente: "Posto BR Centro", data: "15/08", status: B("documento", "pendente"), total: brl(22750) },
      { id: "pv-2281", num: "PV-2281", cliente: "Clínica Vida", data: "15/08", status: B("documento", "aprovado"), total: brl(1490) },
      { id: "pv-2279", num: "PV-2279", cliente: "Auto Center RS", data: "14/08", status: B("documento", "pendente"), total: brl(9860) },
    ] },
  "compras-abertas": { label: "Ordens de compra", count: 3, cols: COL_OC, perm: "purchase.view",
    rows: () => [
      { id: "oc-882", num: "OC-882", fornecedor: "Lonas & Vinis Ltda", data: "16/08", status: B("documento", "pendente"), total: brl(12450) },
      { id: "oc-879", num: "OC-879", fornecedor: "Tintas Coral", data: "14/08", status: B("documento", "aprovado"), total: brl(4820) },
      { id: "oc-874", num: "OC-874", fornecedor: "Papel & Cia Atacado", data: "12/08", status: B("documento", "rascunho"), total: brl(2310) },
    ] },
  "requisicoes": { label: "Requisições", count: 2, cols: COL_REQ, perm: "purchase.view",
    rows: () => [
      { id: "rq-114", num: "RQ-114", setor: "Produção — acabamento", data: "17/08", status: B("documento", "rascunho"), total: brl(1840) },
      { id: "rq-112", num: "RQ-112", setor: "Impressão — bobinas", data: "15/08", status: B("documento", "aprovado"), total: brl(7620) },
    ] },
  "expedicao": { label: "Expedições pendentes", count: 8, cols: COL_EXPEDICAO, perm: "access_shipping",
    rows: () => [
      { id: "exp-1240", nf: "NF 1240", cliente: "Acme Comércio", entrega: "19/08", status: B("os", "em_producao"), state: "urgent" },
      { id: "exp-1238", nf: "NF 1238", cliente: "Padaria Estrela", entrega: "19/08", status: B("os", "concluida") },
      { id: "exp-1236", nf: "NF 1236", cliente: "TechPro Sistemas", entrega: "20/08", status: B("os", "em_producao") },
      { id: "exp-1233", nf: "NF 1233", cliente: "Mercado União", entrega: "20/08", status: B("os", "concluida") },
      { id: "exp-1230", nf: "NF 1230", cliente: "Posto BR Centro", entrega: "21/08", status: B("os", "em_producao") },
    ] },
};

// Delta vs período anterior por preset (o Blade não tinha comparativo — entra como refino)
const DELTAS = { hoje: { net: -3, sell: 4, due: 9, exp: -2 }, semana: { net: 6, sell: 8, due: 5, exp: 3 }, mes: { net: 12, sell: 9, due: -4, exp: 6 } };

// Os números que vieram do Painel da Jana ([W] 2026-12-31). O terceiro campo é a largura da barra; os três últimos cartões só aparecem no plano Pro.
const ANALISES = [
  { titulo: "Vencido", meta: "agora", destaque: 12480, sub: "7 vendas", linhas: [["Até 30 dias", 5200, 42], ["31 a 90 dias", 4100, 33], ["91 dias a 1 ano", 3180, 25], ["Mais de 1 ano", 0, 0]] },
  { titulo: "Melhores clientes", meta: "mesmo período", linhas: [["Cliente A", 42100, 13], ["Cliente B", 31800, 10], ["Cliente C", 24600, 8], ["Cliente D", 19900, 6], ["Cliente E", 15200, 5]] },
  { titulo: "Formas de pagamento", meta: "mesmo período", porParte: true, linhas: [["PIX", 141000, 45], ["Cartão", 97000, 31], ["Boleto", 50000, 16], ["Dinheiro", 24480, 8]] },
  { titulo: "Pararam de comprar", meta: "há mais de 90 dias", linhas: [["Cliente F", 38200, null, "124 dias"], ["Cliente G", 21700, null, "98 dias"], ["Cliente H", 15400, null, "210 dias"]] },
];
const TICKET = 486;

const PENDENCIAS = [
  { aba: "venc-venda", texto: "1 título de venda vencido", kind: "payment", valor: "overdue" },
  { aba: "venc-compra", texto: "1 título de compra vencido", kind: "payment", valor: "overdue" },
  { aba: "estoque", texto: "2 produtos abaixo do mínimo", kind: "prioridade", valor: "urgente" },
  { aba: "validade", texto: "1 lote vence em 9 dias", kind: "sla", valor: "aging" },
  { aba: "expedicao", texto: "1 expedição atrasada", kind: "os", valor: "atrasada" },
];

const PAPEIS = {
  admin:     { label: "Administrador", perms: "all" },
  eliana:    { label: "Financeiro (Eliana)", perms: ["dashboard.data", "sell.view", "purchase.view", "account.access"] },
  larissa:   { label: "Balcão (Larissa)", perms: ["dashboard.data", "sell.view", "so.view"] },
  compras:   { label: "Responsável por compras", perms: ["purchase.view"] },
  deposito:  { label: "Depósito (Bruna)", perms: ["stock_report.view"], estoque: "deposito" },
  sem:       { label: "Sem dashboard.data", perms: [] },
};

const PANEL = { background: "var(--surface)", border: "1px solid var(--border)", borderRadius: "var(--radius-lg)", boxShadow: "0 1px 2px rgba(0,0,0,.04)", padding: 14 };
const H3 = { margin: 0, fontSize: "13.5px", fontWeight: 600 };
const META = { font: "10.5px/1 var(--font-mono)", color: "var(--text-mute)" };
// sr-only inline (lei do protocolo: zero CSS novo) — alternativa textual dos gráficos
const SR = { position: "absolute", width: 1, height: 1, padding: 0, margin: -1, overflow: "hidden", clip: "rect(0 0 0 0)", whiteSpace: "nowrap", border: 0 };
function SerieSR({ titulo, dados, fmt }) {
  if (!dados || !dados.length) return null;
  const total = dados.reduce((s, p) => s + p.value, 0);
  const pico = dados.reduce((m, p) => (p.value > m.value ? p : m), dados[0]);
  return (
    <table style={SR}>
      <caption>{titulo}: total de {fmt(total)} no período; maior valor em {pico.label}, {fmt(pico.value)}.</caption>
      <thead><tr><th scope="col">Período</th><th scope="col">Valor</th></tr></thead>
      <tbody>{dados.map((p) => <tr key={p.label}><th scope="row">{p.label}</th><td>{fmt(p.value)}</td></tr>)}</tbody>
    </table>
  );
}

// ── Painéis (ADR UI-0037) ── A Visão geral é a casa dos painéis: o geral da empresa e um por módulo,
// cada um em tela própria, escolhido no seletor "Painel". Cada painel exige a permissão do módulo:
// quem só tem a de compras cai direto no de Compras, sem seletor e sem ver os números da empresa.
// Módulo novo = uma linha aqui. `componente` é o painel que o módulo publica em window; `props` liga
// os cliques dele ao módulo (`abrirModulo`); `nota` diz o recorte, porque período e loja da tela não
// mudam os dados fixos do protótipo.
const abrirModulo = (rota, chave, pedido) => {
  window[chave] = pedido;
  window.dispatchEvent(new CustomEvent("pg:goto-route", { detail: rota }));
};
const abrirCompras = (pedido) => abrirModulo("compras", "__comprasPedido", pedido);
const PAINEIS = [
  { id: "geral", label: "Geral", perm: "dashboard.data" },
  { id: "compras", label: "Compras", perm: "purchase.view", nota: "mai/26 · todas as lojas", componente: "ComprasPainel",
    props: () => ({ onAbrir: (id) => abrirCompras({ abrir: id }),
      onFiltro: (x) => abrirCompras(x === "rascunhos" ? { estagio: "rascunho" } : { card: x }) }) },
  { id: "estoque", label: "Estoque", perm: "stock_report.view", nota: "mai/26 · locais que você acessa", componente: "EstoquePainel",
    props: (papel) => ({ papel: papel.estoque || "gestor", onIr: (ir) => abrirModulo("estoque", "__estoquePedido", ir) }) },
];
const CHAVE_PAINEL = "oimpresso.visao-geral.painel";
function PainelModulo({ painel, papel }) {
  // O módulo carrega depois desta tela: redesenha quando ele chega.
  const [, redesenhar] = useState(0);
  React.useEffect(() => {
    const h = () => redesenhar((n) => n + 1);
    document.addEventListener("oi:lazy-done", h);
    return () => document.removeEventListener("oi:lazy-done", h);
  }, []);
  const Painel = window[painel.componente];
  if (!Painel) return <div style={{ padding: 24, color: "var(--text-dim)" }}>Carregando o painel de {painel.label}…</div>;
  return (
    <div className="mp-body" style={{ overflow: "visible", padding: 0 }}>
      <Painel {...painel.props(papel)} />
    </div>
  );
}

function DashLegacyPage() {
  const DS = NS();
  const [papel, setPapel] = useState("admin");
  const [painel, setPainel] = useState(() => { try { return localStorage.getItem(CHAVE_PAINEL) || "geral"; } catch (e) { return "geral"; } });
  const trocarPainel = (id) => { setPainel(id); try { localStorage.setItem(CHAVE_PAINEL, id); } catch (e) {} };
  const [loja, setLoja] = useState("todas");
  const hoje = new Date(); hoje.setHours(0, 0, 0, 0);
  const [periodo, setPeriodo] = useState({ from: new Date(hoje.getTime() - 29 * 86400000), to: hoje, preset: "mes" });
  const [aba, setAba] = useState("venc-venda");
  const [detalhe, setDetalhe] = useState(null);
  const [falha, setFalha] = useState(false);

  if (!DS.KpiCard) return <div style={{ padding: 24, color: "var(--text-dim)" }}>Carregando o design system…</div>;
  const { KpiCard, Chart, DataTablePro, PageHeader, TabBar, Button, Select, Drawer, DrawerSection, EmptyState, Alert, PeriodBar, StatusBadge, Switch } = DS;

  const can = (p) => { const cfg = PAPEIS[papel]; return cfg.perms === "all" || cfg.perms.indexOf(p) >= 0; };
  const paineis = PAINEIS.filter((p) => can(p.perm));
  const ativo = paineis.find((p) => p.id === painel) || paineis[0] || {};
  const geral = ativo.id === "geral";
  // presets do DS (dia/semana/mes) mapeiam nas 3 faixas de TOTAIS; intervalo livre cai no conjunto do mês
  const preset = periodo.preset === "dia" ? "hoje" : periodo.preset === "semana" ? "semana" : "mes";
  const k = useMemo(() => kpiSet(preset), [preset]);
  const D = DELTAS[preset];
  const escala = loja === "todas" ? 1 : loja === "matriz" ? 0.72 : 0.28;
  const v = (n) => n * escala;

  const abas = Object.keys(GRADES).filter((id) => can(GRADES[id].perm));
  const abaAtiva = abas.indexOf(aba) >= 0 ? aba : abas[0];
  const grade = abaAtiva ? GRADES[abaAtiva] : null;

  const controles = (
    <span style={{ ...META, whiteSpace: "nowrap" }}>{PAPEIS[papel].label}</span>
  );

  return (
    <div className="dash-legacy" data-screen-label="Visão geral" style={{ flex: "1 1 auto", minHeight: 0, overflowY: "auto", padding: "0 14px 20px", color: "var(--text)", fontFamily: "var(--font-sans)" }}>
      <PageHeader
        title={ativo.componente ? "Painel de " + ativo.label : "Visão geral"}
        stats={geral ? [{ value: brlK(v(k.total_sell)), label: "vendas" }, { value: brlK(v(k.invoice_due)), label: "a receber", tone: "warn" }, { value: brlK(v(k.total_expense)), label: "despesas" }] : []}
        actions={controles} />

      <div style={{ display: "flex", alignItems: "center", gap: 6, margin: "10px 0 12px", flexWrap: "wrap" }}>
        {paineis.length > 1 && <div style={{ width: 150 }}>
          <Select label="Painel" value={ativo.id} onChange={(e) => trocarPainel(e.target.value)}>
            {paineis.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}
          </Select>
        </div>}
        {geral && <PeriodBar value={periodo} onChange={setPeriodo} label="Período" />}
        <span style={{ ...META, whiteSpace: "nowrap" }}>{ativo.nota || "atualizado agora"}</span>
        <div style={{ display: "flex", alignItems: "flex-end", gap: 8, marginLeft: "auto" }}>
          {geral && <div style={{ width: 150 }}>
            <Select label="Loja" value={loja} onChange={(e) => setLoja(e.target.value)}>
              <option value="todas">Todas as lojas</option>
              <option value="matriz">Matriz</option>
              <option value="norte">Filial Norte</option>
            </Select>
          </div>}
          {geral && <div style={{ paddingBottom: 4 }}>
            <Switch checked={falha} onChange={setFalha} label="Simular falha" />
          </div>}
          <div style={{ width: 175 }}>
            <Select label="Papel simulado" value={papel} onChange={(e) => setPapel(e.target.value)}>
              {Object.keys(PAPEIS).map((id) => <option key={id} value={id}>{PAPEIS[id].label}</option>)}
            </Select>
          </div>
        </div>
      </div>

      {ativo.componente ? <PainelModulo key={ativo.id} painel={ativo} papel={PAPEIS[papel]} /> : !geral ? (
        <div style={{ ...PANEL, padding: 0 }}>
          <EmptyState variant="no-perm" title="Você não tem acesso aos dados do painel"
            description="Seu papel não tem a permissão dashboard.data nem a de um módulo com painel. A tela abre sem erro — nenhum indicador é carregado."
            action={<Button variant="ghost" size="sm" onClick={() => setPapel("admin")}>Ver como administrador</Button>} />
        </div>
      ) : (
        <React.Fragment>
          <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(230px, 1fr))", gap: 8 }}>
            {/* Espelho do vivo (Pages/Home/Index.tsx · KpiHero): valor e variação na MESMA linha, só o número
                carrega a cor do sinal; rótulo "% vs anterior" em tom secundário; sparkline decorativa de 44px. */}
            <div style={{ display: "flex", flexDirection: "column", gap: 4, padding: 16, borderRadius: 8, border: "1px solid var(--kpi-feature-line)", background: "var(--kpi-feature-bg)", boxShadow: "var(--sh-1)" }}>
              <span style={{ font: "600 10.5px/1.4 var(--font-sans)", letterSpacing: ".06em", textTransform: "uppercase", color: "var(--kpi-feature-fg-2)" }}>Líquido no período</span>
              <div style={{ display: "flex", alignItems: "baseline", gap: 8, flexWrap: "wrap" }}>
                <span style={{ font: "700 28px/1.1 var(--font-sans)", letterSpacing: "-.01em", fontVariantNumeric: "tabular-nums", color: "var(--kpi-feature-fg)" }}>{brl(v(k.net))}</span>
                <span style={{ display: "inline-flex", alignItems: "baseline", gap: 4, fontSize: "11.5px" }}>
                  <span style={{ fontWeight: 600, color: D.net >= 0 ? "var(--pos)" : "var(--neg)" }}>{D.net >= 0 ? "↗" : "↘"} {D.net >= 0 ? "+" : ""}{D.net}</span>
                  <span style={{ color: "var(--kpi-feature-fg-2)" }}>% vs anterior</span>
                </span>
              </div>
              <div style={{ marginTop: "auto", height: 44 }} aria-hidden="true"><Chart type="area" data={SERIE_30.slice(-12)} height={44} /></div>
            </div>
            <KpiCard tone="success" label="Vendas" value={brl(v(k.total_sell))} delta={D.sell} deltaLabel="% vs anterior" description={"incluindo impostos · ticket médio " + brl(TICKET)} />
            <KpiCard tone="warning" label="A receber" value={brl(v(k.invoice_due))} description={sinal(D.due) + " vs anterior · líquido de descontos de razão"} />
            <KpiCard tone="info" label="Despesas" value={brl(v(k.total_expense))} description={sinal(D.exp) + " vs anterior · lançadas no período"} />
          </div>

          <div style={{ display: "grid", gridTemplateColumns: "minmax(0, 1.4fr) minmax(240px, 1fr)", gap: 10, marginTop: 10 }}>
            <section style={PANEL} aria-label="Contrapartidas">
              <div style={{ display: "flex", justifyContent: "space-between", alignItems: "baseline", gap: 10, marginBottom: 12 }}>
                <h2 style={H3}>Contrapartidas</h2><span style={{ ...META, whiteSpace: "nowrap" }}>mesmo período</span>
              </div>
              <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(118px, 1fr))", gap: "12px 14px" }}>
                {[["Compras", v(k.total_purchase), "incluindo impostos"],
                  ["A pagar", v(k.purchase_due), "líquido de descontos"],
                  ["Devolução de venda", v(k.total_sell_return), "no período"],
                  ["Devolução de compra", v(k.total_purchase_return), "devido ao fornecedor"]].map(([label, val, sub]) => (
                  <div key={label} style={{ display: "flex", flexDirection: "column", gap: 3, minWidth: 0 }}>
                    <span style={{ font: "600 9.5px/1.4 var(--font-sans)", letterSpacing: ".08em", textTransform: "uppercase", color: "var(--text-mute)" }}>{label}</span>
                    <span style={{ font: "600 15.5px/1.2 var(--font-mono)", fontVariantNumeric: "tabular-nums", whiteSpace: "nowrap", overflow: "hidden", textOverflow: "ellipsis" }}>{brlK(val)}</span>
                    <span style={{ fontSize: "11.5px", color: "var(--text-dim)" }}>{sub}</span>
                  </div>
                ))}
              </div>
            </section>
            <section style={PANEL} aria-label="Pendências">
              {/* Espelho do vivo (Pages/Home/Index.tsx · PendenciasPainel): rótulo CANÔNICO da aba + o total que a aba
                  mostra. Sem selo de severidade — "vencido" rotularia errado um conjunto que inclui o que ainda vai vencer. */}
              <div style={{ display: "flex", justifyContent: "space-between", alignItems: "baseline", gap: 10, marginBottom: 8 }}>
                <h2 style={H3}>Pendências</h2><span style={{ ...META, whiteSpace: "nowrap" }}>agora</span>
              </div>
              {(() => {
                const pend = PENDENCIAS.filter((p) => can(GRADES[p.aba].perm) && GRADES[p.aba].count > 0);
                if (!pend.length) return <span style={{ fontSize: "12.5px", color: "var(--text-dim)" }}>Nada pendente.</span>;
                return (
                  <ul style={{ display: "flex", flexDirection: "column", margin: 0, padding: 0, listStyle: "none" }}>
                    {pend.map((p, i, arr) => (
                      <li key={p.aba} style={{ borderBottom: i < arr.length - 1 ? "1px solid var(--border-2)" : "0" }}>
                        <button type="button" onClick={() => setAba(p.aba)} className="dl-pend" style={{
                          display: "flex", alignItems: "center", justifyContent: "space-between", gap: 12, width: "100%",
                          padding: "7px 0", background: "none", border: 0, cursor: "pointer", textAlign: "left", color: "var(--text)", fontSize: "12.5px" }}>
                          <span style={{ minWidth: 0 }}>{GRADES[p.aba].label}</span>
                          <span style={{ font: "600 12.5px/1 var(--font-mono)", fontVariantNumeric: "tabular-nums" }}>{GRADES[p.aba].count}</span>
                        </button>
                      </li>
                    ))}
                  </ul>);
              })()}
            </section>
          </div>

          <div style={{ display: "grid", gridTemplateColumns: "minmax(0, 1.5fr) minmax(0, 1fr)", gap: 10, marginTop: 10 }}>
            <section style={PANEL} aria-label="Vendas por dia">
              <div style={{ display: "flex", justifyContent: "space-between", alignItems: "baseline", gap: 10, marginBottom: 12 }}>
                <h2 style={H3}>Vendas por dia</h2><span style={{ ...META, whiteSpace: "nowrap" }}>últimos 30 dias</span>
              </div>
              <div aria-hidden="true"><Chart type="area" data={SERIE_30.map((n) => n * escala)} height={132} formatValue={(x) => "R$ " + x.toFixed(1) + "k"} /></div>
              <SerieSR titulo="Vendas por dia, últimos 30 dias" fmt={(x) => "R$ " + x.toFixed(1) + "k"}
                dados={SERIE_30.map((n, i) => ({ label: "dia " + (i + 1), value: n * escala }))} />
            </section>
            <section style={PANEL} aria-label="Vendas por mês">
              <div style={{ display: "flex", justifyContent: "space-between", alignItems: "baseline", gap: 10, marginBottom: 12 }}>
                <h2 style={H3}>Vendas por mês</h2><span style={{ ...META, whiteSpace: "nowrap" }}>ano fiscal</span>
              </div>
              <div aria-hidden="true"><Chart type="bar" data={SERIE_FY.map((d) => ({ ...d, value: d.value * escala }))} height={132} highlightLast formatValue={(x) => "R$ " + Math.round(x) + "k"} /></div>
              <SerieSR titulo="Vendas por mês, ano fiscal" fmt={(x) => "R$ " + Math.round(x) + "k"}
                dados={SERIE_FY.map((d) => ({ ...d, value: d.value * escala }))} />
            </section>
          </div>

          <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(224px, 1fr))", gap: 10, marginTop: 10 }}>
            {ANALISES.map((a) => (
              <section key={a.titulo} style={PANEL} aria-label={a.titulo}>
                <div style={{ display: "flex", justifyContent: "space-between", alignItems: "baseline", gap: 10, marginBottom: 12 }}>
                  <h2 style={H3}>{a.titulo}</h2><span style={{ ...META, whiteSpace: "nowrap" }}>{a.meta}</span>
                </div>
                {a.destaque != null && <div style={{ display: "flex", alignItems: "baseline", gap: 8, marginBottom: 10 }}>
                  <span style={{ font: "600 15.5px/1.2 var(--font-mono)", color: "var(--neg)" }}>{brl(a.destaque * escala)}</span>
                  <span style={{ fontSize: "11.5px", color: "var(--text-dim)" }}>{a.sub}</span>
                </div>}
                <ul style={{ display: "flex", flexDirection: "column", gap: 8, margin: 0, padding: 0, listStyle: "none", fontSize: "12.5px" }}>
                  {a.linhas.map(([nome, valor, parte, sub]) => (
                    <li key={nome}>
                      <div style={{ display: "flex", justifyContent: "space-between", gap: 10 }}>
                        <span style={{ minWidth: 0, overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>{nome}</span>
                        <span style={{ fontVariantNumeric: "tabular-nums", whiteSpace: "nowrap" }}>
                          {(sub || a.porParte) && <span style={{ color: "var(--text-dim)", marginRight: 8 }}>{sub || brl(valor * escala)}</span>}
                          <b style={{ fontWeight: 600 }}>{a.porParte ? parte + "%" : brl(valor * escala)}</b>
                        </span>
                      </div>
                      {parte != null && <div aria-hidden="true" style={{ height: 4, marginTop: 4, borderRadius: 999, background: "var(--border-2)" }}>
                        <div style={{ height: "100%", width: parte + "%", borderRadius: 999, background: a.destaque != null ? "var(--neg)" : "var(--accent)" }} />
                      </div>}
                    </li>
                  ))}
                </ul>
              </section>
            ))}
          </div>

          <section style={{ ...PANEL, marginTop: 10, padding: 0, overflow: "hidden" }} aria-label="Grades do painel">
            <div style={{ padding: "10px 14px 0" }}>
              <TabBar tabs={abas.map((id) => ({ key: id, label: GRADES[id].label, count: GRADES[id].count }))}
                active={abaAtiva} onChange={setAba} />
            </div>
            {falha ? (
              <EmptyState variant="error" title="Não foi possível carregar esta consulta"
                description="O endpoint respondeu com erro. No Blade legado a tela ficava com o loader girando para sempre — aqui a falha é dita."
                action={<Button variant="primary" size="sm" onClick={() => setFalha(false)}>Tentar de novo</Button>} />
            ) : grade ? (
              <React.Fragment>
                <DataTablePro columns={grade.cols} rows={grade.rows()} height={300} density="compact"
                  onRowClick={(row) => setDetalhe({ grade: grade.label, row })} />
                <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 10, padding: "8px 14px", borderTop: "1px solid var(--border)" }}>
                  <span style={META}>{grade.rows().length} de {grade.count} linhas · clique para abrir o detalhe</span>
                </div>
              </React.Fragment>
            ) : null}
          </section>

          <div style={{ marginTop: 10 }}>
            <Alert tone="warn" title="Herança do Blade que não foi portada">
              Os widgets pluggable de módulo (4 posições) estão comentados no Blade legado e ficaram fora desta tela — decidir se voltam.
            </Alert>
          </div>
        </React.Fragment>
      )}

      <Drawer open={!!detalhe} onClose={() => setDetalhe(null)} title={detalhe ? (detalhe.row.nf || detalhe.row.num || detalhe.row.produto || detalhe.row.data) : ""}
        subtitle={detalhe ? detalhe.grade : ""} badge={detalhe && detalhe.row.state === "urgent" ? "urgente" : null}
        footer={<div style={{ display: "flex", gap: 8 }}>
          <Button variant="ghost" size="sm" onClick={() => setDetalhe(null)}>Fechar</Button>
        </div>}>
        {detalhe ? (
          <DrawerSection title="Linha selecionada">
            <div style={{ display: "grid", gridTemplateColumns: "auto 1fr", gap: "6px 14px", fontSize: "12.5px" }}>
              {Object.keys(detalhe.row).filter((key) => key !== "state" && key !== "id").map((key) => (
                <React.Fragment key={key}>
                  <span style={{ color: "var(--text-mute)", textTransform: "uppercase", font: "600 10px/1.6 var(--font-mono)" }}>{key}</span>
                  <span>{detalhe.row[key]}</span>
                </React.Fragment>
              ))}
            </div>
          </DrawerSection>
        ) : null}
        <DrawerSection title="No legado">
          <p style={{ margin: 0, fontSize: "12.5px", color: "var(--text-dim)", lineHeight: 1.5 }}>
            O Blade abria esta linha num modal (<code>.btn-modal → .view_modal</code>). O canon do Cockpit V2 é drawer lateral — PT-02.
          </p>
        </DrawerSection>
      </Drawer>
    </div>
  );
}

window.DashLegacyPage = DashLegacyPage;
})();
