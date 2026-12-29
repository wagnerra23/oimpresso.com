// Papel comprado em kg na Nova compra: a linha mostra quantas folhas o peso dá e o Salvar manda o peso, com `em_kg`. Quem
// converte é o servidor (tests/Feature/Estoque/PapelEmKgTest.php). Cobre UC-SUPRI-140 (Suprimentos/Painel.casos.md).
// @covers-us US-ESTOQUE-040

import { expect, it } from 'vitest';
import { folhasDoPeso, linhaDaCompraParaServidor, linhaEmKg } from '@/Pages/Purchase/_components/numerosDaCompra';

const folha = { quantity: 10000, pp_without_discount: 0.76032, discount_percent: 0, item_tax: 0, purchase_price: 0.76032, purchase_price_inc_tax: 0.76032, kg_por_folha: 0.09504 };

it('UC-SUPRI-140 · 950,4 kg são 10.000 folhas, e passar para kg e voltar não muda o valor', () => {
  expect(folhasDoPeso(950.4, 0.09504)).toBe(10000);
  const kg = linhaEmKg(folha, true);
  expect(kg).toMatchObject({ em_kg: true, quantity: 950.4, pp_without_discount: 8, purchase_price_inc_tax: 8 });
  expect(kg.quantity * kg.purchase_price_inc_tax).toBeCloseTo(7603.2, 6);
  expect(linhaEmKg(kg, false)).toMatchObject({ em_kg: false, quantity: 10000, purchase_price_inc_tax: 0.76032 });
  expect(linhaEmKg(kg, true)).toBe(kg); // marcar de novo não divide outra vez
  expect(linhaDaCompraParaServidor(kg)).toMatchObject({ quantity: '950,4', pp_without_discount: '8', em_kg: true });
});

it('UC-SUPRI-140 · produto que não é papel cadastrado não passa para kg', () => {
  const comum = { ...folha, kg_por_folha: undefined };
  expect(linhaEmKg(comum, true)).toBe(comum);
});
