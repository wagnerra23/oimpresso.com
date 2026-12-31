// As quatro listas do relatório por vendedor, lidas dos MESMOS endereços que a versão clássica usa (`/sells`, `/expenses`
// e `/reports/sell-payment-report`, com as colunas e a ordem do report.js): permissão, filtros, valores e ordem são os de
// lá, e a tela não refaz nenhum. As células chegam em HTML do DataTable; aqui só se tira o texto e o `data-orig-value`,
// que é o número que a clássica soma no rodapé.
export type QualLista = 'vendas' | 'comissao' | 'despesas' | 'pagamentos';
type Tipo = 'texto' | 'dinheiro' | 'situacao' | 'venda';
export type ColunaDaLista = { rotulo: string; dado: string; nome: string; tipo?: Tipo; busca?: boolean };
export type Celula = { texto: string; valor: number | null; venda?: number };
/** `devolvida`: a venda teve devolução, o sinal que a clássica põe ao lado do número. */
export type LinhaDaLista = { celulas: Celula[]; documento: string | null; devolvida: boolean };
export type RespostaDaLista = { linhas: LinhaDaLista[]; total: number };

const VENDAS: ColunaDaLista[] = [
  { rotulo: 'Data', dado: 'transaction_date', nome: 'transaction_date' },
  { rotulo: 'Venda', dado: 'invoice_no', nome: 'transactions.invoice_no', tipo: 'venda', busca: true },
  { rotulo: 'Cliente', dado: 'conatct_name', nome: 'conatct_name', busca: true },
  { rotulo: 'Local', dado: 'business_location', nome: 'bl.name', busca: true },
  { rotulo: 'Situação', dado: 'payment_status', nome: 'payment_status', tipo: 'situacao' },
  { rotulo: 'Total', dado: 'final_total', nome: 'final_total', tipo: 'dinheiro' },
  { rotulo: 'Pago', dado: 'total_paid', nome: 'total_paid', tipo: 'dinheiro' },
  { rotulo: 'Falta receber', dado: 'total_remaining', nome: 'total_remaining', tipo: 'dinheiro' },
];

export const LISTAS: Record<QualLista, { rotulo: string; url: string; filtroDoVendedor: string; ordem: number; vazio: string; dica: string; arquivo: string; colunas: ColunaDaLista[] }> = {
  vendas: { rotulo: 'Vendas adicionadas', url: '/sells', filtroDoVendedor: 'created_by', ordem: 0, vazio: 'Nenhuma venda no período.', dica: 'Venda, cliente ou local', arquivo: 'vendas-adicionadas', colunas: VENDAS },
  comissao: { rotulo: 'Vendas com comissão', url: '/sells', filtroDoVendedor: 'commission_agent', ordem: 0, vazio: 'Nenhuma venda com comissão no período.', dica: 'Venda, cliente ou local', arquivo: 'vendas-com-comissao', colunas: VENDAS },
  despesas: {
    rotulo: 'Despesas', url: '/expenses', filtroDoVendedor: 'expense_for', ordem: 0, vazio: 'Nenhuma despesa no período.', dica: 'Ref., categoria ou local', arquivo: 'despesas-do-vendedor',
    colunas: [
      { rotulo: 'Data', dado: 'transaction_date', nome: 'transaction_date' },
      { rotulo: 'Ref.', dado: 'ref_no', nome: 'ref_no', busca: true },
      { rotulo: 'Categoria', dado: 'category', nome: 'ec.name', busca: true },
      { rotulo: 'Local', dado: 'location_name', nome: 'bl.name', busca: true },
      { rotulo: 'Situação', dado: 'payment_status', nome: 'payment_status', tipo: 'situacao' },
      { rotulo: 'Total', dado: 'final_total', nome: 'final_total', tipo: 'dinheiro' },
      { rotulo: 'Despesa de', dado: 'expense_for', nome: 'expense_for' },
      { rotulo: 'Observação', dado: 'additional_notes', nome: 'additional_notes' },
    ],
  },
  pagamentos: {
    rotulo: 'Pagamentos com comissão', url: '/reports/sell-payment-report', filtroDoVendedor: 'commission_agent', ordem: 1, vazio: 'Nenhum pagamento com comissão no período.', dica: 'Ref. ou venda', arquivo: 'pagamentos-com-comissao',
    colunas: [
      { rotulo: 'Ref.', dado: 'payment_ref_no', nome: 'payment_ref_no', busca: true },
      { rotulo: 'Pago em', dado: 'paid_on', nome: 'paid_on' },
      { rotulo: 'Valor', dado: 'amount', nome: 'transaction_payments.amount', tipo: 'dinheiro' },
      { rotulo: 'Cliente', dado: 'customer', nome: 'customer' },
      { rotulo: 'Forma', dado: 'method', nome: 'method' },
      { rotulo: 'Venda', dado: 'invoice_no', nome: 't.invoice_no', tipo: 'venda', busca: true },
    ],
  },
};

