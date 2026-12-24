/**
 * UC-CXU-30 · O botão "Nova conversa" do menu (`/atendimento?new=1`) abre o diálogo na Caixa.
 *
 * @covers-us US-WA-307
 *
 * Renderiza a Page inteira com os filhos pesados trocados por vazio: o que se prova é a
 * ligação URL → diálogo → URL, não o conteúdo das colunas.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), get: vi.fn(), patch: vi.fn(), cancelAll: vi.fn() },
  Deferred: () => null,
  Head: () => null,
}));
vi.mock('centrifuge', () => ({ Centrifuge: vi.fn() }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: (p: { children: React.ReactNode }) => <>{p.children}</> }));

vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/BroadcastSheet', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/QueuesSheet', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ChannelsDrawer', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/InboxGuiaDialog', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationListV4', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationThreadV4', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ContextSidebarV4', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/NewConversationDialog', () => ({
  default: (p: { open: boolean; onOpenChange: (o: boolean) => void }) =>
    p.open ? <button type="button" data-testid="nova-conversa" onClick={() => p.onOpenChange(false)}>fechar</button> : null,
}));

import CaixaUnificadaIndex from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index';

const props = {
  businessId: 98, statusFilter: 'all', channelTypeFilter: null, accountFilter: null, queueFilter: null, q: '',
  thread: null, messages: null, customerContext: null, centrifugoConfig: null, queues: {}, defaultQueue: 'comercial',
} as unknown as React.ComponentProps<typeof CaixaUnificadaIndex>;

beforeEach(() => {
  (globalThis as unknown as { route: (n: string) => string }).route = (n: string) => `/${n}`;
});
afterEach(() => {
  cleanup();
  window.history.replaceState(null, '', '/');
});

describe('UC-CXU-30 · "Nova conversa" do menu abre o diálogo', () => {
  it('UC-CXU-30 · com ?new=1 o diálogo já abre', () => {
    window.history.replaceState(null, '', '/atendimento?new=1');
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('nova-conversa')).not.toBeNull();
  });

  it('UC-CXU-30 · fechar tira só o new da URL, e montar de novo não reabre', () => {
    window.history.replaceState(null, '', '/atendimento?new=1&tab=unread');
    render(<CaixaUnificadaIndex {...props} />);
    fireEvent.click(screen.getByTestId('nova-conversa'));
    expect(screen.queryByTestId('nova-conversa')).toBeNull();
    expect(window.location.search).toBe('?tab=unread');

    cleanup();
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('nova-conversa')).toBeNull();
  });

  it('UC-CXU-30 · sem o parâmetro fica fechado e o botão da tela continua abrindo', () => {
    window.history.replaceState(null, '', '/atendimento');
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('nova-conversa')).toBeNull();
    fireEvent.click(screen.getByTestId('caixa-unif-topnav-nova'));
    expect(screen.queryByTestId('nova-conversa')).not.toBeNull();
  });
});
