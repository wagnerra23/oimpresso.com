// Conexão única de tempo real do layout (AppShellV2.casos.md, UC-SHELL-32 a UC-SHELL-34).
// O que NÃO prova: quais canais o token lista e quem é avisado — isso é do Pest (Modules/Whatsapp/Tests/Feature/TempoRealDoLayoutTest.php).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, renderHook } from '@testing-library/react';

type Ouvinte = (ctx: { data?: Record<string, unknown> }) => void;
const conexoes: Array<{ url: string; opcoes: { token: string; getToken: () => Promise<string> }; ouvir?: Ouvinte; ligada: boolean }> = [];
vi.mock('centrifuge', () => ({
  Centrifuge: class {
    private eu: (typeof conexoes)[number];
    constructor(url: string, opcoes: { token: string; getToken: () => Promise<string> }) {
      this.eu = { url, opcoes, ligada: false };
      conexoes.push(this.eu);
    }
    on(_evento: string, ouvir: Ouvinte) { this.eu.ouvir = ouvir; }
    connect() { this.eu.ligada = true; }
    disconnect() { this.eu.ligada = false; }
  },
}));

const recargas: Array<{ only?: string[] }> = [];
let tokenDoServidor = 'tok-novo';
vi.mock('@inertiajs/react', () => ({
  router: {
    reload: (opcoes: { only?: string[]; onSuccess?: (p: unknown) => void; onFinish?: () => void }) => {
      recargas.push({ only: opcoes.only });
      opcoes.onSuccess?.({ props: { tempo_real: tokenDoServidor ? { wsUrl: 'wss://x', token: tokenDoServidor } : null } });
      opcoes.onFinish?.();
    },
  },
}));

import { conectarTempoReal, desligarTempoReal, useTempoRealDoLayout, SINO_ATUALIZAR, TEMPO_REAL_PUBLICACAO } from '@/Lib/tempo-real';

const ligada = () => vi.waitFor(() => { expect(conexoes.some((c) => c.ligada)).toBe(true); });
const publicar = (dados: Record<string, unknown>) => conexoes[conexoes.length - 1].ouvir?.({ data: dados });

beforeEach(() => {
  conexoes.length = 0;
  recargas.length = 0;
  tokenDoServidor = 'tok-novo';
});
afterEach(() => {
  desligarTempoReal();
  cleanup();
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('Conexão única de tempo real do layout', () => {
  it('UC-SHELL-32 · abre uma conexão só, mesmo trocando de tela e de token, e repassa cada publicação', async () => {
    const tela = renderHook(({ c, t }) => useTempoRealDoLayout(c, t), { initialProps: { c: { wsUrl: 'wss://x', token: 'tok-1' }, t: 'Home' } });
    await ligada();
    tela.rerender({ c: { wsUrl: 'wss://x', token: 'tok-2' }, t: 'Sells/Index' });
    tela.unmount();
    renderHook(() => useTempoRealDoLayout({ wsUrl: 'wss://x', token: 'tok-3' }, 'Financeiro/Index'));
    await Promise.resolve();

    expect(conexoes).toHaveLength(1);
    expect(conexoes[0].url).toBe('wss://x');
    expect(conexoes[0].ligada).toBe(true);

    const recebidas: unknown[] = [];
    const ouvir = (e: Event) => recebidas.push((e as CustomEvent).detail);
    window.addEventListener(TEMPO_REAL_PUBLICACAO, ouvir);
    publicar({ event: 'whatsmeow.disconnected', channel_id: 11 });
    window.removeEventListener(TEMPO_REAL_PUBLICACAO, ouvir);
    expect(recebidas).toEqual([{ event: 'whatsmeow.disconnected', channel_id: 11 }]);
  });

  it('UC-SHELL-32 · sem endereço ou sem token não abre conexão; token vencido é renovado pelo servidor', async () => {
    renderHook(() => useTempoRealDoLayout(null, 'Home'));
    conectarTempoReal({ wsUrl: '', token: 'tok' });
    conectarTempoReal({ wsUrl: 'wss://x', token: '' });
    await Promise.resolve();
    expect(conexoes).toHaveLength(0);

    conectarTempoReal({ wsUrl: 'wss://x', token: 'tok-1' });
    await ligada();
    expect(await conexoes[0].opcoes.getToken()).toBe('tok-novo');
    expect(recargas).toEqual([{ only: ['tempo_real'] }]);

    tokenDoServidor = ''; // o servidor não devolveu token: fica o último que valeu
    expect(await conexoes[0].opcoes.getToken()).toBe('tok-novo');
  });

  it('UC-SHELL-33 · o aviso de notificação nova manda o sino conferir, e nada mais', async () => {
    vi.useFakeTimers();
    conectarTempoReal({ wsUrl: 'wss://x', token: 'tok-1' });
    await vi.dynamicImportSettled();
    let vezes = 0;
    const contar = () => { vezes += 1; };
    window.addEventListener(SINO_ATUALIZAR, contar);

    publicar({ type: 'sino' });
    publicar({ type: 'aviso' });
    await vi.advanceTimersByTimeAsync(5_000);
    window.removeEventListener(SINO_ATUALIZAR, contar);

    expect(vezes).toBe(1);
    expect(recargas).toHaveLength(0);
  });

  it('UC-SHELL-34 · mensagem nova atualiza a contagem do menu com um pedido só; na Caixa e em segundo plano, nenhum', async () => {
    vi.useFakeTimers();
    const visivel = vi.spyOn(document, 'visibilityState', 'get').mockReturnValue('visible');
    const tela = renderHook(({ t }) => useTempoRealDoLayout({ wsUrl: 'wss://x', token: 'tok-1' }, t), { initialProps: { t: 'Sells/Index' } });
    await vi.dynamicImportSettled();

    publicar({ type: 'message.received', conversation_id: 1 });
    publicar({ type: 'message.received', conversation_id: 2 });
    publicar({ type: 'message.sent', conversation_id: 1 });
    expect(recargas).toHaveLength(0); // espera juntar
    await vi.advanceTimersByTimeAsync(800);
    expect(recargas).toEqual([{ only: ['shell.sidebar_counts'] }]);

    tela.rerender({ t: 'Atendimento/CaixaUnificada/Index' });
    publicar({ type: 'message.received', conversation_id: 3 });
    await vi.advanceTimersByTimeAsync(800);
    expect(recargas).toHaveLength(1); // a Caixa já recarrega a contagem com a lista dela

    tela.rerender({ t: 'Sells/Index' });
    visivel.mockReturnValue('hidden');
    publicar({ type: 'message.received', conversation_id: 4 });
    await vi.advanceTimersByTimeAsync(800);
    expect(recargas).toHaveLength(1);
  });
});
