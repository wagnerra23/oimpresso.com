// Tipos, colunas e rótulos da Lista do POS. As linhas e os totais vêm de GET /sells-list-json?is_direct_sale=0;
// o bloco `pos` de cada linha e as contagens do rodapé, de App\Services\Sells\ListaDoPos.
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';

export interface PosRow {
  id: number;
  transaction_date: string;
  invoice_no: string;
  customer_name: string | null;
  customer_secondary?: string | null;
  location_name: string | null;
  payment_status: string;
  is_overdue: boolean;
  payment_method_label: string | null;
  final_total: number;
  total_paid: number;
  shipping_status: string | null;
  items_count: number;
  seller_name: string | null;
  has_return?: boolean;
  /** O que só a Lista do POS mostra (ListaDoPos::detalhes). */
  pos?: {
    contato: string | null;
    forma: string | null;
    devolucao_a_acertar: number | null;
    tipo_servico: string | null;
    campo_servico: string | null;
    mesa: string | null;
    garcom: string | null;
    nota_venda: string | null;
    nota_equipe: string | null;
    entrega: string | null;
    documento: string | null;
    marcas: string[];
  } | null;
}

export interface Contagem { chave: string; rotulo?: string; qtd: number }
export interface Totals {
  count: number;
  sum_final_total: number;
  sum_total_paid: number;
  sum_due: number;
  por_situacao?: Contagem[];
  por_forma?: Contagem[];
  por_servico?: Contagem[];
  devolucao_a_acertar?: number;
}
export interface Meta { current_page: number; last_page: number; total: number }

export interface ColunasDaEmpresa { tipo_servico: boolean; mesa: boolean; garcom: boolean; campo_servico: string | null }

/** As colunas que o servidor sabe ordenar. */
export type ChaveOrdem = 'transaction_date' | 'invoice_no' | 'customer_name' | 'payment_status' | 'final_total';

export const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

export const SITUACOES_DO_POS: Record<string, string> = {
  paid: 'Pago', due: 'Devido', partial: 'Parcial', overdue: 'Vencido', 'partial-overdue': 'Parcial vencido',
};

/** Vencida: a mesma conta da tela antiga (prazo passado), que separa o parcial vencido. */
export const situacaoDe = (r: PosRow): string => (r.is_overdue ? (r.payment_status === 'partial' ? 'partial-overdue' : 'overdue') : r.payment_status);
export const saldoDe = (r: PosRow): number => Math.max(0, r.final_total - r.total_paid);
export const rotulosDe = (lista: Array<{ id: string; nome: string }>): Record<string, string> => Object.fromEntries(lista.map((o) => [o.id, o.nome]));

export interface Coluna {
  rotulo: string;
  ordem?: ChaveOrdem;
  numero?: boolean;
  /** Texto da célula, na tela e na planilha. */
  texto: (r: PosRow) => string;
}

/** As colunas da `sale_pos/partials/sales_table`, na mesma ordem; as dos módulos só aparecem com o módulo ligado. */
export function colunasDoPos(empresa: ColunasDaEmpresa, envios: Record<string, string>): Coluna[] {
  const opcional = (liga: unknown, c: Coluna): Coluna[] => (liga ? [c] : []);
  return [
    { rotulo: 'Data', ordem: 'transaction_date', texto: (r) => fmtDataHoraBr(r.transaction_date) },
    { rotulo: 'Nº da fatura', ordem: 'invoice_no', texto: (r) => r.invoice_no },
    { rotulo: 'Cliente', ordem: 'customer_name', texto: (r) => [r.customer_name, r.customer_secondary].filter(Boolean).join(', ') },
    { rotulo: 'Contato', texto: (r) => r.pos?.contato ?? '' },
    { rotulo: 'Local', texto: (r) => r.location_name ?? '' },
    { rotulo: 'Status do pagamento', ordem: 'payment_status', texto: (r) => SITUACOES_DO_POS[situacaoDe(r)] ?? situacaoDe(r) },
    { rotulo: 'Forma de pagamento', texto: (r) => r.pos?.forma ?? r.payment_method_label ?? '' },
    { rotulo: 'Valor total', ordem: 'final_total', numero: true, texto: (r) => brl.format(r.final_total) },
    { rotulo: 'Total pago', numero: true, texto: (r) => brl.format(r.total_paid) },
    { rotulo: 'Saldo devedor', numero: true, texto: (r) => brl.format(saldoDe(r)) },
    { rotulo: 'Devolução a acertar', numero: true, texto: (r) => (r.pos?.devolucao_a_acertar == null ? '' : brl.format(r.pos.devolucao_a_acertar)) },
    { rotulo: 'Status de envio', texto: (r) => (r.shipping_status ? (envios[r.shipping_status] ?? r.shipping_status) : '') },
    { rotulo: 'Itens', numero: true, texto: (r) => formatDecimalPtBR(r.items_count, 0) },
    ...opcional(empresa.tipo_servico, { rotulo: 'Tipo de serviço', texto: (r) => r.pos?.tipo_servico ?? '' }),
    ...opcional(empresa.campo_servico, { rotulo: empresa.campo_servico ?? '', texto: (r) => r.pos?.campo_servico ?? '' }),
    { rotulo: 'Adicionado por', texto: (r) => r.seller_name ?? '' },
    { rotulo: 'Observação da venda', texto: (r) => r.pos?.nota_venda ?? '' },
    { rotulo: 'Observação da equipe', texto: (r) => r.pos?.nota_equipe ?? '' },
    { rotulo: 'Detalhes de envio', texto: (r) => r.pos?.entrega ?? '' },
    ...opcional(empresa.mesa, { rotulo: 'Mesa', texto: (r) => r.pos?.mesa ?? '' }),
    ...opcional(empresa.garcom, { rotulo: 'Atendente', texto: (r) => r.pos?.garcom ?? '' }),
  ];
}
