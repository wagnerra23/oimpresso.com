// Preço do produto simples na tela Novo produto: a conta e o que vai ao servidor.
//
// A conta é a do cadastro Blade (public/js/product.js + __add_percent / __get_rate de
// public/js/functions.js), para o produto nascer com o mesmo preço pelos dois caminhos:
//   - compra com imposto = compra + alíquota
//   - venda              = compra + % de lucro   (mudar a compra ou o lucro refaz a venda)
//   - % de lucro         = (venda − compra) / compra · 100   (mudar a venda refaz o lucro; compra 0 → 0)
//   - venda com imposto  = venda + alíquota
//
// O estado guarda só os valores SEM imposto. Os dois "com imposto" são derivados da alíquota do
// imposto escolhido, então trocar o imposto refaz os dois, como no Blade.
//
// A conta é EXATA, como a do Blade (Decimal.js): em `number`, 84,75 + 18% dá 100,00499… e
// arredonda para 100,00, enquanto o Blade grava 100,01. Por isso a conta passa por `exato` (BigInt,
// sem dependência nova) e vira `number` como o `Decimal.toNumber()`. Medido em 2026-10-16 contra o
// Blade rodando as próprias funções de functions.js: 2.725 valores, 0 divergências. Desde 2026-12-22
// o arredondamento final é exato (`arredondar`, UC-PCAD-37) e difere do Blade só no meio centavo
// que o double do Blade arredonda para baixo, como 1,005.

import { paraNumUf } from '@/Lib/numberPtBR';

/** Casas exibidas nos campos de preço, as mesmas que vão ao servidor. */
export const CASAS_PRECO = 2;

export interface PrecoSimples {
  compra: number;
  margem: number;
  venda: number;
  /** Quem abriu a tela não vê o custo (UC-EST-92): nem ele nem a % de lucro aparecem ou vão no envio. */
  semCusto?: boolean;
}

/** O que `ProductController@store` lê para criar a variação do produto simples. */
export interface CamposPrecoServidor {
  single_dpp: string;
  single_dpp_inc_tax: string;
  profit_percent: string;
  single_dsp: string;
  single_dsp_inc_tax: string;
}

/** Casas da divisão exata: as 20 significativas do Decimal.js do Blade, com folga. */
const CASAS_DIVISAO = 30;

/**
 * Um número finito como decimal exato, `m / 10^e`, a partir da forma CURTA que o JS imprime
 * (`String(0.1)` = "0.1"), que é a que o `new Decimal(n)` do Blade lê. Nunca `toFixed(20)`: ele
 * imprime a expansão binária ("0.10000000000000000555").
 */
function exato(n: number): { m: bigint; e: number } {
  if (!Number.isFinite(n)) return { m: 0n, e: 0 };
  const [base = '0', expoente = '0'] = String(n).toLowerCase().split('e');
  const negativo = base.startsWith('-');
  const [inteira = '0', fracao = ''] = (negativo ? base.slice(1) : base).split('.');
  let m = BigInt(inteira + fracao);
  let e = fracao.length - Number(expoente);
  if (e < 0) {
    m *= 10n ** BigInt(-e);
    e = 0;
  }
  return { m: negativo ? -m : m, e };
}

/** `m / 10^e` como `number` — o arredondamento para o double mais próximo do `Decimal.toNumber()`. */
function paraNumero(m: bigint, e: number): number {
  const negativo = m < 0n;
  const digitos = (negativo ? -m : m).toString().padStart(e + 1, '0');
  const texto = e === 0 ? digitos : `${digitos.slice(0, -e)}.${digitos.slice(-e)}`;
  return Number(negativo ? `-${texto}` : texto);
}

/**
 * Arredondamento da tela e do envio: meio centavo para cima, na conta exata (UC-PCAD-37).
 *
 * O `accounting.toFixed` do Blade faz `Math.round(v · 100) / 100` em `number`, e aí 1,005 vira 1,00:
 * 1,005 em double é 1,00499999…, e `1.005 * 100` dá 100,49999…. Aqui o valor passa por `exato` (a
 * forma curta que o JS imprime, a mesma que a conta exata produz) e arredonda inteiro: 1,005 → 1,01,
 * como na conta à mão. O meio centavo negativo se afasta do zero (−1,005 → −1,01). Fora do meio
 * centavo o resultado é o mesmo do Blade.
 */
export function arredondar(valor: number): number {
  if (!Number.isFinite(valor)) return 0;
  const { m, e } = exato(valor);
  if (e <= CASAS_PRECO) return valor;
  const divisor = 10n ** BigInt(e - CASAS_PRECO);
  const negativo = m < 0n;
  const absoluto = negativo ? -m : m;
  let centavos = absoluto / divisor;
  if ((absoluto % divisor) * 2n >= divisor) centavos += 1n;
  return paraNumero(negativo ? -centavos : centavos, CASAS_PRECO);
}

/** `valor` + `percentual`% (o `__add_percent` do Blade), em conta exata. */
export function somarPercentual(valor: number, percentual: number): number {
  const v = exato(valor);
  const p = exato(percentual);
  // v · (100 + p) / 100, tudo inteiro: escala de v + escala de p + 2 (o /100).
  const cem = 100n * 10n ** BigInt(p.e);
  return paraNumero(v.m * (cem + p.m), v.e + p.e + 2);
}

/** % de lucro da venda sobre a compra (o `__get_rate` do Blade). Sem compra não há margem. */
export function margemDe(compra: number, venda: number): number {
  if (compra === 0) return 0;
  const c = exato(compra);
  const v = exato(venda);
  const e = Math.max(c.e, v.e);
  const cm = c.m * 10n ** BigInt(e - c.e);
  const vm = v.m * 10n ** BigInt(e - v.e);
  // (v − c) / c · 100, com CASAS_DIVISAO casas truncadas antes de virar número.
  return paraNumero(((vm - cm) * 100n * 10n ** BigInt(CASAS_DIVISAO)) / cm, CASAS_DIVISAO);
}

