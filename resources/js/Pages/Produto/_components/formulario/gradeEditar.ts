// Grade do produto variável na tela Editar (UC-PEDIT-32): o estado e o que vai ao servidor.
//
// Cada linha é uma variação gravada, com o preço do produto simples (precos.ts, a conta do Blade).
// O envio segue a regra do preço do simples (UC-PEDIT-16): só vai a linha que a pessoa mexeu, porque
// devolver o gravado arredondado a 2 casas reescreveria custo/venda de 4 casas sem ninguém pedir
// (REGRA MESTRE de valor). Trocar o imposto refaz os "com imposto" de todas, então aí vão todas.
//
// O servidor lê `variacoes_editadas[<id da variação>]` (ProductController::gravarGradeEditada): a
// linha que não vem fica como está e nenhuma variação é apagada. Não é o `product_variation_edit` do
// Blade, que reescreve a grade inteira e apaga a variação que falta.
import { paraNumUf } from '@/Lib/numberPtBR';
import { CASAS_PRECO, arredondar, precoRecebido, somarPercentual } from './precos';
import type { PrecoSimples } from './precos';

/** Uma variação gravada, como o `ProductController::gradeDoProdutoVariavel` manda. */
export interface LinhaGradeGravada {
  variacaoId: number;
  valor: string;
  subSku: string;
  ean?: string;
  /** Nulos para quem não vê o custo (UC-EST-92). */
  compra: number | null;
  margem: number | null;
  venda: number;
}

export interface GradeGravada {
  modelo: string;
  linhas: LinhaGradeGravada[];
}

export interface LinhaGradeEditada {
  variacaoId: number;
  subSku: string;
  ean?: string;
  preco: PrecoSimples;
}

export interface CamposDaLinhaServidor {
  dpp: string;
  dpp_inc_tax: string;
  profit_percent: string;
  dsp: string;
  dsp_inc_tax: string;
  sub_sku?: string;
  ean?: string;
}

export function gradeEditadaInicial(gravada: GradeGravada): LinhaGradeEditada[] {
  return gravada.linhas.map((l) => ({
    variacaoId: l.variacaoId,
    subSku: l.subSku,
    ean: l.ean ?? '',
    preco: precoRecebido(l),
  }));
}

function precoMudou(g: LinhaGradeGravada, a: LinhaGradeEditada): boolean {
  const antes = precoRecebido(g);
  return a.preco.compra !== antes.compra || a.preco.margem !== antes.margem || a.preco.venda !== antes.venda;
}

/** Os preços da linha como o servidor lê: vírgula decimal e sem milhar (`paraNumUf`). Quem não vê o custo só manda a venda. */
function precosDaLinha(p: PrecoSimples, aliquota: number): Partial<CamposDaLinhaServidor> {
  const venda = {
    dsp: paraNumUf(arredondar(p.venda), CASAS_PRECO),
    dsp_inc_tax: paraNumUf(arredondar(somarPercentual(p.venda, aliquota)), CASAS_PRECO),
  };
  if (p.semCusto) return venda;
  return {
    dpp: paraNumUf(arredondar(p.compra), CASAS_PRECO),
    dpp_inc_tax: paraNumUf(arredondar(somarPercentual(p.compra, aliquota)), CASAS_PRECO),
    profit_percent: paraNumUf(arredondar(p.margem), CASAS_PRECO),
    ...venda,
  };
}

/**
 * O que a tela Editar manda da grade. Nada, se a pessoa não mexeu em linha nenhuma nem no imposto.
 * Mexeu só no sub-SKU: vai o sub-SKU, sem preço (o servidor preserva o preço que não vem). Sub-SKU
 * apagado não vai: o servidor não grava sub-SKU vazio, como no Blade. EAN apagado vai: tira o código.
 */
export function camposDaGradeEditada(
  gravada: GradeGravada | null,
  atual: LinhaGradeEditada[] | null,
  aliquota: number,
  impostoMudou: boolean,
): { variacoes_editadas?: Record<number, Partial<CamposDaLinhaServidor>> } {
  if (!gravada || !atual) return {};
  const envio: Record<number, Partial<CamposDaLinhaServidor>> = {};
  for (const a of atual) {
    const g = gravada.linhas.find((l) => l.variacaoId === a.variacaoId);
    if (!g) continue;
    const linha: Partial<CamposDaLinhaServidor> = precoMudou(g, a) || impostoMudou ? precosDaLinha(a.preco, aliquota) : {};
    const subSku = a.subSku.trim();
    if (subSku !== '' && subSku !== g.subSku) linha.sub_sku = subSku;
    const ean = (a.ean ?? '').trim();
    if (ean !== (g.ean ?? '')) linha.ean = ean;
    if (Object.keys(linha).length > 0) envio[a.variacaoId] = linha;
  }
  return Object.keys(envio).length > 0 ? { variacoes_editadas: envio } : {};
}
