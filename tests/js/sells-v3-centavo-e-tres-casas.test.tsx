/**
 * Venda V3 — a mesma medida custa o mesmo no orçamento e na venda, e a soma das linhas é o total
 * (Sells/CreateV3.casos.md · UC-V464 · UC-V465).
 *
 * @covers-us US-SELL-081
 *
 * CONTA À MÃO
 *   3 × 0,73 × 2,37 = 5,1903 m² → 5,190 (3 casas); a R$ 50,00 = 259,50. Com 4 casas dava 259,52.
 *   3 linhas de 0,155 m² a R$ 45,00 = 6,975 cada → 6,98 na linha; 3 × 6,98 = 20,94. Somar antes dava 20,93.
 * O segundo caminho é inteiro (BigInt, sem float): escala a medida e arredonda meio para cima na mão.
 */
import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

import { casasDaQuantidadeMedida, quantidadeFaturada, totalDaLinha } from '@/Pages/Sells/_components/v3/calculo-item';
import { LancarItem, type ItemLancado } from '@/Pages/Sells/_components/v3/LancarItem';
import { meioParaCima, parseBR } from '@/Pages/Sells/_components/v3/numeros';
import { montarPayloadVenda, totalDoFechamento, totalParaGravar, type ItemParaGravar, type VendaParaGravar } from '@/Pages/Sells/_components/v3/gravacao-dominio';

const SEM_EXECUTANTES: never[] = [];
const lona = { sku: 'LONA', nome: 'Lona 440 g', un: 'M2', preco: 50, estoque: 50, tipo: 'produto' as const, ean: null, fabrica: null, categoria: null };
const digitar = (rotulo: string, value: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value } });
const adicionar = () => screen.getByRole('button', { name: 'Adicionar à venda' }) as HTMLButtonElement;

function lancar(medidas: [string, string, string], un = 'M2') {
  const onConfirmar = vi.fn<(i: ItemLancado) => void>();
  render(<LancarItem produto={{ ...lona, un }} executantes={SEM_EXECUTANTES} podeEditarPreco piso={null} gravando onFechar={() => {}} onConfirmar={onConfirmar} />);
  digitar('Peças', medidas[0]);
  digitar('Altura', medidas[1]);
  digitar('Largura', medidas[2]);
  return onConfirmar;
}

/** n/10^de → inteiro em 10^para, meio para cima. */
const escala = (n: bigint, de: number, para: number) => {
  const d = 10n ** BigInt(de - para);
  return (n + d / 2n) / d;
};

const item = (qtd: string, preco: string, extra: Partial<ItemParaGravar> = {}): ItemParaGravar => ({
  productId: 1, variationId: 2, nome: 'Lona', sku: 'LONA', qtd, preco, desc: '0', acr: '0', enableStock: true, tipoProduto: 'single', ...extra,
});
const venda = (itens: ItemParaGravar[], extra: Partial<VendaParaGravar> = {}): VendaParaGravar => ({
  locationId: 1, contactId: 2, transactionDate: '18/01/2027 10:00', itens, descTipo: 'percentual', descVal: '0', acr: '0', frete: '0', pagamentos: [], ...extra,
});