export type PedidoDaLista = { vendedor: string; local: string; inicio: string; fim: string; busca: string; inicioEm: number; quantas: number };

/** O pedido que o DataTable da clássica faria: mesmos nomes de filtro, coluna de ordem e direção. */
export function urlDaLista(qual: QualLista, p: PedidoDaLista): string {
  const lista = LISTAS[qual];
  const q = new URLSearchParams({ draw: '1', start: String(p.inicioEm), length: String(p.quantas), 'order[0][column]': String(lista.ordem), 'order[0][dir]': 'desc', 'search[value]': p.busca, 'search[regex]': 'false' });
  lista.colunas.forEach((c, i) => {
    q.set(`columns[${i}][data]`, c.dado);
    q.set(`columns[${i}][name]`, c.nome);
    q.set(`columns[${i}][searchable]`, String(!!c.busca));
    q.set(`columns[${i}][orderable]`, String(i === lista.ordem));
    q.set(`columns[${i}][search][value]`, '');
    q.set(`columns[${i}][search][regex]`, 'false');
  });
  q.set(lista.filtroDoVendedor, p.vendedor);
  q.set('location_id', p.local);
  q.set('start_date', p.inicio);
  q.set('end_date', p.fim);
  return `${lista.url}?${q}`;
}

/** Texto e número de uma célula HTML do DataTable. O documento do DOMParser é inerte: nada dele roda nem entra na tela. */
export function lerCelula(html: unknown): Celula {
  const doc = new DOMParser().parseFromString(String(html ?? '').replace(/<\/?br\s*\/?>/gi, ' '), 'text/html');
  const cru = doc.querySelector('[data-orig-value]')?.getAttribute('data-orig-value') ?? null;
  const valor = cru === null ? null : Number(cru || 0);
  return { texto: (doc.body.textContent ?? '').replace(/\s+/g, ' ').trim(), valor: Number.isNaN(valor) ? null : valor };
}

type LinhaCrua = Record<string, unknown> & { DT_RowAttr?: { 'data-href'?: string }; transaction_id?: number; document?: string | null; return_exists?: number | string };

export function lerResposta(qual: QualLista, json: { data?: LinhaCrua[]; recordsFiltered?: number; error?: string }): RespostaDaLista {
  if (json.error || !Array.isArray(json.data)) throw new Error('lista');
  const linhas = json.data.map((l): LinhaDaLista => {
    const venda = Number(l.transaction_id ?? String(l.DT_RowAttr?.['data-href'] ?? '').match(/\/sells\/(\d+)$/)?.[1] ?? 0);
    return {
      celulas: LISTAS[qual].colunas.map(c => {
        const celula = lerCelula(l[c.dado]);
        if (c.tipo === 'situacao') return { ...celula, texto: celula.texto.charAt(0).toUpperCase() + celula.texto.slice(1) }; // "vencido" vem minúsculo
        return c.tipo === 'venda' && venda ? { ...celula, venda } : celula;
      }),
      documento: qual === 'pagamentos' && l.document ? `/uploads/documents/${encodeURIComponent(String(l.document))}` : null,
      devolvida: Number(l.return_exists ?? 0) > 0,
    };
  });
  return { linhas, total: Number(json.recordsFiltered ?? linhas.length) };
}

/** Rodapé como o da clássica: soma das linhas desta página, e quantas linhas em cada situação. */
export function rodapeDaLista(qual: QualLista, linhas: LinhaDaLista[]): (string | number | null)[] {
  return LISTAS[qual].colunas.map((c, i) => {
    if (c.tipo === 'dinheiro') return linhas.reduce((s, l) => s + (l.celulas[i]?.valor ?? 0), 0);
    if (c.tipo !== 'situacao') return null;
    const contas = new Map<string, number>();
    linhas.forEach(l => { const s = l.celulas[i]?.texto; if (s) contas.set(s, (contas.get(s) ?? 0) + 1); });
    return [...contas].map(([s, n]) => `${s}: ${n}`).join(', ');
  });
}

/** Arquivo para o Excel, no mesmo formato dos outros relatórios: `;`, BOM e apóstrofo antes de texto que viraria fórmula. */
export function csvDaLista(qual: QualLista, linhas: LinhaDaLista[], dinheiro: (v: number) => string): string {
  const celula = (t: string) => {
    const seguro = /^[=+\-@]/.test(t) ? `'${t}` : t;
    return /[";\r\n]/.test(seguro) ? `"${seguro.replaceAll('"', '""')}"` : seguro;
  };
  const colunas = LISTAS[qual].colunas;
  const corpo = linhas.map(l => l.celulas.map((c, i) => celula(colunas[i]?.tipo === 'dinheiro' ? dinheiro(c.valor ?? 0) : colunas[i]?.tipo === 'venda' && l.devolvida ? `${c.texto} (com devolução)` : c.texto)).join(';'));
  return `\uFEFF${[colunas.map(c => celula(c.rotulo)).join(';'), ...corpo].join('\r\n')}\r\n`;
}
