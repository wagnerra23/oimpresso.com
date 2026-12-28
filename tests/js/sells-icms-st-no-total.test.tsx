// ICMS-ST no total da venda (US-SELL-078 · UC-VST-07 a 09 em Sells/Create.casos.md). A conta é do servidor
// (tests/Feature/Sells/IcmsStNaVendaContratoTest.php); aqui, o que a tela pede, mostra e manda junto.
// Números à mão, os mesmos do Fiscal: 1.000,00 com MVA 40%, interna 18% e ICMS próprio 12% → ST 132,00; total 1.132,00.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, render, renderHook, screen } from '@testing-library/react';
import { camposDoIcmsSt, useIcmsSt } from '@/Pages/Sells/_components/icmsSt';
import { LinhaDoIcmsSt } from '@/Pages/Sells/_components/LinhaDoIcmsSt';
import { montarPayloadVenda, type VendaParaGravar } from '@/Pages/Sells/_components/v3/gravacao-dominio';

const consulta = (total = 1000) => ({
  location_id: 1, contact_id: 5, itens: [{ variation_id: 9, quantidade: 1, valor_unitario: total }], total_sem_st: total, frete: 0,
});
const responde = (icms_st: string) => vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ icms_st }) });

beforeEach(() => vi.useFakeTimers());
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });

describe('ICMS-ST no total da venda', () => {
  it('UC-VST-08 · empresa sem alíquota interna: nada é pedido, nada espera e nada vai com a venda', () => {
    const fetch = responde('132.00');
    vi.stubGlobal('fetch', fetch);
    const c = consulta();
    const { result } = renderHook(() => useIcmsSt(false, c));
    act(() => vi.advanceTimersByTime(1000));
    expect(fetch).not.toHaveBeenCalled();
    expect(result.current).toEqual({ valor: 0, calculando: false, erro: false });
    expect(camposDoIcmsSt(false, 132)).toEqual({});
  });

  it('UC-VST-07 · pede com o carrinho, segura o salvar e devolve o ST do servidor', async () => {
    const fetch = responde('132.00');
    vi.stubGlobal('fetch', fetch);
    const { result, rerender } = renderHook((c) => useIcmsSt(true, c), { initialProps: consulta(900) });
    expect(result.current.calculando).toBe(true);
    rerender(consulta(1000)); // mudou antes do tempo: só a última é pedida
    await act(async () => { await vi.advanceTimersByTimeAsync(250); });
    expect(fetch).toHaveBeenCalledTimes(1);
    expect(JSON.parse(fetch.mock.calls[0]![1].body as string)).toEqual(consulta(1000));
    expect(result.current).toEqual({ valor: 132, calculando: false, erro: false });
    expect(camposDoIcmsSt(true, result.current.valor)).toEqual({ icms_st_valor: 132 });

    rerender(consulta(2000)); // carrinho mudou: o valor antigo não serve para gravar
    expect(result.current.calculando).toBe(true);
  });

  it('UC-VST-09 · sem resposta avisa e não inventa valor', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('sem rede')));
    const c = consulta();
    const { result } = renderHook(() => useIcmsSt(true, c));
    await act(async () => { await vi.advanceTimersByTimeAsync(250); });
    expect(result.current).toEqual({ valor: 0, calculando: false, erro: true });
    render(<LinhaDoIcmsSt valor={0} erro formatar={String} />);
    expect(screen.getByRole('alert').textContent).toContain('Não deu para calcular o ICMS-ST');
  });

  it('UC-VST-07 · a linha só aparece com ST', () => {
    const { rerender } = render(<LinhaDoIcmsSt valor={0} erro={false} formatar={(n) => n.toFixed(2)} />);
    expect(screen.queryByTestId('linha-icms-st')).toBeNull();
    rerender(<LinhaDoIcmsSt valor={132} erro={false} formatar={(n) => n.toFixed(2)} />);
    expect(screen.getByTestId('linha-icms-st').textContent).toBe('ICMS-ST+ 132.00');
  });

  describe('Venda V3', () => {
    const venda = (icmsSt?: number): VendaParaGravar => ({
      locationId: 1, contactId: 5, transactionDate: '28/12/2026 10:00',
      itens: [{ productId: 3, variationId: 9, nome: 'Item', sku: 'I1', qtd: '1', preco: '1.000,00', desc: '0', acr: '0', enableStock: false, tipoProduto: 'single' }],
      descTipo: 'percentual', descVal: '0', acr: '0', frete: '0', pagamentos: [{ m: 'Dinheiro', v: '1.132,00' }],
      ...(icmsSt === undefined ? {} : { icmsSt }),
    });

    it('UC-VST-07 · total = itens + ST, e o ST vai junto', () => {
      const r = montarPayloadVenda(venda(132));
      if (!r.ok) throw new Error(r.motivo);
      expect(r.payload).toMatchObject({ final_total: 1132, icms_st_valor: 132 });
      expect(Number(r.payload.final_total) - Number(r.payload.icms_st_valor)).toBe(1000); // base da NF-e
    });

    it('UC-VST-08 · sem ST na empresa o payload é o de sempre', () => {
      const r = montarPayloadVenda(venda());
      if (!r.ok) throw new Error(r.motivo);
      expect(r.payload.final_total).toBe(1000);
      expect(r.payload).not.toHaveProperty('icms_st_valor');
    });
  });
});
