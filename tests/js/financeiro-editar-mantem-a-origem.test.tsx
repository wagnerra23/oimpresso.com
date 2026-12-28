// UC-FUNI-38 · a gaveta Editar grava o texto com a marca da venda, a que liga a conta a ela.
// Usa o `useForm` de verdade: com ele trocado por um de mentira, o envio errado passava (o Inertia ignora `data` nas opções).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { router } from '@inertiajs/react';

import { TituloEditSheet } from '@/Pages/Financeiro/Unificado/_components/TituloEditSheet';
import { comoAPessoaLe } from '@/Pages/Financeiro/Unificado/_lib/nomes';

const enviado: { url: string; data: Record<string, unknown> }[] = [];

beforeEach(() => {
  enviado.length = 0;
  vi.spyOn(router, 'visit').mockImplementation(((url: string, o: { data: Record<string, unknown> }) => { enviado.push({ url, data: o.data }); }) as never);
});
afterEach(() => { cleanup(); vi.restoreAllMocks(); });

const doServidor = {
  id: 42, kind: 'receivable' as const, descricao: 'Padaria Teste · #V-5', contraparte: 'Padaria Teste · #V-5', numero: 'R000003', parcela: null,
  referencias: { '#V-5': 'Venda 1001' } as Record<string, string> | null, pessoa: null as string | null, categoria: 'Vendas', categoria_id: 3, plano_conta_id: 7, plano_conta_codigo: null, plano_conta_nome: null,
  vencimento: '2031-01-20', valor: 100.5, observacao: 'Entregar cedo', valor_mutavel: true, status: 'aberto',
  forma_pagamento: 'pix', forma_pagamento_realizada: false, conta_bancaria_id: 9,
};

function abrir(l: Partial<typeof doServidor> = {}) {
  render(<TituloEditSheet open onClose={() => {}} lancamento={comoAPessoaLe({ ...doServidor, ...l })} categorias={[]} planos={[]} contas={[]} />);
}
const nome = () => screen.getByLabelText('Cliente, fornecedor ou descrição') as HTMLInputElement;
const salvar = () => fireEvent.submit(nome().closest('form') as HTMLFormElement);

describe('UC-FUNI-38 · editar a conta não a desliga da venda', () => {
  it('abrir e salvar sem mexer devolve cada campo como estava gravado', () => {
    abrir();
    expect(nome().value).toBe('Padaria Teste');
    salvar();
    expect(enviado).toEqual([{ url: '/financeiro/unificado/42', data: {
      cliente_descricao: 'Padaria Teste · #V-5', observacoes: 'Entregar cedo', categoria_id: 3, plano_conta_id: 7,
      vencimento: '2031-01-20', valor_total: 100.5, forma_pagamento: 'pix', conta_bancaria_id: 9,
    } }]);
  });

  it.each([
    ['só a marca', '#V-5', { '#V-5': 'Venda 1001' }],
    ['a compra', 'Fornecedor Teste · #PC-8', { '#PC-8': 'Compra C-20' }],
    ['a marca colada em outro texto', 'Troca da #V-57 · #V-5', { '#V-5': 'Venda 1001' }],
    ['a marca digitada por alguém, sem venda conhecida', 'Balcão #V-9', null],
    ['a conta lançada à mão', 'Aluguel', null],
  ])('salvar sem mexer não muda o texto: %s', (_caso, gravado, referencias) => {
    abrir({ contraparte: gravado, referencias });
    salvar();
    expect(enviado[0]?.data.cliente_descricao).toBe(gravado);
  });

  it('UC-FUNI-42 · a mensalidade mostra a pessoa na lista, e a gaveta edita e grava a descrição', () => {
    const texto = 'Ana Teste · Sistema Básico · RB-7-2031-01';
    abrir({ contraparte: texto, referencias: null, pessoa: 'Ana Teste' });
    expect(nome().value).toBe(texto);
    salvar();
    expect(enviado[0]?.data.cliente_descricao).toBe(texto);
  });

  it('UC-FUNI-43 · conta paga: valor, vencimento e conta ficam travados; o valor e a forma da baixa não vão', () => {
    abrir({ status: 'recebido', valor_mutavel: false, forma_pagamento_realizada: true });
    for (const travado of ['Valor (travado)', 'Vencimento', 'Conta bancária']) expect(screen.getByLabelText(travado)).toHaveProperty('disabled', true);
    expect(nome().disabled).toBe(false);
    salvar();
    expect(enviado[0]?.data).toEqual({ cliente_descricao: 'Padaria Teste · #V-5', observacoes: 'Entregar cedo', categoria_id: 3, plano_conta_id: 7,
      vencimento: '2031-01-20', conta_bancaria_id: 9 });
  });

  it('UC-FUNI-43 · recebida em parte: o valor ainda pode mudar e vai; a forma da baixa não', () => {
    abrir({ status: 'vencendo', forma_pagamento_realizada: true });
    for (const livre of ['Valor (R$)', 'Vencimento', 'Conta bancária']) expect(screen.getByLabelText(livre)).toHaveProperty('disabled', false);
    salvar();
    expect(enviado[0]?.data).toMatchObject({ valor_total: 100.5 });
    expect(enviado[0]?.data).not.toHaveProperty('forma_pagamento');
  });

  it('trocar o nome troca só o nome; a marca fica', () => {
    abrir();
    fireEvent.change(nome(), { target: { value: 'Padaria Nova' } });
    salvar();
    expect(enviado[0]?.data.cliente_descricao).toBe('Padaria Nova · #V-5');
  });
});
