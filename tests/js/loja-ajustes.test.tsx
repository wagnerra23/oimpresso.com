/** Ajuste e bainha: mandar a peça com o preço do serviço e entregar o pronto. Servidor: AjusteEBainhaTest.php (UC-VLOJ-358 a 362). */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: vi.fn(), get: vi.fn() } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const enviarJson = vi.fn();
vi.mock('@/Lib/enviarJson', () => ({ enviarJson: (...a: unknown[]) => enviarJson(...a) }));
import Ajustes, { type AjustesProps } from '@/Pages/Loja/Ajustes/Index';

afterEach(() => { cleanup(); enviarJson.mockReset(); });
const ajuste = {
  id: 9, numero: 'AJ2026/0001', peca: 'Calça — P', o_que: 'Bainha 98 cm', cliente: 'Ana Fictícia', celular: null, costureira: 'Dona', prazo: '2026-12-30', atrasado: false, valor: 20, situacao: 'pronto' as const,
  venda: { id: 1, numero: 'V-1' }, cobranca_id: null, mensagem: 'Está pronto.',
};
const props: AjustesProps = { situacao: 'pronto', contagem: { costureira: 0, pronto: 1, entregue: 0 }, ajustes: [ajuste], venda: null, procurou: false, servicos: [], costureiras: [], formas: { pix: 'Pix' }, hoje: '2026-12-24' };

describe('Ajuste e bainha', () => {
  it('UC-LAJU-01 · o pronto cobrado diz quanto receber e entrega com a forma', async () => {
    enviarJson.mockResolvedValue({ ok: true, dados: {}, erros: {} });
    render(<Ajustes {...props} />);
    fireEvent.click(screen.getByText(/Receber R\$\s20,00 e entregar/));
    await waitFor(() => expect(enviarJson).toHaveBeenCalledWith('/loja/ajustes/9/entregar', { forma: 'pix' }));
  });
  it('UC-LAJU-02 · manda a peça da venda como cortesia e só libera com prazo e o que fazer', async () => {
    enviarJson.mockResolvedValue({ ok: true, dados: { id: 1 }, erros: {} });
    render(<Ajustes {...props} ajustes={[]} venda={{ id: 1, numero: 'V-1', cliente: 'Ana', pecas: [{ linha: 5, nome: 'Calça — P', livres: 1 }] }} />);
    const mandar = screen.getByText('Mandar para a costureira') as HTMLButtonElement;
    expect(mandar.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('O que fazer'), { target: { value: 'Bainha 98 cm' } });
    fireEvent.change(screen.getByLabelText('Pronto até'), { target: { value: '2026-12-30' } });
    fireEvent.click(mandar);
    await waitFor(() => expect(enviarJson).toHaveBeenCalledWith('/loja/ajustes', expect.objectContaining({ linha: 5, servico_id: null, valor: 0 })));
  });
});
