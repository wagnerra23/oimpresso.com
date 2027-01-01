/**
 * UC-CXU-100 · O filtro escolhido fica valendo, e um soma com o outro.
 * UC-CXU-101 · "Mostrar mais" chega à última conversa.
 *
 * Defeitos medidos em produção em 2027-01-01: o segundo filtro apagava o primeiro, e a lista parava em 500 de 781.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { get, reload: vi.fn(), post: vi.fn(), visit: vi.fn() } }));
vi.mock('sonner', () => ({ toast: Object.assign(vi.fn(), { success: vi.fn(), error: vi.fn() }) }));

import ConversationListV4 from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationListV4';

type Props = React.ComponentProps<typeof ConversationListV4>;
type Opcoes = { only: string[]; onFinish: () => void };

const conversas = (n: number, total: number, limite = 2000) => ({
  data: Array.from({ length: n }, (_, i) => ({
    id: i + 1, channel_type: null, customer_external_id: `c${i}`, contact_name: `Cliente ${i}`, status: 'open', unread_count: 0,
    last_message_at: null, last_message_preview: '', last_message_direction: 'outbound', last_inbound_at: null, tags: [],
    queue: { slug: 'comercial', label: 'Comercial', hue: 220, sla: null }, preview_only: false,
  })),
  current_page: 1, last_page: 1, total, limite,
}) as unknown as Props['conversations'];

const tags = [1, 2].map((id) => ({ id, slug: `t${id}`, label: `Tag ${id}`, color: 'red' }));
const tela = (extra: Partial<Props> = {}) => (
  <ConversationListV4 conversations={conversas(1, 1)} channels={[]} stats={null} selectedId={null} status="all" q=""
    onSelect={() => {}} availableTags={tags} {...extra} />
);
const query = (i: number) => get.mock.calls[i]![1] as Record<string, unknown>;
const opcoes = (i: number) => get.mock.calls[i]![2] as Opcoes;
const clicar = (id: string) => fireEvent.click(screen.getByTestId(id));

beforeEach(() => {
  (globalThis as unknown as { route: (n: string) => string }).route = (n: string) => `/${n}`;
  get.mockReset();
});
afterEach(cleanup);

describe('UC-CXU-100 · filtros', () => {
  it('UC-CXU-100 · todo filtro pede de volta os filtros ativos, não só a lista', () => {
    render(tela());
    clicar('caixa-unif-filtros-trigger');
    clicar('caixa-unif-filter-unlinked');
    expect(opcoes(0).only).toEqual(expect.arrayContaining([
      'conversations', 'stats', 'statusFilter', 'channelTypeFilter', 'accountFilter', 'queueFilter', 'q', 'within24h',
      'unlinked', 'mediaInbound24h', 'inboundAging', 'orderBy', 'activeTagIds',
    ]));
  });

  it('UC-CXU-100 · o segundo filtro soma ao primeiro mesmo antes da resposta', () => {
    render(tela());
    clicar('caixa-unif-filtros-trigger');
    clicar('caixa-unif-filter-unlinked');
    clicar('caixa-unif-filter-within24h');
    act(() => opcoes(0).onFinish()); // a 1ª foi interrompida pela 2ª: não pode limpar o que está em curso
    clicar('caixa-unif-filter-tag-t1');
    clicar('caixa-unif-filter-tag-t2');
    expect(query(1)).toMatchObject({ unlinked: '1', within24h: '1' });
    expect(query(3)).toMatchObject({ unlinked: '1', within24h: '1', tags: [1, 2] });
  });

  it('UC-CXU-100 · filtrar mantém a conversa aberta e recomeça da primeira leva', () => {
    render(tela({ selectedId: 7, conversations: conversas(50, 80) }));
    clicar('caixa-unif-mostrar-mais');
    clicar('caixa-unif-filtros-trigger');
    clicar('caixa-unif-filter-unlinked');
    expect(query(1)).toMatchObject({ thread: 7, unlinked: '1' });
    expect(query(1).mais).toBeUndefined();
  });

  it('UC-CXU-100 · a atualização automática espera o filtro e volta depois', () => {
    const guarda = { iniciar: vi.fn(() => 3), terminar: vi.fn(), podeRecarregar: () => true };
    render(tela({ guarda }));
    clicar('caixa-unif-filtros-trigger');
    clicar('caixa-unif-filter-unlinked');
    expect(guarda.iniciar).toHaveBeenCalledTimes(1);
    expect(guarda.terminar).not.toHaveBeenCalled();
    act(() => opcoes(0).onFinish());
    expect(guarda.terminar).toHaveBeenCalledWith(3);
  });
});

describe('UC-CXU-101 · mostrar mais', () => {
  it('UC-CXU-101 · dobra a cada clique, passa de 500 e leva o filtro junto', () => {
    render(tela({ conversations: conversas(400, 748), unlinked: true }));
    clicar('caixa-unif-mostrar-mais');
    expect(query(0)).toMatchObject({ mais: 16, unlinked: '1' });
  });

  it('UC-CXU-101 · no limite o botão vira aviso', () => {
    render(tela({ conversations: conversas(100, 130, 100) }));
    expect(screen.queryByTestId('caixa-unif-mostrar-mais')).toBeNull();
    expect(screen.getByTestId('caixa-unif-limite').textContent).toContain('100 de 130');
  });
});
