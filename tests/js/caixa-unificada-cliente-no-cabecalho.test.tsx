/**
 * UC-CXU-28 · O cabeçalho da conversa mostra o cliente ligado (com o código do Delphi) ou
 * oferece "Vincular cliente" quando o telefone não casou; o telefone real substitui o LID.
 *
 * @covers-us US-WA-332
 *
 * Backend (vínculo por DDD + 8 últimos e o payload `cliente`): ConversaLigadaAoClienteTest.php.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const patch = vi.fn();
vi.mock('@inertiajs/react', () => ({
  router: { patch: (...a: unknown[]) => patch(...a), reload: vi.fn(), visit: vi.fn(), get: vi.fn(), post: vi.fn() },
  usePage: () => ({ props: {} }),
}));
vi.mock('sonner', () => ({ toast: Object.assign(vi.fn(), { success: vi.fn(), error: vi.fn() }) }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ComposerV4', () => ({ default: () => null }));
vi.mock('@/Pages/Whatsapp/_components/CaptureFeedbackSheet', () => ({ default: () => null }));
vi.mock('@/Pages/Whatsapp/_components/MediaFullscreenModal', () => ({ default: () => null }));
vi.mock('@/Pages/Whatsapp/_components/ContactPickerModal', () => ({
  default: (p: { open: boolean; customerPhone?: string; onSelect: (id: number) => void }) =>
    p.open ? (
      <div data-testid="picker" data-phone={p.customerPhone}>
        <button type="button" onClick={() => p.onSelect(321)}>escolher</button>
      </div>
    ) : null,
}));

import ConversationThreadV4 from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationThreadV4';

const base = {
  id: 77,
  channel_id: 11,
  channel_label: 'Suporte',
  channel_type: 'whatsapp_whatsmeow',
  channel_status: 'active',
  channel_handle: null,
  channel_health: 'healthy',
  customer_external_id: '123456789012345@lid',
  phone_e164: '+5547999991234',
  contact_name: 'Fulano',
  cliente: null,
  status: 'open',
  is_blocked: false,
  assigned_user_id: null,
  assigned_user_name: null,
  last_inbound_at: null,
  last_message_at: null,
  created_at: null,
  tags: [],
  queue: { slug: 'geral', label: 'Geral', sla: '1h' },
  queue_is_override: false,
  preview_only: false,
} as never;

beforeEach(() => {
  (globalThis as unknown as { route: (n: string, p?: unknown) => string }).route = (n: string, p?: unknown) => `/${n}/${String(p ?? '')}`;
  patch.mockReset();
});
afterEach(() => cleanup());

describe('UC-CXU-28 · cliente no cabeçalho da conversa', () => {
  it('UC-CXU-28 · mostra o cliente e o código do Delphi, e o telefone no lugar do LID', () => {
    const thread = { ...(base as object), cliente: { contact_id: 9, nome: 'Gráfica Exemplo', codigo_delphi: '4321' } } as never;
    render(<ConversationThreadV4 thread={thread} messages={[]} channels={[]} />);

    expect(screen.getByTestId('caixa-unif-thread-cliente').textContent).toBe('Cliente: Gráfica Exemplo · Delphi 4321');
    expect(screen.getByText('+5547999991234')).toBeTruthy();
    expect(screen.queryByText('123456789012345@lid')).toBeNull();
    expect(screen.queryByTestId('caixa-unif-thread-vincular-cliente')).toBeNull();
  });

  it('UC-CXU-28 · sem cliente oferece vincular à mão com o telefone e grava pelo PATCH da conversa', () => {
    render(<ConversationThreadV4 thread={base} messages={[]} channels={[]} />);

    fireEvent.click(screen.getByTestId('caixa-unif-thread-vincular-cliente'));
    expect(screen.getByTestId('picker').getAttribute('data-phone')).toBe('+5547999991234');
    fireEvent.click(screen.getByText('escolher'));

    expect(patch).toHaveBeenCalledTimes(1);
    expect(patch.mock.calls[0][0]).toBe('/atendimento.inbox.link_contact/77');
    expect(patch.mock.calls[0][1]).toEqual({ contact_id: 321 });
  });
});
