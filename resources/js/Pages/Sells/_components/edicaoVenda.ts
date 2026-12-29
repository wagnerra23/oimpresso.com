/**
 * Regras de VALOR da edição de venda pela tela React (Sells/Edit) — UC-SEDIT-09.
 *
 * O servidor que grava é o SellPosController@update (o mesmo do form Blade), e estas regras
 * seguem a semântica DELE (TransactionUtil::createOrUpdateSellLines):
 * - `unit_price` = preço ANTES do desconto da linha;
 * - desconto FIXO é POR UNIDADE (preço − desconto), desconto % é sobre o preço;
 * - `unit_price_inc_tax` = preço depois do desconto + imposto da linha (é o que soma no total).
 *
 * Linha que o operador NÃO mexeu volta com os valores GRAVADOS, intactos — vendas antigas
 * podem ter `unit_price_inc_tax` gravado sem o desconto (tela de criação React), e recalcular
 * "consertaria" a linha em silêncio. O total é calculado no servidor por diferença.
 *
 * Todo número vai como texto pt-BR com 4 casas ("1,1250"): o servidor lê com num_uf, e um
 * número com ponto e 3 casas ("1.125") seria lido como milhar — o vetor do incidente de
 * valor inflado de 2026-06-05.
 */

export type DescontoTipo = 'fixed' | 'percentage';

/** Linha gravada como a consulta da edição devolve (aliases do SellController@edit). */
export type LinhaGravada = {
  transaction_sell_lines_id?: number;
  id?: number;
  product_id?: number;
  variation_id?: number | string | null;
  product_name?: string;
  sub_sku?: string | null;
  quantity_ordered?: number | string;
  unit_price_before_discount?: number | string | null;
  sell_price_inc_tax?: number | string | null;
  default_sell_price?: number | string | null;
  line_discount_amount?: number | string | null;
  line_discount_type?: DescontoTipo | null;
  item_tax?: number | string | null;
  tax_id?: number | string | null;
  /** observação do item: é onde o número de série digitado na venda fica (US-ESTOQUE-018) */
  sell_line_note?: string | null;
  /** unidade da linha (caixa, fardo…) e a do produto; o SellController@edit já converte quantidade e preços para ela */
  sub_unit_id?: number | string | null;
  unit_id?: number | string | null;
  sub_unit_multiplier?: number | string | null;
  unit_details?: Record<string, { name?: string }> | null;
  /** 'combo' = kit: as peças são linhas filhas (combo_products), que o edit manda à parte */
  product_type?: string | null;
  combo_products?: LinhaFilhaGravada[] | null;
  /** adicionais (módulo modifiers): linhas filhas com preço próprio */
  modifiers?: LinhaFilhaGravada[] | null;
};

/** Linha filha gravada (peça do kit ou adicional), como o SellController@edit anexa à linha. */
export type LinhaFilhaGravada = {
  id: number;
  product_id: number;
  variation_id: number;
  quantity: number | string;
  unit_price_inc_tax?: number | string | null;
};

/** Peça do kit: a quantidade gravada e a do kit no momento da leitura, para escalar se o kit mudar. */
export type PecaDoKit = { sell_line_id: number; product_id: number; variation_id: number; quantidade: number; kits: number };

/** Adicional: volta intacto (quantidade e preço gravados); a quantidade do item fica travada na tela. */
export type AdicionalDaLinha = { sell_line_id: number; product_id: number; variation_id: number; quantidade: number; preco: number };

/** Unidade secundária da linha: o servidor multiplica a quantidade e divide os preços pelo multiplicador. */
export type UnidadeDaLinha = { sub_unit_id: number; product_unit_id: number; multiplicador: number; nome: string };

