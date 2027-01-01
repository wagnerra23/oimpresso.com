// O que os papéis da venda (resumo, recibo 80mm, orçamento A4) têm em comum: quem é a empresa, a conta que fecha
// com o total gravado e o nome da forma de pagamento.

/** Dados da empresa no alto do papel (servidor: App\Services\Sells\EmpresaNoPapel). Campo sem cadastro vem nulo e não sai. */
export interface EmpresaNoPapel {
  nome: string;
  cnpj: string | null;
  ie: string | null;
  endereco: string | null;
  telefone: string | null;
  email: string | null;
  site: string | null;
}

/** O que a venda ainda cobra (servidor: App\Services\Sells\CobrancaDaVenda, UC-VSHOW-49). */
export interface CobrancaDaVenda {
  /** Bonificação: entrega sem cobrança. */
  sem_cobranca?: boolean;
  devolvido?: number;
  /** Crédito da devolução ainda por acertar: a dívida da venda não muda, e o papel mostra os dois. */
  a_descontar?: number;
  /** Parte do "pago" que foi devolução abatida da conta: ninguém entregou esse dinheiro (UC-VSHOW-55). */
  por_devolucao?: number;
  falta?: number;
}

/** O que se diz ao lado do "Pago" quando uma parte dele é devolução abatida; nulo quando tudo entrou em dinheiro. */
export function pagoPorDevolucao(v: CobrancaDaVenda & { total_paid: number }, emReais: (n: number) => string): string | null {
  const parte = Math.min(v.por_devolucao ?? 0, v.total_paid);
  if (parte < 0.005) return null;
  return parte >= v.total_paid - 0.005 ? 'É devolução abatida da conta, não entrou dinheiro' : `${emReais(parte)} são de devolução abatida da conta`;
}

/** Quanto falta receber. Pago a mais segue negativo, como sempre; sem a resposta do servidor, é total menos pago. */
export function faltaDaVenda(v: CobrancaDaVenda & { final_total: number; total_paid: number }): number {
  if (v.sem_cobranca) return 0;
  const conta = v.final_total - v.total_paid;
  return conta > 0 ? Math.min(conta, v.falta ?? conta) : conta;
}

/** Com devolução por acertar, a conta do papel fecha aqui: a falta menos o que se desconta. A dívida não muda. */
export function ficaAPagar(v: CobrancaDaVenda & { final_total: number; total_paid: number }): number {
  return Math.max(0, Math.round((faltaDaVenda(v) - (v.a_descontar ?? 0)) * 100) / 100);
}

export interface LinhaDoPapel {
  id: number | string;
  nome: string;
  /** "3 peças de 0,73 × 2,37 m", na venda por medida (UC-VSHOW-50). */
  medida?: string | null;
  codigo?: string | null;
  quantidade: number;
  unidade?: string | null;
  unitario: number;
  total: number;
}

const FORMA: Record<string, string> = {
  cash: 'Dinheiro',
  card: 'Cartão',
  cheque: 'Cheque',
  bank_transfer: 'Transferência',
  other: 'Outros',
  custom_pay_1: 'Pix',
  custom_pay_2: 'Boleto',
  custom_pay_3: 'Crediário',
};

export const nomeDaForma = (metodo: string): string => FORMA[metodo] ?? metodo;

/** Baixa feita na tela do Financeiro (servidor: PagamentoDaVendaPeloFinanceiro::recebimentosForaDaVenda). */
export interface RecebimentoDoFinanceiro {
  id: number;
  /** AAAA-MM-DD */
  data: string;
  forma: string;
  /** false = quitou sem ser forma de pagar (desconto, imposto retido). */
  forma_de_pagar?: boolean;
  valor: number;
}

interface PagamentoDoPapel {
  id: number;
  amount: number;
  method: string;
  forma?: string | null;
  paid_on: string | null;
  note: string | null;
  troco?: boolean;
}

/** Os pagamentos da venda mais o que entrou só pelo Financeiro: o papel diz tudo que foi pago (UC-VSHOW-34). */
export function comAsBaixas(pagamentos: PagamentoDoPapel[], baixas: RecebimentoDoFinanceiro[] = []): PagamentoDoPapel[] {
  return [...pagamentos, ...baixas.map((b) => ({ id: -b.id, amount: b.valor, method: '', forma: b.forma, paid_on: b.data, note: null }))];
}

/** Uma linha por forma de pagamento, já sem o troco. */
export function pagamentosDoPapel(pagamentos: { amount: number; method: string; forma?: string | null; troco?: boolean }[]): { forma: string; valor: number }[] {
  const porForma = new Map<string, number>();
  for (const p of pagamentos) {
    const forma = p.forma ?? nomeDaForma(p.method);
    porForma.set(forma, (porForma.get(forma) ?? 0) + (p.troco ? -1 : 1) * p.amount);
  }
  return [...porForma].map(([forma, valor]) => ({ forma, valor })).filter((p) => Math.abs(p.valor) >= 0.005);
}

/**
 * As linhas entre a soma dos itens e o total. O total é o gravado na venda, nunca recalculado: o que faltar para
 * chegar nele sai como desconto, o que sobrar como acréscimo. Assim a conta do papel sempre fecha.
 */
export function contaDoPapel(itens: { total: number }[], total: number, frete = 0): { nome: string; valor: number }[] {
  const subtotal = itens.reduce((s, i) => s + i.total, 0);
  const diferenca = Math.round((total - subtotal - frete) * 100) / 100;
  const linhas = [
    ...(frete > 0 ? [{ nome: 'Frete', valor: frete }] : []),
    ...(diferenca < 0 ? [{ nome: 'Desconto', valor: diferenca }] : []),
    ...(diferenca > 0 ? [{ nome: 'Acréscimos', valor: diferenca }] : []),
  ];
  return linhas.length ? [{ nome: 'Subtotal', valor: subtotal }, ...linhas] : [];
}

interface DetalheDaVenda {
  lines: { id: number; product_name: string; variacao?: string | null; product_sku: string; quantity: number; subtotal: number; unit: string; medida?: string | null }[];
  itens_texto?: { id: number; codigo: string | null; descricao: string; quantidade: number; unidade: string | null; valor_unitario: number | null }[];
  valores_a_parte?: { nome: string; valor: number }[];
}

/** Tudo que a tela da venda lista como item: produto, item importado sem cadastro e valor à parte (mão de obra). */
export function linhasDoPapel(d: DetalheDaVenda): LinhaDoPapel[] {
  return [
    ...d.lines.map((l) => ({
      id: l.id,
      nome: l.variacao ? `${l.product_name} · ${l.variacao}` : l.product_name,
      codigo: l.product_sku || null,
      medida: l.medida ?? null,
      quantidade: l.quantity,
      unidade: l.unit || null,
      unitario: l.quantity ? l.subtotal / l.quantity : 0,
      total: l.subtotal,
    })),
    ...(d.itens_texto ?? []).map((i) => ({
      id: `texto-${i.id}`,
      nome: i.descricao,
      codigo: i.codigo,
      quantidade: i.quantidade,
      unidade: i.unidade,
      unitario: i.valor_unitario ?? 0,
      total: (i.valor_unitario ?? 0) * i.quantidade,
    })),
    ...(d.valores_a_parte ?? []).map((v, n) => ({ id: `a-parte-${n}`, nome: v.nome, quantidade: 1, unitario: v.valor, total: v.valor })),
  ];
}
