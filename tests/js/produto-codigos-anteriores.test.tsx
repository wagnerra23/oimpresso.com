// UC-PIDX-57: os códigos que o produto já teve (migração do Delphi). A linha da lista diz quando o
// produto apareceu na busca por um código anterior, e o painel lista os códigos com a data da troca.
// Âncora: regra 5 de memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md.
// O lado do servidor (a busca e a ordem) está em tests/Feature/Produto/ProdutoCodigosAnterioresTest.php.
//
// Cobre UC-PIDX-57 (resources/js/Pages/Produto/Index.casos.md). Roda no job Frontend / Vite build.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, cleanup, screen, within } from '@testing-library/react';
import { useState } from 'react';
import PainelDetalheProduto from '@/Pages/Produto/_components/lista/PainelDetalhe';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { colunasDaLista } from '@/Pages/Produto/_components/lista/colunas';
import {
  visibilidadePadrao, colunasOpcionais, type LinhaProduto, type PermissoesLista, type AbaDoDetalhe, type DetalheProdutoDados,
} from '@/Pages/Produto/_components/lista/tipos';

vi.mock('@inertiajs/react', () => ({ router: { get: vi.fn(), visit: vi.fn() }, Link: ({ children }: { children: unknown }) => children }));

const base = (parte: Partial<LinhaProduto>): LinhaProduto => ({
  id: 1, nome: 'Lona 440g', sku: 'LONA', tipo: 'single', categoria: null, subcategoria: null, unidade: 'Metro quadrado', unidade_curta: 'm²',
  marca: null, imposto: null, imagem: null, controla_estoque: true, estoque: 170, alerta: null, abaixo_do_alerta: false,
  inativo: false, nao_para_venda: false, serie: false, locais: ['Matriz'], variacoes: 1, campos: {}, anexo: null,
  ...parte,
});

const TUDO: PermissoesLista = {
  create: true, update: true, delete: true, opening_stock: true, view: true, stock_report: true,
  etiquetas: true, view_purchase_price: true, access_default_selling_price: true,
};
const CONTEXTO = { empresa: 'Empresa de teste', grupos_de_preco: 1, emite_nota: true, woocommerce: false, papel: null, rotulos_campos: {} };

function montar(linhas: LinhaProduto[]) {
  const colunas = colunasDaLista({ visiveis: visibilidadePadrao(colunasOpcionais({})), densa: false, permissions: TUDO, contexto: CONTEXTO, aoEscolher: () => undefined });
  const pag: PaginatorShape<LinhaProduto> = { data: linhas, total: linhas.length, current_page: 1, last_page: 1, from: 1, to: linhas.length, links: [] };
  const { container } = render(
    <DataTable<LinhaProduto> caption="Produtos do catálogo" columns={colunas} data={linhas} pagination={pag} endpoint="/products" showSearch={false} rowKey={(l) => l.id} />,
  );
  return container;
}

afterEach(() => cleanup());

const detalhe = (parte: Partial<DetalheProdutoDados> = {}): DetalheProdutoDados => ({
  id: 7,
  nome: 'Camiseta básica',
  sku: 'CAM-001',
  tipo: 'single',
  inativo: false,
  imagem: null,
  dados: {
    codigo_de_barras: 'C128',
    unidade: 'Unidade',
    unidade_curta: 'Un',
    marca: 'Hering',
    categoria: 'Camisetas',
    subcategoria: '',
    imposto: '',
    tipo_imposto: 'inclusive',
    peso: '',
    controla_estoque: true,
    alerta: null,
    validade: null,
    locais: ['Matriz'],
    nao_para_venda: false,
    garantia: null,
    tempo_preparo: null,
    descricao: '',
    campos: [],
  },
  variacoes: [{ nome: 'DUMMY', sku: 'CAM-001', imagens: [], grupos: [{ grupo: 'Atacado', preco: null }] }],
  composicao: [],
  composicao_total_exc: null,
  estoque: [],
  estoque_totais: null,
  fiscal: { ncm: '', cest: '', cfop_interno: '', cfop_externo: '', cst_csosn: '', cst_pis: '', cst_cofins: '', cst_ipi: '', origem: '0', origem_por_produto: false, link_modulo: null },
  prateleiras: { colunas: { prateleira: false, fileira: false, posicao: false }, linhas: [] },
  ...parte,
});

/** O painel com o dono da aba do lado de fora, como em `Produto/Index.tsx`. */
function Painel({
  d, abaInicial = 'dados', emiteNota = true, aoFechar, irPara,
}: { d: DetalheProdutoDados; abaInicial?: AbaDoDetalhe; emiteNota?: boolean; aoFechar: () => void; irPara: (u: string) => void }) {
  const [aba, setAba] = useState<AbaDoDetalhe>(abaInicial);
  return (
    <PainelDetalheProduto
      aberto
      detalhe={d}
      aba={aba}
      aoMudarAba={setAba}
      aoFechar={aoFechar}
      podeEditar
      podePrecos
      emiteNota={emiteNota}
      irPara={irPara}
    />
  );
}

function abrir(d: DetalheProdutoDados, opcoes: { abaInicial?: AbaDoDetalhe; emiteNota?: boolean } = {}) {
  const aoFechar = vi.fn();
  const irPara = vi.fn();
  render(<Painel d={d} abaInicial={opcoes.abaInicial} emiteNota={opcoes.emiteNota} aoFechar={aoFechar} irPara={irPara} />);
  return { aoFechar, irPara, painel: within(screen.getByRole('dialog')) };
}

afterEach(() => cleanup());

const comCodigos = (codigos: DetalheProdutoDados['dados']['codigos_anteriores']) => {
  const b = detalhe();
  return { ...b, dados: { ...b.dados, codigos_anteriores: codigos } };
};

describe('UC-PIDX-57 · código anterior na linha da busca', () => {
  it('a linha achada pelo código anterior diz "antes <código>"', () => {
    const c = montar([base({ codigo_anterior: 'LN10' })]);
    const marca = c.querySelector('[data-contract="produto-lista-codigo-anterior"]');
    expect(marca?.textContent).toBe('antes LN10');
    expect(marca?.getAttribute('title')).toBe('Achado pelo código anterior LN10');
  });

  it('a linha achada pelo código atual não ganha a marca', () => {
    const c = montar([base({})]);
    expect(c.querySelector('[data-contract="produto-lista-codigo-anterior"]')).toBeNull();
    expect(c.textContent).toContain('Lona 440g');
  });
});

describe('UC-PIDX-57 · códigos anteriores no painel', () => {
  it('lista os códigos, com a data da troca quando houver', () => {
    const { painel } = abrir(comCodigos([
      { codigo: 'LN10', trocado_em: '2025-03-10' },
      { codigo: 'L-10', trocado_em: null },
    ]));
    expect(painel.getByText('Códigos anteriores').parentElement?.textContent).toContain('LN10 (até 10/03/2025), L-10');
  });

  it('produto sem código anterior não mostra a linha', () => {
    const { painel } = abrir(comCodigos([]));
    expect(painel.queryByText('Códigos anteriores')).toBeNull();
    expect(painel.getByText('SKU')).toBeTruthy();
  });
});
