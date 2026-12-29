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

  it('UC-CXU-28 · o cliente fica em linha própria, com largura mínima garantida e o nome inteiro no title', () => {
    // Medido em produção 2026-12-21: na mesma linha do telefone o nome encolhia a 7px em 1280
    // (largura da ROTA LIVRE) e a 0 em 1024. jsdom não calcula layout; este teste trava o
    // contrato que garante a largura — coluna com min-w 12rem, cabeçalho que quebra linha e
    // cliente fora da linha de canal/telefone.
    const nomeLongo = 'Comércio de Artigos Promocionais e Comunicação Visual do Litoral Ltda';
    const thread = { ...(base as object), cliente: { contact_id: 9, nome: nomeLongo, codigo_delphi: '10-1' } } as never;
    render(<ConversationThreadV4 thread={thread} messages={[]} channels={[]} />);

    const cliente = screen.getByTestId('caixa-unif-thread-cliente');
    const identidade = screen.getByTestId('caixa-unif-thread-identidade');
    expect(identidade.className.split(/\s+/)).toContain('min-w-[12rem]');
    expect(identidade.closest('header')?.className.split(/\s+/)).toContain('flex-wrap');

    const linhaDoTelefone = screen.getByText('+5547999991234').parentElement as HTMLElement;
    expect(linhaDoTelefone.contains(cliente)).toBe(false);
    expect(cliente.parentElement?.parentElement).toBe(identidade);
    expect(cliente.getAttribute('title')).toBe(`Cliente: ${nomeLongo} · Delphi 10-1`);
  });

  it('UC-CXU-28 · nome longo corta só o nome; o código do Delphi não encolhe', () => {
    // Medido em produção 2026-12-24: em 1024 a linha tinha 236px para 319px de texto, e o corte
    // levava o código, que vinha no fim. jsdom não calcula layout; trava-se o contrato.
    const nomeLongo = 'Comércio de Artigos Promocionais e Comunicação Visual do Litoral Ltda';
    const thread = { ...(base as object), cliente: { contact_id: 9, nome: nomeLongo, codigo_delphi: '10-1' } } as never;
    render(<ConversationThreadV4 thread={thread} messages={[]} channels={[]} />);

    const nome = screen.getByTestId('caixa-unif-thread-cliente-nome');
    const codigo = screen.getByTestId('caixa-unif-thread-cliente-codigo');
    expect(nome.className.split(/\s+/)).toEqual(expect.arrayContaining(['min-w-0', 'truncate']));
    expect(nome.contains(codigo)).toBe(false);
    expect(codigo.className.split(/\s+/)).toContain('shrink-0');
    expect(codigo.textContent).toBe(' · Delphi 10-1');
  });

  it('UC-CXU-28 · cliente que não veio do Delphi aparece sem código', () => {
    const thread = { ...(base as object), cliente: { contact_id: 9, nome: 'Gráfica Exemplo', codigo_delphi: null } } as never;
    render(<ConversationThreadV4 thread={thread} messages={[]} channels={[]} />);

    expect(screen.getByTestId('caixa-unif-thread-cliente').textContent).toBe('Cliente: Gráfica Exemplo');
    expect(screen.queryByTestId('caixa-unif-thread-cliente-codigo')).toBeNull();
  });
});

it('UC-CXU-94 · quem atende vê o assunto do e-mail em cima do texto', () => {
  const m = { id: 1, direction: 'inbound', provider: 'email_imap', type: 'email', body: 'O boleto saiu errado', status: 'received', is_internal_note: false, created_at: '2026-12-24T12:00:00Z' };
  render(<ConversationThreadV4 thread={base} messages={[{ ...m, subject: 'Boleto de janeiro' }, { ...m, id: 2, subject: null }] as never} channels={[]} />);

  expect(screen.getAllByTestId('assunto-do-email').map(e => e.textContent)).toEqual(['Boleto de janeiro']);
});
