// @covers-us US-KB-001
// @covers-us US-KB-008
/**
 * /kb (kb/Index.v2) — a tela não mente: medido no RENDER, com as props que o controller manda.
 *
 * UC-KBV2-10 · nenhuma ação afirma sucesso sem gravar; nenhum botão que não abre nada.
 * UC-KBV2-11 · "Buscando em «empresa»" ao lado da busca, sem seletor de empresa no KB.
 * UC-KBV2-12 · categoria sem documento para a empresa não aparece na lateral.
 * UC-KBV2-16 · a lista cobre o acervo inteiro, desenhada em blocos, e avisa se faltar algum.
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

describe('UC-KBV2-19 — quem só lê não vê botão que a rota recusa', () => {
  it('Trilhas e Troubleshooter somem com can.paths falso e ficam para quem gerencia', () => {
    const { unmount } = render(<KbIndexV2 {...(props as never)} />);
    expect(screen.getByRole('button', { name: 'Trilhas' })).toBeTruthy();
    unmount();
    render(<KbIndexV2 {...({ ...props, can: { write: false, favorite: false, paths: false, comment: false, ai_ask: false } } as never)} />);
    expect(screen.queryByRole('button', { name: 'Trilhas' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Troubleshooter' })).toBeNull();
    expect(screen.getByRole('button', { name: /Buscar/ })).toBeTruthy();
  });
});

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

  it('nenhum botão "em breve": resumo, histórico, apresentar, imprimir, editar e grafo não aparecem, mesmo com permissão', () => {
    abrirNo();
    expect(screen.getByRole('button', { name: /Trilhas/ })).toBeTruthy();
    for (const nome of [/Resumir IA/, /Histórico/, /Apresentar/, /Imprimir/, /Editar/, /Grafo/]) {
      expect(screen.queryByRole('button', { name: nome })).toBeNull();
    }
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

describe('UC-KBV2-16 · a lista cobre o acervo inteiro', () => {
  const muitos = Array.from({ length: 250 }, (_, i) => no(1000 + i, `doc-${i}`, `Documento número ${i}`, 1));
  const lista = () => screen.getByRole('region', { name: 'Lista de artigos' });
  const cartoes = () => lista().querySelectorAll('[data-node-id]').length;
  const com = (data: typeof muitos, total: number) =>
    render(<KbIndexV2 {...({ ...props, nodes: { data, total } } as never)} />);

  it('desenha 100 por vez, conta todos e chega ao último pelo botão', () => {
    com(muitos, 250);
    expect(cartoes()).toBe(100);
    expect(within(lista()).getByText('250 artigos')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Mostrar mais (150 restantes)' }));
    expect(cartoes()).toBe(200);
    fireEvent.click(screen.getByRole('button', { name: 'Mostrar mais (50 restantes)' }));
    expect(cartoes()).toBe(250);
    expect(screen.queryByRole('button', { name: /Mostrar mais/ })).toBeNull();
  });

  it('o filtro acha documento que ainda não foi desenhado', async () => {
    com(muitos, 250);
    expect(within(lista()).queryByText('Documento número 249')).toBeNull();
    fireEvent.change(screen.getByLabelText('Buscar artigos'), { target: { value: 'número 249' } });
    await waitFor(() => expect(within(lista()).getByText('Documento número 249')).toBeTruthy());
    expect(cartoes()).toBe(1);
  });

  it('se o servidor tem mais do que mandou, a tela avisa; se mandou tudo, não', () => {
    com(muitos, 300);
    expect(screen.getByTestId('kb-lista-incompleta').textContent).toContain('250 de 300 documentos');
    cleanup();
    com(muitos, 250);
    expect(screen.queryByTestId('kb-lista-incompleta')).toBeNull();
  });
});
