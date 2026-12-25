/** Autoatendimento: o terminal do cliente e o painel da loja, o que é da tela. Servidor: UC-VLOJ-680 a 687. */
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>, router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => visit(...a) }, usePage: () => ({ props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import Autoatendimento from '@/Pages/Loja/Autoatendimento/Index';
import { totalComSacolas, type Estado } from '@/Pages/Loja/Autoatendimento/_components/terminal';
import Painel, { type PainelProps } from '@/Pages/Loja/AutoatendimentoPainel/Index';

const responde = (...corpos: unknown[]) => {
  let n = 0;
  const f = vi.fn((_u: string, _o?: RequestInit) => { const c = corpos[Math.min(n++, corpos.length - 1)] as { status?: number }; const status = c?.status ?? 200; return Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(c) }); });
  vi.stubGlobal('fetch', f);
  return f;
};
const corpo = (f: ReturnType<typeof responde>, i: number) => JSON.parse(f.mock.calls[i]![1]?.body as string);
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.useRealTimers(); reload.mockReset(); visit.mockReset(); });

const terminal = { nome: 'Terminal 1', loja: 'Centro', empresa: 'Loja Fictícia', pix: false, prefixo: 'AUTO-' };
const vazio: Estado = { situacao: 'vazio', itens: [], pecas: 0, total: 0, chamou: false, sacola: { variation_id: 9, nome: 'Sacola', preco: 1.5 } };
const camiseta = { id: 1, variation_id: 11, nome: 'Camiseta P', quantidade: 2, preco: 72, cheio: 80, total: 144, tirar: false };
const montando: Estado = { ...vazio, situacao: 'montando', itens: [camiseta], pecas: 2, total: 144 };

