// UC-PIDX-58: os avisos "a conferir" que a migração do Delphi grava no produto (um por motivo).
// A lista mostra quem tem aviso em aberto e filtra por eles; o painel mostra os avisos e deixa
// marcar como conferido. O lado do servidor (filtro, contagem, gravação de quem conferiu e o
// isolamento por empresa) está em tests/Feature/Produto/ProdutoAConferirTest.php.
//
// Cobre UC-PIDX-58 (resources/js/Pages/Produto/Index.casos.md). Roda no job Frontend / Vite build.

import { describe, it, expect, afterEach, vi, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import AvisosAConferir from '@/Pages/Produto/_components/lista/AvisosAConferir';
import FiltrosListaProdutos from '@/Pages/Produto/_components/lista/FiltrosLista';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { colunasDaLista } from '@/Pages/Produto/_components/lista/colunas';
import {
  chipsDosFiltros, visibilidadePadrao, colunasOpcionais,
  type ConferenciaDoProduto, type FiltrosLista, type OpcoesLista, type LinhaProduto, type PermissoesLista,
} from '@/Pages/Produto/_components/lista/tipos';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  router: { get: vi.fn(), visit: vi.fn(), post: (...a: unknown[]) => post(...a) },
  Link: ({ children }: { children: unknown }) => children,
}));

beforeEach(() => post.mockReset());
afterEach(() => cleanup());

const aviso = (parte: Partial<ConferenciaDoProduto>): ConferenciaDoProduto => ({
  id: 1, motivo: 'sem_ncm', rotulo: 'Sem NCM', detalhe: null, conferido_em: null, conferido_por: null, ...parte,
});

describe('UC-PIDX-58 · avisos no painel', () => {
  it('mostra os avisos em aberto e o botão marca o aviso certo como conferido', () => {
    const { container } = render(
      <AvisosAConferir
        produtoId={7}
        podeConferir
        conferencias={[aviso({ id: 11, detalhe: 'No Delphi o NCM estava vazio' }), aviso({ id: 12, motivo: 'variacao', rotulo: 'Variação' })]}
      />,
    );
    expect(container.querySelector('[data-contract="produto-detalhe-a-conferir"]')?.textContent).toContain('A conferir (2)');
    expect(container.querySelectorAll('[data-contract="produto-aviso-aberto"]')).toHaveLength(2);
    expect(screen.getByText('No Delphi o NCM estava vazio')).toBeTruthy();

    fireEvent.click(screen.getAllByRole('button', { name: 'Marcar como conferido' })[1]);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/products/7/conferencias/12/conferir');
    expect(post.mock.calls[0][2]).toMatchObject({ only: ['detalhe', 'lista'], preserveScroll: true });
  });

  it('o conferido fica como histórico, com quem e quando', () => {
    const { container } = render(
      <AvisosAConferir produtoId={7} podeConferir conferencias={[aviso({ conferido_em: '2026-12-10', conferido_por: 'Ana Teste' })]} />,
    );
    expect(container.querySelector('[data-contract="produto-detalhe-a-conferir"]')?.textContent).toContain('Conferido');
    expect(container.querySelector('[data-contract="produto-aviso-conferido"]')?.textContent).toBe('Sem NCM · conferido por Ana Teste em 10/12/2026');
    expect(screen.queryByRole('button', { name: 'Marcar como conferido' })).toBeNull();
  });

  it('sem permissão de editar, mostra o aviso mas não o botão', () => {
    const { container } = render(<AvisosAConferir produtoId={7} podeConferir={false} conferencias={[aviso({})]} />);
    expect(container.querySelectorAll('[data-contract="produto-aviso-aberto"]')).toHaveLength(1);
    expect(screen.queryByRole('button', { name: 'Marcar como conferido' })).toBeNull();
  });

  it('produto sem aviso não mostra o bloco', () => {
    const { container } = render(<AvisosAConferir produtoId={7} podeConferir conferencias={[]} />);
    expect(container.querySelector('[data-contract="produto-detalhe-a-conferir"]')).toBeNull();
  });
});