export type LinhaEdicao = {
  sell_line_id: number | null;
  product_id: number;
  variation_id: number | null;
  name: string;
  sku: string;
  quantity: number;
  /** preço ANTES do desconto (o que o operador edita) */
  unit_price: number;
  discount: number;
  discount_type: DescontoTipo;
  imei_number?: string;
  /** a observação como estava no banco: só vai de volta quando a pessoa a muda */
  nota_gravada?: string;
  tax_id: number | null;
  /** imposto da linha / preço com desconto — mantém a proporção se o preço mudar */
  taxa_imposto: number;
  /** valores GRAVADOS — devolvidos intactos se preço e desconto não mudarem */
  gravado: { unit_price: number; discount: number; discount_type: DescontoTipo; unit_price_inc_tax: number; item_tax: number } | null;
  /** unidade secundária (null = unidade do produto) — vai de volta ao salvar, senão a linha vira unidade base */
  unidade?: UnidadeDaLinha | null;
  /** peças do kit — sem elas o servidor apaga as linhas filhas e devolve as peças ao estoque */
  pecas?: PecaDoKit[];
  /** adicionais — sem eles o servidor apaga as linhas dos adicionais */
  adicionais?: AdicionalDaLinha[];
};

const num = (v: unknown): number => {
  const n = Number(v ?? 0);
  return Number.isFinite(n) ? n : 0;
};

/** Texto pt-BR com 4 casas, sem milhar: o num_uf lê vírgula como decimal sem ambiguidade. */
export function numeroParaEnvio(n: number): string {
  return num(n).toFixed(4).replace('.', ',');
}

/** Preço depois do desconto da linha, na regra do servidor (fixo = por unidade). */
export function precoComDesconto(preco: number, desconto: number, tipo: DescontoTipo): number {
  const p = tipo === 'percentage' ? (preco * (100 - desconto)) / 100 : preco - desconto;
  return Math.max(p, 0);
}

/** Linha gravada → linha da tela. Preço = ANTES do desconto (não o preço já descontado). */
export function unidadeDaLinha(sl: LinhaGravada): UnidadeDaLinha | null {
  const id = num(sl.sub_unit_id);
  const multiplicador = num(sl.sub_unit_multiplier);
  if (id <= 0 || id === num(sl.unit_id) || multiplicador <= 0) return null;
  return { sub_unit_id: id, product_unit_id: num(sl.unit_id), multiplicador, nome: sl.unit_details?.[String(id)]?.name ?? '' };
}

export function linhaDoBanco(sl: LinhaGravada): LinhaEdicao {
  const tipo: DescontoTipo = sl.line_discount_type === 'percentage' ? 'percentage' : 'fixed';
  const preco = num(sl.unit_price_before_discount ?? sl.default_sell_price);
  const unidade = unidadeDaLinha(sl);
  // O edit converte preço e imposto para a unidade da linha, mas não o desconto fixo (gravado por unidade
  // base); o servidor divide o que recebe pelo multiplicador, então a tela trabalha com ele na unidade da linha.
  const desconto = num(sl.line_discount_amount) * (tipo === 'fixed' && unidade ? unidade.multiplicador : 1);
  const itemTax = num(sl.item_tax);
  const comDesconto = precoComDesconto(preco, desconto, tipo);
  return {
    sell_line_id: num(sl.transaction_sell_lines_id ?? sl.id) || null,
    product_id: num(sl.product_id),
    variation_id: sl.variation_id != null ? num(sl.variation_id) : null,
    name: sl.product_name ?? '—',
    sku: sl.sub_sku ?? '',
    quantity: num(sl.quantity_ordered ?? 1),
    unit_price: preco,
    discount: desconto,
    discount_type: tipo,
    imei_number: sl.sell_line_note ?? '',
    nota_gravada: sl.sell_line_note ?? '',
    tax_id: sl.tax_id != null && sl.tax_id !== '' ? num(sl.tax_id) : null,
    taxa_imposto: comDesconto > 0 ? itemTax / comDesconto : 0,
    gravado: {
      unit_price: preco,
      discount: desconto,
      discount_type: tipo,
      unit_price_inc_tax: num(sl.sell_price_inc_tax),
      item_tax: itemTax,
    },
    unidade,
    pecas: sl.product_type === 'combo'
      ? (sl.combo_products ?? []).map((c) => ({
          sell_line_id: num(c.id), product_id: num(c.product_id), variation_id: num(c.variation_id),
          quantidade: num(c.quantity), kits: num(sl.quantity_ordered),
        }))
      : [],
    adicionais: (sl.modifiers ?? []).map((m) => ({
      sell_line_id: num(m.id), product_id: num(m.product_id), variation_id: num(m.variation_id),
      quantidade: num(m.quantity), preco: num(m.unit_price_inc_tax),
    })),
  };
}