describe('Terminal', () => {
  it('UC-LAUTO-01 · passa a peça, escolhe sacolas e fecha com o total que está na tela; o código vai para o caixa', async () => {
    const f = responde(montando, { ...montando, situacao: 'aguardando', codigo: 'K7M2P', total: 147, conferir: false });
    render(<Autoatendimento terminal={terminal} estado={vazio} />);
    fireEvent.change(screen.getByLabelText('Passe a etiqueta da primeira peça no leitor'), { target: { value: ' CAM-P ' } });
    fireEvent.click(botao('Incluir'));
    expect(await screen.findByText('2 x Camiseta P')).toBeTruthy();
    expect(corpo(f, 0)).toEqual({ codigo: 'CAM-P' });
    fireEvent.click(botao('Terminei'));
    fireEvent.click(botao('Mais uma sacola'));
    fireEvent.click(botao('Mais uma sacola'));
    // 144,00 + 2 × 1,50 = 147,00
    expect(screen.getByText(/Total R\$\s147,00/)).toBeTruthy();
    fireEvent.click(botao('Ir para o pagamento'));
    expect(await screen.findByText('K7M2P')).toBeTruthy();
    expect(corpo(f, 1)).toEqual({ total: 147, sacolas: 2, cpf: '' });
    expect(screen.queryByRole('button', { name: 'Pagar no Pix agora' })).toBeNull();
    expect(totalComSacolas({ total: 0.1, sacola: { variation_id: 1, nome: '', preco: 0.1 } }, 2)).toBe(0.3);
  });

  it('UC-LAUTO-02 · tirar espera a atendente e segura o Terminei', async () => {
    const f = responde({ ...montando, itens: [{ ...camiseta, tirar: true }] });
    render(<Autoatendimento terminal={terminal} estado={montando} />);
    fireEvent.click(botao('Tirar Camiseta P'));
    expect(await screen.findByText('Esperando a atendente liberar.')).toBeTruthy();
    expect(corpo(f, 0)).toEqual({ variation_id: 11, manter: false });
    expect(botao('Terminei').disabled).toBe(true);
    expect(botao('Ficar com Camiseta P').disabled).toBe(false);
  });

  it('UC-LAUTO-03 · sacola largada avisa e limpa para o próximo cliente', async () => {
    vi.useFakeTimers();
    const f = responde(montando, vazio);
    render(<Autoatendimento terminal={terminal} estado={montando} />);
    await act(async () => { await vi.advanceTimersByTimeAsync(105_000); });
    expect(screen.getByText(/Ainda está aí\?/)).toBeTruthy();
    f.mockClear();
    await act(async () => { await vi.advanceTimersByTimeAsync(20_000); });
    expect(f.mock.calls.some(([u]) => u === '/loja/autoatendimento/recomecar')).toBe(true);
    expect(screen.queryByText('2 x Camiseta P')).toBeNull();
  });

  it('UC-LAUTO-01 · sorteado espera a conferência; com Pix, mostra o QR; sem terminal, pede o código', async () => {
    const { rerender } = render(<Autoatendimento key="a" terminal={{ ...terminal, pix: true }} estado={{ ...montando, situacao: 'aguardando', codigo: 'K7M2P', conferir: true }} />);
    expect(screen.getByText(/vai conferir suas peças/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Pagar no Pix agora' })).toBeNull();
    responde({ copia_cola: '00020126' });
    rerender(<Autoatendimento key="b" terminal={{ ...terminal, pix: true }} estado={{ ...montando, situacao: 'aguardando', codigo: 'K7M2P', conferir: false }} />);
    fireEvent.click(botao('Pagar no Pix agora'));
    expect(await screen.findByLabelText('QR code do Pix')).toBeTruthy();
    rerender(<Autoatendimento key="c" terminal={null} estado={null} />);
    expect(botao('Ligar').disabled).toBe(true);
  });
});

const painel: PainelProps = {
  lojas: { 1: 'Centro' }, codigo: '', aberto: null, formas: { dinheiro: 'Dinheiro', cartao: 'Cartão', pix: 'Pix' }, pixNoBanco: false, permissoes: { atende: true, liga: true },
  hoje: { pagos: 1, valor: 297, largados: 0, conferidos: 0, diferentes: 0, retiradas: 0 }, terminais: [],
  agora: { chamadas: [{ id: 3, onde: 'Terminal 1, Centro', desde: '' }], retiradas: [{ id: 21, onde: 'Terminal 2, Centro', peca: 'Calça 38' }], pedidos: [] },
};
const pedido = { id: 5, codigo: 'K7M2P', situacao: 'aguardando', total: 297, conferir: true, com_cpf: true, expira_em: '2026-12-25 10:20:00', motivo: null, venda_id: null, retiradas: [], itens: [{ nome: 'Camiseta P', sku: 'CAM-P', quantidade: 2, total: 144 }] };

describe('Painel da loja', () => {
  it('UC-LAUPA-01 · libera a peça daquele terminal e responde a chamada', async () => {
    const f = responde({ ok: true });
    render(<Painel {...painel} />);
    fireEvent.click(botao('Liberar'));
    await waitFor(() => expect(f.mock.calls[0]![0]).toBe('/loja/autoatendimento/painel/retiradas/21'));
    expect(corpo(f, 0)).toEqual({ libera: true });
    fireEvent.click(botao('Estou indo'));
    await waitFor(() => expect(f.mock.calls[1]![0]).toBe('/loja/autoatendimento/painel/terminais/3/atender'));
  });

  it('UC-LAUPA-02 · sorteado não tem botão de receber; diferente pede o motivo; conferido recebe', async () => {
    const f = responde({ ok: true });
    const { rerender } = render(<Painel {...painel} codigo="K7M2P" aberto={pedido} />);
    expect(screen.queryByRole('button', { name: 'Dinheiro' })).toBeNull();
    fireEvent.click(botao('Está diferente'));
    expect(botao('Cancelar o pedido').disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('O que estava diferente'), { target: { value: 'Uma calça a mais' } });
    fireEvent.click(botao('Cancelar o pedido'));
    await waitFor(() => expect(corpo(f, 0)).toEqual({ certo: false, motivo: 'Uma calça a mais' }));
    rerender(<Painel {...painel} codigo="K7M2P" aberto={{ ...pedido, conferir: false }} />);
    fireEvent.click(botao('Dinheiro'));
    await waitFor(() => expect(corpo(f, 1)).toEqual({ forma: 'dinheiro' }));
  });

  it('UC-LAUPA-03 · liga o terminal e mostra o código uma vez', async () => {
    const f = responde({ id: 1, codigo: 'ABCD2345' });
    render(<Painel {...painel} />);
    fireEvent.click(botao('Ligar um terminal'));
    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Entrada' } });
    fireEvent.click(botao('Gerar o código'));
    expect((await screen.findByTestId('codigo-do-terminal')).textContent).toBe('ABCD2345');
    expect(corpo(f, 0)).toEqual({ nome: 'Entrada', conferir_a_cada: 10, minutos: 20, sacola_variation_id: null, location_id: 1 });
    fireEvent.click(botao('Já digitei'));
    expect(screen.queryByTestId('codigo-do-terminal')).toBeNull();
  });
});
