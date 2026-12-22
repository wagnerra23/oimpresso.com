// compras-page.jsx — m\u00f3dulo Compras embedado no shell unificado.
// Migrado de Compras.html. CSS pr\u00f3prio em compras-page.css (escopado em .compras-root).
// IIFE: tudo encapsulado, exp\u00f5e window.ComprasPage.
(() => {
const { useState, useMemo, useEffect } = React;

const fmt = (n) => "R$ " + Number(n || 0).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
// Data sem hora ("2026-05-08") vira meio-dia local: new Date() a leria como meia-noite UTC, que no
// Brasil ainda é o dia anterior.
const dataLocal = (d) => new Date(typeof d === "string" && /^\d{4}-\d{2}-\d{2}$/.test(d) ? d + "T12:00" : d);
const fmtDate = (d) => dataLocal(d).toLocaleDateString("pt-BR", { day: "2-digit", month: "2-digit" });
const fmtDataCurta = (d) => dataLocal(d).toLocaleDateString("pt-BR", { day: "2-digit", month: "2-digit", year: "2-digit" });

// ─── FSM compras ───
const STAGES = [
  { id: "rascunho", l: "Requisição", ic: "○" },
  { id: "pedido",   l: "Pedido",     ic: "✎" },
  { id: "transito", l: "Em trânsito",ic: "⇨" },
  { id: "recebido", l: "Recebido",   ic: "⊞" },
  { id: "conferido",l: "Conferido",  ic: "✓" },
  { id: "pago",     l: "Pago",       ic: "$" },
];

const CMP_ESTADO = { rascunho: "Requisição", pedido: "Pedido", transito: "Em trânsito", recebido: "Recebido", conferido: "Conferido", pago: "Pago" };
// Cancelado é saída, não passo: fica fora da trilha (STAGES), mas a lista, o filtro e o selo precisam dele.
const ETAPAS = STAGES.concat([{ id: "cancelada", l: "Cancelado", ic: "×" }]);
const ETAPA_ID = Object.fromEntries(ETAPAS.map((s) => [s.l, s.id]));
// A etapa que vale na tela é a que o painel do drawer gravou (OiEtapa); sem registro, a do dado.
// Mesmo padrão de entregas-page.jsx (etapaDe). Sem isto o drawer dizia Cancelado e a lista, Pedido.
const etapa = (p) => { const E = window.OiEtapa; const s = E && E.ler()["compra:" + p.id]; return (s && ETAPA_ID[s.estado]) || p.stage; };
// ─── MOCK ───
const SUPPLIERS = {
  "SUP-001": { name: "Lonas & Vinis Ltda",       doc: "12.345.678/0001-90", city: "São Paulo · SP" },
  "SUP-002": { name: "Tintas Coral - Distrib.",  doc: "23.456.789/0001-01", city: "Guarulhos · SP" },
  "SUP-003": { name: "Papel & Cia Atacado",      doc: "34.567.890/0001-12", city: "Osasco · SP" },
  "SUP-004": { name: "Importadora Têxtil RH",    doc: "45.678.901/0001-23", city: "Americana · SP" },
};

const PURCHASES = [
  { id: "COMP-2847", ref: "NF-e 4521", supplier: "SUP-001", date: "2026-05-08", stage: "recebido", total: 8420.00, paid: 0,       due: 8420.00, items: 5,  locName: "Matriz",
    xmlChave: "35260512345678000190550010000045211000045210", xmlEmit: "2026-05-07T14:23",
    payTerm: "30 dias", desc: 0, shipping: 120, expenses: 0, notes: "Reposição lona 380gr · pedido P-882",
    products: [
      { name: "Lona 380gr brilho",       sku: "PROD-200", qty: 200,  unit: "m²", costBefore: 7.50,   disc: 0, net: 7.50,   tax: 18, total: 1770.00, sellPrice: 55,   margin: 633, lot: "L2847" },
      { name: "Lona blackout 440gr",     sku: "PROD-201", qty: 80,   unit: "m²", costBefore: 11.20,  disc: 5, net: 10.64,  tax: 18, total: 1003.78, sellPrice: 75,   margin: 605, lot: "L2848" },
      { name: "Vinil adesivo brilho",    sku: "PROD-022", qty: 300,  unit: "m²", costBefore: 5.80,   disc: 0, net: 5.80,   tax: 18, total: 2053.20, sellPrice: 42,   margin: 624, lot: "L2849" },
      { name: "Ilhós metálico nº 12",    sku: "INS-014",  qty: 5000, unit: "un", costBefore: 0.12,   disc: 0, net: 0.12,   tax: 18, total: 708.00,  sellPrice: 0.45, margin: 275, lot: "-" },
      { name: "Tinta solvente CMYK 5L",  sku: "INS-022",  qty: 4,    unit: "un", costBefore: 540.00, disc: 8, net: 496.80, tax: 18, total: 2344.61, sellPrice: 780,  margin: 57,  lot: "L2851" },
    ],
    timeline: [
      { t: "now",  by: "Wagner", at: "2026-05-08 11:42", title: "Mercadoria recebida · conferindo NF-e", notes: "5 volumes · sem avarias visíveis." },
      { t: "ok",   by: "Bruna",  at: "2026-05-08 09:15", title: "Trânsito → Recebido (portaria)" },
      { t: "ok",   by: "Sist.",  at: "2026-05-07 14:30", title: "XML NF-e 4521 importado · supplier match automático" },
      { t: "ok",   by: "Wagner", at: "2026-05-02 16:20", title: "Pedido P-882 enviado ao fornecedor" },
    ]},
  { id: "COMP-2846", ref: "NF-e 0998", supplier: "SUP-002", date: "2026-05-07", stage: "pago",      total: 3240.00,  paid: 3240.00, due: 0,       items: 2,  locName: "Matriz",
    xmlChave: "35260523456789000101550010000009981000009980", payTerm: "À vista", desc: 5, shipping: 0,   notes: "" },
  { id: "COMP-2845", ref: "NF-e 7711", supplier: "SUP-003", date: "2026-05-06", stage: "conferido", total: 1180.50,  paid: 0,       due: 1180.50, items: 8,  locName: "Matriz",
    xmlChave: "35260534567890000112550010000077111000077110", payTerm: "15 dias", desc: 0, shipping: 45,  notes: "" },
  { id: "COMP-2844", ref: "NF-e 0234", supplier: "SUP-001", date: "2026-05-05", stage: "transito",  total: 5620.80,  paid: 1000,    due: 4620.80, items: 4,  locName: "Matriz",
    xmlChave: "35260512345678000190550010000002341000002340", payTerm: "30/60",   desc: 0, shipping: 200, notes: "Previsão chegada: 09/05",
    products: [
      { name: "Lona brilho 440g",      sku: "INS-004",  qty: 300,  unit: "m²", costBefore: 9.20,  disc: 0, net: 10.10, tax: 0, total: 3030.00, lot: "L2860" },
      { name: "Vinil adesivo brilho",  sku: "PROD-022", qty: 200,  unit: "m²", costBefore: 5.80,  disc: 0, net: 6.30,  tax: 0, total: 1260.00, lot: "L2861" },
      { name: "Ilhós metálico nº 12",  sku: "INS-014",  qty: 5000, unit: "un", costBefore: 0.12,  disc: 0, net: 0.11,  tax: 0, total: 550.00,  lot: "-" },
      { name: "Chapa PS 2mm",          sku: "INS-081",  qty: 12,   unit: "m²", costBefore: 42.00, disc: 0, net: 48.40, tax: 0, total: 580.80,  lot: "L2862" },
    ],
    timeline: [{ t: "now", by: "Sist.", at: "2026-05-05 10:02", title: "Pedido confirmado · carga despachada" }] },
  { id: "COMP-2843", ref: "-",         supplier: "SUP-004", date: "2026-05-05", stage: "pedido",    total: 12450.00, paid: 0,       due: 0,       items: 12, locName: "Matriz",
    xmlChave: "", payTerm: "45 dias", desc: 0, shipping: 0, notes: "PO emitido · aguardando confirmação fornecedor" },
  { id: "COMP-2842", ref: "-",         supplier: "SUP-002", date: "2026-05-04", stage: "rascunho",  total: 0,        paid: 0,       due: 0,       items: 0,  locName: "Matriz",
    xmlChave: "", payTerm: "", desc: 0, shipping: 0, notes: "Em elaboração" },
  { id: "COMP-2841", ref: "NF-e 0997", supplier: "SUP-002", date: "2026-05-03", stage: "pago",      total: 1860.40,  paid: 1860.40, due: 0,       items: 4,  locName: "Matriz",
    xmlChave: "35260523456789000101550010000009971000009970", payTerm: "À vista", desc: 0, shipping: 0, notes: "" },
];

// ─── Onda 1 da mescla com /purchases (2026-12-17) ───
// O que a lista em produção (Pages/Purchase/Index.tsx + PurchaseController@indexInertia) mostra e
// este protótipo não tinha: hora do lançamento, filial, documento anexado, devolução já feita e o
// saldo dela. Fica num mapa à parte para não reescrever as linhas do mock acima.
const CMP_EXTRA = {
  "COMP-2847": { hora: "11:42", document: "NF-e 4521 - Lonas & Vinis.pdf" },
  "COMP-2846": { hora: "16:05", locName: "Filial Centro" },
  "COMP-2845": { hora: "09:30" },
  "COMP-2844": { hora: "10:02", locName: "Filial Centro" },
  "COMP-2843": { hora: "17:48" },
  "COMP-2842": { hora: "08:15" },
  // Devolução parcial: a ref ganha a marca ↶ e o "A pagar" mostra o saldo da devolução (Blade).
  "COMP-2841": { hora: "14:20", returnExists: true, returnDue: 320.00 },
};
PURCHASES.forEach((p) => Object.assign(p, { hora: "", locName: "Matriz", returnExists: false, returnDue: 0, document: "" }, CMP_EXTRA[p.id] || {}));
const CMP_FILIAIS = [...new Set(PURCHASES.map((p) => p.locName))];

// Situação do pagamento — mesmas 4 da produção (Pago · Em aberto · Parcial · Vencido). Vencido é
// calculado como no PurchaseController: saldo em aberto e data + prazo do fornecedor já passou.
// "Hoje" do mock fica fixo para o protótipo dar o mesmo resultado em qualquer dia.
const CMP_HOJE = new Date("2026-05-22T12:00");
const PAG = {
  pago:    { l: "Pago",      cls: "pg-pago" },
  aberto:  { l: "Em aberto", cls: "pg-aberto" },
  parcial: { l: "Parcial",   cls: "pg-parcial" },
  vencido: { l: "Vencido",   cls: "pg-vencido" },
};
const prazoDiasDe = (t) => { const m = String(t || "").match(/\d+/); return m ? +m[0] : 0; };
const vencimentoDe = (p) => { const d = new Date(p.date + "T12:00"); d.setDate(d.getDate() + prazoDiasDe(p.payTerm)); return d; };
// Parcelas da condição de pagamento ("30/60" = duas, "30 dias" = uma, "À vista" = nenhuma a prazo),
// contadas da emissão. A entrada que veio com a compra fica fora delas; os pagamentos registrados
// depois abatem as parcelas mais antigas primeiro.
function parcelasDe(p) {
  const prazos = (String(p.payTerm || "").match(/\d+/g) || []).map(Number);
  const registrados = (p.pagamentos || []).reduce((t, g) => t + g.valor, 0);
  const base = centavos(p.total - (p.paid - registrados));
  if (!prazos.length || base <= 0) return [];
  const cada = Math.floor(base * 100 / prazos.length) / 100;
  let abater = registrados;
  return prazos.map((dias, i) => {
    const valor = i === prazos.length - 1 ? centavos(base - cada * (prazos.length - 1)) : cada;
    const pago = Math.min(valor, abater); abater = centavos(abater - pago);
    const vence = dataLocal(p.date); vence.setDate(vence.getDate() + dias);
    return { n: i + 1, de: prazos.length, dias, vence, valor, aberto: centavos(valor - pago) };
  });
}
const parcelasAbertas = (p) => p.due > 0 ? parcelasDe(p).filter(q => q.aberto > 0) : [];
// Próximo vencimento de cada compra em aberto: quantas já venceram e a próxima data a vencer.
function resumoVencimentos() {
  const proximos = PURCHASES.map(p => parcelasAbertas(p)[0]).filter(Boolean);
  const vencidas = proximos.filter(q => q.vence < CMP_HOJE).length;
  const futuras = proximos.filter(q => q.vence >= CMP_HOJE).sort((a, b) => a.vence - b.vence);
  return { vencidas, proximo: futuras[0] ? fmtDate(futuras[0].vence) : "—" };
}
const textoVencidas = (n) => n ? n + (n > 1 ? " vencidas · " : " vencida · ") : "";
function situacaoPagamento(p) {
  if (p.total > 0 && p.paid >= p.total) return "pago";
  if (p.due <= 0) return null; // rascunho ou pedido ainda sem nada a pagar
  if (vencimentoDe(p) < CMP_HOJE) return "vencido";
  return p.paid > 0 ? "parcial" : "aberto";
}
// Devolver só depois de receber, como o `pode_devolver` da produção (status recebido e linha com saldo).
const podeDevolver = (p) => ["recebido", "conferido", "pago"].includes(etapa(p)) && p.items > 0;

// Perfis de permissão — a produção esconde cada ação conforme a permissão (purchase.view/create/
// update/delete/payments; view_own_purchase só vê as próprias). Aqui é um seletor de simulação no rodapé.
const PERFIS = {
  admin:   { l: "Administrador",          view: true,  create: true,  update: true,  delete: true,  payments: true },
  comprador:{ l: "Comprador (sem excluir)", view: true,  create: true,  update: true,  delete: false, payments: true },
  consulta:{ l: "Só consulta",            view: true,  create: false, update: false, delete: false, payments: false },
  proprias:{ l: "Só as próprias, sem detalhe", view: false, create: true,  update: false, delete: false, payments: false },
};

// ─── Colunas configuráveis (espelha VisibilidadeColunas do git) ───
const CMP_COLUMNS = [
  { id: "acao",       l: "Ação",       req: true },
  { id: "compra",     l: "Compra",     req: true },
  { id: "fornecedor", l: "Fornecedor" },
  { id: "filial",     l: "Filial" },
  { id: "data",       l: "Data" },
  { id: "estagio",    l: "Etapa" },
  { id: "pagamento",  l: "Pagamento" },
  { id: "itens",      l: "Itens" },
  { id: "total",      l: "Total" },
  { id: "apagar",     l: "A pagar" },
  { id: "nfe",        l: "NF-e" },
];
// Filial só nasce visível quando a empresa tem mais de uma (com uma só, a coluna repete o mesmo nome).
const DEFAULT_COLS = CMP_COLUMNS.reduce((o, c) => (o[c.id] = c.id === "filial" ? CMP_FILIAIS.length > 1 : true, o), {});

// ─── PAINEL (padrão Jana · modulo-padrao.jsx) ───
// Leitura do dia → KPIs → análises com drill → ações sugeridas. O módulo não tem aba Painel (ADR
// UI-0037): quem mostra este painel é a Visão geral (dash-legacy-page.jsx), no seletor "Painel".
// O componente mora aqui porque Compras é dona das compras e da etapa; a Visão geral só o abre.
// Tudo apurado do próprio PURCHASES — nenhum número inventado fora do mock da tela.
const pct = (v, t) => t ? Math.round(v / t * 100) : 0;

function comprasPainelData() {
  const total = PURCHASES.reduce((s, p) => s + p.total, 0);
  const aberto = PURCHASES.filter(p => p.due > 0);
  const abertoV = aberto.reduce((s, p) => s + p.due, 0);
  const transito = PURCHASES.filter(p => etapa(p) === "transito");
  const rascunhos = PURCHASES.filter(p => etapa(p) === "rascunho");
  const receb = PURCHASES.filter(p => etapa(p) === "recebido");
  // Nome curto legível: corta em palavra inteira, nunca em conjunção pendurada.
  const nomeCurto = (nome) => {
    const limpo = nome.split(/\s+[-–]\s+/)[0].replace(/\s+(Ltda|S\.A\.|ME|EIRELI)\.?$/i, "").trim();
    const ws = limpo.split(" ");
    let out = [];
    for (const w of ws) {
      if (out.join(" ").length + w.length + 1 > 20 && out.length) break;
      out.push(w);
    }
    while (out.length > 1 && /^(&|e|de|da|do)$/i.test(out[out.length - 1])) out.pop();
    return out.join(" ");
  };
  const porFornec = Object.keys(SUPPLIERS).map(k => ({
    label: nomeCurto(SUPPLIERS[k].name),
    v: PURCHASES.filter(p => p.supplier === k).reduce((s, p) => s + p.total, 0)
  })).sort((a, b) => b.v - a.v);

  const venc = resumoVencimentos();
  const vencimentos = PURCHASES.flatMap(p => parcelasAbertas(p).map(q => ({ p, q }))).sort((a, b) => a.q.vence - b.q.vence);

  return {
    vencTexto: (venc.vencidas ? (venc.vencidas > 1 ? venc.vencidas + " já vencidas" : "uma já vencida") + " e a próxima vencendo em " : "a próxima vencendo em ") + venc.proximo,
    kpis: [
      { label: "A pagar", value: fmt(abertoV), icon: "coins", sub: aberto.length + " compras · " + textoVencidas(venc.vencidas) + "próx. venc. " + venc.proximo, emphasize: true },
      { label: "Em trânsito", value: String(transito.length), icon: "truck", sub: fmt(transito.reduce((s, p) => s + p.total, 0)) + " a caminho" },
      { label: "Volume do mês", value: fmt(total), icon: "chart", delta: "+12,4% vs. abr/26", deltaCls: "green" },
      { label: "A conferir", value: String(receb.length), icon: "receipt", sub: receb.length ? "recebido sem conferência" : "nada pendente" }
    ],
    analises: [
      { id: "concentracao", kind: "bars", icon: "chart", title: "Concentração por fornecedor",
        sub: "volume do mês · " + porFornec.length + " fornecedores",
        pill: { tone: "warn", label: pct(porFornec[0].v, total) + "% num só" },
        bars: porFornec.map(f => ({ label: f.label, bar: pct(f.v, total), pct: pct(f.v, total) + "%" })),
        footer: "Dependência alta de " + porFornec[0].label + " — vale segunda cotação antes do próximo pedido.",
        origem: ["Soma de " + fmt(total) + " em 7 notas do mês, agrupada por fornecedor.", "Requisição não entra no volume (total R$ 0)."] },
      { id: "estagios", kind: "buckets", icon: "list", title: "Onde as compras estão paradas",
        sub: "pipeline de " + PURCHASES.length + " compras",
        buckets: STAGES.map(s => {
          const nas = PURCHASES.filter(p => etapa(p) === s.id);
          const cor = s.id === "pago" ? "var(--pos)" : s.id === "rascunho" || s.id === "transito" ? "var(--warn)" : "var(--accent)";
          const v = nas.reduce((a, p) => a + p.total, 0);
          return { label: s.l, bar: pct(nas.length, PURCHASES.length), val: nas.length + (v ? " · " + (v / 1000).toFixed(1).replace(".", ",") + "k" : ""), color: cor };
        }),
        footer: "Antes de pagar: " + fmt(PURCHASES.filter(p => ["transito", "recebido"].includes(etapa(p))).reduce((s, p) => s + p.total, 0)) + " ainda esperam entrega ou conferência.",
        origem: ["Contagem e valor por etapa da compra (requisição → pago)."] },
      { id: "vencimentos", kind: "list", icon: "clock", title: "Próximos vencimentos",
        sub: "o que sai do caixa primeiro",
        list: vencimentos.map(({ p, q }) => ({
          left: fmtDate(q.vence) + " · " + nomeCurto(SUPPLIERS[p.supplier].name) + (q.de > 1 ? " · " + q.n + "/" + q.de : ""),
          right: fmt(q.aberto)
        })),
        footer: <span className="mp-total">soma dos vencidos e a vencer <b>{fmt(abertoV)}</b></span>,
        footnote: "Prazo contado da emissão da NF-e, não do recebimento.",
        origem: ["Emissão da NF-e + cada prazo do campo `condição de pagamento` (30/60 = duas parcelas). Pagamentos abatem as parcelas mais antigas.", "Cruzar com o Financeiro antes de programar o pagamento."] }
    ],
    acoes: [
      { id: "conferir", tone: "peach", icon: "receipt", title: "Conferir a NF-e 4521 recebida ontem",
        sub: "COMP-2847 · 5 itens · " + fmt(8420) + " — sem conferência o estoque fica errado.",
        cta: { label: "Abrir compra", tone: "" }, ir: "COMP-2847" },
      { id: "rascunho", tone: "grey", icon: "list", title: rascunhos.length === 1 ? "Uma requisição parada desde 04/05" : rascunhos.length + " requisições paradas desde 04/05",
        sub: "Aprovar ou descartar — requisição não reserva estoque nem preço.",
        cta: { label: "Ver requisições", tone: "ghost" }, filtro: "rascunhos" },
      { id: "grade", tone: "violet", icon: "target", title: "Compra de vestuário ainda sem grade tam×cor",
        sub: "Hoje a matriz é digitada item a item — a grade entra pelo Purchase/Create (gap conhecido).",
        cta: { label: "Ver pedidos", tone: "ghost" }, filtro: "all" }
    ]
  };
}

function ComprasPainel({ onFiltro, onAbrir }) {
  const MP = window.ModuloPadrao;
  const [drill, setDrill] = useState(null);
  const d = useMemo(comprasPainelData, []);
  if (!MP) return null;
  return (
    <>
      <MP.Resumo
        quando="08/05, 09:42"
        linhas={[
          <>Sete compras em mai/26, <b>{fmt(PURCHASES.reduce((s, p) => s + p.total, 0))}</b> em volume. O que pesa hoje é o <b>a pagar</b>: {fmt(PURCHASES.reduce((s, p) => s + p.due, 0))} em {PURCHASES.filter(p => p.due > 0).length} notas, {d.vencTexto}.</>,
          <>Uma carga em trânsito e uma nota recebida ontem <b>ainda sem conferência</b> — enquanto ela não fecha, o custo médio do estoque está desatualizado.</>
        ]}
        destaque={<>Comece pela conferência da NF-e 4521: ela destrava custo, margem e o pagamento de 30 dias.</>}
        chips={[
          { label: "Conferir NF-e 4521", icon: "receipt", tone: "warn", ir: "COMP-2847" },
          { label: "A pagar", icon: "coins", filtro: "abertas" },
          { label: "Em trânsito", icon: "truck", filtro: "transito" },
          { label: "Requisições", icon: "list", filtro: "rascunhos" }
        ]}
        onChip={(c) => c.ir ? onAbrir(c.ir) : onFiltro(c.filtro)} />

      <MP.Kpis kpis={d.kpis} />
      <MP.Secao titulo="ANÁLISES DO MÓDULO" sub="clique num card pra ver de onde vem o número" />
      <MP.Analises analises={d.analises} onDrill={setDrill} />
      <MP.Secao titulo="O QUE FAZER PRIMEIRO" icon="bulb" />
      <MP.Acoes acoes={d.acoes} onCta={(a) => a.ir ? onAbrir(a.ir) : onFiltro(a.filtro)} />
      <MP.Drill item={drill} onClose={() => setDrill(null)} />
    </>
  );
}

// ─── Ações da linha (paridade com a produção · Purchase/Index.tsx) ───
// Como na produção, o que mais se usa fica à vista em botões de ícone (Button do DS): Ver,
// Imprimir e Imprimir etiquetas — esta última é incondicional e é regressão protegida na
// produção (UC-PURIDX-04). O resto vai no Kebab "⋮" do DS (gatilho do DropdownMenu): teclado,
// clique-fora, tom danger e separadores vêm do DS. Cada item obedece ao perfil e ao estágio.
function AcoesLinha({ p, perm, onView, onPagamentos, onExcluir, avisar }) {
  const { Button, Kebab, Tooltip } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const I = window.I || {};
  const ic = (n) => I[n] ? React.createElement(I[n], { size: 14 }) : null;
  const fora = (txt) => () => avisar && avisar(txt);
  const botao = (id, rotulo, icone, onClick) => {
    if (!Button) return null;
    const b = <Button size="sm" variant="ghost" icon onClick={onClick}>{ic(icone)}<span className="cmp-sr">{rotulo} — compra {p.id}</span></Button>;
    return Tooltip ? <Tooltip key={id} content={rotulo}>{b}</Tooltip> : <React.Fragment key={id}>{b}</React.Fragment>;
  };
  const lista = [
    { id: "edit", label: "Editar",                             icon: "pencil",  hidden: !perm.update, onSelect: fora("Editar abre /purchases/" + p.id + "/edit — fora deste protótipo.") },
    { id: "del",  label: "Excluir",                            icon: "x",       tone: "danger", hidden: !perm.delete, onSelect: () => onExcluir(p) },
    { sep: true },
    { id: "docb", label: "Baixar documento",                   icon: "paperclip", hidden: !p.document, onSelect: fora("Baixa " + p.document + ".") },
    { id: "docv", label: "Ver documento",                      icon: "doc",     hidden: !p.document, onSelect: fora("Abre " + p.document + " numa janela.") },
    { id: "pag",  label: "Ver pagamentos",                     icon: "cash",    hidden: !perm.view, onSelect: () => onPagamentos(p.id) },
    { sep: true },
    { id: "ree",  label: "Devolver ao fornecedor",             icon: "truck",   hidden: !perm.update || !podeDevolver(p), onSelect: fora("Devolver abre a devolução desta compra — veja Devoluções em Compras.") },
    { id: "sts",  label: "Atualizar status",                   icon: "refresh", hidden: !perm.update, onSelect: fora("Atualizar status abre a troca de etapa desta compra.") },
    // Um aviso por vez, conforme o estágio — como na tela clássica: pedido → novo pedido,
    // em trânsito (pendente) → itens pendentes, recebido em diante → itens recebidos.
    { id: "av1",  label: "Avisar fornecedor: novo pedido",     icon: "send",    hidden: etapa(p) !== "pedido", onSelect: fora("Abre o modelo de aviso de novo pedido para o fornecedor.") },
    { id: "av3",  label: "Avisar fornecedor: itens pendentes", icon: "send",    hidden: etapa(p) !== "transito", onSelect: fora("Abre o modelo de aviso de itens pendentes.") },
    { id: "av2",  label: "Avisar fornecedor: itens recebidos", icon: "send",    hidden: !["recebido", "conferido", "pago"].includes(etapa(p)), onSelect: fora("Abre o modelo de aviso de itens recebidos.") },
  ].filter(i => !i.hidden);
  // Separador só entre grupos que sobraram (perfil sem "Editar/Excluir" não deixa traço solto).
  const items = [];
  lista.forEach((i, k) => {
    if (i.sep) { if (items.length && k < lista.length - 1 && !lista[k + 1].sep) items.push({ id: "sep" + k, separator: true }); return; }
    items.push({ ...i, icon: ic(i.icon) });
  });
  return (
    <div className="cmp-acoes-linha">
      {perm.view && botao("ver", "Ver", "search", () => onView(p.id))}
      {perm.view && botao("imp", "Imprimir", "printer", fora("Imprimir abre a nota da compra em nova aba (/purchases/print/" + p.id + ") — fora deste protótipo."))}
      {botao("etq", "Imprimir etiquetas", "tag", fora("Imprimir etiquetas abre /labels/show?purchase_id=" + p.id + " em nova aba — fora deste protótipo."))}
      {Kebab && items.length > 0 && <Kebab size="sm" align="start" width={270} label={"Mais ações — compra " + p.id} items={items} />}
    </div>
  );
}

// ─── Th ordenável (espelha SortHeader do git) · acessível: button + aria-sort ───
function SortTh({ col, label, sort, setSort, align, width }) {
  const active = sort.col === col;
  const arrow = active ? (sort.dir === "asc" ? "↑" : "↓") : "⇅";
  const ariaSort = active ? (sort.dir === "asc" ? "ascending" : "descending") : "none";
  const toggle = () => setSort(s => ({ col, dir: s.col === col && s.dir === "asc" ? "desc" : "asc" }));
  return (
    <th scope="col" style={{ width, textAlign: align || "left" }} aria-sort={ariaSort}>
      <button type="button" className="cmp-sort-btn" onClick={toggle}
        style={{ justifyContent: align === "right" ? "flex-end" : "flex-start" }}
        title={`Ordenar por ${label}`}>
        {label} <span className="cmp-sort-arr" style={{ opacity: active ? 1 : .4 }}>{arrow}</span>
      </button>
    </th>
  );
}

// ─── Filtros (onda 1 da mescla) — Select e DatePicker do DS na faixa da lista, alinhados aos
// cards e à grade; cada filtro ativo vira FilterChip removível (padrão PT-01, igual Patrimônio).
const isoLocal = (d) => d ? d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0") : "";
// Select de filtro: o Select do DS é um <select> nativo e a lista de opções sai do sistema
// operacional, fora do DS. Aqui a lista é o DropdownMenu do DS (superfície, borda, sombra,
// teclado ↑/↓/↵/esc e destaque em accent); o campo copia a caixa e o rótulo do Select do DS.
function CmpSelect({ id, label, value, onChange, options }) {
  const { DropdownMenu } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const I = window.I || {};
  const ref = React.useRef(null);
  const [w, setW] = useState(200);
  React.useLayoutEffect(() => { if (ref.current) setW(Math.max(200, ref.current.offsetWidth)); }, []);
  const atual = options.find((o) => o.value === value) || options[0];
  const rotId = "cmp-sel-" + id;
  const marca = (on) => on && I.check ? React.createElement(I.check, { size: 14 }) : <span aria-hidden="true" />;
  return (
    <div className="cmp-sel" ref={ref}>
      <span className="cmp-sel-rot" id={rotId}>{label}</span>
      {DropdownMenu &&
        <DropdownMenu align="start" width={w}
          trigger={({ open, onClick }) =>
            <button type="button" className={"cmp-sel-btn" + (value ? " on" : "")} onClick={onClick}
              aria-haspopup="menu" aria-expanded={open} aria-labelledby={rotId + " " + rotId + "-v"}>
              <span id={rotId + "-v"}>{atual.label}</span>
              {I.chevDown && React.createElement(I.chevDown, { size: 12 })}
            </button>}
          items={options.map((o) => ({ id: o.value || "todos", label: o.label, icon: marca(o.value === value), onSelect: () => onChange(o.value) }))} />}
    </div>
  );
}

function CmpFiltros({ f, setFiltro, busca, setBusca, limpar }) {
  const { DatePicker, FilterChip } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const campo = (k, label, todos, opcoes) => {
    const options = [{ value: "", label: todos }].concat(opcoes);
    return (
      <div className="cmp-filtro" key={k}>
        {window.OfficeImpressoPontoWR2DesignSystem_019dd0
          ? <CmpSelect id={k} label={label} value={f[k]} onChange={(v) => setFiltro(k, v)} options={options} />
          : <label>{label} <select value={f[k]} onChange={(e) => setFiltro(k, e.target.value)}>
              {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></label>}
      </div>
    );
  };
  const data = (k, label) => (
    <div className="cmp-filtro cmp-filtro-data" key={k}>
      {DatePicker
        ? <DatePicker label={label} value={f[k] ? new Date(f[k] + "T12:00") : null} onChange={(d) => setFiltro(k, isoLocal(d))} />
        : <label>{label} <input type="date" value={f[k]} onChange={(e) => setFiltro(k, e.target.value)} /></label>}
    </div>
  );
  const chips = [
    busca.trim() && { id: "q", label: "Busca", value: busca.trim(), limpar: () => setBusca("") },
    f.filial && { id: "filial", label: "Filial", value: f.filial, limpar: () => setFiltro("filial", "") },
    f.fornecedor && { id: "fornecedor", label: "Fornecedor", value: (SUPPLIERS[f.fornecedor] || {}).name, limpar: () => setFiltro("fornecedor", "") },
    f.estagio && { id: "estagio", label: "Etapa", value: (ETAPAS.find((s) => s.id === f.estagio) || {}).l, limpar: () => setFiltro("estagio", "") },
    f.pagamento && { id: "pagamento", label: "Pagamento", value: (PAG[f.pagamento] || {}).l, limpar: () => setFiltro("pagamento", "") },
    f.de && { id: "de", label: "De", value: fmtDate(f.de + "T12:00"), limpar: () => setFiltro("de", "") },
    f.ate && { id: "ate", label: "Até", value: fmtDate(f.ate + "T12:00"), limpar: () => setFiltro("ate", "") },
  ].filter(Boolean);
  return (
    <>
      <div className="cmp-filtros" role="group" aria-label="Filtros da lista de compras">
        {CMP_FILIAIS.length > 1 && campo("filial", "Filial", "Todas", CMP_FILIAIS.map((l) => ({ value: l, label: l })))}
        {campo("fornecedor", "Fornecedor", "Todos", Object.keys(SUPPLIERS).map((k) => ({ value: k, label: SUPPLIERS[k].name })))}
        {campo("estagio", "Etapa", "Todas", ETAPAS.map((s) => ({ value: s.id, label: s.l })))}
        {campo("pagamento", "Pagamento", "Todos", Object.keys(PAG).map((k) => ({ value: k, label: PAG[k].l })))}
        {data("de", "De")}
        {data("ate", "Até")}
      </div>
      {chips.length > 0 &&
        <div className="cmp-chips" aria-label="Filtros ativos">
          <span className="cmp-chips-l">filtros</span>
          {chips.map((c) => FilterChip
            ? <FilterChip key={c.id} label={c.label} value={c.value} onRemove={c.limpar} />
            : <button type="button" key={c.id} className="cmp-limpar" onClick={c.limpar}>{c.label}: {c.value} ×</button>)}
          {chips.length > 1 && <button type="button" className="cmp-limpar" onClick={limpar}>limpar tudo</button>}
        </div>}
    </>
  );
}

// ─── Toolbar: total + exports + visibilidade de colunas (espelha git) ───
// Button e DropdownMenu do DS (mesmo padrão do Patrimônio). O "por página" saiu daqui: é do
// Pagination do DS, no rodapé.
function CmpToolbar({ total, cols, setCols, onExport }) {
  const { Button, DropdownMenu } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const I = window.I || {};
  const ic = (n) => I[n] ? React.createElement(I[n], { size: 14 }) : null;
  const botao = (rotulo, icone, onClick) => Button
    ? <Button key={rotulo} size="sm" variant="ghost" onClick={onClick}><span className="cmp-tb-btn">{ic(icone)}<span>{rotulo}</span></span></Button>
    : <button key={rotulo} type="button" className="btn sm" onClick={onClick}>{rotulo}</button>;
  return (
    <div className="cmp-toolbar">
      <span className="cmp-tb-total">{total} {total === 1 ? "compra" : "compras"}</span>
      <div className="sp" />
      {botao("CSV", "sheet", () => onExport("csv"))}
      {botao("Excel", "sheet", () => onExport("excel"))}
      {botao("Imprimir", "printer", () => onExport("print"))}
      {botao("PDF", "doc", () => onExport("pdf"))}
      {DropdownMenu &&
        <DropdownMenu align="end" width={210}
          trigger={({ onClick }) => botao("Colunas", "grid", onClick)}
          // O menu do DS só emite role="menuitem" (sem aria-checked): o estado vai no nome
          // acessível; o ✓ é só visual.
          items={CMP_COLUMNS.map((c) => ({ id: c.id, disabled: c.req,
            label: <><span aria-hidden="true" style={{ display: "inline-block", width: "1.2em" }}>{cols[c.id] ? "✓" : ""}</span>{c.l}<span className="cmp-sr">{c.req ? " — sempre visível" : cols[c.id] ? " — visível" : " — oculta"}</span></>,
            onSelect: () => !c.req && setCols((o) => ({ ...o, [c.id]: !o[c.id] })) }))} />}
    </div>
  );
}

// ─── Rodapé de totais + paginação (espelha SummaryFooter do git) ───
// Paginação e "por página" = Pagination do DS.
function CmpSummary({ rows, page, perPage, setPage, setPerPage }) {
  const { Pagination } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const totalCount = rows.length;
  const total = rows.reduce((s, p) => s + p.total, 0);
  const pago = rows.reduce((s, p) => s + p.paid, 0);
  const apagar = rows.reduce((s, p) => s + p.due, 0);
  const lastPage = Math.max(1, Math.ceil(totalCount / perPage));
  return (
    <div className="cmp-summary">
      <div className="cmp-sum-cells">
        <div className="cmp-sum-cell"><small>Total</small><b>{fmt(total)}</b></div>
        <div className="cmp-sum-cell ok"><small>Pago</small><b>{fmt(pago)}</b></div>
        <div className="cmp-sum-cell warn"><small>A pagar</small><b>{fmt(apagar)}</b></div>
        <div className="cmp-sum-cell err"><small>Reembolsado</small><b>{fmt(0)}</b></div>
      </div>
      <div className="sp" />
      {Pagination &&
        <Pagination page={page} pageCount={lastPage} onChange={setPage} total={totalCount} totalLabel="compras"
          pageSize={perPage} onPageSize={setPerPage} pageSizeOptions={[10, 25, 50, 100]} />}
    </div>
  );
}

// ─── Confirmação de exclusão (Onda 1 da mescla) ───
// Texto igual ao AlertDialog de Pages/Purchase/Index.tsx. Usa o Modal do DS quando o bundle subiu;
// senão cai num diálogo do próprio shell (mesmo idioma do Confirm de acessos-ds.jsx).
function ConfirmaExclusao({ p, onCancelar, onConfirmar }) {
  const { Modal, Button } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  useEffect(() => {
    const onEsc = (e) => { if (e.key === "Escape") { e.stopPropagation(); onCancelar(); } };
    window.addEventListener("keydown", onEsc, true);
    return () => window.removeEventListener("keydown", onEsc, true);
  }, [onCancelar]);
  const texto = <p style={{ margin: 0 }}>A compra <b>{p.ref && p.ref !== "-" ? p.ref : p.id}</b> será excluída. Esta ação não pode ser desfeita.</p>;
  const rodape = (
    <>
      {/* Button do DS (estilo inline: vale mesmo se o Modal montar fora de .compras-root). O Modal
          do DS foca o primeiro botão ao abrir — Cancelar, o caminho seguro. */}
      {Button
        ? <><Button variant="ghost" onClick={onCancelar}>Cancelar</Button><Button variant="danger" onClick={onConfirmar}>Excluir</Button></>
        : <><button type="button" className="os-btn ghost" onClick={onCancelar} autoFocus>Cancelar</button>
            <button type="button" className="os-btn danger" onClick={onConfirmar}>Excluir</button></>}
    </>
  );
  if (Modal) return <Modal open onClose={onCancelar} title="Excluir compra?" footer={rodape}>{texto}</Modal>;
  return (
    <div className="os-drawer-back" onClick={onCancelar}>
      <div className="cmp-confirma" role="alertdialog" aria-modal="true" aria-labelledby="cmp-confirma-t" onClick={(e) => e.stopPropagation()}>
        <h2 id="cmp-confirma-t">Excluir compra?</h2>
        {texto}
        <div className="cmp-confirma-f">{rodape}</div>
      </div>
    </div>
  );
}

// ─── Registrar pagamento (aba Pagamentos da gaveta) ───
// Mesmos campos e regras do diálogo já desenhado em compras-cards-novos.jsx (DetalheCompra): valor
// começa no saldo e não passa dele. Pagar não muda a etapa: são coisas separadas (ADR 0434).
const CMP_FORMAS = [["pix", "PIX"], ["boleto", "Boleto"], ["dinheiro", "Dinheiro"], ["transferencia", "Transferência"]];
const CMP_CONTAS = [["", "Sem conta"], ["bb", "Banco do Brasil"], ["caixa", "Caixa da loja"]];
const CMP_FORMA_SELO = { pix: "PIX", boleto: "BL", dinheiro: "R$", transferencia: "TR" };
const centavos = (n) => Math.round(n * 100) / 100;
// "1.180,50", "1180,50" e "1180.50" valem 1180,50. Ponto só é milhar com 3 dígitos depois dele.
const lerValor = (txt) => {
  const v = String(txt).trim();
  if (/^(\d+|\d{1,3}(\.\d{3})+)(,\d{1,2})?$/.test(v)) return Number(v.replace(/\./g, "").replace(",", "."));
  return /^\d+\.\d{1,2}$/.test(v) ? Number(v) : NaN;
};
function registrarPagamento(p, pg) {
  p.pagamentos = [...(p.pagamentos || []), pg];
  p.paid = centavos(p.paid + pg.valor);
  p.due = centavos(p.due - pg.valor);
}
function RegistrarPagamento({ p, onCancelar, onRegistrar }) {
  const { Modal, Button, Input, Textarea, DatePicker } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const [valor, setValor] = useState(() => p.due.toLocaleString("pt-BR", { minimumFractionDigits: 2 }));
  const [forma, setForma] = useState("pix");
  const [data, setData] = useState(CMP_HOJE);
  const [conta, setConta] = useState("");
  const [obs, setObs] = useState("");
  // A gaveta embaixo também ouve Esc: capturar aqui fecha só o que está por cima dela — primeiro
  // a lista ou o calendário aberto, depois o diálogo.
  useEffect(() => {
    const onEsc = (e) => {
      if (e.key !== "Escape") return;
      e.stopPropagation();
      const aberto = document.querySelector('.cmp-rp [aria-expanded="true"]');
      if (aberto) { aberto.click(); aberto.focus(); } else onCancelar();
    };
    window.addEventListener("keydown", onEsc, true);
    return () => window.removeEventListener("keydown", onEsc, true);
  }, [onCancelar]);
  if (!Modal) return null;
  const n = lerValor(valor);
  const erro = !(n > 0) ? "Informe um valor maior que zero, como 1.180,50."
    : n > p.due ? "O valor passa do saldo da compra (" + fmt(p.due) + ")." : "";
  const opcoes = (l) => l.map(([value, label]) => ({ value, label }));
  return (
    <Modal open onClose={onCancelar} title="Registrar pagamento" width={460}
      footer={<><Button variant="ghost" onClick={onCancelar}>Cancelar</Button>
        <Button variant="primary" disabled={!!erro || !data} onClick={() => onRegistrar({ valor: n, forma, data: isoLocal(data), conta, obs: obs.trim() })}>Registrar</Button></>}>
      <div className="cmp-rp">
        <p className="cmp-rp-sub">Compra {p.id} · {(SUPPLIERS[p.supplier] || {}).name} · saldo {fmt(p.due)}</p>
        <Input label="Valor (R$)" value={valor} error={erro} onChange={(e) => setValor(e.target.value)} />
        <DatePicker label="Data" value={data} onChange={setData} />
        <CmpSelect id="rp-forma" label="Forma de pagamento" value={forma} onChange={setForma} options={opcoes(CMP_FORMAS)} />
        <CmpSelect id="rp-conta" label="Conta" value={conta} onChange={setConta} options={opcoes(CMP_CONTAS)} />
        <div className="cmp-rp-obs"><Textarea label="Observação" rows={2} value={obs} onChange={(e) => setObs(e.target.value)} /></div>
      </div>
    </Modal>
  );
}

function ComprasPage() {
  const MP = window.ModuloPadrao || {};
  // Pedido do painel de Compras na Visão geral: abrir uma compra, um card ou uma etapa. Vale só
  // nesta abertura; entrar em Compras pelo menu mostra a lista inteira.
  const [pedido] = useState(() => window.__comprasPedido || {});
  useEffect(() => { delete window.__comprasPedido; }, []);
  const [sel, setSel] = useState(pedido.abrir || null);
  const [tab, setTab] = useState("resumo");
  const [filter, setFilter] = useState(pedido.card || "all");
  const DSK = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const kpiIc = (n) => window.I && window.I[n] ? React.createElement(window.I[n], { size: 18 }) : undefined;
  // O painel de etapas avisa "oi-etapa" ao mudar a etapa de uma compra: a lista e os cards redesenham.
  const [versaoEtapa, setVersaoEtapa] = useState(0);
  useEffect(() => {
    const h = () => setVersaoEtapa((n) => n + 1);
    window.addEventListener("oi-etapa", h); document.addEventListener("oi:lazy-done", h);
    return () => { window.removeEventListener("oi-etapa", h); document.removeEventListener("oi:lazy-done", h); };
  }, []);
  const [avisoNode, avisar] = (MP.useAviso || (() => [null, () => {}]))();
  const [hora, setHora] = useState("09:42");
  // Onda 1 da mescla — filtros que a produção já tem (filial, fornecedor, estágio, pagamento,
  // período) e a busca por compra/ref/fornecedor. Somam com os cards A pagar e Em trânsito.
  const [perfil, setPerfil] = useState("admin");
  const perm = PERFIS[perfil];
  const [busca, setBusca] = useState("");
  const [f, setF] = useState({ filial: "", fornecedor: "", estagio: pedido.estagio || "", pagamento: "", de: "", ate: "" });
  const setFiltro = (k, v) => setF((o) => ({ ...o, [k]: v }));
  const [alvoExclusao, setAlvoExclusao] = useState(null);
  const [alvoPagamento, setAlvoPagamento] = useState(null);

  const base = useMemo(() => {
    const q = busca.trim().toLowerCase();
    return PURCHASES.filter((p) => {
      if (q) {
        const s = SUPPLIERS[p.supplier] || {};
        const alvo = [p.id, p.ref, s.name, s.doc, p.xmlChave].join(" ").toLowerCase();
        if (!alvo.includes(q)) return false;
      }
      if (f.filial && p.locName !== f.filial) return false;
      if (f.fornecedor && p.supplier !== f.fornecedor) return false;
      if (f.estagio && etapa(p) !== f.estagio) return false;
      if (f.pagamento && situacaoPagamento(p) !== f.pagamento) return false;
      if (f.de && p.date < f.de) return false;
      if (f.ate && p.date > f.ate) return false;
      return true;
    });
  }, [busca, f, versaoEtapa]);

  const filtered = useMemo(() => {
    if (filter === "all") return base;
    if (filter === "abertas") return base.filter(p => p.due > 0);
    if (filter === "transito") return base.filter(p => etapa(p) === "transito");
    return base;
  }, [filter, base]);

  const selected = PURCHASES.find(p => p.id === sel);

  // As duas telas de entrada já existem no protótipo: o cabeçalho, a lista vazia e os atalhos N e I
  // do rodapé levam até elas.
  const irPara = (rota) => { if (window.__selectRoute) window.__selectRoute(rota); };
  const novaCompra = () => irPara("cmp-cards-novos");
  const importarXml = () => irPara("cmp-entrada-xml");
  useEffect(() => {
    const onKey = (e) => {
      if (e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented) return;
      const alvo = e.target;
      if (alvo && (alvo.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(alvo.tagName))) return;
      if (sel || document.querySelector('[role="dialog"]')) return; // gaveta ou diálogo aberto
      const k = e.key.toLowerCase();
      if (k === "i") { e.preventDefault(); importarXml(); }
      else if (k === "n" && perm.create) { e.preventDefault(); novaCompra(); }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [sel, perm.create]);

  // Esc fecha o drawer (padrão venda)
  useEffect(() => {
    if (!selected) return;
    const onKey = (e) => { if (e.key === "Escape") setSel(null); };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [selected]);

  // Ordenação · paginação · visibilidade de colunas (espelha git Index.tsx)
  const [sort, setSort] = useState({ col: "data", dir: "desc" });
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [cols, setCols] = useState(() => {
    try { return { ...DEFAULT_COLS, ...JSON.parse(localStorage.getItem("oimpresso.compras.cols") || "{}") }; }
    catch (e) { return DEFAULT_COLS; }
  });
  useEffect(() => { try { localStorage.setItem("oimpresso.compras.cols", JSON.stringify(cols)); } catch (e) {} }, [cols]);
  useEffect(() => { setPage(1); }, [filter, sort, perPage, base]);

  const kpi = useMemo(() => ({
    aberto: PURCHASES.filter(p => p.due > 0).reduce((s, p) => s + p.due, 0),
    transito: PURCHASES.filter(p => etapa(p) === "transito").length,
    mes: PURCHASES.reduce((s, p) => s + p.total, 0),
    fornec: new Set(PURCHASES.map(p => p.supplier)).size,
  }), [versaoEtapa]);

  const stageIdx = (s) => STAGES.findIndex(x => x.id === s);

  const sortedFiltered = useMemo(() => {
    const dir = sort.dir === "asc" ? 1 : -1;
    const val = (p) => {
      switch (sort.col) {
        case "fornecedor": return (SUPPLIERS[p.supplier]?.name || "").toLowerCase();
        case "filial": return p.locName;
        case "data": return p.date + " " + p.hora;
        case "estagio": return stageIdx(etapa(p));
        case "pagamento": return ["vencido", "aberto", "parcial", "pago"].indexOf(situacaoPagamento(p));
        case "itens": return p.items;
        case "total": return p.total;
        case "apagar": return p.due;
        default: return p.id;
      }
    };
    return [...filtered].sort((a, b) => { const va = val(a), vb = val(b); return va < vb ? -dir : va > vb ? dir : 0; });
  }, [filtered, sort]);
  const paged = useMemo(() => sortedFiltered.slice((page - 1) * perPage, page * perPage), [sortedFiltered, page, perPage]);
  const onExport = (fmtKind) => { if (fmtKind === "print") window.print(); else console.log("export", fmtKind); };

  return (
    <div className="compras-root mp-page" data-screen-label="01 Compras">
      {MP.Header &&
        <MP.Header modulo="Compras" papel="Suprimentos"
          contexto={["OFFICEIMPRESSO", "matriz", PURCHASES.length + " notas em mai/26"]}
          atualizadoAs={hora}
          onRefresh={() => { setHora(new Date().toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" })); avisar("Reapurado agora — cards e lista deste período.", "ok"); }}
          glyph={<window.JcIcon name="truck" />}
          acoes={<>
            <div className="mp-busca">
              <span aria-hidden="true">⌕</span>
              <input aria-label="Buscar NF-e, fornecedor ou chave de acesso" placeholder="Buscar NF-e, fornecedor, chave..."
                value={busca} onChange={(e) => { setBusca(e.target.value); }} />
              <kbd style={{ fontSize: 9, fontFamily: "var(--mono)", color: "var(--text-mute)", background: "var(--sunken)", padding: "1px 5px", borderRadius: 3 }}>/</kbd>
            </div>
            <button className="jc-btn ghost" onClick={importarXml}><window.JcIcon name="download" className="ic" /><span>Importar XML</span></button>
            {perm.create &&
              <button className="jc-btn dark" onClick={novaCompra}><window.JcIcon name="plus" className="ic" /><span>Nova compra</span></button>}
          </>} />}
      <div className="cmp-main">
        {/* BODY — lista (drawer agora é overlay lateral, fora do fluxo) */}
        <main className="list">
            {/* KpiCard variant="filter" do DS (KpiFilterCard é alias @deprecated), como Estoque e
                Produção. Clicar filtra a lista; os valores e as legendas são os de antes. */}
            {DSK.KpiCard ? <div className="kpis" role="group" aria-label="Contadores (filtram a lista)">
              <DSK.KpiCard variant="filter" label="A pagar" value={fmt(kpi.aberto)} tone="amber" icon={kpiIc("cash")}
                sub={(venc => PURCHASES.filter(p => p.due > 0).length + " em aberto · " + textoVencidas(venc.vencidas) + "próx. venc. " + venc.proximo)(resumoVencimentos())}
                selected={filter === "abertas"} onClick={() => setFilter(filter === "abertas" ? "all" : "abertas")} />
              <DSK.KpiCard variant="filter" label="Em trânsito" value={kpi.transito} tone="violet" icon={kpiIc("truck")}
                sub={"aguardando entrega · " + fmt(PURCHASES.filter(p => etapa(p) === "transito").reduce((s, p) => s + p.total, 0))}
                selected={filter === "transito"} onClick={() => setFilter(filter === "transito" ? "all" : "transito")} />
              <DSK.KpiCard variant="filter" label="Volume do mês" value={fmt(kpi.mes)} tone="primary" icon={kpiIc("chart")}
                sub={"+12,4% vs. abr/26 · meta " + fmt(45000)} onClick={() => setFilter("all")} />
              {/* Abria a aba Fornecedores, que saiu (decisão [W] 2026-12-17). Agora abre o filtro
                  Fornecedor, como os outros cards: clicar no card filtra a lista. */}
              <DSK.KpiCard variant="filter" label="Fornecedores ativos" value={kpi.fornec} tone="emerald" icon={kpiIc("users")}
                sub="3 com compra recorrente · 1 novo" selected={!!f.fornecedor}
                onClick={() => { const b = document.querySelector('.compras-root [aria-labelledby^="cmp-sel-fornecedor"]'); if (b) { b.focus(); b.click(); } }} />
            </div> : null}

            <CmpFiltros f={f} setFiltro={setFiltro} busca={busca} setBusca={setBusca}
              limpar={() => { setF({ filial: "", fornecedor: "", estagio: "", pagamento: "", de: "", ate: "" }); setBusca(""); }} />

            <CmpToolbar total={sortedFiltered.length}
              cols={cols} setCols={setCols} onExport={onExport} />

            <div className="tbl">
              <table className="purchases">
                <thead>
                  <tr>
                    {cols.acao && <th scope="col" style={{ width: "118px" }}>Ação</th>}
                    {cols.compra && <SortTh col="id" label="Compra" sort={sort} setSort={setSort} width="100px" />}
                    {cols.fornecedor && <SortTh col="fornecedor" label="Fornecedor" sort={sort} setSort={setSort} />}
                    {cols.filial && <SortTh col="filial" label="Filial" sort={sort} setSort={setSort} width="100px" />}
                    {cols.data && <SortTh col="data" label="Data" sort={sort} setSort={setSort} width="95px" />}
                    {cols.estagio && <SortTh col="estagio" label="Etapa" sort={sort} setSort={setSort} width="100px" />}
                    {cols.pagamento && <SortTh col="pagamento" label="Pagamento" sort={sort} setSort={setSort} width="100px" />}
                    {cols.itens && <SortTh col="itens" label="Itens" sort={sort} setSort={setSort} align="right" width="60px" />}
                    {cols.total && <SortTh col="total" label="Total" sort={sort} setSort={setSort} align="right" width="100px" />}
                    {cols.apagar && <SortTh col="apagar" label="A pagar" sort={sort} setSort={setSort} align="right" width="100px" />}
                    {cols.nfe && <th scope="col" style={{ width: "80px" }}>NF-e</th>}
                  </tr>
                </thead>
                <tbody>
                  {paged.map(p => {
                    const s = SUPPLIERS[p.supplier];
                    return (
                      <tr key={p.id} className={sel === p.id ? "sel" : ""}
                        style={perm.view ? undefined : { cursor: "default" }}
                        onClick={(e) => { if (!perm.view || e.target.closest("button, select")) return; setSel(p.id); setTab("resumo"); }}>
                        {cols.acao &&
                          <td onClick={(e) => e.stopPropagation()} style={{ cursor: "default" }}>
                            <AcoesLinha p={p} perm={perm} avisar={avisar}
                              onView={(id) => { setSel(id); setTab("resumo"); }}
                              onPagamentos={(id) => { setSel(id); setTab("pagamentos"); }}
                              onExcluir={setAlvoExclusao} />
                          </td>}
                        {cols.compra &&
                          <td className="mono"><b>{p.id}</b>
                            <small>{p.ref}{p.returnExists && <span className="cmp-devol" title="Parte desta compra já foi devolvida ao fornecedor"> ↶ devolução</span>}</small>
                          </td>}
                        {cols.fornecedor && <td><b>{s.name}</b><small>{s.city}</small></td>}
                        {cols.filial && <td>{p.locName}</td>}
                        {cols.data && <td className="mono">{fmtDate(p.date + "T12:00")}{p.hora && <small>{p.hora}</small>}</td>}
                        {cols.estagio && <td><span className={`pill ${etapa(p)}`}>{ETAPAS.find(x => x.id === etapa(p)).l}</span></td>}
                        {cols.pagamento &&
                          <td>{situacaoPagamento(p)
                            ? <span className={`pill ${PAG[situacaoPagamento(p)].cls}`}>{PAG[situacaoPagamento(p)].l}</span>
                            : <span style={{ color: "var(--cmp-ink-3)" }}>—</span>}</td>}
                        {cols.itens && <td className="num">{p.items}</td>}
                        {cols.total && <td className="num"><b>{fmt(p.total)}</b></td>}
                        {cols.apagar &&
                          <td className="num" style={{ color: p.due > 0 ? "var(--cmp-warn)" : "var(--cmp-ok)", fontWeight: 600 }}>
                            {p.due > 0 ? fmt(p.due) : "✓"}
                            {p.returnDue > 0 &&
                              <small className="cmp-devol-saldo" title="Saldo da devolução a receber do fornecedor">devolução {fmt(p.returnDue)}</small>}
                          </td>}
                        {cols.nfe &&
                          <td className="mono" style={{ color: p.xmlChave ? "var(--cmp-ok)" : "var(--cmp-ink-3)", fontSize: 11 }}>
                            {p.xmlChave ? "✓ XML" : "—"}
                          </td>}
                      </tr>
                    );
                  })}
                  {paged.length === 0 &&
                    <tr><td colSpan={Object.values(cols).filter(Boolean).length} style={{ padding: 24, textAlign: "center", color: "var(--cmp-ink-3)" }}>
                      {PURCHASES.length === 0
                        ? <>Nenhuma compra lançada ainda.{perm.create && <> <button type="button" className="btn sm primary" style={{ marginLeft: 8 }} onClick={novaCompra}>Lançar a primeira compra</button></>}</>
                        : "Nenhuma compra encontrada com o filtro atual."}
                    </td></tr>}
                </tbody>
              </table>
            </div>

            <CmpSummary rows={sortedFiltered} page={page} perPage={perPage} setPage={setPage} setPerPage={setPerPage} />
        </main>

        {/* FOOTER */}
        <footer className="ft">
          {/* Contagem e totais saíram: o resumo logo abaixo da tabela já mostra os dois. */}
          <div className="sp"></div>
          <span>Atalhos: <kbd>/</kbd> buscar · <kbd>N</kbd> nova · <kbd>I</kbd> importar XML · <kbd>↑↓</kbd> navegar · <kbd>Esc</kbd> fechar</span>
          {/* Só do protótipo: simula o que cada perfil de permissão enxerga (a produção esconde por permissão). */}
          <label className="cmp-perfil">Ver como
            <select value={perfil} onChange={(e) => { setPerfil(e.target.value); setSel(null); }}>
              {Object.keys(PERFIS).map((k) => <option key={k} value={k}>{PERFIS[k].l}</option>)}
            </select>
          </label>
        </footer>
      </div>

      {/* Onda 1 da mescla: confirmação de exclusão com o impacto escrito, como a produção (AlertDialog). */}
      {alvoExclusao &&
        <ConfirmaExclusao p={alvoExclusao} onCancelar={() => setAlvoExclusao(null)}
          onConfirmar={() => { avisar("Compra " + alvoExclusao.id + " excluída — no protótipo nada sai da lista.", "ok"); setAlvoExclusao(null); }} />}

      {/* DRAWER — overlay lateral (padrão venda) */}
      {selected && <DrawerView key={selected.id} p={selected} tab={tab} setTab={setTab} stageIdx={stageIdx} close={() => setSel(null)}
        perm={perm} avisar={avisar} onRegistrarPagamento={() => setAlvoPagamento(selected)} />}
      {alvoPagamento &&
        <RegistrarPagamento p={alvoPagamento} onCancelar={() => setAlvoPagamento(null)}
          onRegistrar={(pg) => {
            registrarPagamento(alvoPagamento, pg);
            setVersaoEtapa((n) => n + 1); // lista, cards e filtro de pagamento leem o novo saldo
            setAlvoPagamento(null);
            avisar("Pagamento de " + fmt(pg.valor) + " registrado na compra " + alvoPagamento.id + ".", "ok");
          }} />}
      {avisoNode}
    </div>
  );
}

// ─── DRAWER ───
// Tudo do DS (mesmo modelo do drawer do Patrimônio): Drawer + DrawerSection, abas pelo CliTabs
// (adaptador do TabBar), StatusBadge, Timeline, Alert, EmptyState, Input e Button.
const CMP_DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const CMP_STAGE_TOM = { rascunho: "outline", pedido: "neutral", transito: "warning", recebido: "info", conferido: "info", pago: "success", cancelada: "danger" };
const CMP_TL_TOM = { ok: "success", now: "accent", un: "default" };
const cmpVazio = (titulo, descricao, acao) => {
  const { EmptyState } = CMP_DS();
  return EmptyState ? <EmptyState title={titulo} description={descricao} action={acao} /> : <p>{titulo}</p>;
};

// Aba Qualidade (US-COM-034 · lacuna P2 de Compras, 2026-10-27). Inspeção de cada linha da compra
// recebida: aprovado + reprovado = recebido. O reprovado sai do estoque e entra na devolução desta
// compra (crédito com o fornecedor). Cada linha é inspecionada uma vez. Desligada por padrão na empresa.
function QualidadeTab({ p }) {
  const { DrawerSection, Input, Button, StatusBadge } = CMP_DS();
  const [linhas, setLinhas] = useState(() => (p.products || []).map((it, i) => ({ ...it, ap: it.qty, rep: 0, mot: "" , i })));
  const [feito, setFeito] = useState(false);
  const muda = (i, campo, v) => setLinhas(ls => ls.map(l => {
    if (l.i !== i) return l;
    if (campo === "mot") return { ...l, mot: v };
    const n = Math.max(0, Math.min(l.qty, Number(String(v).replace(",", ".")) || 0));
    return campo === "ap" ? { ...l, ap: n, rep: l.qty - n } : { ...l, rep: n, ap: l.qty - n };
  }));
  const res = (l) => l.rep === 0 ? ["Aprovado", "success"] : l.ap === 0 ? ["Reprovado", "danger"] : ["Parcial", "warning"];
  const devolucao = linhas.reduce((s, l) => s + l.rep * l.net, 0);
  const semMotivo = linhas.find(l => l.rep > 0 && !l.mot.trim());
  if (!p.products) return cmpVazio("Itens não detalhados", "Importe o XML da NF-e para inspecionar item a item.");
  // Input do DS não recebe aria-label: o nome vem de um <label> invisível ligado pelo id.
  const campo = (l, k, rotulo, extra) => {
    const id = "cmp-q-" + p.id + "-" + l.i + "-" + k;
    return <><label className="cmp-sr" htmlFor={id}>{rotulo} de {l.name}</label>
      <Input id={id} disabled={feito} value={l[k]} onChange={e => muda(l.i, k, e.target.value)} {...extra} /></>;
  };
  return (
    <DrawerSection title="Inspeção de qualidade">
      <p className="cmp-drw-ajuda">Informe só o que foi reprovado; o resto conta como aprovado. O reprovado sai do estoque e entra na devolução desta compra, como crédito com o fornecedor. Cada item é inspecionado uma vez.</p>
      <table className="items-tbl">
        <thead><tr>
          <th scope="col">Produto</th><th scope="col" className="num">Recebido</th><th scope="col" className="num">Reprovado</th><th scope="col" className="num">Aprovado</th><th scope="col">Motivo da reprovação</th><th scope="col">Resultado</th>
        </tr></thead>
        <tbody>
          {linhas.map(l => { const [rl, tom] = res(l); return (
            <tr key={l.i}>
              <td><b>{l.name}</b><small>{fmt(l.net)} / {l.unit}</small></td>
              <td className="num">{l.qty}</td>
              <td className="num cmp-q-num">{campo(l, "rep", "Reprovado")}</td>
              <td className="num">{l.ap}</td>
              <td>{l.rep > 0 ? campo(l, "mot", "Motivo da reprovação", { placeholder: "obrigatório" }) : <span className="cmp-q-sem">—</span>}</td>
              <td><StatusBadge tone={tom} label={rl} /></td>
            </tr>); })}
        </tbody>
      </table>
      <div className="cmp-q-rodape">
        <div><small>Vai para a devolução</small><div className="cmp-q-dev">{fmt(devolucao)}</div>
          {semMotivo && <small role="alert" className="cmp-q-erro">{semMotivo.name}: informe o motivo da reprovação.</small>}</div>
        <Button variant="primary" disabled={feito || !!semMotivo} onClick={() => setFeito(true)}>{feito ? "Inspeção registrada" : "Registrar inspeção"}</Button>
      </div>
    </DrawerSection>
  );
}

function DrawerView({ p, tab, setTab, stageIdx, close, perm, avisar, onRegistrarPagamento }) {
  const { Drawer, DrawerSection, Button, StatusBadge, FsmStepper, Timeline, Alert, TabBar } = CMP_DS();
  const s = SUPPLIERS[p.supplier];
  const ir = (rota) => { close(); if (window.__selectRoute) window.__selectRoute(rota); };
  const novos = p.pagamentos || [];
  const pagoAntes = centavos(p.paid - novos.reduce((t, g) => t + g.valor, 0));
  const idx = stageIdx(etapa(p));
  const subtotal = p.products ? p.products.reduce((s, i) => s + i.total, 0) : p.total;
  const [modo, setModo] = useState(null);   // null | "receber" | "regras"
  const [, bump] = useState(0);
  const R = window.OiFsmRegras;
  const R2 = window.OiEtapaPainel;
  if (!Drawer) return null;
  const stage = ETAPAS.find(x => x.id === etapa(p));
  const abas = [
    { key: "resumo",     label: "Resumo" },
    { key: "itens",      label: "Itens",      n: p.items },
    { key: "qualidade",  label: "Qualidade" },
    { key: "documentos", label: "Documentos", n: p.xmlChave ? 1 : 0 },
    { key: "pagamentos", label: "Pagamentos" },
    { key: "historico",  label: "Histórico",  n: p.timeline ? p.timeline.length : 0 },
  ];
  const F = ({ l, v, mono, full }) => <div className={"f" + (full ? " full" : "")}><label>{l}</label><span className={mono ? "mono" : ""}>{v}</span></div>;
  const linhaFin = (rotulo, valor, cls) => <tr className={cls}><td>{rotulo}</td><td className="num">{valor}</td></tr>;
  // Próximo passo da compra (só quando o painel de etapas compartilhado não está carregado).
  const PROX = {
    rascunho: ["Enviar pedido →"], pedido: ["Marcar em trânsito →"],
    transito: ["Marcar recebida →", () => (R && p.products ? setModo("receber") : null)],
    recebido: ["Conferir itens →"], conferido: [p.due > 0 ? "Pagar agora →" : "Concluir →"],
  };
  const prox = !R2 && PROX[p.stage];
  const rodape = !modo && <>
    <Button variant="ghost" onClick={close}>Fechar</Button>
    <span style={{ flex: 1 }} />
    {prox && <Button variant="primary" onClick={prox[1]}>{prox[0]}</Button>}
    {!R2 && p.stage === "pago" && <Button variant="ghost" disabled>Compra concluída ✓</Button>}
  </>;

  return (
    <Drawer open onClose={close} width={600} title={s.name}
      subtitle={fmtDate(p.date) + " · " + p.items + " ite" + (p.items === 1 ? "m" : "ns") + " · " + p.locName + " · " + (p.payTerm || "—")}
      badge={<div className="cmp-drw-badge">
        <span className="cmp-drw-id">#{p.id} · {p.ref}</span>
        <StatusBadge tone={CMP_STAGE_TOM[etapa(p)]} label={stage.l} />
        <span className="cmp-drawer-total">{fmt(p.total)}</span>
      </div>}
      footer={rodape}>

      {R2 && !modo ? <div className="cmp-etapa"><R2 proc="compra" docId={p.id} estado={CMP_ESTADO[p.stage]}
        interceptar={{ "Receber": () => (p.products ? setModo("receber") : null) }}
        bloqueios={!p.products ? { "Receber": "Itens não detalhados — importe o XML da NF-e para conferir" } : {}} /></div>
        : !modo && FsmStepper && <div className="cmp-drw-fsm"><FsmStepper variant="full" hue={295}
          steps={STAGES.map((st, i) => ({ label: st.l, state: i < idx ? "done" : i === idx ? "current" : "todo" }))} /></div>}

      {R && !modo && !R2 && <div className="fsm-cfg"><Button size="sm" variant="ghost" onClick={() => setModo("regras")}>Regras das etapas</Button></div>}

      {R && modo === "regras" && <R.FsmRegrasPanel dom="compra" stages={STAGES} foco={!R2 && p.stage === "transito" ? "recebido" : p.stage} onClose={() => setModo(null)} />}
      {R && modo === "receber" && <R.CmpRecebimento p={p} stages={STAGES} onCancel={() => setModo(null)} abrirRegras={() => setModo("regras")} onDone={() => { setModo(null); setTab("historico"); bump((n) => n + 1); }} />}
      {!modo && <>
        {window.CliTabs
          ? <window.CliTabs className="cmp-drw-nav" ariaLabel="Abas da compra" painelId="cmp-drw-painel" pad={18} size="sm" active={tab} onChange={setTab} tabs={abas} />
          : TabBar && <TabBar active={tab} onChange={setTab} tabs={abas.map(t => ({ key: t.key, label: t.label, count: t.n }))} />}

        {/* O conteúdo da aba ativa é o tabpanel das abas acima: sem ele o leitor de tela anuncia
            "aba, selecionada" e não diz onde está o que ela mostra (auditoria 2026-12-18). */}
        <div role="tabpanel" id="cmp-drw-painel" aria-labelledby={window.CliTabs ? "cmp-drw-painel-tab-" + tab : undefined}
          aria-label={window.CliTabs ? undefined : (abas.find((a) => a.key === tab) || {}).label} tabIndex={0}>
        {tab === "resumo" && <>
          <DrawerSection title="Fornecedor">
            <div className="field-grid">
              <F l="CNPJ" v={s.doc} mono /><F l="Cidade" v={s.city} />
              <F l="Endereço de cobrança" v="Rua Industrial, 200 · Centro · CEP 04123-000" full />
            </div>
          </DrawerSection>
          <DrawerSection title="Dados da compra">
            <div className="field-grid">
              <F l="Ref. interna" v={p.ref} mono /><F l="Data emissão" v={fmtDate(p.date)} mono />
              <F l="Local" v={p.locName} /><F l="Cond. pagamento" v={p.payTerm || "—"} />
              <F l="Desconto" v={p.desc > 0 ? p.desc + "%" : "—"} /><F l="Frete" v={fmt(p.shipping)} mono />
            </div>
          </DrawerSection>
          {p.notes && <DrawerSection title="Observações"><p className="cmp-drw-obs">{p.notes}</p></DrawerSection>}
          <DrawerSection title="Resumo financeiro">
            <table className="cmp-fin"><tbody>
              {linhaFin("Subtotal", fmt(subtotal))}
              {p.desc > 0 && linhaFin("Desconto (" + p.desc + "%)", "−" + fmt(subtotal * p.desc / 100), "neg")}
              {p.shipping > 0 && linhaFin("Frete", "+" + fmt(p.shipping))}
              {linhaFin("Total da compra", fmt(p.total), "total")}
              {linhaFin("Pago", fmt(p.paid), "pos")}
              {linhaFin("A pagar", fmt(p.due), "warn")}
            </tbody></table>
          </DrawerSection>
        </>}

        {tab === "itens" && (
          <DrawerSection title={"Itens recebidos · " + p.items}>
            {p.products ? (
              <table className="items-tbl">
                <thead><tr>
                  <th scope="col">Produto</th><th scope="col" className="num">Qtd</th><th scope="col" className="num">Custo unit.</th><th scope="col" className="num">Total</th><th scope="col" className="num">Venda</th>
                </tr></thead>
                <tbody>
                  {p.products.map((it, i) => (
                    <tr key={i}>
                      <td><b>{it.name}</b><small>{it.sku} · lote {it.lot}</small></td>
                      <td className="num">{it.qty}<small style={{ textAlign: "right" }}>{it.unit}</small></td>
                      <td className="num">{fmt(it.net)}{it.disc > 0 && <small className="cmp-pos" style={{ textAlign: "right" }}>−{it.disc}%</small>}</td>
                      <td className="num"><b>{fmt(it.total)}</b></td>
                      <td className="num">{fmt(it.sellPrice)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            ) : cmpVazio("Itens não detalhados", "Importe o XML da NF-e para ver os itens desta compra.")}
          </DrawerSection>
        )}

        {tab === "qualidade" && <QualidadeTab p={p} />}

        {tab === "documentos" && (p.xmlChave ? <>
          <DrawerSection title="NF-e de entrada">
            <Alert tone="info" title={p.ref + " autorizada · status SEFAZ 100"}>
              Chave de acesso <span className="cmp-chave">{p.xmlChave}</span>
            </Alert>
            <div className="cmp-drw-botoes">
              <Button size="sm" variant="ghost" onClick={() => avisar("Baixa o XML da " + p.ref + ".")}>↓ XML</Button>
              <Button size="sm" variant="ghost" onClick={() => avisar("Baixa o DANFE da " + p.ref + " em PDF.")}>↓ DANFE PDF</Button>
              {/* A manifestação é definitiva e mora no Fiscal; aqui só se chega até ela. */}
              <Button size="sm" variant="ghost" onClick={() => ir("fiscal-dfe")}>Ver no Manifesto DF-e</Button>
            </div>
          </DrawerSection>
          <DrawerSection title="Manifesto destinatário">
            <Alert tone="success" title="Confirmação da operação">Manifestada em 08/05/26 09:18 · protocolo 135260012345</Alert>
          </DrawerSection>
        </> : <DrawerSection title="NF-e de entrada">
          {cmpVazio("Nenhuma NF-e vinculada", "Importe o XML ou cole a chave de 44 dígitos.", <Button size="sm" variant="primary" onClick={() => ir("cmp-entrada-xml")}>↓ Importar XML</Button>)}
        </DrawerSection>)}

        {tab === "pagamentos" && (
          <DrawerSection title="Pagamentos">
            {pagoAntes > 0 && (
              <div className="pay-row">
                <div className="pay-icon" style={{ background: "var(--cmp-ok-soft)", color: "var(--cmp-ok)" }}>PIX</div>
                <div><b>{/vista/i.test(p.payTerm || "") ? "Pagamento à vista" : "Entrada"}</b><small>{fmtDataCurta(p.date) + (p.hora ? " " + p.hora : "")} · Banco do Brasil · doc 8842</small></div>
                <span className="val paid">{fmt(pagoAntes)}</span>
              </div>
            )}
            {novos.map((g, i) => (
              <div className="pay-row" key={i}>
                <div className="pay-icon" style={{ background: "var(--cmp-ok-soft)", color: "var(--cmp-ok)" }}>{CMP_FORMA_SELO[g.forma]}</div>
                <div><b>{CMP_FORMAS.find(([k]) => k === g.forma)[1]}</b><small>{[g.data.split("-").reverse().join("/"), CMP_CONTAS.find(([k]) => k === g.conta)[1], g.obs].filter(Boolean).join(" · ")}</small></div>
                <span className="val paid">{fmt(g.valor)}</span>
              </div>
            ))}
            {parcelasAbertas(p).map(q => (
              <div className="pay-row" key={q.n}>
                <div className="pay-icon" style={{ background: q.vence < CMP_HOJE ? "var(--cmp-err-soft)" : "var(--cmp-warn-soft)", color: q.vence < CMP_HOJE ? "var(--cmp-err)" : "var(--cmp-warn)" }}>BL</div>
                <div><b>{"Boleto · " + (q.vence < CMP_HOJE ? "venceu " : "vence ") + fmtDataCurta(q.vence)}</b><small>{[q.de > 1 && "parcela " + q.n + " de " + q.de, q.dias + " dias", "cód. barras gerado · 837900000..."].filter(Boolean).join(" · ")}</small></div>
                <span className={"val " + (q.vence < CMP_HOJE ? "late" : "due")}>{fmt(q.aberto)}</span>
              </div>
            ))}
            {p.paid === 0 && p.due === 0 && cmpVazio("Sem pagamentos lançados", "Esta compra ainda não tem valor a pagar nem pagamento registrado.")}
            {p.due > 0 && (
              <div className="cmp-drw-botoes">
                {perm.payments && <Button size="sm" variant="primary" onClick={onRegistrarPagamento}>+ Registrar pagamento</Button>}
                <Button size="sm" variant="ghost" onClick={() => ir("fin-pagar")}>Agendar no financeiro</Button>
              </div>
            )}
          </DrawerSection>
        )}

        {tab === "historico" && (
          <DrawerSection title="Linha do tempo">
            {Timeline
              ? <Timeline emptyLabel="Sem eventos registrados"
                  entries={(p.timeline || []).map((e, i) => ({ id: i, time: e.at, actor: e.by, action: e.title, detail: e.notes, tone: CMP_TL_TOM[e.t] || "default" }))} />
              : <p>Sem eventos registrados</p>}
          </DrawerSection>
        )}
        </div>
      </>}
    </Drawer>
  );
}

window.ComprasPage = ComprasPage;
window.ComprasPainel = ComprasPainel;
// Catálogo e compras do módulo ficam disponíveis pras telas irmãs (pedido, requisição,
// devolução) — um fornecedor só por código, em vez de cada tela inventar o seu.
window.COMPRAS_MOCK = { SUPPLIERS, PURCHASES, STAGES };
})();
