// US-FIN-099 — telas das funções novas do Financeiro (desligadas por empresa).
//
// O que prova: com a função desligada a tela não muda; ligada, os campos aparecem, a soma mostrada confere à mão e o envio
// leva o que a pessoa escolheu. O que grava é provado no Pest (FuncoesDoFinanceiroContratoTest).
// Comando local: npx vitest run tests/js/financeiro-funcoes-pequena-empresa.test.tsx

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useRef, useState } from 'react';

const { posts, routerPost, estado } = vi.hoisted(() => ({
  posts: [] as Array<{ url: string; data: any }>,
  routerPost: vi.fn(),
  estado: { errors: {} as Record<string, string>, props: {} as any },
}));

vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: any) => {
    // eslint-disable-next-line react-hooks/rules-of-hooks
    const [data, setData] = useState(inicial);
    // eslint-disable-next-line react-hooks/rules-of-hooks
    const muda = useRef((d: any) => d);
    return {
      data,
      setData: (k: any, v?: unknown) => setData((d: any) => (typeof k === 'string' ? { ...d, [k]: v } : typeof k === 'function' ? k(d) : k)),
      transform: (fn: (d: any) => any) => { muda.current = fn; },
      post: (url: string) => posts.push({ url, data: muda.current(data) }),
      errors: estado.errors,
      processing: false,
    };
  },
  router: { post: routerPost, reload: vi.fn(), visit: vi.fn(), get: vi.fn() },
  usePage: () => ({ props: estado.props }),
  Deferred: ({ children }: any) => <>{children}</>,
  Head: () => null,
  Link: ({ href, children }: any) => <a href={href}>{children}</a>,
}));

import { FinBaixaSheet } from '@/Pages/Financeiro/Unificado/_components/FinBaixaSheet';
import { FinPerdaSheet } from '@/Pages/Financeiro/Unificado/_components/FinPerdaSheet';
import { TituloCreateSheet } from '@/Pages/Financeiro/Unificado/_components/TituloCreateSheet';
import { podeDarComoPerda } from '@/Pages/Financeiro/Unificado/_lib/perda';
import { LinhaDoExtratoSheet } from '@/Pages/Financeiro/Conciliacao/_components/LinhaDoExtratoSheet';
import SellsCaixaIndex from '@/Pages/Sells/Caixa/Index';

beforeEach(() => { posts.length = 0; routerPost.mockClear(); estado.errors = {}; });
afterEach(cleanup);

const semEspaco = (s: string | null | undefined) => (s ?? '').replace(/\u00a0/g, ' ');
const digitar = (rotulo: RegExp | string, valor: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value: valor } });

describe('baixa com juros, multa e desconto', () => {
  const conta = { id: 1, kind: 'receivable' as const, contraparte: 'X', valor: 100, valor_aberto: 100, plano_conta_id: null };
  const abrir = (acrescimos: boolean) => render(<FinBaixaSheet open onClose={() => undefined} lancamento={conta} contas={[{ id: 9, nome: 'Banco' }]} planos={[]} acrescimos={acrescimos} />);

  it('desligada: não há campo nem valor a mais no envio', () => {
    abrir(false);
    expect(screen.queryByLabelText('Juros')).toBeNull();
    fireEvent.click(screen.getByText('Confirmar recebimento'));
    expect(posts[0]!.data).not.toHaveProperty('juros');
  });

  it('UC-FUNI-53 · o cliente deu 150,00 por uma conta de 100,00: entra 100,00, e não 150,00', () => {
    abrir(true);
    digitar(/^Valor/, '15000');
    digitar('Juros', '350');
    expect(semEspaco(screen.getByText(/Entra na conta/).textContent)).toBe('Entra na conta: R$ 103,50');
  });

  it('ligada: 100,00 + 3,50 + 2,00 − 1,25 mostra 104,25 e envia separado', () => {
    abrir(true);
    digitar('Juros', '350');
    digitar('Multa', '200');
    digitar('Desconto', '125');
    expect(semEspaco(screen.getByText(/Entra na conta/).textContent)).toBe('Entra na conta: R$ 104,25');
    fireEvent.click(screen.getByText('Confirmar recebimento'));
    expect(posts[0]!.data).toMatchObject({ valor_baixa: 100, juros: 3.5, multa: 2, desconto: 1.25 });
  });
});

describe('dar como perda', () => {
  it('só a conta a receber, vencida e em aberto', () => {
    const c = { kind: 'receivable' as const, status: 'atrasado', valor_aberto: 10, vencimento: '2031-01-01' };
    expect(podeDarComoPerda(c, '2031-01-02')).toBe(true);
    expect(podeDarComoPerda(c, '2031-01-01')).toBe(false);
    expect(podeDarComoPerda({ ...c, kind: 'payable' }, '2031-01-02')).toBe(false);
    expect(podeDarComoPerda({ ...c, valor_aberto: 0 }, '2031-01-02')).toBe(false);
  });

  it('mostra o valor e só envia com motivo', () => {
    render(<FinPerdaSheet id={5} contraparte="X" aberto={70} onClose={() => undefined} />);
    const botao = screen.getByRole('button', { name: /como perda/ }) as HTMLButtonElement;
    expect(semEspaco(botao.textContent)).toBe('Dar R$ 70,00 como perda');
    expect(botao.disabled).toBe(true);
    digitar(/Motivo/, 'Empresa fechou');
    fireEvent.click(botao);
    expect(posts).toEqual([{ url: '/financeiro/unificado/5/perda', data: { motivo: 'Empresa fechou' } }]);
  });
});

