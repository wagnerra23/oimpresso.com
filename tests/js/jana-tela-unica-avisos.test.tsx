/** "Avisos da Jana" em Tarefas (UC-JUNICA-45). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { reload: vi.fn(), post: vi.fn() },
}));

import TarefasDaJana from '@/Pages/Jana/_components/unica/TarefasDaJana';

const dono = {
  ehDono: true, resumo: null, semana: null, relatorio: null, propostas: [], decididas: [], motivosRecusa: [],
  objetivos: [], envioLigado: false, emPausa: false, trabalhos: [], rotinas: [], desfazer: [], valoresParaConfirmar: [],
};
const aviso = (id: number, desvio: number, unidade = 'un') => ({
  id, meta: `Vendas ${id}`, unidade, projetado: 100, realizado: 100 + desvio, desvio_pct: desvio, data_ref: '2026-12-16',
});
const montar = (avisos: object[], onPedir?: (t: string) => void) =>
  render(<TarefasDaJana dono={{ ...dono, avisos } as never} onAbrirFicha={() => {}} onPedir={onPedir} />);

afterEach(cleanup);

describe('UC-JUNICA-45: Avisos da Jana', () => {
  it('UC-JUNICA-45: recolhido com a contagem; cada aviso diz o desvio, o previsto e o realizado', () => {
    montar([aviso(1, -18), aviso(2, 40)], vi.fn());
    const grupo = screen.getByText('Avisos da Jana (2)').closest('details')!;
    expect(grupo.open).toBe(false);
    expect(grupo.textContent).toContain('Vendas 1 está 18% abaixo do previsto');
    expect(grupo.textContent).toContain('Vendas 2 está 40% acima do previsto');
    expect(grupo.textContent).toContain('Previsto até 16/12: 100 · realizado: 82');
  });

  it('UC-JUNICA-45: "Perguntar" leva o aviso para a conversa', () => {
    const onPedir = vi.fn();
    montar([aviso(1, -18)], onPedir);
    fireEvent.click(screen.getByRole('button', { name: 'Perguntar: Vendas 1 está 18% abaixo do previsto' }));
    expect(onPedir).toHaveBeenCalledWith('Vendas 1 está 18% abaixo do previsto');
  });

  it('UC-JUNICA-45: sem como perguntar (a IA fora) não há botão; sem aviso não há grupo', () => {
    montar([aviso(1, -18)]);
    expect(screen.getByText('Avisos da Jana (1)')).toBeTruthy();
    expect(screen.queryByRole('button', { name: /^Perguntar/ })).toBeNull();
    cleanup();
    montar([]);
    expect(screen.queryByText(/Avisos da Jana/)).toBeNull();
  });
});
