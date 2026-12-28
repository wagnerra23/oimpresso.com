/**
 * Compra em parcelas (chave `parcelas_na_compra`): "30/60/90" ou datas e valores digitados.
 *
 * TIER 0 — VALOR: centavos inteiros, a última parcela fecha o centavo, e o servidor confere de novo
 * (soma das parcelas = total da compra, ou a compra volta).
 */
import { dividirComSobraNaUltima, emCentavos, centavosParaCampo } from '@/Pages/Sells/_components/crediario';

export interface ParcelaDaCompra {
  vencimento: string;
  valor: number;
  forma_pagamento: string;
}

export interface ParcelasDaCompraProps {
  plano: ParcelaDaCompra[];
  /** Com parcela paga, plano e total não mudam (o servidor recusa). */
  tem_paga: boolean;
  /** Pago ao gravar a compra: as parcelas dividem o que falta. */
  pago: number;
}

export interface EstadoDasParcelas {
  ativo: boolean;
  prazos: string;
  forma: string;
  /** Datas e valores mexidos à mão. Nulo = segue os prazos e o total. */
  manual: ParcelaDaCompra[] | null;
  /** O plano gravado, ainda sem mexer: se o total mudar, os valores se refazem nas mesmas datas. */
  gravado: boolean;
}

export const FORMAS: Array<[string, string]> = [
  ['boleto', 'Boleto'],
  ['pix', 'Pix'],
  ['transferencia', 'Transferência'],
  ['cheque', 'Cheque'],
  ['outro', 'Outra'],
];

export function estadoInicial(props: ParcelasDaCompraProps | null | undefined): EstadoDasParcelas {
  const plano = props?.plano ?? [];
  return { ativo: plano.length > 0, prazos: '30/60/90', forma: plano[0]?.forma_pagamento ?? 'boleto', manual: plano.length > 0 ? plano : null, gravado: plano.length > 0 };
}

/** "30/60/90" (ou com espaço, vírgula, x) → [30, 60, 90], sem repetidos, em ordem, no máximo 48. */
export function lerPrazos(texto: string): number[] {
  const dias = (texto.match(/\d+/g) ?? []).map(Number).filter((d) => d <= 3650);
  return [...new Set(dias)].sort((a, b) => a - b).slice(0, 48);
}

export function somarDias(iso: string, dias: number): string {
  const [a = 1970, m = 1, d = 1] = iso.slice(0, 10).split('-').map(Number);
  return new Date(Date.UTC(a, m - 1, d + dias)).toISOString().slice(0, 10);
}

/** As parcelas que valem agora: as digitadas, ou os prazos sobre o total. */
export function parcelasAtuais(e: EstadoDasParcelas, total: number, dataCompra: string): ParcelaDaCompra[] {
  if (!e.ativo) return [];
  const centavos = emCentavos(total);
  if (e.manual) {
    const refeitos = e.gravado && diferenca(e.manual, total) !== 0 && centavos >= e.manual.length ? dividirComSobraNaUltima(centavos, e.manual.length) : null;
    return e.manual.map((p, i) => ({ ...p, forma_pagamento: e.forma, valor: refeitos ? (refeitos[i] ?? 0) / 100 : p.valor }));
  }
  const prazos = lerPrazos(e.prazos);
  if (prazos.length === 0 || centavos < prazos.length) return [];
  const valores = dividirComSobraNaUltima(centavos, prazos.length);
  return prazos.map((dias, i) => ({ vencimento: somarDias(dataCompra, dias), valor: (valores[i] ?? 0) / 100, forma_pagamento: e.forma }));
}

/** Total da compra − soma das parcelas, em centavos. Zero = fecha. */
export const diferenca = (parcelas: ParcelaDaCompra[], total: number): number =>
  emCentavos(total) - parcelas.reduce((s, p) => s + emCentavos(p.valor), 0);

/** O que a tela manda. Sem a chave, nada; sem parcelas, vazio (o servidor tira as que houver). */
export function campoDasParcelas(ligado: boolean, e: EstadoDasParcelas, total: number, dataCompra: string): { parcelas_compra?: '' | Array<Record<string, string>> } {
  if (!ligado) return {};
  const parcelas = parcelasAtuais(e, total, dataCompra);
  return {
    parcelas_compra: parcelas.length === 0 ? '' : parcelas.map((p) => ({ vencimento: p.vencimento, valor: centavosParaCampo(emCentavos(p.valor)), forma_pagamento: p.forma_pagamento })),
  };
}

/** Por que não dá para salvar, ou null. */
export function problemaNasParcelas(ligado: boolean, e: EstadoDasParcelas, total: number, dataCompra: string): string | null {
  if (!ligado || !e.ativo) return null;
  const parcelas = parcelasAtuais(e, total, dataCompra);
  if (parcelas.length === 0) return 'Informe os prazos das parcelas, por exemplo 30/60/90.';
  if (parcelas.some((p) => !p.vencimento || emCentavos(p.valor) < 1)) return 'Há parcela sem data ou sem valor.';
  return diferenca(parcelas, total) === 0 ? null : 'A soma das parcelas não é o total da compra.';
}
