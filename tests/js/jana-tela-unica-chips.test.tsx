/** A dica dentro do campo da tela única e o aviso da IA (UC-JUNICA-41), e a dica do assunto (UC-JUNICA-57). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import axe from 'axe-core';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat } from '@/Pages/Jana/_components/AssistantUiChat';

function stream() {
  const corpo = [
    { type: 'start', user_message_id: 1 },
    { type: 'chunk', content: 'O caixa da semana está positivo.' },
    { type: 'end', assistant_message_id: 2, chars: 10, cartoes: [] },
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

const AVISO = 'A Jana é uma IA e pode errar. Confira antes de aprovar.';
const DICA = 'Como está o caixa da semana?';
const PADRAO = 'Pergunte ou peça algo';
const campo = () => screen.getByRole('textbox') as HTMLTextAreaElement;
const botao = () => document.querySelector<HTMLButtonElement>('[data-jana-dica]');
/** `false` = a tela segurou a tecla; `true` = o navegador segue com o foco. */
const tab = (extra = {}) => fireEvent.keyDown(campo(), { key: 'Tab', ...extra });

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-41: a dica dentro do campo e o aviso da IA', () => {
  it('UC-JUNICA-41: uma dica só, dentro do campo, sem perguntas acima dele', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    expect(campo().placeholder).toBe(DICA);
    expect(document.getElementById(campo().getAttribute('aria-describedby')!)!.textContent).toBe(`Sugestão: ${DICA} Aperte Tab para usar.`);
    expect(screen.queryByRole('button', { name: DICA })).toBeNull();
    expect(screen.queryByText('Qual é a agenda de hoje?')).toBeNull();
    expect(screen.getByText(AVISO)).toBeTruthy();
    // Os chips do Chat da Jana ficam no Chat.
    expect(screen.queryByRole('button', { name: /Quem deve mais/ })).toBeNull();
  });

  it('UC-JUNICA-41: o campo tem nome próprio, além da dica, para o leitor de tela', async () => {
    const { container } = render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    expect(screen.getByRole('textbox', { name: 'Escreva para a Jana' })).toBe(campo());
    const r = await axe.run(container, { runOnly: { type: 'rule', values: ['label', 'label-title-only'] } });
    expect(r.violations.map((v) => v.id)).toEqual([]);
  });

  it('UC-JUNICA-41: Tab preenche sem enviar; com o campo preenchido, Tab volta a mudar o foco', () => {
    const f = stream();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    expect(tab()).toBe(false);
    expect(campo().value).toBe(DICA);
    expect(document.activeElement).toBe(campo());
    expect(f).not.toHaveBeenCalled();
    expect(botao()).toBeNull();
    expect(tab()).toBe(true);
    // Apagou tudo: a dica volta.
    fireEvent.change(campo(), { target: { value: '' } });
    expect(campo().placeholder).toBe(DICA);
    expect(botao()).toBeTruthy();
  });

  it('UC-JUNICA-41: o que a pessoa escreveu não é trocado pela dica, e Shift+Tab nunca preenche', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    for (const extra of [{ shiftKey: true }, { ctrlKey: true }, { altKey: true }, { metaKey: true }]) expect(tab(extra)).toBe(true);
    expect(campo().value).toBe('');
    fireEvent.change(campo(), { target: { value: 'oi' } });
    expect(tab()).toBe(true);
    expect(campo().value).toBe('oi');
  });

  it('UC-JUNICA-41: o botão faz o mesmo que o Tab e fica fora da ordem do foco', () => {
    const f = stream();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    expect(botao()!.tabIndex).toBe(-1);
    expect(botao()!.getAttribute('aria-label')).toBe(`Usar a sugestão: ${DICA}`);
    fireEvent.click(botao()!);
    expect(campo().value).toBe(DICA);
    expect(document.activeElement).toBe(campo());
    expect(f).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-41: depois que a pessoa falou, a dica some e o Tab muda o foco', async () => {
    const f = stream();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    tab();
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(String(f.mock.calls[0]![1].body)).toContain(DICA);
    await waitFor(() => expect(campo().value).toBe(''));
    expect(campo().placeholder).toBe(PADRAO);
    expect(botao()).toBeNull();
    expect(tab()).toBe(true);
    expect(screen.getByText(AVISO)).toBeTruthy();
  });

  it('UC-JUNICA-41: conversa que já tem fala da pessoa, e a IA fora do ar, ficam sem dica', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[{ id: 1, role: 'user', content: 'Oi' } as never]} compacto />);
    expect(campo().placeholder).toBe(PADRAO);
    expect(botao()).toBeNull();
    cleanup();

    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto semResposta />);
    expect(campo().placeholder).toBe('A Jana não está respondendo agora');
    expect(botao()).toBeNull();
  });

  it('UC-JUNICA-41: o Chat da Jana (fora da tela única) não ganha a dica', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} />);
    expect(botao()).toBeNull();
    expect(tab()).toBe(true);
  });
});

describe('UC-JUNICA-57: a dica do assunto', () => {
  it('UC-JUNICA-57: o assunto mostra a dica dele; assunto sem dica fica com o texto padrão e o Tab muda o foco', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto dica="O que pode atrasar?" />);
    expect(campo().placeholder).toBe('O que pode atrasar?');
    tab();
    expect(campo().value).toBe('O que pode atrasar?');
    cleanup();

    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto dica={null} />);
    expect(campo().placeholder).toBe(PADRAO);
    expect(botao()).toBeNull();
    expect(tab()).toBe(true);
    expect(campo().value).toBe('');
  });
});
