// Vale-presente: a tela (/loja/vales-presente) e o campo no pagamento da venda. Servidor: tests/Feature/Domain/Loja/ValePresenteTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn() }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import ValePresente, { type ValePresenteProps } from '@/Pages/Loja/ValePresente/Index';
import ValesPresente from '@/Pages/Sells/_components/ValesPresente';
import { camposDosVales, pagoComVales } from '@/Pages/Sells/_components/valesPresente';

const PROPS: ValePresenteProps = {
  vales: [{ id: 3, final: '9ABC', valor: 100, saldo: 20, validade: '2027-06-30', para: 'Ana', comprador: null, vendido_em: '2026-12-24', situacao: 'valendo' }],
  busca: '', totais: { valendo: 20, vencido: 0 }, recebidoHoje: [{ forma: 'Dinheiro', valor: 100 }], foraDoTurno: [{ forma: 'Dinheiro', valor: 40 }], formas: { cash: 'Dinheiro', card: 'Cartão' }, lojas: { 1: 'Centro' }, contas: null, podeCancelar: true,
};
const responde = (status: number, corpo: unknown) => vi.fn((_url: string, _o?: RequestInit) => Promise.resolve({ ok: status < 300, status, json: () => Promise.resolve(corpo) }));
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

describe('Vale-presente', () => {
  it('UC-VALEP-01 · vende, mostra o código inteiro uma vez e oferece a impressão', async () => {
    const fetch = responde(200, { id: 8, codigo: 'VP-2222-3333-4444', valor: 150, validade: null });
    vi.stubGlobal('fetch', fetch);
    render(<ValePresente {...PROPS} />);
    fireEvent.click(screen.getByRole('button', { name: 'Vender vale' }));
    const gerar = screen.getByRole('button', { name: 'Receber e gerar o vale' }) as HTMLButtonElement;
    expect(gerar.disabled).toBe(true); // sem valor não vende
    const valor = screen.getByLabelText('Valor (R$)');
    fireEvent.change(valor, { target: { value: '150,00' } });
    fireEvent.blur(valor);
    fireEvent.click(gerar);
    await waitFor(() => expect(screen.getByTestId('vale-vendido').textContent).toContain('VP-2222-3333-4444'));
    expect(screen.getByRole('link', { name: 'Imprimir vale' }).getAttribute('href')).toBe('/loja/vales-presente/8/papel');
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string)).toEqual({ valor: 150, metodo: 'cash', location_id: '1', validade: null, para: null, account_id: null });
  });

  it('UC-VALEP-02 · mostra o que a loja deve, avisa o que foi recebido sem turno aberto e consulta o saldo', async () => {
    vi.stubGlobal('fetch', responde(422, { message: 'Este vale-presente venceu em 01/12/2026.' }));
    render(<ValePresente {...PROPS} />);
    expect(screen.getByText('A loja deve em vales')).toBeTruthy();
    expect(screen.getByText(/Recebido sem turno aberto: Dinheiro R\$\s40,00\. Some à parte ao contar a gaveta/)).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Código do vale'), { target: { value: 'VP-2222-3333-4444' } });
    fireEvent.click(screen.getByRole('button', { name: 'Consultar' }));
    expect((await screen.findByRole('alert')).textContent).toContain('venceu em 01/12/2026');
  });

  it('UC-VALEP-03 · cancelar diz quanto devolver; sem permissão o botão fica parado com o motivo', async () => {
    vi.stubGlobal('fetch', vi.fn((url: string) => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(url.endsWith('/extrato') ? { movimentos: [{ tipo: 'uso', valor: -80, quando: '2026-12-24 10:00:00', venda: '0042', quem: 'Bia' }] } : { devolver: 20 }) })));
    const { rerender } = render(<ValePresente {...PROPS} podeCancelar={false} />);
    fireEvent.click(screen.getByRole('button', { name: 'Abrir o vale final 9ABC' }));
    expect(await screen.findByText(/Usado na venda 0042/)).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Cancelar vale' }) as HTMLButtonElement).disabled).toBe(true);
    rerender(<ValePresente {...PROPS} />);
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar vale' }));
    expect(await screen.findByText(/Devolva R\$\s20,00 em Dinheiro/)).toBeTruthy();
  });

  it('UC-VALEP-04 · na venda, cada vale paga até onde dá e só o usado vai para o servidor', () => {
    const vales = [{ codigo: 'VP-A', saldo: 20 }, { codigo: 'VP-B', saldo: 100 }, { codigo: 'VP-C', saldo: 5 }];
    expect(pagoComVales(vales, 79.9)).toEqual([20, 59.9, 0]); // 20 + 59,90 = 79,90
    expect(camposDosVales(vales, [20, 59.9, 0])).toEqual({ vales_presente: [{ codigo: 'VP-A', valor: 20 }, { codigo: 'VP-B', valor: 59.9 }] });
    expect(camposDosVales([], [])).toEqual({});
    expect(pagoComVales([{ codigo: 'X', saldo: 0.3 }], 0.1 + 0.2)).toEqual([0.3]);
  });

  it('UC-VALEP-05 · no campo da venda: Enter confere o vale, o repetido é recusado e "Tirar" tira', async () => {
    vi.stubGlobal('fetch', responde(200, { codigo: 'VP-2222-3333-4444', saldo: 100, validade: null }));
    const onChange = vi.fn();
    const { rerender } = render(<ValesPresente vales={[]} pagos={[]} finalizada onChange={onChange} />);
    const campo = () => screen.getByLabelText('Vale-presente');
    fireEvent.change(campo(), { target: { value: 'vp222233334444' } });
    fireEvent.keyDown(campo(), { key: 'Enter' });
    await waitFor(() => expect(onChange).toHaveBeenCalledWith([{ codigo: 'VP-2222-3333-4444', saldo: 100 }]));

    const vale = { codigo: 'VP-2222-3333-4444', saldo: 100 };
    rerender(<ValesPresente vales={[vale]} pagos={[80]} finalizada onChange={onChange} />);
    expect(screen.getByTestId('vales-presente').textContent).toMatch(/final 4444: paga R\$\s80,00, sobram R\$\s20,00/);
    fireEvent.change(campo(), { target: { value: 'vp222233334444' } });
    fireEvent.keyDown(campo(), { key: 'Enter' });
    expect((await screen.findByRole('alert')).textContent).toBe('Este vale já está na venda.');
    fireEvent.click(screen.getByRole('button', { name: 'Tirar o vale final 4444' }));
    expect(onChange).toHaveBeenLastCalledWith([]);
  });
});
