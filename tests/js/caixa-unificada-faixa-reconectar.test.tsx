/**
 * UC-CXU-25 · A faixa "reconectar" some quando o canal volta, sem recarregar a página.
 *
 * Defeito relatado pelo [W] em 2026-12-10 (produção, biz=1, canal 12): "depois que conectou não
 * desapareceu a mensagem para reconectar da página fixa, só fechou a mensagem aberta". O `connect`
 * respondeu "já pareado" (o servidor já marcava o canal como saudável), o modal mostrou
 * "Canal reconectado!" e nunca recarregou `unhealthyChannels`; a faixa ficou com a prop velha.
 *
 * UC-CXU-26 · A coluna de conversas tem altura própria (guarda de classe). jsdom não faz layout:
 * a prova de que a lista rola é a medição em produção registrada no casos.md.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();

vi.mock('@inertiajs/react', () => ({
  router: { reload: (...a: unknown[]) => reload(...a), visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('sonner', () => ({ toast: Object.assign(vi.fn(), { success: vi.fn(), error: vi.fn() }) }));

import ChannelHealthBanner from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ChannelHealthBanner';
import ConversationListV4 from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationListV4';
import { canaisVisiveis, podarReconectados } from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/reconnectState';

const canal = (id: number, label: string) => ({
  id,
  label,
  type: 'whatsapp_whatsmeow',
  channel_health: 'disconnected',
  last_health_message: null,
  last_health_check_at: null,
});

beforeEach(() => {
  (globalThis as unknown as { route: (n: string, p?: unknown) => string }).route = (n: string) => `/${n}`;
  reload.mockReset();
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

function connectResponde(body: Record<string, unknown>) {
  vi.spyOn(globalThis, 'fetch').mockResolvedValue(
    new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } }),
  );
}

describe('UC-CXU-25 · faixa reconectar some depois do pareamento', () => {
  it('UC-CXU-25 · "já pareado" no connect tira a faixa e recarrega a saúde, sem esperar o servidor', async () => {
    connectResponde({ ok: true, state: 'paired', paired: true, message: 'Canal já pareado — sessão ativa.' });
    render(<ChannelHealthBanner channels={[canal(12, 'Jana')]} canManageChannels />);

    expect(screen.getByTestId('caixa-unif-health-banner')).toBeTruthy();
    fireEvent.click(screen.getByTestId('caixa-unif-health-reconnect'));

    await screen.findByText('Canal reconectado!');
    await waitFor(() => expect(screen.queryByTestId('caixa-unif-health-banner')).toBeNull());
    expect(reload).toHaveBeenCalledWith({ only: ['unhealthyChannels', 'availableAccounts'] });
  });

  it('UC-CXU-25 · o modal fecha sozinho depois de reconectar', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    try {
      connectResponde({ ok: true, state: 'paired', paired: true });
      render(<ChannelHealthBanner channels={[canal(12, 'Jana')]} canManageChannels />);
      fireEvent.click(screen.getByTestId('caixa-unif-health-reconnect'));
      await screen.findByText('Canal reconectado!');
      await act(async () => { vi.advanceTimersByTime(1600); });
      expect(screen.queryByTestId('caixa-unif-reconnect-modal')).toBeNull();
    } finally {
      vi.useRealTimers();
    }
  });

  it('UC-CXU-25 · com QR pendente a faixa continua e nada é recarregado', async () => {
    connectResponde({ ok: true, state: 'qr_required', qr_png_data_url: 'data:image/png;base64,AAAA' });
    render(<ChannelHealthBanner channels={[canal(12, 'Jana')]} canManageChannels />);
    fireEvent.click(screen.getByTestId('caixa-unif-health-reconnect'));
    await screen.findByAltText('QR code pra parear o WhatsApp');
    expect(screen.getByTestId('caixa-unif-health-banner')).toBeTruthy();
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-CXU-25 · canal que cai de novo depois que o servidor o tirou volta a aparecer', () => {
    const j = canal(12, 'Jana');
    const s = canal(11, 'Suporte');
    const marcados = new Set([12]);
    expect(canaisVisiveis([j, s], marcados).map((c) => c.id)).toEqual([11]);
    // o servidor confirmou (12 saiu da prop) → esquece o 12
    const podado = podarReconectados(marcados, [s]);
    expect(podado.has(12)).toBe(false);
    // caiu de novo → aparece
    expect(canaisVisiveis([j, s], podado).map((c) => c.id)).toEqual([12, 11]);
  });
});

describe('UC-CXU-26 · coluna de conversas rola', () => {
  it('UC-CXU-26 · a coluna de conversas tem altura própria', () => {
    const vazio = { data: [], current_page: 1, last_page: 1, per_page: 50, total: 0 } as never;
    render(
      <ConversationListV4 conversations={vazio} channels={[]} stats={null} selectedId={null} status="all" q="" onSelect={() => {}} />,
    );
    // Filha de um wrapper `block` do grid: sem h-full ela cresce com o conteúdo e a lista
    // não rola. Guarda de classe (jsdom não faz layout); a prova de layout está no casos.md.
    const coluna = screen.getByLabelText('Lista de conversas');
    expect(coluna.className.split(/\s+/)).toContain('h-full');
    expect(coluna.className.split(/\s+/)).toContain('min-h-0');
  });
});