describe('lançamento repetido', () => {
  it('avisa e só repete quando a pessoa confirma', () => {
    estado.errors = { repetido: 'Já existe a conta P-1.' };
    render(<TituloCreateSheet open onClose={() => undefined} tipo="pagar" categorias={[]} planos={[]} />);
    expect(screen.getByRole('alert').textContent).toContain('Já existe a conta P-1.');
    fireEvent.click(screen.getByText('Lançar mesmo assim'));
    expect(posts[0]!.data.repetido_ok).toBe(true);
    fireEvent.click(screen.getByText('Criar conta a pagar'));
    expect(posts[1]!.data).not.toHaveProperty('repetido_ok');
  });
});

describe('linha do extrato', () => {
  const linha = { id: 3, origem: 'ofx' as const, descricao: 'PIX', valor: 100.5, data_movimento: '2031-04-11', titulo_id: null };
  const abertos = [{ id: 1, numero: 'R-1', descricao: 'Ana', aberto: 60, vencimento: '2031-04-10' }, { id: 2, numero: 'R-2', descricao: 'Bia', aberto: 90, vencimento: null }];

  it('divide em duas contas e só envia quando a soma fecha', () => {
    render(<LinhaDoExtratoSheet linha={linha} modo="contas" abertos={abertos} onClose={() => undefined} />);
    const botao = screen.getByText('Conciliar e dar baixa') as HTMLButtonElement;
    expect(botao.disabled).toBe(true);
    fireEvent.click(screen.getByLabelText(/Ana/));
    fireEvent.click(screen.getByLabelText(/Bia/)); // sugere os 40,50 que faltam
    expect(screen.getByRole('status').textContent).toBe('2 contas, soma certa');
    const valores = screen.getAllByLabelText(/Quanto desta linha/);
    fireEvent.change(valores[1]!, { target: { value: '4000' } });
    expect(semEspaco(screen.getByRole('status').textContent)).toBe('Faltam R$ 0,50');
    expect(botao.disabled).toBe(true);
    fireEvent.change(valores[1]!, { target: { value: '4050' } });
    fireEvent.click(botao);
    expect(routerPost.mock.calls[0]![0]).toBe('/financeiro/conciliacao/3/match');
    expect(routerPost.mock.calls[0]![1]).toEqual({ origem: 'ofx', titulos: [{ titulo_id: 1, valor: 60 }, { titulo_id: 2, valor: 40.5 }] });
  });

  it('uma conta só: o servidor resolve o valor', () => {
    render(<LinhaDoExtratoSheet linha={linha} modo="contas" abertos={abertos} onClose={() => undefined} />);
    fireEvent.click(screen.getByLabelText(/Bia/));
    fireEvent.click(screen.getByText('Conciliar e dar baixa'));
    expect(routerPost.mock.calls[0]![1]).toEqual({ origem: 'ofx', titulos: [{ titulo_id: 2 }] });
  });

  it('lança a tarifa pela linha', () => {
    render(<LinhaDoExtratoSheet linha={{ ...linha, descricao: 'TARIFA', valor: -12.9 }} modo="lancar" planos={[]} onClose={() => undefined} />);
    expect(semEspaco(screen.getByText(/Cria uma despesa/).textContent)).toContain('R$ 12,90, no dia 11/04/2031');
    fireEvent.click(screen.getByText('Lançar'));
    expect(posts[0]).toMatchObject({ url: '/financeiro/conciliacao/3/lancar', data: { origem: 'ofx', descricao: 'TARIFA', plano_conta_id: null } });
  });
});

describe('caixa do dia', () => {
  const turno = (recursos: object) => ({ id: 7, abertoEm: '', local: null, trocoInicial: 100, totalVendas: 0, totalDespesas: 0, totalDevolucoes: 0, esperadoDinheiro: 100, cartoes: 0, cheques: 0, userId: 1,
    porForma: [{ key: 'cash', label: 'Dinheiro', vendas: 0, despesas: 0, devolucoes: 0 }, { key: 'card', label: 'Cartão', vendas: 80, despesas: 0, devolucoes: 0 }], movimentos: [], recursos });
  const abrir = (recursos: object) => {
    estado.props = { porFormaPagamento: [], porOrigem: [], totalDia: 0, countDia: 0, caixaAberto: true, cashRegisterId: 7, dateSelected: '2031-04-11', permissions: { view: true, close: true }, turno: turno(recursos) };
    render(<SellsCaixaIndex />);
  };

  it('desligada: sem retirada, sem contado por forma', () => {
    abrir({ caixa_movimentos: false, caixa_conferencia: false });
    expect(screen.queryByText('Registrar retirada')).toBeNull();
    expect(screen.queryByLabelText('Contado em Cartão')).toBeNull();
  });

  it('ligada: registra a retirada e manda o contado do cartão no fechamento', () => {
    abrir({ caixa_movimentos: true, caixa_conferencia: true });
    fireEvent.click(screen.getByText('Registrar retirada'));
    expect(routerPost).not.toHaveBeenCalled(); // sem valor e motivo não vai
    digitar('Valor em dinheiro', '1.030,50');
    digitar('Motivo', 'Cofre');
    fireEvent.click(screen.getByText('Registrar retirada'));
    expect(routerPost.mock.calls[0]![0]).toBe('/financeiro/caixa/7/movimentos');
    expect(routerPost.mock.calls[0]![1]).toMatchObject({ tipo: 'sangria', valor: 1030.5, motivo: 'Cofre' });
    digitar('Contado em dinheiro', '100,00');
    digitar('Contado em Cartão', '81,00');
    fireEvent.click(screen.getByText(/Fechar caixa com esta contagem/));
    expect(routerPost.mock.calls[1]![1]).toMatchObject({ closing_amount: '100,00', contado: { card: '81,00' } });
  });
});