export function precoInicial(margemPadrao: number): PrecoSimples {
  return { compra: 0, margem: Number.isFinite(margemPadrao) ? margemPadrao : 0, venda: 0 };
}

/**
 * UC-PCAD-41: a cópia de um simples começa com a compra, a % de lucro e a venda do original, como o
 * Blade ao duplicar. Os valores vêm gravados, sem refazer a conta. Sem preço do original (outro tipo,
 * ou sem duplicar), o preço novo de sempre.
 */
export function precoDaCopia(original: PrecoSimples | null | undefined, margemPadrao: number): PrecoSimples {
  if (!original) return precoInicial(margemPadrao);
  return { compra: Number(original.compra) || 0, margem: Number(original.margem) || 0, venda: Number(original.venda) || 0 };
}

export function mudarCompra(p: PrecoSimples, compra: number): PrecoSimples {
  return { ...p, compra, venda: somarPercentual(compra, p.margem) };
}

export function mudarMargem(p: PrecoSimples, margem: number): PrecoSimples {
  return { ...p, margem, venda: somarPercentual(p.compra, margem) };
}

export function mudarVenda(p: PrecoSimples, venda: number): PrecoSimples {
  return { ...p, venda, margem: p.semCusto ? p.margem : margemDe(p.compra, venda) };
}

/** Alíquota do imposto escolhido, de `taxAttributes` (`{ [id]: { 'data-rate': n } }`). Sem imposto → 0. */
export function aliquotaDoImposto(
  imposto: number | string,
  atributos: Record<number | string, Record<string, unknown>> | null | undefined,
): number {
  if (imposto === '' || imposto == null || !atributos) return 0;
  const taxa = Number(atributos[imposto]?.['data-rate']);
  return Number.isFinite(taxa) ? taxa : 0;
}

/**
 * Os cinco campos de preço como o servidor lê: vírgula decimal e sem milhar (`paraNumUf`), que o
 * `Util::num_uf` não tem como ler errado. Nunca o número cru: `204.99605` foi lido como milhar em
 * 2026-06-05 (proibicoes.md, REGRA MESTRE de valor).
 */
export function camposDePreco(p: PrecoSimples, aliquota: number): CamposPrecoServidor {
  return {
    single_dpp: paraNumUf(arredondar(p.compra), CASAS_PRECO),
    single_dpp_inc_tax: paraNumUf(arredondar(somarPercentual(p.compra, aliquota)), CASAS_PRECO),
    profit_percent: paraNumUf(arredondar(p.margem), CASAS_PRECO),
    ...camposDaVenda(p, aliquota),
  };
}

/** Só a venda: o que vai de quem não vê o custo (UC-EST-92). O servidor refaz a % de lucro com o custo que tem. */
function camposDaVenda(p: PrecoSimples, aliquota: number): Pick<CamposPrecoServidor, 'single_dsp' | 'single_dsp_inc_tax'> {
  return {
    single_dsp: paraNumUf(arredondar(p.venda), CASAS_PRECO),
    single_dsp_inc_tax: paraNumUf(arredondar(somarPercentual(p.venda, aliquota)), CASAS_PRECO),
  };
}

/** O preço como o servidor manda: custo e % de lucro nulos para quem não vê o custo (UC-EST-92). */
export interface PrecoRecebido {
  compra: number | null;
  margem: number | null;
  venda: number;
}

export function precoRecebido(p: PrecoRecebido): PrecoSimples {
  return p.compra === null ? { compra: 0, margem: 0, venda: p.venda, semCusto: true } : { compra: p.compra, margem: p.margem ?? 0, venda: p.venda };
}

/** Preço gravado do produto simples, como a tela Editar recebe (UC-PEDIT-16). */
export interface PrecoGravado extends PrecoSimples {
  variacaoId: number;
}

/**
 * O que a tela Editar manda de preço (UC-PEDIT-16). Nada, se a pessoa não mexeu no preço nem no
 * imposto: o `update()` preserva o que não vem, e devolver o gravado arredondado a 2 casas
 * reescreveria custo/venda de 4 casas sem ninguém pedir. Mexeu: os cinco campos do cadastro (a conta
 * do Blade) e a variação, que o `update()` exige para gravar.
 */
export function camposDoPrecoEditado(
  gravado: PrecoGravado | null,
  atual: PrecoSimples | null,
  aliquota: number,
  impostoMudou: boolean,
): Partial<CamposPrecoServidor> & { single_variation_id?: number } {
  if (!gravado || !atual) return {};
  const mexeu = atual.compra !== gravado.compra || atual.margem !== gravado.margem || atual.venda !== gravado.venda;
  if (!mexeu && !impostoMudou) return {};
  return { single_variation_id: gravado.variacaoId, ...(atual.semCusto ? camposDaVenda(atual, aliquota) : camposDePreco(atual, aliquota)) };
}

/**
 * O aviso do protótipo (produto-blade-forms.jsx, `avisos.margem`): com preço de compra lançado e a % de
 * lucro abaixo da margem mínima da empresa. Só avisa: salvar continua liberado, e quem barra é a
 * conversão do orçamento em venda (UC-FLX-35, `MargemAbaixoDoMinimo`).
 */
export function abaixoDaMargemMinima(valor: PrecoSimples, margemMinima: number | null | undefined): boolean {
  return margemMinima != null && valor.compra > 0 && valor.margem < margemMinima;
}
