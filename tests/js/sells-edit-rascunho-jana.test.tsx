/**
 * Cobre UC-JUNICA-36 (resources/js/Pages/Jana/TelaUnica.casos.md).
 * Edição da venda · a quantidade, o preço e o desconto que a Jana preencheu na conversa (UC-JUNICA-36).
 *
 * A edição abre com a quantidade da Jana já na linha e uma faixa com o antes → depois e o total que o servidor
 * calculou. O Salvar é o de sempre (PUT /pos/{id}) e leva o rascunho e o total mostrado, que o servidor confere.
 * Se a pessoa mexeu na venda depois, o Salvar não leva o rascunho. Venda que mudou depois: nada é trocado.
 */
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

const put = vi.fn();
vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    Head: () => null,
    Deferred: ({ children }: { children: unknown }) => children,
    Link: ({ children }: { children: unknown }) => children,
    router: { put: (...a: unknown[]) => put(...a), post: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: {}, url: '/sells/7/edit' }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = React.useState(inicial);
      const setData = (k: string | Record<string, unknown>, v?: unknown) =>
        typeof k === 'string' ? set((d) => ({ ...d, [k]: v })) : set(k);
      return { data, setData, processing: false, errors: {} };
    },
  };
});
vi.mock('@/Hooks/usePageProps', () => ({ useAuth: () => null, useBusiness: () => null }));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/ProductSearchAutocomplete', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/CommissionSplitEditor', () => ({ default: () => null }));

import SellsEdit, { type SellsEditPageProps } from '@/Pages/Sells/Edit';
import type { RascunhoJanaVenda } from '@/Pages/Sells/_components/rascunhoJanaVenda';

const rascunho: RascunhoJanaVenda = {
  id: 46,
  itens: [{ linha: 501, rotulo: 'Item 1 (Banner), quantidade', de: '2', para: '3' }],
  total: { de: '100.00', para: '150.00' },
  vencido: false,
  erro: null,
};

function props(r: RascunhoJanaVenda | null, linha: Record<string, string> = {}): SellsEditPageProps {
  return {
    saleId: 7,
    headline: { id: 7, invoice_no: 'JV0007', type: 'sell', status: 'final', current_stage_key: null },
    permissions: { editPrice: true, editDiscount: true, update: true },
    urls: { submit: '/pos/7', cancel: '/sells/7', back: '/sells' },
    rascunhoJana: r,
    form: {
      transaction: {
        id: 7, invoice_no: 'JV0007', transaction_date: '2026-12-15 10:00:00', status: 'final', contact_id: 3,
        location_id: 1, final_total: 100, discount_type: 'fixed', discount_amount: 0, tax_id: null, tax_amount: 0,
        shipping_details: '', shipping_address: '', shipping_charges: 0, shipping_status: null, additional_notes: '',
        invoice_scheme_id: null, pay_term_number: null, pay_term_type: null, commission_split: null,
      },
      sellDetails: [{
        transaction_sell_lines_id: 501, product_id: 9, variation_id: 19, product_name: 'Banner', quantity_ordered: '2.0000',
        unit_price_before_discount: '50.0000', sell_price_inc_tax: '50.0000', line_discount_amount: '0', line_discount_type: 'fixed', item_tax: '0',
        ...linha,
      }],
      taxes: {}, commissionAgents: [], customerGroups: {}, posSettings: {}, invoiceSchemes: [], defaultInvoiceScheme: null,
      redeemDetails: [], permissions: { editDiscount: true, editPrice: true }, shippingStatuses: {}, warranties: [],
      statuses: { final: 'Final' }, salesOrders: [], paymentTypes: {}, accounts: [], paymentLines: [], isOrderRequestEnabled: false,
      customerDue: '0', users: [], customer: null,
    },
  } as unknown as SellsEditPageProps;
}

const faixa = () => document.querySelector('[data-contract="rascunho-venda-jana"]') as HTMLElement | null;
/** O texto da faixa com o espaço do Intl (R$ ) virado espaço comum. */
const texto = () => (faixa()?.textContent ?? '').replace(/\u00a0/g, ' ');
const salvar = () => fireEvent.submit(screen.getByRole('button', { name: /Salvar venda/ }).closest('form')!);
const enviado = () => put.mock.calls[0]![1] as Record<string, unknown>;

beforeEach(() => put.mockReset());

