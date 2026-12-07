/**
 * Prazo de entrega prometido ao cliente na CV (UC-CVPRZ-01 · UC-CVPRZ-03 · UC-CVPRZ-04).
 *
 * Âncora: CASOS-REAIS-EXTREME.md CR-EXT-08 ("Preciso para dia 14") e o perfil da Extreme (prazo prometido
 * em 91% das vendas). A calculadora manda o prazo como `data_prazo`; a lista de OS marca a atrasada e
 * filtra/ordena pelo servidor (OrdemController::index — `atrasadas=1`, `ordem=prazo`).
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children }: { children: unknown }) => children,
  router: { get: (...a: unknown[]) => get(...a), reload: vi.fn(), replace: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual/ordens' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({
  default: () => null,
}));

import Index from '@/Pages/ComunicacaoVisual/Index';
import Ordens from '@/Pages/ComunicacaoVisual/Ordens';

const resposta = (status: number, corpo: unknown) => ({ ok: true, status, json: () => Promise.resolve(corpo) });

const os = (id: number, etapa: string, prazo: string | null) => ({
  id, numero: `OS-2026-0000${id}`, etapa, proximas: [], prazo, concluida_em: null, orcamento: null, cliente: null,
});

afterEach(() => {
  vi.restoreAllMocks();
  get.mockReset();
});

describe('CV · prazo prometido', () => {
  it('UC-CVPRZ-01 · o prazo escolhido na calculadora vai como data_prazo ao conferir', async () => {
    globalThis.fetch = vi.fn().mockResolvedValueOnce(resposta(200, { subtotal: 120, total: 120, itens: [] })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Prazo de entrega prometido'), { target: { value: '2026-12-14' } });
    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.click(screen.getByRole('button', { name: /Conferir no servidor/ }));

    await waitFor(() => expect((globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls.length).toBe(1));
    const corpo = JSON.parse((globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0][1].body);
    expect(corpo.data_prazo).toBe('2026-12-14');
  });

  it('UC-CVPRZ-03 · só a OS em aberto com prazo passado ganha o selo Atrasada; o filtro pede atrasadas=1', () => {
    render(
      <Ordens
        hoje="2026-12-07"
        ordens={[os(1, 'producao', '2026-12-05'), os(2, 'arte', '2026-12-07'), os(3, 'arte', null)]}
        contagem={{ atrasadas: 1 }}
      />,
    );

    expect(screen.getByTestId('atrasada-1').textContent).toBe('Atrasada');
    expect(screen.queryByTestId('atrasada-2')).toBeNull();
    expect(screen.queryByTestId('atrasada-3')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: /^Atrasadas/ }));
    expect(get).toHaveBeenCalledWith('/comunicacao-visual/ordens', { atrasadas: '1' }, expect.anything());
  });

  it('UC-CVPRZ-04 · "Prazo mais perto primeiro" pede ordem=prazo ao servidor', () => {
    render(<Ordens hoje="2026-12-07" ordens={[os(1, 'arte', '2026-12-20')]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Prazo mais perto primeiro' }));
    expect(get).toHaveBeenCalledWith('/comunicacao-visual/ordens', { ordem: 'prazo' }, expect.anything());
  });
});
