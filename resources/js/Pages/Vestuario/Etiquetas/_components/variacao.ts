export interface VariacaoEncontrada {
  product_id: number;
  variation_id: number;
  name: string;
  type?: string;
  variation?: string;
  sub_sku?: string;
  /** Preço de venda com imposto, o que o caixa cobra. */
  selling_price?: number | string | null;
  /** Preço da tabela da loja, quando a busca leva `price_group`. */
  variation_group_price?: number | string | null;
}

// `DUMMY` é o nome da variação de produto sem grade no UltimatePOS.
export function rotuloDaVariacao(v: VariacaoEncontrada): string {
  return v.variation && v.variation !== 'DUMMY' ? v.variation : '';
}

/** Tamanho e cor da variação. "P/Preto" é a grade da compra: tamanho antes da barra, cor depois. */
export function tamanhoECor(v: VariacaoEncontrada): { tamanho: string; cor: string } {
  const rotulo = rotuloDaVariacao(v).trim();
  const [antes = '', ...resto] = rotulo.split('/').map((x) => x.trim());
  if (resto.length > 0 && antes !== '' && antes.length <= 10) return { tamanho: antes, cor: resto.join('/').slice(0, 30) };
  // Rótulo único comprido é cor, não tamanho: não cabe no campo Tam (10).
  return rotulo.length <= 10 ? { tamanho: rotulo, cor: '' } : { tamanho: '', cor: rotulo.slice(0, 30) };
}