describe('quantidade preenchida pela Jana', () => {
  it('abre com a quantidade da Jana e mostra o antes → depois e o total', () => {
    render(<SellsEdit {...props(rascunho)} />);
    expect(texto()).toContain('A Jana preencheu: Item 1 (Banner), quantidade de 2 para 3');
    expect(texto()).toContain('O total vai de R$ 100,00 para R$ 150,00.');
    expect(texto()).toContain('não volta pelo Desfazer');
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).value).toBe('3');
  });

  it('o Salvar leva a quantidade, o rascunho e o total mostrado', () => {
    render(<SellsEdit {...props(rascunho)} />);
    salvar();
    expect(put).toHaveBeenCalledTimes(1);
    expect(enviado()).toMatchObject({ rascunho: 46, total_mostrado: '150.00', calcular_total_no_servidor: 1 });
    expect((enviado().products as { quantity: string }[])[0]!.quantity).toBe('3,0000');
  });

  it('mexeu na venda depois: o Salvar não leva o rascunho', () => {
    render(<SellsEdit {...props(rascunho)} />);
    fireEvent.change(document.querySelector('input[type="number"][step="1"]')!, { target: { value: '4' } });
    expect(texto()).toContain('Você mudou a venda depois');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
    expect(enviado()).not.toHaveProperty('total_mostrado');
  });

  it('descartar volta a quantidade gravada e o Salvar não leva o rascunho', () => {
    render(<SellsEdit {...props(rascunho)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Descartar o que a Jana preencheu' }));
    expect(faixa()).toBeNull();
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).value).toBe('2');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
  });

  it('venda que mudou depois: nada é trocado e a tela avisa', () => {
    render(<SellsEdit {...props({ ...rascunho, vencido: true, total: null })} />);
    expect(faixa()).toBeNull();
    expect(document.querySelector('[data-contract="rascunho-venda-jana-vencido"]')?.textContent).toContain('Nada foi trocado');
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).value).toBe('2');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
  });

  it('sem rascunho, nada muda', () => {
    render(<SellsEdit {...props(null)} />);
    expect(faixa()).toBeNull();
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
  });
});

const comDesconto: RascunhoJanaVenda = {
  id: 47,
  itens: [],
  desconto: { de: '0.00', para: '10.00', de_tipo: 'fixed', para_tipo: 'percentage', de_rotulo: 'sem desconto', para_rotulo: '10%' },
  total: { de: '100.00', para: '90.00' },
  vencido: false,
  erro: null,
};
const valorDesconto = () => (document.getElementById('discount_amount') as HTMLInputElement).value;

describe('desconto preenchido pela Jana', () => {
  it('abre com o desconto da Jana e mostra o antes → depois e o total', () => {
    render(<SellsEdit {...props(comDesconto)} />);
    expect(texto()).toContain('A Jana preencheu: desconto da venda de sem desconto para 10%');
    expect(texto()).toContain('O total vai de R$ 100,00 para R$ 90,00.');
    expect(texto()).toContain('o desconto não volta pelo Desfazer');
    expect(valorDesconto()).toBe('10');
    // A quantidade gravada fica.
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).value).toBe('2');
  });

  it('o Salvar leva o desconto percentual, o rascunho e o total mostrado', () => {
    render(<SellsEdit {...props(comDesconto)} />);
    salvar();
    expect(enviado()).toMatchObject({ rascunho: 47, total_mostrado: '90.00', discount_type: 'percentage' });
    expect(Number(String(enviado().discount_amount).replace(',', '.'))).toBe(10);
  });

  it('mudou o desconto depois: o Salvar não leva o rascunho', () => {
    render(<SellsEdit {...props(comDesconto)} />);
    fireEvent.change(document.getElementById('discount_amount')!, { target: { value: '5' } });
    expect(texto()).toContain('Você mudou a venda depois');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
  });

  it('descartar volta o desconto gravado e o Salvar não leva o rascunho', () => {
    render(<SellsEdit {...props(comDesconto)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Descartar o que a Jana preencheu' }));
    expect(faixa()).toBeNull();
    expect(valorDesconto()).toBe('0');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
    expect(enviado()).toMatchObject({ discount_type: 'fixed' });
  });

  it('quantidade e desconto juntos: as duas linhas e o aviso dos dois', () => {
    render(<SellsEdit {...props({ ...comDesconto, itens: rascunho.itens, total: { de: '100.00', para: '135.00' } })} />);
    expect(texto()).toContain('quantidade de 2 para 3');
    expect(texto()).toContain('desconto da venda de sem desconto para 10%');
    expect(texto()).toContain('a quantidade e o desconto não voltam');
  });
});

