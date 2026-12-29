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
  it('UC-JUNICA-50: comando reconhecido não vai ao stream e vira troca de mensagens na conversa', async () => {
    const f = vi.fn();
    vi.stubGlobal('fetch', f);
    const msg = (id: number, role: 'user' | 'assistant', content: string) => ({ id, role, content, created_at: '2026-12-18T10:00:00Z' });
    const antes = [msg(1, 'user', 'quanto vendi hoje?'), msg(2, 'assistant', 'Vendeu 12 pedidos.')];
    const comandos = (t: string) => comandoDoCampo(t, false)?.resposta ?? null;
    const { container, rerender } = render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={antes} compacto comandos={comandos} />);
    fireEvent.change(screen.getByPlaceholderText('Pergunte ou peça algo'), { target: { value: 'aprova' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(screen.getByText(RESPOSTAS.aprovar)).toBeTruthy());
    const ordem = () => [...container.querySelectorAll('.whitespace-pre-wrap, .prose')].map((e) => e.textContent?.trim());
    expect(ordem().join('|')).toMatch(/quanto vendi hoje\?.*Vendeu 12 pedidos\..*aprova.*Para aprovar, toque em Sim/);
    // A linha embaixo do campo saiu: o aviso de que a IA pode errar continua no lugar dela.
    expect(container.querySelector('[data-jana-resposta-comando]')).toBeNull();
    expect(screen.queryByText(AVISO)).not.toBeNull();
    expect(f).not.toHaveBeenCalled();
    // A pausa recarrega a página e as mensagens chegam de novo do servidor: a troca continua no mesmo lugar.
    const depois = [...antes, msg(3, 'user', 'e ontem?'), msg(4, 'assistant', 'Ontem foram 9.')];
    rerender(<JanaAssistantUiChat conversaId={9} mensagensIniciais={depois} compacto comandos={comandos} />);
    await waitFor(() => expect(screen.getByText('Ontem foram 9.')).toBeTruthy());
    expect(ordem().join('|')).toMatch(/Vendeu 12 pedidos\..*Para aprovar, toque em Sim.*e ontem\?.*Ontem foram 9\./);
    // Outra conversa: a troca era desta.
    rerender(<JanaAssistantUiChat conversaId={10} mensagensIniciais={[]} compacto comandos={comandos} />);
    await waitFor(() => expect(screen.queryByText(RESPOSTAS.aprovar)).toBeNull());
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
