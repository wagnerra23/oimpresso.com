/** Comandos do campo da tela única (UC-JUNICA-50). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat } from '@/Pages/Jana/_components/AssistantUiChat';
import { comandoDoCampo, RESPOSTAS } from '@/Pages/Jana/_components/unica/comandosDoCampo';

const AVISO = 'A Jana é uma IA e pode errar. Confira antes de aprovar.';

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-50: o que o campo entende', () => {
  it('UC-JUNICA-50: pare e volte, conforme a pausa', () => {
    expect(comandoDoCampo('Pare.', false)).toEqual({ resposta: RESPOSTAS.parei, pausar: true });
    expect(comandoDoCampo('pausa tudo', false)?.pausar).toBe(true);
    expect(comandoDoCampo('pare', true)).toEqual({ resposta: RESPOSTAS.jaParada });
    expect(comandoDoCampo('pode voltar a trabalhar', true)).toEqual({ resposta: RESPOSTAS.voltei, pausar: false });
    expect(comandoDoCampo('volte', false)).toEqual({ resposta: RESPOSTAS.jaTrabalhando });
  });

  it('UC-JUNICA-50: aprovar escrito nunca aprova; pedido com "manda" segue para a Jana', () => {
    for (const t of ['aprova', 'Pode mandar', 'manda isso', 'confirmo!']) expect(comandoDoCampo(t, false)).toEqual({ resposta: RESPOSTAS.aprovar });
    for (const t of ['manda a segunda via pro João', 'lembre que o João paga sexta', 'para quem vendi mais?', 'pare de cobrar o Bar do Zé'])
      expect(comandoDoCampo(t, false)).toBeNull();
  });
});

describe('UC-JUNICA-50: o campo responde sem chamar a IA', () => {
  it('UC-JUNICA-50: comando reconhecido não vai ao stream e a resposta fica abaixo do campo', async () => {
    const f = vi.fn();
    vi.stubGlobal('fetch', f);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto comandos={(t) => comandoDoCampo(t, false)?.resposta ?? null} />);
    const campo = screen.getByPlaceholderText('Pergunte ou peça algo');
    fireEvent.change(campo, { target: { value: 'aprova' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(screen.getByRole('status').textContent).toBe(RESPOSTAS.aprovar));
    expect(screen.queryByText(AVISO)).toBeNull();
    expect(f).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-50: sem a prop (Chat clássico e quem não é dono), o texto vai à Jana', async () => {
    const f = vi.fn().mockResolvedValue({ ok: false, status: 500, body: null, json: async () => ({}) });
    vi.stubGlobal('fetch', f);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto />);
    fireEvent.change(screen.getByPlaceholderText('Pergunte ou peça algo'), { target: { value: 'aprova' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(String(f.mock.calls[0]![1].body)).toContain('aprova');
  });
});
