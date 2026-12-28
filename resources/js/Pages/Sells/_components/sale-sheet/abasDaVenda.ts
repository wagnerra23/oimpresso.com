// Abas da gaveta da venda (`SaleSheet`), na ordem do protótipo.

export type AbaVenda = 'itens' | 'fiscal' | 'pagamento' | 'timeline' | 'ia';

export const ABAS_VENDA: { key: AbaVenda; label: string }[] = [
  { key: 'itens', label: 'Itens' },
  { key: 'fiscal', label: 'Fiscal' },
  { key: 'pagamento', label: 'Pagamento' },
  { key: 'timeline', label: 'Histórico' },
  { key: 'ia', label: '✦ IA' },
];

/** Aba pedida no link; nome que não existe é ignorado e a venda abre em Itens. */
export const abaDoLink = (valor: string | null): AbaVenda | undefined =>
  ABAS_VENDA.find((t) => t.key === valor)?.key;
