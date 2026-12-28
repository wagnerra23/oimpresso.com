/** Franquias: o que é da tela. Servidor: UC-VLOJ-688 a 697. */
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>, router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => visit(...a) }, usePage: () => ({ props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import Franquias, { type FranquiasProps } from '@/Pages/Loja/Franquias/Index';
import { quantidadesDoPasso, type PedidoAberto } from '@/Pages/Loja/Franquias/_components/franquia';

const responde = (...corpos: unknown[]) => {
  let n = 0;
  const f = vi.fn((_u: string, _o?: RequestInit) => { const c = corpos[Math.min(n++, corpos.length - 1)] as { status?: number }; const status = c?.status ?? 200; return Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(c) }); });
  vi.stubGlobal('fetch', f);
  return f;
};
const corpo = (f: ReturnType<typeof responde>, i: number) => JSON.parse(f.mock.calls[i]![1]?.body as string);
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
const semBotao = (nome: string | RegExp) => expect(screen.queryByRole('button', { name: nome })).toBeNull();
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); visit.mockReset(); });

const conta = {
  franqueado_id: 7, nome: 'Moda Sul', vendas: 13580.23, devolucoes: 345.67, base: 13234.56, royalties_pct: 5, fundo_pct: 2, minimo: 500, pelo_minimo: false, royalties: 661.73, fundo: 264.69, total: 926.42,
  partes: [{ de: 'Loja A', vendas: 13580.23, devolucoes: 345.67 }], vencimento: '2026-12-10', pode_fechar: true, falta_relatorio: false, relatorio: null, fechado: null,
};
const props: FranquiasProps = {
  rede: true, mes: '2026-11', mesAtual: '2026-12', hoje: '2026-12-05', fundoDoAno: 0, pedidos: [], aberto: null, situacoes: { enviado: 'Esperando aprovação', aprovado: 'Aprovado' }, lojas: { 1: 'CD', 2: 'Loja A' }, tabelas: {}, podePedir: true, contas: [conta],
  franqueados: [{ id: 7, nome: 'Moda Sul', lojas: [{ id: 2, nome: 'Loja A' }], de_fora: false, contact_id: 3, royalties_pct: 5, fundo_pct: 2, minimo: 500, dia_vencimento: 10, tabela: null, inicio: '2026-01-01', fim: null }],
};
const item = { id: 91, nome: 'Vestido P', sku: 'V-P', pedida: 6, aprovada: 5, separada: null, preco: 50, saldos: { 1: 3 } };
const pedido: PedidoAberto = { id: 12, franqueado_id: 7, situacao: 'aprovado', total: 250, observacao: null, motivo: null, de_fora: false, origem_id: null, venda_id: null, transferencia_id: null, conta: null, itens: [item] };

describe('Franquias', () => {
  it('UC-LFRAN-01 · mostra a conta inteira, pede confirmação com o valor e fecha o mês escolhido', async () => {
    const f = responde({ id: 1 });
    render(<Franquias {...props} />);
    for (const v of [/13\.234,56/, /661,73/, /264,69/, /926,42/]) expect(screen.getAllByText(v).length).toBeGreaterThan(0);
    fireEvent.click(botao('Fechar novembro de 2026'));
    expect(f).not.toHaveBeenCalled();
    expect(screen.getByText(/lançar R\$\s926,42 a receber de Moda Sul/)).toBeTruthy();
    fireEvent.click(botao('Sim, fechar'));
    await waitFor(() => expect(f.mock.calls[0]![0]).toBe('/loja/franquias/7/fechar'));
    expect(corpo(f, 0)).toEqual({ mes: '2026-11' });
  });

  it('UC-LFRAN-01 · fechado avisa a venda que mudou depois; pago não oferece desfazer', () => {
    const { rerender } = render(<Franquias {...props} contas={[{ ...conta, pode_fechar: false, fechado: { id: 4, quando: '', conta: 'aberto', mudou: 100 } }]} />);
    expect(screen.getByRole('alert').textContent).toMatch(/mudou R\$\s100,00/);
    expect(botao('Desfazer')).toBeTruthy();
    rerender(<Franquias {...props} contas={[{ ...conta, pode_fechar: false, fechado: { id: 5, quando: '', conta: 'quitado', mudou: 0 } }]} />);
    semBotao('Desfazer');
    expect(screen.getByText('Paga')).toBeTruthy();
  });

  it('UC-LFRAN-02 · o franqueado vê a conta e pede, sem os botões da rede', () => {
    render(<Franquias {...props} rede={false} lojas={{}} />);
    expect(screen.getAllByText(/926,42/).length).toBeGreaterThan(0);
    expect(botao('Pedir mercadoria')).toBeTruthy();
    semBotao('Novo franqueado');
    semBotao(/^Fechar/);
    expect(screen.queryByText('Franqueados')).toBeNull();
  });

  it('UC-LFRAN-03 · separar parte do que a loja tem, e não sai da loja do franqueado', async () => {
    expect(quantidadesDoPasso([item], 'separar', '1')).toEqual({ 91: 3 });
    expect(quantidadesDoPasso([{ ...item, saldos: {} }], 'separar', '1')).toEqual({ 91: 0 });
    expect(quantidadesDoPasso([item], 'aprovar', null)).toEqual({ 91: 6 });
    const f = responde({ ok: true });
    render(<Franquias {...props} aberto={pedido} />);
    expect((screen.getByLabelText('Separar Vestido P') as HTMLInputElement).value).toBe('3');
    fireEvent.click(botao('Peças separadas'));
    await waitFor(() => expect(f.mock.calls[0]![0]).toBe('/loja/franquias/pedidos/12/separar'));
    expect(corpo(f, 0)).toEqual({ origem_id: 1, itens: [{ id: 91, quantidade: 3 }] });
  });

  it('UC-LFRAN-03 · separado: só cobra a mercadoria se a rede marcar', async () => {
    const f = responde({ ok: true });
    render(<Franquias {...props} aberto={{ ...pedido, situacao: 'separado' }} />);
    fireEvent.click(botao('Mandar para a loja dele'));
    await waitFor(() => expect(corpo(f, 0)).toEqual({ vencimento: null }));
    fireEvent.click(botao(/Cobrar a mercadoria/));
    fireEvent.click(botao('Mandar para a loja dele'));
    await waitFor(() => expect(corpo(f, 1)).toEqual({ vencimento: '2026-12-05' }));
  });
});