const OPCOES = { categorias: [], unidades: [], impostos: [], marcas: [], locais: [], modelos_dispositivo: null } as unknown as OpcoesLista;
const filtros = (parte: Partial<FiltrosLista> = {}): FiltrosLista => ({
  type: null, category_id: null, brand_id: null, unit_id: null, tax_id: null, location_id: null, active_state: null,
  not_for_selling: false, woocommerce_enabled: false, repair_model_id: null, natureza_fiscal: null, abaixo_do_alerta: false,
  falta_ncm: false, q: '', sort: 'produto', dir: 'asc', per_page: 25, page: 1, aba: 'lista', estoque_pagina: 1, estoque_por_pagina: 25,
  ...parte,
});

describe('UC-PIDX-58 · filtro "A conferir"', () => {
  it('aparece quando a empresa tem aviso em aberto e liga o filtro', () => {
    const aplicar = vi.fn();
    render(<FiltrosListaProdutos filtros={filtros()} opcoes={OPCOES} woocommerce={false} aConferir aplicar={aplicar} />);
    screen.getByRole('checkbox', { name: /a conferir/i }).click();
    expect(aplicar).toHaveBeenCalledWith({ a_conferir: true });
  });

  it('não aparece para a empresa sem aviso', () => {
    render(<FiltrosListaProdutos filtros={filtros()} opcoes={OPCOES} woocommerce={false} aplicar={vi.fn()} />);
    expect(screen.getByRole('checkbox', { name: /não para venda/i })).toBeTruthy();
    expect(screen.queryByRole('checkbox', { name: /a conferir/i })).toBeNull();
  });

  it('vira o chip "A conferir"', () => {
    expect(chipsDosFiltros(filtros({ a_conferir: true }), OPCOES)).toContainEqual({ chave: 'a_conferir', rotulo: 'A conferir' });
    expect(chipsDosFiltros(filtros(), OPCOES).map((c) => c.chave)).not.toContain('a_conferir');
  });
});

const TUDO: PermissoesLista = {
  create: true, update: true, delete: true, opening_stock: true, view: true, stock_report: true,
  etiquetas: true, view_purchase_price: true, access_default_selling_price: true,
};
const CONTEXTO = { empresa: 'Empresa de teste', grupos_de_preco: 1, emite_nota: true, woocommerce: false, papel: null, rotulos_campos: {} };
const linha = (parte: Partial<LinhaProduto>): LinhaProduto => ({
  id: 1, nome: 'Lona 440g', sku: 'LONA', tipo: 'single', categoria: null, subcategoria: null, unidade: 'Metro quadrado', unidade_curta: 'm²',
  marca: null, imposto: null, imagem: null, controla_estoque: true, estoque: 170, alerta: null, abaixo_do_alerta: false,
  inativo: false, nao_para_venda: false, serie: false, locais: ['Matriz'], variacoes: 1, campos: {}, anexo: null,
  ...parte,
});
function lista(linhas: LinhaProduto[]) {
  const colunas = colunasDaLista({ visiveis: visibilidadePadrao(colunasOpcionais({})), densa: false, permissions: TUDO, contexto: CONTEXTO, aoEscolher: () => undefined });
  const pag: PaginatorShape<LinhaProduto> = { data: linhas, total: linhas.length, current_page: 1, last_page: 1, from: 1, to: linhas.length, links: [] };
  return render(
    <DataTable<LinhaProduto> caption="Produtos do catálogo" columns={colunas} data={linhas} pagination={pag} endpoint="/products" showSearch={false} rowKey={(l) => l.id} />,
  ).container;
}

describe('UC-PIDX-58 · marca na linha', () => {
  it('produto com aviso em aberto ganha "A conferir" com a contagem no título', () => {
    const marca = lista([linha({ a_conferir: 2 })]).querySelector('[data-contract="produto-lista-a-conferir"]');
    expect(marca?.textContent).toBe('A conferir');
    expect(marca?.getAttribute('title')).toBe('2 avisos a conferir. Abra o produto para ver.');
  });

  it('produto sem aviso não ganha a marca', () => {
    const c = lista([linha({ a_conferir: 0 })]);
    expect(c.textContent).toContain('Lona 440g');
    expect(c.querySelector('[data-contract="produto-lista-a-conferir"]')).toBeNull();
  });
});
