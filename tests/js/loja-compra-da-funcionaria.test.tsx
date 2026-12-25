/** Compra da funcionária: o limite trava a folha e não trava o pagamento na hora. Servidor: CompraDaFuncionariaTest.php (UC-VLOJ-363 a 367). */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: vi.fn(), get: vi.fn() } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const enviarJson = vi.fn();
vi.mock('@/Lib/enviarJson', () => ({ enviarJson: (...a: unknown[]) => enviarJson(...a) }));
import CompraDaFuncionaria from '@/Pages/Loja/CompraDaFuncionaria/Index';

afterEach(() => { cleanup(); enviarJson.mockReset(); vi.unstubAllGlobals(); });
const props = { funcionarias: [{ user_id: 5, nome: 'Ana', contact_id: 9, desconto_pct: 30, limite: 150, deve: 0, livre: 150 }], usuarios: [], lojas: { 1: 'Centro' }, formas: { folha: 'Descontar na folha', pix: 'Pix' }, podeDefinir: false };

describe('Compra da funcionária', () => {
  it('UC-LFUN-01 · lê a etiqueta, soma pelo preço dela, avisa o que passa do limite e registra dentro dele', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ pecas: [{ variation_id: 1, nome: 'Blusa — P', sku: 'BL-P', estoque: 5, cheio: 100, preco: 70 }] }) }));
    enviarJson.mockResolvedValue({ ok: true, dados: { venda_id: 1, total: 140 }, erros: {} });
    render(<CompraDaFuncionaria {...props} />);
    for (let i = 0; i < 3; i += 1) {
      fireEvent.change(screen.getByLabelText('Peça'), { target: { value: 'BL-P' } });
      fireEvent.click(await screen.findByText(/Blusa — P · R\$\s70,00 \(de/));
    }
    expect(screen.getByRole('alert').textContent).toMatch(/Passa do limite dela em R\$\s60,00/);
    expect((screen.getByText('Registrar compra') as HTMLButtonElement).disabled).toBe(true);
    const qtd = screen.getByLabelText('Quantidade de Blusa — P');
    fireEvent.change(qtd, { target: { value: '2' } });
    fireEvent.blur(qtd);
    fireEvent.click(screen.getByText('Registrar compra'));
    await waitFor(() => expect(enviarJson).toHaveBeenCalledWith('/loja/compra-da-funcionaria', expect.objectContaining({ user_id: 5, forma: 'folha', itens: [{ variation_id: 1, quantidade: 2 }] })));
    expect(await screen.findByText(/registrada para descontar na folha/)).toBeTruthy();
  });
});