const comPreco: RascunhoJanaVenda = {
  id: 48,
  itens: [],
  precos: [{ linha: 501, rotulo: 'Item 1 (Banner), preço', de: '50.00', para: '60.00', de_rotulo: 'R$ 50,00', para_rotulo: 'R$ 60,00' }],
  total: { de: '100.00', para: '120.00' },
  vencido: false,
  erro: null,
};
const linhaEnviada = () => (enviado().products as Record<string, string>[])[0]!;

describe('preço preenchido pela Jana', () => {
  it('abre com o preço da Jana e mostra o antes → depois e o total', () => {
    render(<SellsEdit {...props(comPreco)} />);
    expect(texto()).toContain('A Jana preencheu: Item 1 (Banner), preço de R$ 50,00 para R$ 60,00');
    expect(texto()).toContain('O total vai de R$ 100,00 para R$ 120,00.');
    expect(texto()).toContain('o preço não volta pelo Desfazer');
  });

  it('o Salvar leva o preço novo, o rascunho e o total mostrado', () => {
    render(<SellsEdit {...props(comPreco)} />);
    salvar();
    expect(enviado()).toMatchObject({ rascunho: 48, total_mostrado: '120.00' });
    expect(linhaEnviada()).toMatchObject({ unit_price: '60,0000', unit_price_inc_tax: '60,0000', quantity: '2,0000' });
  });

  it('com desconto e imposto no item, o valor da linha sai do preço novo como na tela', () => {
    // 50 com 10% de desconto = 45, imposto 4,50 (10%) → 49,50. Preço 60: 54 + 5,40 = 59,40.
    render(<SellsEdit {...props(comPreco, { line_discount_amount: '10', line_discount_type: 'percentage', item_tax: '4.5000', sell_price_inc_tax: '49.5000' })} />);
    salvar();
    expect(linhaEnviada()).toMatchObject({ unit_price: '60,0000', unit_price_inc_tax: '59,4000', item_tax: '5,4000' });
  });

  it('descartar volta o preço e os valores gravados e o Salvar não leva o rascunho', () => {
    render(<SellsEdit {...props(comPreco, { line_discount_amount: '10', line_discount_type: 'percentage', item_tax: '4.5000', sell_price_inc_tax: '49.5000' })} />);
    fireEvent.click(screen.getByRole('button', { name: 'Descartar o que a Jana preencheu' }));
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
    expect(linhaEnviada()).toMatchObject({ unit_price: '50,0000', unit_price_inc_tax: '49,5000', item_tax: '4,5000' });
  });

  it('quantidade, preço e desconto juntos: o aviso dos três', () => {
    render(<SellsEdit {...props({ ...comPreco, itens: rascunho.itens, desconto: comDesconto.desconto })} />);
    expect(texto()).toContain('a quantidade, o preço e o desconto não voltam');
  });
});

// UC-SEDIT-20 (Sells/Edit.casos.md) — item com adicional: a quantidade fica travada na tela e o Salvar
// devolve o adicional como está (o servidor apagaria a linha dele sem isso).
describe('item com adicional', () => {
  const comAdicional = {
    modifiers: [{ id: 601, product_id: 11, variation_id: 12, quantity: '2.0000', unit_price_inc_tax: '3.0000' }],
  } as unknown as Record<string, string>;

  it('a quantidade fica travada e a tela diz por quê', () => {
    render(<SellsEdit {...props(null, comAdicional)} />);
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).disabled).toBe(true);
    expect(screen.getByText('Com adicional: a quantidade não muda aqui.')).toBeTruthy();
  });

  it('o Salvar devolve o adicional', () => {
    render(<SellsEdit {...props(null, comAdicional)} />);
    salvar();
    expect((enviado().products as Record<string, unknown>[])[0]).toMatchObject({ modifier_sell_line_id: [601], modifier_quantity: [2] });
  });

  it('item sem adicional segue editável', () => {
    render(<SellsEdit {...props(null)} />);
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).disabled).toBe(false);
  });
});
