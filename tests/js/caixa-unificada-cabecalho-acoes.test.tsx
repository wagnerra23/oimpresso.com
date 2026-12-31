/**
 * UC-CXU-96 · O cabeçalho da Caixa só tem ação desta tela; lugar é aba.
 *
 * @covers-us US-WA-301
 *
 * Renderiza a Page inteira com os filhos pesados trocados por marcador: o que se prova é o que o
 * cabeçalho oferece e o que cada controle abre, não o conteúdo das gavetas.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), get: vi.fn(), patch: vi.fn(), cancelAll: vi.fn() },
  Deferred: () => null,
  Head: () => null,
}));
vi.mock('centrifuge', () => ({ Centrifuge: vi.fn() }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: (p: { children: React.ReactNode }) => <>{p.children}</> }));

// vi.mock sobe para o topo do arquivo: o que a fábrica usa precisa subir junto (vi.hoisted).
const { aberta } = vi.hoisted(() => ({
  aberta: (nome: string) => ({
    default: (p: { open: boolean; onOpenChange: (o: boolean) => void }) =>
      p.open ? <button type="button" data-testid={`aberta-${nome}`} onClick={() => p.onOpenChange(false)}>fechar</button> : null,
  }),
}));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/BroadcastSheet', () => aberta('envio'));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/QueuesSheet', () => aberta('filas'));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ChannelsDrawer', () => aberta('canais'));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/InboxGuiaDialog', () => aberta('guia'));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationListV4', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationThreadV4', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ContextSidebarV4', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/NewConversationDialog', () => ({ default: () => null }));
vi.mock('../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/AvisosEPresenca', () => ({ default: () => null }));

import CaixaUnificadaIndex from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index';

const props = {
  businessId: 98, statusFilter: 'all', channelTypeFilter: null, accountFilter: null, queueFilter: null, q: '',
  thread: null, messages: null, customerContext: null, centrifugoConfig: null, queues: {}, defaultQueue: 'comercial',
  canManageQueues: true,
} as unknown as React.ComponentProps<typeof CaixaUnificadaIndex>;

const cabecalho = () => screen.getByTestId('caixa-unif-topnav');

beforeEach(() => {
  (globalThis as unknown as { route: (n: string) => string }).route = (n: string) => `/${n}`;
});
afterEach(() => {
  cleanup();
  window.history.replaceState(null, '', '/');
});

describe('UC-CXU-96 · cabeçalho só com ação da tela', () => {
  it('UC-CXU-96 · nenhum link do cabeçalho leva a outra tela, nem para quem administra', () => {
    render(<CaixaUnificadaIndex {...props} />);
    expect(within(cabecalho()).queryAllByRole('link')).toEqual([]);
    expect(screen.queryByTestId('caixa-unif-topnav-painel')).toBeNull();
    expect(screen.queryByTestId('caixa-unif-topnav-templates')).toBeNull();
  });

  it('UC-CXU-96 · os controles de primeiro nível são Guia, Canais e contas e Nova conversa, nessa ordem', () => {
    render(<CaixaUnificadaIndex {...props} />);
    const nivel1 = Array.from(cabecalho().children)
      .filter((el) => el.tagName === 'BUTTON')
      .map((el) => el.getAttribute('data-testid'));
    expect(nivel1).toEqual(['caixa-unif-topnav-guia', 'caixa-unif-topnav-canais', 'caixa-unif-topnav-nova']);
    expect(screen.getByTestId('caixa-unif-topnav-guia').getAttribute('aria-label')).toBe('Guia do atendimento');
    expect(screen.getByTestId('caixa-unif-topnav-canais').getAttribute('aria-label')).toBe('Canais e contas');
    expect(screen.queryByTestId('caixa-unif-topnav-filas')).toBeNull();
  });

  it('UC-CXU-96 · o ícone de canais abre a gaveta de canais e contas', () => {
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('aberta-canais')).toBeNull();
    fireEvent.click(screen.getByTestId('caixa-unif-topnav-canais'));
    expect(screen.queryByTestId('aberta-canais')).not.toBeNull();
  });

  it('UC-CXU-96 · o "?" abre o Guia', () => {
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('aberta-guia')).toBeNull();
    fireEvent.click(screen.getByTestId('caixa-unif-topnav-guia'));
    expect(screen.queryByTestId('aberta-guia')).not.toBeNull();
  });

  it('UC-CXU-96 · com o disparo desligado na empresa não existe botão de envio em massa', () => {
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('caixa-unif-topnav-broadcast')).toBeNull();
    expect(cabecalho().textContent).not.toMatch(/broadcast/i);
  });

  it('UC-CXU-96 · com o disparo ligado o botão aparece como "Envio em massa" e abre a gaveta', () => {
    render(<CaixaUnificadaIndex {...props} broadcastDisparoHabilitado />);
    const botao = screen.getByTestId('caixa-unif-topnav-broadcast');
    expect(botao.textContent?.trim()).toBe('Envio em massa');
    fireEvent.click(botao);
    expect(screen.queryByTestId('aberta-envio')).not.toBeNull();
  });
});

describe('UC-CXU-97 · a aba Configurar › Filas abre a gaveta de filas', () => {
  it('UC-CXU-97 · com ?filas=1 a gaveta já abre', () => {
    window.history.replaceState(null, '', '/atendimento/caixa-unificada?filas=1');
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('aberta-filas')).not.toBeNull();
  });

  it('UC-CXU-97 · sem o parâmetro a gaveta fica fechada', () => {
    window.history.replaceState(null, '', '/atendimento/caixa-unificada');
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('aberta-filas')).toBeNull();
  });

  it('UC-CXU-97 · fechar tira só o filas da URL, e montar de novo não reabre', () => {
    window.history.replaceState(null, '', '/atendimento/caixa-unificada?filas=1&tab=unread');
    render(<CaixaUnificadaIndex {...props} />);
    fireEvent.click(screen.getByTestId('aberta-filas'));
    expect(screen.queryByTestId('aberta-filas')).toBeNull();
    expect(window.location.search).toBe('?tab=unread');

    cleanup();
    render(<CaixaUnificadaIndex {...props} />);
    expect(screen.queryByTestId('aberta-filas')).toBeNull();
  });
});