describe('UC-V464 · três casas no m², como o orçamento', () => {
  it('3 peças de 0,73 × 2,37 m a R$ 50,00: 5,19 m² e R$ 259,50', () => {
    const onConfirmar = lancar(['3', '0,73', '2,37']);
    expect(screen.getAllByText('R$ 259,50').length).toBeGreaterThan(0);
    fireEvent.click(adicionar());
    expect(onConfirmar.mock.calls[0]?.[0]).toMatchObject({ qtd: '5,19', dimensoes: { pecas: 3, altura: 0.73, largura: 2.37, area: 5.19 } });
  });

  it('o milímetro não se perde na empresa que mostra 2 casas: 1 peça de 1,234 × 1,000 m', () => {
    const onConfirmar = lancar(['1', '1,234', '1,000']);
    fireEvent.click(adicionar());
    expect(onConfirmar.mock.calls[0]?.[0].qtd).toBe('1,234');
    expect(casasDaQuantidadeMedida(12, 'm²', 2)).toBe(2);
    expect(casasDaQuantidadeMedida(1.5, 'm²', 0)).toBe(1);
  });

  it('peça que não chega a 0,001 m² avisa e não entra; com peças bastantes, entra', () => {
    lancar(['1', '0,02', '0,02']);
    expect(screen.getByText('Peça pequena demais para cobrar por área')).toBeTruthy();
    expect(adicionar().disabled).toBe(true);
    digitar('Peças', '10');
    expect(screen.queryByText('Peça pequena demais para cobrar por área')).toBeNull();
    expect(adicionar().disabled).toBe(false);
  });

  it('controle: a peça fina de 0,50 × 0,004 m segue valendo, e m³ mantém 4 casas', () => {
    expect(quantidadeFaturada(true, 1, 0.5 * 0.004, 0, 'm²')).toBe(0.002);
    expect(quantidadeFaturada(true, 1, 0.5 * 0.1 * 0.009, 0, 'm³')).toBe(0.0005);
  });

  it('dois caminhos: a área em float bate com a conta em inteiros em 20 mil medidas', () => {
    let n = 7;
    const sorteia = (max: number) => (n = (n * 48271) % 2147483647) % max + 1;
    for (let i = 0; i < 20000; i++) {
      const [p, a, l] = [sorteia(40), sorteia(6000), sorteia(6000)]; // peças e milímetros
      const aMao = Number(escala(BigInt(p * a) * BigInt(l), 6, 3)) / 1000;
      expect(quantidadeFaturada(true, p, (a / 1000) * (l / 1000), 0, 'm²'), `${p} × ${a} × ${l} mm`).toBe(aMao);
    }
  });
});

describe('UC-V465 · a soma das linhas é o total', () => {
  it('três linhas de meio centavo: 6,98 cada, 20,94 no total, no pagamento e no que grava', () => {
    const v = venda([item('0,155', '45,00'), item('0,155', '45,00'), item('0,155', '45,00')]);
    expect(totalDaLinha(0.155, 45, 0)).toBe(6.98);
    expect(totalParaGravar(v)).toBe(20.94);
    const r = montarPayloadVenda(v);
    expect(r.ok && r.payload.final_total).toBe(20.94);
  });

  it('desconto em % também sai em centavos: 10,01 com 50% mostra − 5,01 e fecha em 5,00', () => {
    expect(totalParaGravar(venda([item('1', '10,01')], { descVal: '50' }))).toBe(5);
  });

  it('o arredondamento não depende do float: 1,005 sobe para 1,01', () => {
    expect(meioParaCima(1.005, 2)).toBe(1.01);
    expect(meioParaCima(-1.005, 2)).toBe(-1.01);
    expect(meioParaCima(0, 2)).toBe(0);
  });

  it('dois caminhos: quantidade × preço − desconto bate com a conta em inteiros em 20 mil linhas', () => {
    let n = 11;
    const sorteia = (max: number) => (n = (n * 48271) % 2147483647) % max + 1;
    for (let i = 0; i < 20000; i++) {
      const [q, p, d] = [sorteia(60000), sorteia(50000), sorteia(3) === 1 ? sorteia(9999) : 0]; // milésimos de m², centavos, centésimos de %
      const aMao = Number(escala(BigInt(q) * BigInt(p) * BigInt(10000 - d), 9, 2)) / 100;
      expect(totalDaLinha(q / 1000, p / 100, d / 100), `${q} ${p} ${d}`).toBe(aMao);
    }
  });

  it('venda antiga que somava antes de arredondar: sem mudança o total não muda; mudou, soma as linhas', () => {
    const itens = [item('0,155', '45,00'), item('0,155', '45,00'), item('0,155', '45,00')];
    const valores = { total: 20.93, arredondamento: 0, imposto: null, embalagem: null, despesas: [], pontos: 0, icmsSt: 0 };
    const reaberta = { valores, inicial: { itens, descTipo: 'percentual' as const, descVal: '0', frete: '0' } };
    const igual = totalDoFechamento({ ...venda(itens), reaberta });
    expect(igual.total).toBe(20.93);
    expect(igual.linhas).toEqual([{ rotulo: 'Arredondamento das linhas', valor: -0.01 }]);
    const mudou = totalDoFechamento({ ...venda([...itens, item('1', '10,00')]), reaberta });
    expect(mudou).toMatchObject({ total: 30.94, linhas: [] });
    expect(parseBR('20,94') + 10).toBeCloseTo(mudou.total, 10);
  });
});
