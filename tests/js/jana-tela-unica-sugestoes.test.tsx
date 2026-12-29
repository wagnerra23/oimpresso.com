/** "Sugestões da Jana" em Tarefas (UC-JUNICA-72). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { router } from '@inertiajs/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { reload: vi.fn(), post: vi.fn() },
}));

import TarefasDaJana from '@/Pages/Jana/_components/unica/TarefasDaJana';

const dono = {
  ehDono: true, resumo: null, semana: { a: 1 }, relatorio: null, propostas: [], decididas: [], motivosRecusa: [],
  objetivos: [], envioLigado: false, emPausa: false, trabalhos: [], rotinas: [], desfazer: [], valoresParaConfirmar: [],
};
const sugestao = {
  chave: 'clientes_parados',
  titulo: 'Ver os clientes que pararam de comprar',
  porque: '2 clientes sem comprar há mais de 90 dias.',
  pedido: 'Levante os clientes que pararam de comprar há 90 dias',
};
const montar = (sugestoes: object[], onPedir?: (t: string) => void) =>
  render(<TarefasDaJana dono={{ ...dono, sugestoes } as never} onAbrirFicha={() => {}} onPedir={onPedir} />);

beforeEach(() => vi.mocked(router.post).mockClear());
afterEach(cleanup);

describe('UC-JUNICA-72: Sugestões da Jana', () => {
  it('UC-JUNICA-72: recolhido com a contagem, depois dos resultados; cada sugestão diz o título e o porquê', () => {
    montar([sugestao], vi.fn());
    const grupo = screen.getByText('Sugestões da Jana (1)').closest('details')!;
    expect(grupo.open).toBe(false);
    expect(grupo.textContent).toContain('2 clientes sem comprar há mais de 90 dias.');
    expect(grupo.textContent).toContain('Ver os clientes que pararam de comprar');
    const resumos = Array.from(document.querySelectorAll('summary')).map((s) => s.textContent);
    expect(resumos.indexOf('Sugestões da Jana (1)')).toBe(resumos.indexOf('Resultados da semana e do mês') + 1);
  });

  it('UC-JUNICA-72: "Pode fazer" manda o pedido para a conversa e avisa que pediu', () => {
    const onPedir = vi.fn();
    montar([sugestao], onPedir);
    fireEvent.click(screen.getByRole('button', { name: 'Pode fazer: Ver os clientes que pararam de comprar' }));
    expect(onPedir).toHaveBeenCalledWith('Levante os clientes que pararam de comprar há 90 dias');
    const lista = screen.getByRole('list', { name: 'Sugestões da Jana' });
    expect(within(lista).getByRole('status').textContent).toBe('Pedi na conversa. A tarefa aparece aqui quando a Jana começar.');
    expect(router.post).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-72: "Agora não" avisa o motor; sem conversa não há "Pode fazer"; sem sugestão não há grupo', () => {
    montar([sugestao]);
    expect(screen.queryByRole('button', { name: /^Pode fazer/ })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Agora não: Ver os clientes que pararam de comprar' }));
    expect(router.post).toHaveBeenCalledWith('/forja/motor/sugestoes/clientes_parados/agora-nao', {}, expect.objectContaining({ preserveScroll: true }));
    cleanup();
    montar([]);
    expect(screen.queryByText(/Sugestões da Jana/)).toBeNull();
  });
});
