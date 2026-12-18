/** "Peça uma tarefa" em Tarefas (UC-JUNICA-44). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { reload: vi.fn(), post: vi.fn() },
}));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat } from '@/Pages/Jana/_components/AssistantUiChat';
import TarefasDaJana from '@/Pages/Jana/_components/unica/TarefasDaJana';

const dono = {
  ehDono: true, resumo: null, semana: null, relatorio: null, propostas: [], decididas: [], motivosRecusa: [],
  objetivos: [], envioLigado: false, emPausa: false, trabalhos: [], rotinas: [], desfazer: [], valoresParaConfirmar: [],
};

function stream() {
  const corpo = [
    { type: 'start', user_message_id: 1 },
    { type: 'chunk', content: 'Comecei.' },
    { type: 'end', assistant_message_id: 2, chars: 8, cartoes: [] },
  ].map((e) => `data: ${JSON.stringify(e)}\n\n`).join('');
  const bytes = new TextEncoder().encode(corpo);
  const f = vi.fn().mockImplementation(async () => {
    let lido = false;
    return {
      ok: true,
      status: 200,
      body: { getReader: () => ({ read: async () => (lido ? { done: true, value: undefined } : ((lido = true), { done: false, value: bytes })) }) },
    };
  });
  vi.stubGlobal('fetch', f);
  return f;
}

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-44: "Peça uma tarefa" em Com a Jana', () => {
  it('UC-JUNICA-44: o texto vai para a conversa, o campo esvazia e diz onde a tarefa aparece', () => {
    const onPedir = vi.fn();
    render(<TarefasDaJana dono={dono as never} onAbrirFicha={() => {}} onPedir={onPedir} />);
    const campo = screen.getByRole('textbox', { name: 'Pedir uma tarefa' });
    const botao = screen.getByRole('button', { name: 'Pedir uma tarefa' });
    expect((botao as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(campo, { target: { value: '  Liste quem parou de comprar  ' } });
    fireEvent.click(botao);
    expect(onPedir).toHaveBeenCalledWith('Liste quem parou de comprar');
    expect((campo as HTMLInputElement).value).toBe('');
    expect(screen.getByRole('status').textContent).toContain('Pedi na conversa');
  });

  it('UC-JUNICA-44: sem como pedir (a IA fora), o campo não aparece', () => {
    render(<TarefasDaJana dono={dono as never} onAbrirFicha={() => {}} />);
    expect(screen.queryByRole('textbox', { name: 'Pedir uma tarefa' })).toBeNull();
    expect(screen.getByText('Nenhuma tarefa agora. Peça uma na conversa.')).toBeTruthy();
  });

  it('UC-JUNICA-44: na conversa, cada pedido novo vira mensagem da pessoa; o de quando abriu não reenvia', async () => {
    const f = stream();
    const { rerender } = render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto pedidoDeFora={{ vez: 1, texto: 'Antigo' }} />);
    expect(f).not.toHaveBeenCalled();
    rerender(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto pedidoDeFora={{ vez: 2, texto: 'Liste quem parou de comprar' }} />);
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1));
    expect(String(f.mock.calls[0]![1].body)).toContain('Liste quem parou de comprar');
  });

  it('UC-JUNICA-44: com a IA fora, o pedido não vai', async () => {
    const f = stream();
    const { rerender } = render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto semResposta />);
    rerender(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto semResposta pedidoDeFora={{ vez: 1, texto: 'Oi' }} />);
    await new Promise((r) => setTimeout(r, 20));
    expect(f).not.toHaveBeenCalled();
  });
});

describe('UC-JUNICA-13: a linha da tarefa na forma do protótipo', () => {
  const longo = 'Levantar quem parou de comprar nos últimos seis meses e montar a lista com o telefone de cada cliente';
  const trabalho = { id: 9, titulo: longo, estado: 'em_andamento', proxima_acao: 'Cruzando as vendas', passos: [{ estado: 'feito' }, { estado: 'fazendo' }], pode_marcar_feito: true };

  it('UC-JUNICA-13: o título fica numa linha só e inteiro no title; a linha abre as etapas', () => {
    render(<TarefasDaJana dono={{ ...dono, trabalhos: [trabalho] } as never} onAbrirFicha={() => {}} />);
    const titulo = screen.getByTitle(longo);
    expect(titulo.textContent).toBe(longo);
    expect(titulo.className).toContain('truncate');
    const linha = titulo.closest('button')!;
    expect(linha.textContent).toContain('1 de 2 etapas · Cruzando as vendas');
    expect(linha.getAttribute('aria-expanded')).toBe('false');
    fireEvent.click(linha);
    expect(linha.getAttribute('aria-expanded')).toBe('true');
  });
});
