/** Reservas e pedidos: a conta, a peça lida duas vezes e o destino do sinal. Servidor: ReservasEPedidosTest.php (UC-VLOJ-350 a 357). */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: ({ children, ...r }: { children: React.ReactNode }) => <a {...r}>{children}</a>, router: { reload: vi.fn(), get: vi.fn() }, usePage: () => ({ props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const enviarJson = vi.fn();
vi.mock('@/Lib/enviarJson', () => ({ enviarJson: (...a: unknown[]) => enviarJson(...a) }));

import DetalheDoPedido from '@/Pages/Loja/Pedidos/_components/DetalheDoPedido';
import { contaDoPedido, passaDoEstoque, somarPecas, type PedidoAberto } from '@/Pages/Loja/Pedidos/_components/pedido';

afterEach(() => { cleanup(); enviarJson.mockReset(); });

const peca = { variation_id: 1, nome: 'Blusa — P', quantidade: 2, preco: 80, estoque: 5 };
const pedido: PedidoAberto = {
  id: 7, numero: 'RS-0007', cliente: 'Ana Fictícia', origem: 'Balcão', etapa: 'reservado', etapa_nome: 'Reservado', entrega: false, ate: '2026-12-31', vencido: false, total: 240, sinal: 50, falta: 190,
  itens: [{ nome: 'Blusa — P', sku: 'BL-P', quantidade: 3, preco: 80 }], celular: '48999990000', endereco: null, frete: 0, observacao: null, reservado_em: '2026-12-24', forma_combinada: null, forma_combinada_codigo: null,
  sinal_forma: 'Pix', sinal_destino: null, venda: null, mensagem: 'Oi, Ana! Reservei para você.',
};
const props = { formas: { pix: 'Pix' }, formasDoSinal: { pix: 'Pix' }, hoje: '2026-12-24', onFechar: vi.fn(), onMudou: vi.fn() };

describe('Reservas e pedidos', () => {
  it('UC-LPED-01 · soma em centavos, com frete e sinal, e avisa quando o sinal passa', () => {
    expect(contaDoPedido([{ ...peca, preco: 79.9 }], 15, 50)).toEqual({ total: 174.8, falta: 124.8, sinalPassa: false });
    expect(contaDoPedido([peca], 0, 161).sinalPassa).toBe(true);
  });
  it('UC-LPED-02 · a mesma peça lida de novo soma, e passa do estoque na sexta', () => {
    const lista = somarPecas([peca], [{ ...peca, quantidade: 4 }, { ...peca, variation_id: 2, quantidade: 1 }]);
    expect(lista.map((p) => p.quantidade)).toEqual([6, 1]);
    expect(lista.map(passaDoEstoque)).toEqual([true, false]);
  });
  it('UC-LPED-03 · concluir recebe só o que falta; cancelar manda o sinal para o crédito se ninguém escolher', async () => {
    enviarJson.mockResolvedValue({ ok: true, dados: {}, erros: {} });
    render(<DetalheDoPedido {...props} pedido={pedido} permissoes={{ criar: true, dinheiro: false }} />);
    expect(screen.getByText('Nada é enviado sozinho: quem manda é você.')).toBeTruthy();
    fireEvent.click(screen.getByText('Cliente buscou'));
    expect(screen.getByText(/Receber R\$\s190,00 em/)).toBeTruthy();
    fireEvent.click(screen.getByText('Fazer a venda e entregar'));
    await waitFor(() => expect(enviarJson).toHaveBeenLastCalledWith('/loja/pedidos/7/concluir', { forma: 'pix', vencimento: null }));
    fireEvent.click(screen.getByText('Cancelar'));
    fireEvent.click(screen.getByText('Cancelar e soltar as peças'));
    await waitFor(() => expect(enviarJson).toHaveBeenLastCalledWith('/loja/pedidos/7/cancelar', { destino: 'credito', forma: null }));
    expect(screen.queryByText('Desfazer a venda')).toBeNull();
  });
});
