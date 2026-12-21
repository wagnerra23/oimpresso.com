/** Voz e menu "+" do campo da tela única (UC-JUNICA-51). Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { FileText } from 'lucide-react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat } from '@/Pages/Jana/_components/AssistantUiChat';
import type { AcaoDoMais } from '@/Pages/Jana/_components/unica/VozEMaisDoCampo';
import { LINHAS_DA_VOZ } from '@/Pages/Jana/_components/unica/voz';

const AVISO = 'A Jana é uma IA e pode errar. Confira antes de aprovar.';

/** Reconhecedor de mentira: o teste dispara o que o navegador dispararia. */
class FalsoReconhecedor {
  static ultimo: FalsoReconhecedor | null = null;
  lang = ''; interimResults = false; continuous = true;
  onstart: (() => void) | null = null;
  onresult: ((e: { results: ArrayLike<{ isFinal: boolean; 0: { transcript: string } }> }) => void) | null = null;
  onerror: ((e: { error: string }) => void) | null = null;
  onend: (() => void) | null = null;
  start = vi.fn(() => { FalsoReconhecedor.ultimo = this; });
  stop = vi.fn(() => this.onend?.());
  abort = vi.fn();
  falar(t: string) { this.onresult?.({ results: [{ isFinal: true, 0: { transcript: t } }] }); }
}

function stream(texto: string) {
  const corpo = [
    { type: 'start', user_message_id: 1 },
    { type: 'chunk', content: texto },
    { type: 'end', assistant_message_id: 2, chars: texto.length, cartoes: [] },
  ].map((e) => `data: ${JSON.stringify(e)}\n\n`).join('');
  const bytes = new TextEncoder().encode(corpo);
  const f = vi.fn().mockImplementation(async () => {
    let lido = false;
    return { ok: true, status: 200, body: { getReader: () => ({ read: async () => (lido ? { done: true, value: undefined } : ((lido = true), { done: false, value: bytes })) }) } };
  });
  vi.stubGlobal('fetch', f);
  return f;
}

let falas: string[];
beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
  falas = [];
  vi.stubGlobal('SpeechSynthesisUtterance', class { lang = ''; constructor(public text: string) {} });
  vi.stubGlobal('speechSynthesis', { cancel: vi.fn(), speak: vi.fn((u: { text: string }) => falas.push(u.text)) });
  FalsoReconhecedor.ultimo = null;
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-51: voz no campo', () => {
  it('UC-JUNICA-51: sem ditado no navegador, o microfone não aparece', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto voz />);
    expect(screen.queryByRole('button', { name: 'Falar' })).toBeNull();
  });

  it('UC-JUNICA-51: a pessoa fala, a pausa envia, e a resposta é lida em voz alta', async () => {
    vi.stubGlobal('webkitSpeechRecognition', FalsoReconhecedor);
    const f = stream('O caixa da **semana** está positivo.');
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto voz />);
    fireEvent.click(screen.getByRole('button', { name: 'Falar' }));
    const r = FalsoReconhecedor.ultimo!;
    expect(r.lang).toBe('pt-BR');
    expect(screen.getByRole('status').textContent).toBe(LINHAS_DA_VOZ.abrindo);
    act(() => r.onstart?.());
    expect(screen.getByRole('status').textContent).toBe(LINHAS_DA_VOZ.ouvindo);
    act(() => r.falar('como está o caixa'));
    expect((screen.getByPlaceholderText('Pergunte ou peça algo') as HTMLTextAreaElement).value).toBe('como está o caixa');
    act(() => r.onend?.());
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(String(f.mock.calls[0]![1].body)).toContain('como está o caixa');
    await waitFor(() => expect(falas).toEqual(['O caixa da semana está positivo.']));
    expect(screen.getByText(AVISO)).toBeTruthy();
  });

  it('UC-JUNICA-51: o que foi escrito não é lido em voz alta', async () => {
    vi.stubGlobal('webkitSpeechRecognition', FalsoReconhecedor);
    const f = stream('Resposta.');
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto voz />);
    fireEvent.change(screen.getByPlaceholderText('Pergunte ou peça algo'), { target: { value: 'oi' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(f).toHaveBeenCalled());
    await new Promise((ok) => setTimeout(ok, 20));
    expect(falas).toEqual([]);
  });

  it('UC-JUNICA-51: microfone negado some e avisa; silêncio não envia nada', async () => {
    vi.stubGlobal('webkitSpeechRecognition', FalsoReconhecedor);
    const f = stream('x');
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto voz />);
    fireEvent.click(screen.getByRole('button', { name: 'Falar' }));
    act(() => FalsoReconhecedor.ultimo!.onend?.());
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Falar' }));
    act(() => { FalsoReconhecedor.ultimo!.onerror?.({ error: 'not-allowed' }); FalsoReconhecedor.ultimo!.onend?.(); });
    expect(screen.getByRole('status').textContent).toBe(LINHAS_DA_VOZ.semMicrofone);
    expect(screen.queryByRole('button', { name: 'Falar' })).toBeNull();
    expect(f).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-51: o Chat clássico não tem microfone nem "+"', () => {
    vi.stubGlobal('webkitSpeechRecognition', FalsoReconhecedor);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} voz mais={[{ rotulo: 'X', detalhe: 'y', texto: 'z', Icone: FileText }]} />);
    expect(screen.queryByRole('button', { name: 'Falar' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'O que você quer fazer?' })).toBeNull();
  });
});

