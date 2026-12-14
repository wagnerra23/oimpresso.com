// UX Financeiro (lote 2026-12) — Caixa do turno · Extrato · Categorias.
//
// Cobre os comportamentos NOVOS que o lote de usabilidade acrescentou às três telas:
//   - UC-FCX-07 · Caixa: "Lançar agora" pede confirmação num AlertDialog e só posta ao confirmar
//     (saiu o confirm() nativo); cancelar não grava nada.
//   - UC-EXT-09 · Extrato: atalhos de período (Hoje · 7 dias · 30 dias · Este mês · Mês passado)
//     montam o intervalo certo e aplicam com um clique; período invertido bloqueia o Aplicar com
//     o motivo escrito; enquanto o extrato adiado não chega, a tela mostra esqueleto — nunca
//     "Nenhum lançamento".
//   - UC-EXT-10 · Extrato: Data e Valor ordenam por clique no cabeçalho (aria-sort), sem mudar
//     nenhum número exibido; débito ordena como negativo.
//   - UC-CAT-06 · Categorias: busca pelo nome + filtro Receita/Despesa ("Ambos" entra nos dois),
//     com "Limpar filtros" quando nada casa; excluir pede confirmação no AlertDialog.
//
// Componentes REAIS: importa as Pages e os helpers de produção. Os mocks cobrem só a casca
// (shell, header, subnav, sheet de cadastro) e o `router` do Inertia, para observar a chamada
// sem rede. Nenhum valor é calculado nem asserido aqui (REGRA MESTRE, memory/proibicoes.md):
// os números da fixture são constantes e nenhum assert lê dinheiro.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';

