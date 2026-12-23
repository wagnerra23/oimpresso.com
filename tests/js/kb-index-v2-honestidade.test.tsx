// @covers-us US-KB-001
/**
 * /kb (kb/Index.v2) — a tela não mente: medido no RENDER, com as props que o controller manda.
 *
 * UC-KBV2-10 · nenhuma ação afirma sucesso sem gravar; nenhum botão que não abre nada.
 * UC-KBV2-11 · "Buscando em «empresa»" ao lado da busca, sem seletor de empresa no KB.
 * UC-KBV2-12 · categoria sem documento para a empresa não aparece na lateral.
 *
 * Empresa fictícia 98 (ADR 0358); nenhum dado real.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const { toastSuccess, toastError, toastInfo, reload } = vi.hoisted(() => ({
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
  toastInfo: vi.fn(),
  reload: vi.fn(),
}));

vi.mock('sonner', () => ({ toast: { success: toastSuccess, error: toastError, info: toastInfo } }));
vi.mock('@inertiajs/react', () => ({ router: { reload } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }));

import KbIndexV2 from '../../resources/js/Pages/kb/Index.v2';

const agora = '2026-12-22T10:00:00Z';
const no = (id: number, slug: string, title: string, category_id: number | null) => ({
  id, business_id: 98, type: 'adr', slug, title, excerpt: null, body_blocks: null,
  source_doc_id: null, source_entity_type: null, source_entity_id: null, is_editable: false,
  status: 'ok', pinned: false, category_id, subcategory_id: null, nivel: null, equip: null,
  tags: [], reads_count: 0, helpful_count: 0, outdated_votes: 0, os_linked_count: 0,
  author_user_id: null, read_time_min: 1, last_verified_at: null, code_drift_state: null,
  created_at: agora, updated_at: agora, deleted_at: null,
});

const props = {
  filters: { q: null, category: null, subcategory: null, type: null },
  business: { id: 98, name: 'Empresa Teste 98' },
  categories: [
    { id: 1, business_id: 98, slug: 'decisoes', label: 'Decisões', hue: 240, sort_order: 1 },
    { id: 2, business_id: 98, slug: 'governanca', label: 'Governança', hue: 30, sort_order: 2 },
  ],
  subcategories: [],
  nodes: { data: [no(10, 'adr-teste-98', 'ADR de teste da 98', 1)], total: 1 },
  paths: [],
  decision_trees: [],
  can: {
    write: true, favorite: true, comment: false, ai_ask: true,
    graph_view: true, publish_path: true, publish_troubleshoot: true,
  },
};

let fetchMock: ReturnType<typeof vi.fn>;
const respostaReverify = (ok: boolean) =>
  (url: string, init?: RequestInit) => {
    if (init?.method === 'POST') {
      return Promise.resolve(new Response('{}', { status: ok ? 200 : 500 }));
    }
    // corpo do nó (GET /kb/nodes/{slug}) — o leitor busca ao abrir
    return Promise.resolve(new Response(JSON.stringify({ node: { content_md: 'texto' } }), { status: 200 }));
  };

beforeEach(() => {
  vi.clearAllMocks();
  fetchMock = vi.fn(respostaReverify(true));
  vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

const abrirNo = () => {
  render(<KbIndexV2 {...(props as never)} />);
  fireEvent.click(screen.getAllByText('ADR de teste da 98')[0]);
};

describe('UC-KBV2-10 · nenhuma ação afirma sucesso sem gravar', () => {
  it('não renderiza Perguntar ao KB nem Novo SOP, mesmo com permissão (não abrem nada até a B9)', () => {
    render(<KbIndexV2 {...(props as never)} />);
    expect(screen.queryByRole('button', { name: /Perguntar ao KB/i })).toBeNull();
    expect(screen.queryByRole('button', { name: /Novo SOP/i })).toBeNull();
  });

  it('no leitor, voto e anexar à OS não aparecem; re-verificar aparece', () => {
    abrirNo();
    expect(screen.queryByTitle('Marcar como útil')).toBeNull();
    expect(screen.queryByTitle('Marcar como possivelmente desatualizado')).toBeNull();
    expect(screen.queryByTitle('Anexar a OS ativa')).toBeNull();
    expect(screen.getByTitle('Confirmar que continua válido')).toBeTruthy();
  });

  it('re-verificar faz POST na rota real e só diz sucesso depois do 2xx', async () => {
    abrirNo();
    fireEvent.click(screen.getByTitle('Confirmar que continua válido'));
    await waitFor(() => expect(toastSuccess).toHaveBeenCalledTimes(1));
    const post = fetchMock.mock.calls.find(([, init]) => (init as RequestInit | undefined)?.method === 'POST');
    expect(post?.[0]).toBe('/kb/nodes/adr-teste-98/reverify');
    expect(toastError).not.toHaveBeenCalled();
    expect(reload).toHaveBeenCalledWith({ only: ['nodes'] });
  });

  it('se o servidor recusa, avisa erro e nunca diz sucesso', async () => {
    fetchMock.mockImplementation(respostaReverify(false));
    abrirNo();
    fireEvent.click(screen.getByTitle('Confirmar que continua válido'));
    await waitFor(() => expect(toastError).toHaveBeenCalledTimes(1));
    expect(toastSuccess).not.toHaveBeenCalled();
  });

  it('sem permissão de escrita, re-verificar não aparece', () => {
    render(<KbIndexV2 {...({ ...props, can: { ...props.can, write: false } } as never)} />);
    fireEvent.click(screen.getAllByText('ADR de teste da 98')[0]);
    expect(screen.queryByTitle('Confirmar que continua válido')).toBeNull();
  });
});

describe('UC-KBV2-11 · empresa ativa ao lado da busca', () => {
  it('mostra "Buscando em" com o nome da empresa e não oferece seletor de empresa', () => {
    render(<KbIndexV2 {...(props as never)} />);
    expect(screen.getByTestId('kb-buscando-em').textContent).toBe('Buscando em Empresa Teste 98');
    expect(screen.queryByRole('combobox')).toBeNull();
  });
});

describe('UC-KBV2-12 · categoria vazia não aparece', () => {
  it('a lateral mostra a categoria com documento e esconde a vazia; "Tudo" fica', () => {
    render(<KbIndexV2 {...(props as never)} />);
    const lateral = within(screen.getByRole('complementary', { name: 'Filtros de categoria' }));
    expect(lateral.getByText('Decisões')).toBeTruthy();
    expect(lateral.getByText('Tudo')).toBeTruthy();
    expect(lateral.queryByText('Governança')).toBeNull();
  });
});