/** Quantidade da peça para N kits: a gravada se o kit não mudou; senão a proporção, com 4 casas. */
export function quantidadeDaPeca(p: PecaDoKit, kits: number): number {
  if (kits === p.kits || p.kits <= 0) return p.quantidade;
  return Math.round((p.quantidade / p.kits) * kits * 10000) / 10000;
}

function inalterada(l: LinhaEdicao): boolean {
  const g = l.gravado;
  return g !== null && g.unit_price === l.unit_price && g.discount === l.discount && g.discount_type === l.discount_type;
}

/** Preço unitário final (com desconto e imposto) — o que a linha soma no total. */
export function precoFinalUnitario(l: LinhaEdicao): number {
  const comDesconto = precoComDesconto(l.unit_price, l.discount, l.discount_type);
  return comDesconto + comDesconto * l.taxa_imposto;
}

/** Subtotal exibido da linha, na regra do servidor. */
export function subtotalLinha(l: LinhaEdicao): number {
  return l.quantity * precoFinalUnitario(l);
}

/** Linha → payload do SellPosController@update (TransactionUtil::createOrUpdateSellLines). */
export function linhaParaEnvio(l: LinhaEdicao) {
  const comDesconto = precoComDesconto(l.unit_price, l.discount, l.discount_type);
  const manter = inalterada(l) && l.gravado !== null;
  const itemTax = manter ? l.gravado!.item_tax : comDesconto * l.taxa_imposto;
  const incTax = manter ? l.gravado!.unit_price_inc_tax : comDesconto + itemTax;
  return {
    transaction_sell_lines_id: l.sell_line_id ?? undefined,
    product_id: l.product_id,
    variation_id: l.variation_id,
    quantity: numeroParaEnvio(l.quantity),
    unit_price: numeroParaEnvio(l.unit_price),
    unit_price_inc_tax: numeroParaEnvio(incTax),
    item_tax: numeroParaEnvio(itemTax),
    tax_id: l.tax_id,
    line_discount_amount: numeroParaEnvio(l.discount),
    line_discount_type: l.discount_type,
    // Item novo manda só o número. No gravado, mudou (ou apagou): a observação vai inteira; sem mexer, nada vai e ela fica.
    ...(l.nota_gravada === undefined
      ? { imei_number: l.imei_number ?? '' }
      : (l.imei_number ?? '') !== l.nota_gravada
        ? { imei_number: l.imei_number ?? '', sell_line_note: l.imei_number ?? '' }
        : {}),
    // O multiplicador vai como número: o servidor divide por ele sem num_uf ("12,0000" quebraria a conta).
    ...(l.unidade
      ? { sub_unit_id: l.unidade.sub_unit_id, product_unit_id: l.unidade.product_unit_id, base_unit_multiplier: l.unidade.multiplicador }
      : {}),
    // Peças e adicionais vão como o form Blade os manda (sale_pos/product_row.blade.php e
    // add_selected_modifiers.blade.php). As quantidades vão como número: o servidor não passa num_uf nelas.
    ...(l.pecas && l.pecas.length > 0
      ? {
          product_type: 'combo',
          combo: l.pecas.map((p) => ({
            transaction_sell_lines_id: p.sell_line_id, product_id: p.product_id, variation_id: p.variation_id,
            quantity: quantidadeDaPeca(p, l.quantity),
          })),
        }
      : {}),
    ...(l.adicionais && l.adicionais.length > 0
      ? {
          modifier: l.adicionais.map((a) => a.variation_id),
          modifier_sell_line_id: l.adicionais.map((a) => a.sell_line_id),
          modifier_quantity: l.adicionais.map((a) => a.quantidade),
          modifier_price: l.adicionais.map((a) => numeroParaEnvio(a.preco)),
          modifier_set_id: l.adicionais.map((a) => a.product_id),
        }
      : {}),
  };
}