describe('UC-JUNICA-51: o "+" do campo', () => {
  const acoes: AcaoDoMais[] = [{ rotulo: 'Criar um lembrete', detalhe: 'Uma vez ou todo mês', texto: 'Me lembre de ', Icone: FileText }];

  it('UC-JUNICA-51: sem ação, sem "+"', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto mais={[]} />);
    expect(screen.queryByRole('button', { name: 'O que você quer fazer?' })).toBeNull();
  });

  it('UC-JUNICA-51: escolher a ação põe o começo do pedido no campo, sem enviar', () => {
    const f = vi.fn();
    vi.stubGlobal('fetch', f);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto mais={acoes} />);
    const mais = screen.getByRole('button', { name: 'O que você quer fazer?' });
    expect(mais.getAttribute('aria-expanded')).toBe('false');
    fireEvent.click(mais);
    expect(mais.getAttribute('aria-expanded')).toBe('true');
    fireEvent.click(screen.getByRole('button', { name: /Criar um lembrete/ }));
    const campo = screen.getByPlaceholderText('Pergunte ou peça algo') as HTMLTextAreaElement;
    expect(campo.value).toBe('Me lembre de ');
    expect(document.activeElement).toBe(campo);
    expect(screen.queryByRole('group', { name: 'O que você quer fazer?' })).toBeNull();
    expect(f).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-51: Esc fecha o "+" e o foco volta ao botão', () => {
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto mais={acoes} />);
    const mais = screen.getByRole('button', { name: 'O que você quer fazer?' });
    fireEvent.click(mais);
    const grupo = screen.getByRole('group', { name: 'O que você quer fazer?' });
    expect(grupo.contains(document.activeElement)).toBe(true);
    fireEvent.keyDown(grupo, { key: 'Escape' });
    expect(screen.queryByRole('group', { name: 'O que você quer fazer?' })).toBeNull();
    expect(document.activeElement).toBe(mais);
  });

  it('UC-JUNICA-52: ação que abre um painel roda e não escreve nada no campo', () => {
    const fazer = vi.fn();
    render(
      <JanaAssistantUiChat
        conversaId={9}
        mensagensIniciais={[]}
        compacto
        mais={[...acoes, { rotulo: 'Pedir uma tarefa', detalhe: 'Levantar, comparar, preparar', fazer, Icone: FileText }]}
      />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'O que você quer fazer?' }));
    fireEvent.click(screen.getByRole('button', { name: /Pedir uma tarefa/ }));
    expect(fazer).toHaveBeenCalledTimes(1);
    expect((screen.getByPlaceholderText('Pergunte ou peça algo') as HTMLTextAreaElement).value).toBe('');
    expect(screen.queryByRole('group', { name: 'O que você quer fazer?' })).toBeNull();
  });
});

describe('UC-JUNICA-24: o campo não engole o Esc dos painéis', () => {
  it('UC-JUNICA-24: com o campo montado, um Esc fora dele chega sem preventDefault (é ele que fecha Ajustes e Artefatos)', () => {
    render(
      <>
        <JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto voz />
        <h2 tabIndex={-1}>Ajustes</h2>
      </>,
    );
    const titulo = screen.getByRole('heading', { name: 'Ajustes' });
    titulo.focus();
    const esc = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
    titulo.dispatchEvent(esc);
    expect(esc.defaultPrevented).toBe(false);
  });
});