const routerMock = vi.hoisted(() => ({
  visit: vi.fn(), post: vi.fn(), reload: vi.fn(), get: vi.fn(), delete: vi.fn(),
}));
// Props adiadas (Inertia::defer) que o teste considera já chegadas; fora daqui o <Deferred> mostra o fallback.
const deferredPresente = vi.hoisted(() => new Set<string>(['categorias']));

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
  router: routerMock,
  usePage: () => ({ props: {} }),
  // Categorias usa <Deferred> (Inertia::defer): aqui a prop já vem, então mostra os filhos;
  // sem a prop, o fallback (esqueleto) — o mesmo contrato do componente real.
  Deferred: ({ data, fallback, children }: any) => (deferredPresente.has(data) ? children : fallback),
}));
vi.mock('@/Pages/Financeiro/_shared/FinanceiroSubNav', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({
  PageHeader: ({ children }: any) => <div>{children}</div>,
  PageHeaderPrimary: () => null,
}));
vi.mock('@/Pages/Financeiro/Categorias/components/CategoriaSheet', () => ({ CategoriaSheet: () => null }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

// O Extrato chama o helper global `route()` do Ziggy.
(globalThis as any).route = (nome: string, id?: number) => `/${nome}/${id ?? ''}`;

import CaixaPage from '@/Pages/Financeiro/Caixa/Index';
import ExtratoPage from '@/Pages/Financeiro/Extrato/Index';
import CategoriasPage from '@/Pages/Financeiro/Categorias/Index';
import { periodoPreset, ordenarLancamentos } from '@/Pages/Financeiro/Extrato/_lib/periodo';
import { filtrarCategorias } from '@/Pages/Financeiro/Categorias/_lib/filtro';

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const CAIXA_PENDENTE = {
  id: 77, status: 'close', open_time: '2026-12-01 08:00:00', close_time: '2026-12-01 18:00:00',
  closing_amount: 1, total_credit: 1, total_debit: 0, total_card_slips: 0, total_cheques: 0,
  closing_note: null, user_id: 1, user_name: 'Operador Teste', location_id: 1, location_name: 'Loja Teste',
  fin_titulo_id: null, fin_titulo_status: null, fin_titulo_valor: null, integracao_status: 'pendente',
} as const;

function montarCaixa() {
  return render(
    <CaixaPage
      caixas={[CAIXA_PENDENTE as any]}
      stats={{ total_caixas: 1, caixas_abertos: 0, soma_fechamentos: 1 }}
      filters={{ status: null, limit: 50 }}
      links={{ pos_create: '/pos/create', cash_register_legacy: '/cash-register' }}
    />,
  );
}

describe('UC-FCX-07 · Caixa — lançar no Financeiro pede confirmação no AlertDialog', () => {
  it('UC-FCX-07 · clicar em "Lançar agora" abre o diálogo e NÃO posta nada antes de confirmar', () => {
    montarCaixa();
    fireEvent.click(screen.getByRole('button', { name: /Lançar agora/ }));
    const dialogo = screen.getByRole('alertdialog');
    expect(within(dialogo).getByText(/Lançar o caixa #77 no Financeiro\?/)).toBeTruthy();
    expect(routerMock.post).not.toHaveBeenCalled();
  });

  it('UC-FCX-07 · cancelar fecha o diálogo sem gravar', () => {
    montarCaixa();
    fireEvent.click(screen.getByRole('button', { name: /Lançar agora/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(screen.queryByRole('alertdialog')).toBeNull();
    expect(routerMock.post).not.toHaveBeenCalled();
  });

  it('UC-FCX-07 · confirmar posta uma vez na rota de lançar daquele turno', () => {
    montarCaixa();
    fireEvent.click(screen.getByRole('button', { name: /Lançar agora/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Lançar no Financeiro' }));
    expect(routerMock.post).toHaveBeenCalledTimes(1);
    expect(routerMock.post.mock.calls[0][0]).toBe('/financeiro/caixa/77/lancar');
  });
});

describe('UC-EXT-09 · Extrato — atalhos de período', () => {
  // 2026-12-06 é um sábado; a data é fixa para o teste não depender do relógio.
  const HOJE = new Date(2026, 11, 6);

  it('UC-EXT-09 · cada atalho monta o intervalo certo (data local, sem virar o dia pelo UTC)', () => {
    expect(periodoPreset('hoje', HOJE)).toEqual({ from: '2026-12-06', to: '2026-12-06' });
    expect(periodoPreset('7d', HOJE)).toEqual({ from: '2026-11-30', to: '2026-12-06' });
    expect(periodoPreset('30d', HOJE)).toEqual({ from: '2026-11-07', to: '2026-12-06' });
    expect(periodoPreset('mes', HOJE)).toEqual({ from: '2026-12-01', to: '2026-12-06' });
    expect(periodoPreset('mes_passado', HOJE)).toEqual({ from: '2026-11-01', to: '2026-11-30' });
    // Virada de ano: "mês passado" em janeiro é dezembro do ano anterior.
    expect(periodoPreset('mes_passado', new Date(2027, 0, 15))).toEqual({ from: '2026-12-01', to: '2026-12-31' });
  });

  const CONTA = {
    id: 5, nome: 'Conta movimento', banco_nome: 'Banco Teste', numero_conta: '123',
    saldo_cached: null, saldo_atualizado_em: null,
  };

  it('UC-EXT-09 · clicar num atalho aplica na hora, com o período do atalho', () => {
    render(<ExtratoPage conta={CONTA} lancamentos={[]} filtros={{ from: '2026-01-01', to: '2026-01-31' }} totais={{ creditos: 0, debitos: 0, count: 0 }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Hoje' }));
    expect(routerMock.get).toHaveBeenCalledTimes(1);
    const [, periodo] = routerMock.get.mock.calls[0];
    expect(periodo.from).toBe(periodo.to);
    expect(periodo.from).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('UC-EXT-09 · período invertido bloqueia o Aplicar e diz por quê', () => {
    render(<ExtratoPage conta={CONTA} lancamentos={[]} filtros={{ from: '2026-01-01', to: '2026-01-31' }} totais={{ creditos: 0, debitos: 0, count: 0 }} />);
    fireEvent.change(screen.getByLabelText('De'), { target: { value: '2026-02-10' } });
    expect(screen.getByRole('alert').textContent).toMatch(/depois da final/);
    const aplicar = screen.getByRole('button', { name: /Aplicar filtro/ }) as HTMLButtonElement;
    expect(aplicar.disabled).toBe(true);
    fireEvent.click(aplicar);
    expect(routerMock.get).not.toHaveBeenCalled();
  });

  it('UC-EXT-09 · enquanto o extrato adiado não chega, mostra esqueleto e não "Nenhum lançamento"', () => {
    render(<ExtratoPage conta={CONTA} filtros={{ from: '2026-01-01', to: '2026-01-31' }} />);
    expect(screen.getByLabelText('Carregando lançamentos')).toBeTruthy();
    expect(screen.queryByText(/Nenhum lançamento no período/)).toBeNull();
  });
});

describe('UC-EXT-10 · Extrato — ordenar por Data ou Valor', () => {
  const L = [
    { id: 1, data: '2026-01-03', valor: 5, tipo: 'C', descricao: 'Recebimento A', contraparte_documento: null, contraparte_nome: null },
    { id: 2, data: '2026-01-01', valor: 9, tipo: 'D', descricao: 'Tarifa B', contraparte_documento: null, contraparte_nome: null },
    { id: 3, data: '2026-01-02', valor: 2, tipo: 'C', descricao: 'Recebimento C', contraparte_documento: null, contraparte_nome: null },
  ] as const;

  it('UC-EXT-10 · ordena por data e por valor com débito como negativo, sem alterar os itens', () => {
    const lista = [...L] as any[];
    expect(ordenarLancamentos(lista, { coluna: 'data', dir: 'asc' }).map((l) => l.id)).toEqual([2, 3, 1]);
    expect(ordenarLancamentos(lista, { coluna: 'valor', dir: 'desc' }).map((l) => l.id)).toEqual([1, 3, 2]);
    expect(ordenarLancamentos(lista, { coluna: 'valor', dir: 'asc' }).map((l) => l.id)).toEqual([2, 3, 1]);
    // a lista original não é mutada
    expect(lista.map((l) => l.id)).toEqual([1, 2, 3]);
  });

  it('UC-EXT-10 · clicar nos cabeçalhos Data e Valor reordena a tabela e anuncia aria-sort', () => {
    render(<ExtratoPage
      conta={{ id: 5, nome: 'Conta', banco_nome: 'Banco', numero_conta: null, saldo_cached: null, saldo_atualizado_em: null }}
      lancamentos={[...L] as any}
      filtros={{ from: '2026-01-01', to: '2026-01-31' }}
      totais={{ creditos: 0, debitos: 0, count: 3 }}
    />);
    const descricoes = () => screen.getAllByRole('row').slice(1).map((r) => within(r).getAllByRole('cell')[1].textContent);
    // padrão = o do servidor: data mais recente primeiro
    expect(descricoes()).toEqual(['Recebimento A', 'Recebimento C', 'Tarifa B']);
    fireEvent.click(screen.getByRole('button', { name: /^Data/ }));
    expect(descricoes()).toEqual(['Tarifa B', 'Recebimento C', 'Recebimento A']);
    fireEvent.click(screen.getByRole('button', { name: /^Valor/ })); // valor: maior primeiro
    fireEvent.click(screen.getByRole('button', { name: /^Valor/ })); // inverte: débito primeiro
    expect(descricoes()).toEqual(['Tarifa B', 'Recebimento C', 'Recebimento A']);
    expect(screen.getByRole('columnheader', { name: /Valor/ }).getAttribute('aria-sort')).toBe('ascending');
    expect(screen.getByRole('columnheader', { name: /Data/ }).getAttribute('aria-sort')).toBe('none');
  });
});

describe('UC-CAT-06 · Categorias — busca e filtro de tipo', () => {
  const CATS = [
    { id: 1, nome: 'Marketing', cor: null, plano_conta_id: null, tipo: 'despesa', ativo: true },
    { id: 2, nome: 'Venda balcão', cor: null, plano_conta_id: null, tipo: 'receita', ativo: true },
    { id: 3, nome: 'Ajustes', cor: null, plano_conta_id: null, tipo: 'ambos', ativo: false },
  ] as const;

  it('UC-CAT-06 · filtro de tipo mantém "Ambos" nos dois lados e a busca ignora maiúsculas', () => {
    const lista = [...CATS] as any[];
    expect(filtrarCategorias(lista, '', 'receita').map((c) => c.id)).toEqual([2, 3]);
    expect(filtrarCategorias(lista, '', 'despesa').map((c) => c.id)).toEqual([1, 3]);
    expect(filtrarCategorias(lista, 'MARK', 'todos').map((c) => c.id)).toEqual([1]);
    expect(filtrarCategorias(lista, 'mark', 'receita')).toEqual([]);
  });

  it('UC-CAT-06 · sem resultado, a tela oferece "Limpar filtros" e ele traz a lista de volta', () => {
    render(<CategoriasPage categorias={[...CATS] as any} planos_conta={[]} />);
    fireEvent.change(screen.getByLabelText('Buscar categoria pelo nome'), { target: { value: 'zzz' } });
    expect(screen.queryByText('Marketing')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Limpar filtros' }));
    expect(screen.getByText('Marketing')).toBeTruthy();
    expect(screen.getByText('Venda balcão')).toBeTruthy();
  });

  it('UC-CAT-06 · excluir pede confirmação e só chama o DELETE ao confirmar', () => {
    render(<CategoriasPage categorias={[...CATS] as any} planos_conta={[]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Excluir Marketing' }));
    expect(routerMock.delete).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Excluir categoria' }));
    expect(routerMock.delete).toHaveBeenCalledTimes(1);
    expect(routerMock.delete.mock.calls[0][0]).toBe('/financeiro/categorias/1');
  });
});

describe('UC-CAT-07 · Categorias — lista adiada (Inertia::defer) com esqueleto', () => {
  afterEach(() => { deferredPresente.add('categorias'); });

  it('UC-CAT-07 · enquanto a lista não chega, mostra esqueleto e "Carregando", nunca "Nenhuma categoria"', () => {
    deferredPresente.delete('categorias');
    render(<CategoriasPage categorias={undefined} planos_conta={undefined} />);
    expect(screen.getByText('Carregando categorias…')).toBeTruthy();
    expect(screen.queryByText('Nenhuma categoria cadastrada ainda.')).toBeNull();
    expect(screen.getByRole('table').getAttribute('aria-busy')).toBe('true');
  });

  it('UC-CAT-07 · lista vazia que chegou mostra o estado vazio com a ação de criar', () => {
    render(<CategoriasPage categorias={[]} planos_conta={[]} />);
    expect(screen.getByText('Nenhuma categoria cadastrada ainda.')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Criar a primeira categoria' })).toBeTruthy();
    expect(screen.getByRole('table').getAttribute('aria-busy')).toBeNull();
  });
});
