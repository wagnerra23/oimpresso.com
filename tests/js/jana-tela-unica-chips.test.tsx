/** Chips e aviso do campo da tela única (UC-JUNICA-41) e as perguntas do assunto (UC-JUNICA-57). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat, SUGESTOES_TELA_UNICA } from '@/Pages/Jana/_components/AssistantUiChat';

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
const chips = () => SUGESTOES_TELA_UNICA.map((q) => screen.queryByRole('button', { name: q }));

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-41: chips e aviso do campo na tela única', () => {
  it('UC-JUNICA-41: as quatro perguntas aparecem antes de a pessoa falar, com o aviso de que a IA pode errar', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    expect(chips().every(Boolean)).toBe(true);
    expect(screen.getByText(AVISO)).toBeTruthy();
    // Os chips do Chat da Jana ficam no Chat.
    expect(screen.queryByRole('button', { name: /Quem deve mais/ })).toBeNull();
  });

  it('UC-JUNICA-41: tocar num chip manda a pergunta, e depois que a pessoa falou os chips somem', async () => {
    const f = stream();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    fireEvent.click(screen.getByRole('button', { name: 'Como está o caixa da semana?' }));
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(String(f.mock.calls[0]![1].body)).toContain('Como está o caixa da semana?');
    await waitFor(() => expect(chips().some(Boolean)).toBe(false));
    expect(screen.getByText(AVISO)).toBeTruthy();
  });

  it('UC-JUNICA-41: conversa que já tem fala da pessoa abre sem chips', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[{ id: 1, role: 'user', content: 'Oi' } as never]} compacto />);
    expect(chips().some(Boolean)).toBe(false);
  });

  it('UC-JUNICA-41: com a IA fora não há chips', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto semResposta />);
    expect(chips().some(Boolean)).toBe(false);
  });
});

describe('UC-JUNICA-57: perguntas prontas do assunto', () => {
  it('UC-JUNICA-57: com as perguntas do assunto, os chips são elas e mandam a pergunta; lista vazia volta às de Tudo', async () => {
    const f = stream();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto perguntasProntas={['Quem está devendo?']} />);
    expect(chips().some(Boolean)).toBe(false);
    fireEvent.click(screen.getByRole('button', { name: 'Quem está devendo?' }));
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(String(f.mock.calls[0]![1].body)).toContain('Quem está devendo?');
    cleanup();

    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto perguntasProntas={[]} />);
    expect(chips().every(Boolean)).toBe(true);
  });
});
