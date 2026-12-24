// Editar venda com carnê e o motivo da recusa. Servidor: tests/Feature/Domain/Loja/EditarVendaComCarneTest.php.
import { useState } from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import RefazerCarne, { type CarneDaVenda, type PedidoDeRefazer } from '@/Pages/Sells/_components/RefazerCarne';
import { motivoDaRecusa } from '@/Lib/recusaDoServidor';

const CARNE: CarneDaVenda = { maxParcelas: 48, parcelas: [
  { numero: 1, valor: 25, vencimento: '2027-01-24', recebida: true }, { numero: 2, valor: 25, vencimento: '2027-02-24', recebida: false },
  { numero: 3, valor: 25, vencimento: '2027-03-24', recebida: false }] };
afterEach(cleanup);

describe('Editar venda com carnê', () => {
  it('UC-CARNEED-01 · mostra as parcelas e só pede para refazer quando a pessoa marca, começando pelas que faltam', () => {
    let pedido: PedidoDeRefazer | null = null;
    const Tela = () => {
      const [v, setV] = useState<PedidoDeRefazer | null>(null);
      pedido = v;
      return <RefazerCarne carne={CARNE} valor={v} onChange={setV} />;
    };
    render(<Tela />);
    expect(screen.getByLabelText('Parcelas do carnê').textContent).toContain('1 de 3 · 24/01/2027 · recebida');
    expect(pedido).toBeNull();
    fireEvent.click(screen.getByRole('checkbox'));
    expect(pedido).toEqual({ quantidade: 2, primeiro: '2027-02-24' });
    fireEvent.change(screen.getByLabelText('Número de parcelas'), { target: { value: '99' } });
    expect(pedido).toEqual({ quantidade: 48, primeiro: '2027-02-24' });
    expect(screen.getByText(/As recebidas ficam como estão/)).toBeTruthy();
    fireEvent.click(screen.getByRole('checkbox'));
    expect(pedido).toBeNull();
  });

  it('UC-CARNEED-02 · a recusa em JSON vira o motivo; o resto segue como erro', () => {
    expect(motivoDaRecusa({ status: 422, data: '{"success":0,"msg":"Venda cancelada."}' })).toBe('Venda cancelada.');
    expect(motivoDaRecusa({ status: 200, data: { success: 0, msg: 'Prazo vencido.' } })).toBe('Prazo vencido.');
    expect(motivoDaRecusa({ status: 500, data: '{"success":0,"msg":"x"}' })).toBeNull();
    expect(motivoDaRecusa({ status: 422, data: '<html>' })).toBeNull();
    expect(motivoDaRecusa({ status: 200, data: '{"success":1,"msg":"ok"}' })).toBeNull();
  });
});
