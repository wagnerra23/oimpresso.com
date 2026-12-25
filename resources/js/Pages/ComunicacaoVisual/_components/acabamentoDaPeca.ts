/**
 * Quanto de acabamento a peça leva (UC-CVACB-06 e 07). Enquanto ninguém digita, o número acompanha a medida e a
 * quantidade da peça; digitado, fica como está e a tela avisa quando a peça muda. A base é a mesma do
 * `OrcamentoCalculator::acabamentosDoItem`; o ilhós sem número vale 1 a cada 50 cm na volta da peça, na empresa que ligou, e a tela manda esse número.
 */
export interface Peca { largura_m: number; altura_m: number; quantidade: number }
export interface TipoDeAcabamento { nome: string; tipo: 'm_linear' | 'unitario' | 'm2' | 'fixo'; /** Ilhós na empresa que ligou "Ilhós a cada 50 cm". */ a_cada_50cm?: boolean }

/** Contrato `itens.*.acabamentos.*` do OrcamentoController, mais o que só a tela sabe. */
export interface AcabamentoEscolhido {
  acabamento_id: number;
  metros?: number;
  quantidade?: number;
  /** Veio gravado igual ao sugerido: acompanha a peça e volta com o número. */
  segue?: boolean;
  /** A peça para a qual o número foi digitado. */
  feito_para?: Peca;
}

const CM_ENTRE_ILHOSES = 50;
const casas3 = (n: number) => Math.round(Number((n * 1000).toPrecision(15))) / 1000;
const volta = (p: Peca) => 2 * (Math.max(0, p.largura_m) + Math.max(0, p.altura_m));
const soMedida = (p: Peca): Peca => ({ largura_m: p.largura_m, altura_m: p.altura_m, quantidade: p.quantidade });

/** Conta pela volta da peça. Com a função desligada, o ilhós é uma unidade como as outras: um por peça. */
export const ehIlhos = (a: TipoDeAcabamento) => a.tipo === 'unitario' && a.a_cada_50cm === true;

/** O número de quem não digitou nada. */
export function sugerido(p: Peca, a: TipoDeAcabamento): number {
  const q = Math.max(0, p.quantidade);
  if (a.tipo === 'm_linear') return casas3(volta(p) * q);
  if (a.tipo === 'm2') return casas3(Math.max(0, p.largura_m) * Math.max(0, p.altura_m) * q);
  if (a.tipo === 'fixo') return 1;
  return ehIlhos(a) ? Math.ceil(casas3((volta(p) * 100) / CM_ENTRE_ILHOSES)) * q : q;
}

const digitado = (e: AcabamentoEscolhido, a: TipoDeAcabamento) => (a.tipo === 'm_linear' ? e.metros : a.tipo === 'unitario' ? e.quantidade : undefined);

export const baseDoAcabamento = (p: Peca, e: AcabamentoEscolhido, a: TipoDeAcabamento): number => casas3(digitado(e, a) ?? sugerido(p, a));

/** Número digitado (ou gravado) para esta peça; igual ao sugerido, ou vazio, volta a acompanhar. */
export function comNumero(p: Peca, e: AcabamentoEscolhido, a: TipoDeAcabamento, n: number): AcabamentoEscolhido {
  if (!(n > 0) || Math.abs(n - sugerido(p, a)) < 0.0005) return { acabamento_id: e.acabamento_id, segue: true };
  return { acabamento_id: e.acabamento_id, [a.tipo === 'm_linear' ? 'metros' : 'quantidade']: n, feito_para: soMedida(p) };
}

/** O orçamento gravado não diz se o número foi digitado: compara com o sugerido da medida gravada. */
export function aoReabrir<T extends Peca>(p: T, escolhidos: AcabamentoEscolhido[], catalogo: (TipoDeAcabamento & { id: number })[]): AcabamentoEscolhido[] {
  return escolhidos.map((e) => {
    const a = catalogo.find((c) => c.id === e.acabamento_id);
    const n = a && digitado(e, a);
    return a && n !== undefined ? comNumero(p, e, a, n) : e;
  });
}

/** A peça mudou depois do número digitado: quanto seria agora. Nulo = continua batendo. */
export function naoBateMais(p: Peca, e: AcabamentoEscolhido, a: TipoDeAcabamento): number | null {
  const n = digitado(e, a);
  const antes = e.feito_para;
  if (n === undefined || !antes || !(sugerido(p, a) > 0)) return null;
  const mesmaMedida = antes.largura_m === p.largura_m && antes.altura_m === p.altura_m;
  const contaPorPeca = a.tipo === 'unitario' && !ehIlhos(a);
  if (antes.quantidade === p.quantidade && (mesmaMedida || contaPorPeca)) return null;
  const umPorPeca = ehIlhos(a) && n === antes.quantidade; // a conta antiga do ilhós vazio
  const agora = (mesmaMedida || contaPorPeca) && !umPorPeca && antes.quantidade > 0 ? (n / antes.quantidade) * p.quantidade : sugerido(p, a);
  const certo = a.tipo === 'unitario' ? Math.ceil(casas3(agora)) : casas3(agora);
  return certo === n ? null : certo;
}

/** O que vai para o servidor: só o id e a base. Metro que ninguém digitou vai vazio e o servidor usa a volta da peça. */
export function acabamentoParaEnvio(p: Peca, e: AcabamentoEscolhido, a: TipoDeAcabamento | undefined): { acabamento_id: number; metros?: number; quantidade?: number } {
  const n = a === undefined ? undefined : digitado(e, a) ?? (e.segue || ehIlhos(a) ? sugerido(p, a) : undefined);
  const metros = a === undefined ? e.metros : a.tipo === 'm_linear' ? n : undefined;
  const quantidade = a === undefined ? e.quantidade : a.tipo === 'unitario' ? n : undefined;
  return { acabamento_id: e.acabamento_id, ...(metros ? { metros } : {}), ...(quantidade ? { quantidade } : {}) };
}
