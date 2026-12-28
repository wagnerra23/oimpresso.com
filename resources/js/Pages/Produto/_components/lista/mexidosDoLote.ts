// O que a pessoa mexeu em cada produto da edição em massa, e o envio só com isso (UC-PBULK-18).
//
// Mandar o produto inteiro gravava a categoria, a marca, o imposto e os locais de quando a tela abriu, por cima do que
// outra pessoa tivesse mudado nesse meio-tempo, também nos produtos em que ninguém mexeu aqui.

import { quantosPrecos } from './precosDoLote';
import type { PrecosMexidos } from './precosDoLote';

export interface LinhaDoLote {
  category_id: number | null;
  sub_category_id: number | null;
  brand_id: number | null;
  tax: number | null;
  product_locations: number[];
  variations: Record<number, PrecosMexidos>;
}

/** O produto como o servidor entregou. */
interface ComoVeio {
  id: number;
  categoryId: number | null;
  subCategoryId: number | null;
  brandId: number | null;
  tax: number | null;
  productLocations: number[];
}

export type EnvioDaLinha = Partial<Pick<LinhaDoLote, 'category_id' | 'sub_category_id' | 'brand_id' | 'tax' | 'variations'>> & {
  locais_novos?: number[];
  locais_tirados?: number[];
};

const fora = (de: number[], outros: number[]) => de.filter((id) => !outros.includes(id));

export function mudancasDe(p: ComoVeio, linha: LinhaDoLote): number {
  const mudouLocal = fora(linha.product_locations, p.productLocations).length + fora(p.productLocations, linha.product_locations).length > 0;
  return [linha.category_id !== p.categoryId, linha.sub_category_id !== p.subCategoryId, linha.brand_id !== p.brandId, linha.tax !== p.tax, mudouLocal]
    .filter(Boolean).length + Object.values(linha.variations).reduce((n, m) => n + quantosPrecos(m), 0);
}

function envioDe(p: ComoVeio, linha: LinhaDoLote): EnvioDaLinha {
  const novos = fora(linha.product_locations, p.productLocations);
  const tirados = fora(p.productLocations, linha.product_locations);
  const precos = Object.entries(linha.variations).filter(([, m]) => quantosPrecos(m) > 0);
  return {
    // A subcategoria é da categoria: mexeu numa, vão as duas, para não sobrar subcategoria de outra categoria.
    ...(linha.category_id !== p.categoryId || linha.sub_category_id !== p.subCategoryId ? { category_id: linha.category_id, sub_category_id: linha.sub_category_id } : {}),
    ...(linha.brand_id !== p.brandId ? { brand_id: linha.brand_id } : {}),
    ...(linha.tax !== p.tax ? { tax: linha.tax } : {}),
    ...(novos.length > 0 ? { locais_novos: novos } : {}),
    ...(tirados.length > 0 ? { locais_tirados: tirados } : {}),
    ...(precos.length > 0 ? { variations: Object.fromEntries(precos) } : {}),
  };
}

/** Só os produtos mexidos, e de cada um só o que mudou. */
export function soOQueMexeu(produtos: ComoVeio[], linhas: Record<number, LinhaDoLote>): Record<number, EnvioDaLinha> {
  const envio: Record<number, EnvioDaLinha> = {};
  for (const p of produtos) {
    const linha = linhas[p.id];
    if (linha && mudancasDe(p, linha) > 0) envio[p.id] = envioDe(p, linha);
  }
  return envio;
}
