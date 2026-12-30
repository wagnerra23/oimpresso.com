// UC-FUNI-38 · A tela mostra a venda pelo nome ("Venda 1001"), e o que volta gravado é o texto original, com a marca.
// @covers-us US-FIN-102
// Aqui: trocar só a categoria pela gaveta do Financeiro não mexe em mais nada da conta.
import type { ReactNode } from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const put = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({
  router: { put, get: vi.fn(), post: vi.fn(), visit: vi.fn(), reload: vi.fn(), on: () => () => {} },
  usePage: () => ({ props: {}, url: '/financeiro/unificado' }),
  useForm: (d: object) => ({ data: d, setData: vi.fn(), errors: {}, processing: false }),
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  Head: () => null,
  Link: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import { FinKVCategoriaInline } from '@/Pages/Financeiro/Unificado/Index';
import { comoAPessoaLe } from '@/Pages/Financeiro/Unificado/_lib/nomes';

afterEach(() => { cleanup(); put.mockReset(); });

const gravada = {
  id: 9, contraparte: 'Padaria Teste · #V-5', numero: 'R000003', parcela: '1/1', referencias: { '#V-5': 'Venda 1001' }, observacao: 'Combinado',
  categoria_id: 1, plano_conta_id: 4, vencimento: '2026-12-30', conta_bancaria_id: 2, valor_mutavel: false, valor: 60, forma_pagamento_realizada: false, forma_pagamento: 'pix',
};

it.each([
  ['conta vinda de venda', gravada, 'Padaria Teste · #V-5'],
  ['mensalidade, que mostra o nome do cadastro', { ...gravada, contraparte: 'Ana Fictícia · Sistema · RB-7', referencias: null, pessoa: 'Ana Fictícia' }, 'Ana Fictícia · Sistema · RB-7'],
  ['conta sem pessoa', { ...gravada, contraparte: '—', referencias: null }, null],
])('UC-FUNI-38 · %s: trocar a categoria grava o resto como estava', async (_nome, linha, contraparte) => {
  const naTela = comoAPessoaLe(linha as never);
  render(<FinKVCategoriaInline selected={naTela as never} categorias={[{ id: 1, nome: 'Vendas' }, { id: 2, nome: 'Serviços' }]} />);
  const caixa = screen.getByRole('combobox', { name: 'Categoria' });
  fireEvent.keyDown(caixa, { key: 'Enter' });
  fireEvent.keyDown(await screen.findByRole('option', { name: 'Serviços' }), { key: 'Enter' });
  expect(put.mock.calls[0]?.slice(0, 2)).toEqual(['/financeiro/unificado/9', {
    cliente_descricao: contraparte, observacoes: 'Combinado', categoria_id: 2, plano_conta_id: 4, vencimento: '2026-12-30', conta_bancaria_id: 2, forma_pagamento: 'pix',
  }]);
});
