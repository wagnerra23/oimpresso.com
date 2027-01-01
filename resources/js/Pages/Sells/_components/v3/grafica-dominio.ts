// Linha da Venda V3 montada pelo cadastro de materiais e acabamentos (US-SELL-087 · UC-V443).
//
// Aqui NÃO há conta: quem calcula área cobrada, mínimo, perda, emenda e acabamento é o servidor
// (OrcamentoCalculator, a mesma conta do orçamento da Comunicação Visual). Este módulo só monta o
// pedido e traduz a resposta para o que a venda já sabe gravar: quantidade × valor unitário.

import { medidaCurta } from './calculo-item';
import { fmtQtd, fmtUnit, num, parseBR } from './numeros';

export type AcabamentoDoCatalogo = { id: number; nome: string; tipo: string; preco: number };
export type MaterialDoProduto = { id: number; nome: string; preco: number };

/** `gravacao.porMedida`: material de cada produto (pelo id do produto) e acabamentos ativos. */
export type CatalogoPorMedida = {
  materiais: Record<string, MaterialDoProduto>;
  acabamentos: AcabamentoDoCatalogo[];
};

export type EscolhaDeAcabamento = { acabamento_id: number; quantidade?: number | null; metros?: number | null };

/** Resposta de `POST /comunicacao-visual/api/venda/preco-da-linha`. */
export type ContaDaLinha = {
  material_id: number;
  material: string;
  preco_m2: number;
  area_m2: number;
  minimo_m2: number | null;
  perda_pct: number | null;
  /** Área cobrada, em 3 casas: é a quantidade da linha. */
  quantidade: number;
  /** Unitário efetivo em texto com ponto, para não perder casa: quantidade × unitário = total. */
  unitario: string;
  subtotal: number;
  valor_acabamentos: number;
  total: number;
  acabamentos: { acabamento_id: number | null; nome: string; tipo: string; preco: number; base: number; valor: number }[];
};

/** O que a linha guarda: a conta e as escolhas que a refazem. */
export type Composicao = ContaDaLinha & { escolhas: EscolhaDeAcabamento[] };

/** Acabamento marcado na tela: o que se digita (texto pt-BR), pelo id. */
export type AcabamentosMarcados = Record<number, string>;

/** Só `unitario` e `m_linear` têm número a informar; `m2` e `fixo` saem da medida da peça. */
export function pedeNumero(tipo: string): 'quantidade' | 'metros' | null {
  if (tipo === 'unitario') return 'quantidade';
  return tipo === 'm_linear' ? 'metros' : null;
}

export function escolhasMarcadas(catalogo: AcabamentoDoCatalogo[], marcados: AcabamentosMarcados): EscolhaDeAcabamento[] {
  return catalogo
    .filter((a) => marcados[a.id] !== undefined)
    .map((a) => {
      const campo = pedeNumero(a.tipo);
      const n = parseBR(marcados[a.id] ?? '');
      return { acabamento_id: a.id, ...(campo && n > 0 ? { [campo]: n } : {}) };
    });
}

/** Acabamento por unidade marcado sem a quantidade: a conta ainda não pode ser pedida. */
export function acabamentoSemQuantidade(catalogo: AcabamentoDoCatalogo[], marcados: AcabamentosMarcados): AcabamentoDoCatalogo | null {
  return catalogo.find((a) => a.tipo === 'unitario' && marcados[a.id] !== undefined && !(parseBR(marcados[a.id] ?? '') > 0)) ?? null;
}

export type PedidoDaConta = {
  product_id: number;
  pecas: number;
  altura_m: number;
  largura_m: number;
  preco_m2: number;
  acabamentos: EscolhaDeAcabamento[];
};

/** O pedido, ou null enquanto falta medida ou preço (nada a perguntar ao servidor). */
export function pedidoDaConta(p: PedidoDaConta): PedidoDaConta | null {
  return p.product_id > 0 && p.pecas > 0 && p.altura_m > 0 && p.largura_m > 0 && p.preco_m2 > 0 ? p : null;
}

/** Quantidade e unitário da linha em texto pt-BR, sem perder casa. */
export function valoresDaConta(c: ContaDaLinha): { qtd: string; preco: string } {
  return { qtd: medidaCurta(c.quantidade), preco: fmtUnit(Number(c.unitario), 10) };
}

/** `composicao` que vai em `producao_linhas[]`: o servidor refaz a conta com isto e confere o total. */
export function composicaoParaEnvio(c: Composicao): { preco_m2: number; acabamentos: EscolhaDeAcabamento[] } {
  return { preco_m2: c.preco_m2, acabamentos: c.escolhas };
}

/** "Ilhós 8 un", "Bainha 9,000 m": o acabamento com a base cobrada. */
export function textoDoAcabamento(a: ContaDaLinha['acabamentos'][number]): string {
  if (a.tipo === 'unitario') return `${a.nome} ${fmtQtd(a.base, 0)} un`;
  if (a.tipo === 'm_linear' || a.tipo === 'emenda') return `${a.nome} ${num(a.base, 3)} m`;
  return a.tipo === 'm2' ? `${a.nome} ${num(a.base, 3)} m²` : a.nome;
}

/** Por que a área cobrada difere da área das peças; '' quando é a mesma. */
export function explicacaoDaArea(c: ContaDaLinha): string {
  const partes = [
    c.minimo_m2 ? `mínimo de ${num(c.minimo_m2, 3)} m² por peça` : '',
    c.perda_pct ? `perda de ${fmtQtd(c.perda_pct, Number.isInteger(c.perda_pct) ? 0 : 2)}%` : '',
  ].filter(Boolean);
  return Math.abs(c.quantidade - c.area_m2) < 0.0005 ? '' : partes.join(' e ');
}
