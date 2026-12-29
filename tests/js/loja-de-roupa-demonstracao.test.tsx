// Loja de roupa: o que o ensaio da demonstração pelas telas achou (24/12/2026).
// @covers-us UC-VET-25 UC-S13 UC-S14 UC-SCAIXA-24 UC-SCAIXA-25
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const post = vi.fn();
let props: Record<string, unknown> = {};
vi.mock('@inertiajs/react', () => ({
  Deferred: ({ children }: any) => <>{children}</>,
  Head: () => null,
  router: { get: vi.fn(), visit: vi.fn(), reload: vi.fn(), post: (...a: unknown[]) => post(...a) },
  usePage: () => ({ props }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@/Pages/Sells/_components/AbasVendas', () => ({ default: () => null }));

import SellsCaixaIndex from '@/Pages/Sells/Caixa/Index';
import PaymentRow from '@/Pages/Sells/_components/PaymentRow';
import { pedeSerieDaBusca } from '@/Pages/Sells/_components/precoDaBusca';
import { emEstoque } from '@/Pages/Sells/_components/emEstoque';
import { tamanhoECor } from '@/Pages/Vestuario/Etiquetas/_components/variacao';

const caixa = {
  porFormaPagamento: [{ key: 'cash', label: 'Dinheiro', icon: 'cash', clearing: 'imediato', count: 1, total: 296 }],
  porOrigem: [], totalDia: 416, countDia: 3, aReceberDia: 120, caixaAberto: false, cashRegisterId: null, dateSelected: '2026-12-24',
  turno: null, locais: [{ id: 5, nome: 'Loja do Centro' }, { id: 6, nome: 'Loja do Shopping' }],
  permissions: { view: true, open: true, close: true },
};
beforeEach(() => { post.mockReset(); props = { ...caixa }; });
afterEach(() => cleanup());

const variacao = (variation?: string) => ({ product_id: 1, variation_id: 2, name: 'Camiseta', variation });

describe('UC-VET-25 · tamanho e cor da etiqueta', () => {
  it('"P/Preto" é tamanho P e cor Preto; rótulo só com tamanho ou só com cor continua certo', () => {
    expect(tamanhoECor(variacao('P/Preto'))).toEqual({ tamanho: 'P', cor: 'Preto' });
    expect(tamanhoECor(variacao('GG / Azul Marinho'))).toEqual({ tamanho: 'GG', cor: 'Azul Marinho' });
    expect(tamanhoECor(variacao('M'))).toEqual({ tamanho: 'M', cor: '' });
    expect(tamanhoECor(variacao('Azul Marinho'))).toEqual({ tamanho: '', cor: 'Azul Marinho' });
    expect(tamanhoECor(variacao('DUMMY'))).toEqual({ tamanho: '', cor: '' });
  });
});

describe('UC-S13 · a busca da venda fala como a loja', () => {
  it('o saldo sai sem as casas do banco', () => {
    expect(emEstoque('10.0000', 'Un')).toBe('10 Un em estoque');
    expect(emEstoque(2.5, 'm')).toBe('2,5 m em estoque');
    expect(emEstoque(undefined)).toBe('0 em estoque');
  });
  it('UC-SEDIT-50 · só pede série o produto que controla série ou já tem peça registrada', () => {
    expect(pedeSerieDaBusca({ enable_sr_no: 0 })).toBe(false);
    expect(pedeSerieDaBusca({ enable_sr_no: 1 })).toBe(true);
    expect(pedeSerieDaBusca({ enable_sr_no: 0, pede_serie: 1 })).toBe(true);
  });
});

describe('UC-S14 · venda no cartão não pede o que a loja não pode guardar', () => {
  it('pede final, NSU e tipo; número inteiro, validade e código de segurança não existem', () => {
    const mudar = vi.fn();
    render(
      <PaymentRow payment={{ amount: 100, method: 'card', paid_on: '', account_id: null, note: '' }} index={0} paymentTypes={{ card: 'Cartão' }} accounts={{}}
        defaultDatetime="24/12/2026 10:00" onChange={mudar} onRemove={() => {}} removable={false} />,
    );
    for (const nao of ['CVV', 'Validade', 'Nome no cartão', 'Nº do cartão']) expect(screen.queryByText(nao)).toBeNull();
    fireEvent.change(screen.getByLabelText('Final do cartão'), { target: { value: '4111 1111 1111 1234' } });
    expect(mudar).toHaveBeenCalledWith(0, 'card_number', '1234');
  });
});

describe('UC-SCAIXA-24 · a soma do dia fecha com o fiado', () => {
  it('mostra o que ficou a receber entre as formas e o faturado; sem fiado, a linha não aparece', () => {
    const { rerender } = render(<SellsCaixaIndex />);
    expect(screen.getByText('A receber (venda a prazo)').parentElement?.textContent).toContain('120,00');
    props = { ...caixa, aReceberDia: 0 };
    rerender(<SellsCaixaIndex key="2" />);
    expect(screen.queryByText('A receber (venda a prazo)')).toBeNull();
  });
});

describe('UC-SCAIXA-25 · abrir o caixa na própria tela', () => {
  it('manda o troco em português e a loja escolhida', () => {
    render(<SellsCaixaIndex />);
    fireEvent.change(screen.getByLabelText('Quanto há de troco na gaveta?'), { target: { value: '100' } });
    fireEvent.change(screen.getByLabelText('Loja'), { target: { value: '6' } });
    fireEvent.click(screen.getByRole('button', { name: 'Abrir caixa e vender' }));
    expect(post).toHaveBeenCalledWith('/cash-register', { amount: '100,00', location_id: '6' }, expect.anything());
  });

  it('sem permissão de vender, não oferece abrir', () => {
    props = { ...caixa, permissions: { view: true, open: false, close: false } };
    render(<SellsCaixaIndex />);
    expect(screen.queryByRole('button', { name: /Abrir caixa/ })).toBeNull();
    expect(screen.getByText('Nenhum caixa aberto para você.')).toBeTruthy();
  });
});
