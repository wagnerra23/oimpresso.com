// US-FIN-102 — portal do contador: criar a senha e ver o mês do cliente.
//
// O que prova: o erro do servidor aparece e os campos voltam vazios; o mês escolhido vai na página e na planilha; e a tela do
// cliente não tem botão que grave. Quem pode abrir o quê é provado no Pest (RotinasDeIntegracaoContratoTest).
// @covers-us US-FIN-102
// Comando local: npx vitest run tests/js/financeiro-portal-do-contador.test.tsx

import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { get, post, reset, estado } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), reset: vi.fn(), estado: { errors: {} as Record<string, string> } }));
vi.mock('@inertiajs/react', () => ({
  router: { get },
  Head: () => null,
  Link: ({ children, href }: any) => <a href={href}>{children}</a>,
  useForm: (d: object) => ({ data: d, setData: vi.fn(), post, reset, processing: false, errors: estado.errors }),
}));

import Cliente from '@/Pages/Financeiro/Advisor/Cliente';
import Senha from '@/Pages/Financeiro/Advisor/Senha';

beforeEach(() => { get.mockClear(); post.mockClear(); reset.mockClear(); estado.errors = {}; });
afterEach(cleanup);

it('UC-ADVS-02 · envia para o link assinado, mostra o motivo da recusa e limpa os campos', () => {
  estado.errors = { password: 'As duas senhas não são iguais.' };
  render(<Senha nome="Contador Teste" enviar="/advisor/senha/7?signature=x" />);

  fireEvent.submit(screen.getByRole('button', { name: 'Criar senha' }).closest('form')!);
  expect(post).toHaveBeenCalledWith('/advisor/senha/7?signature=x', expect.anything());
  post.mock.calls[0]![1].onError();
  expect(reset).toHaveBeenCalled();
  expect(screen.getByRole('alert').textContent).toBe('As duas senhas não são iguais.');
});

it('UC-ADVC-02 · troca o mês, baixa o mês certo e não tem botão que grave', () => {
  render(<Cliente empresa={{ id: 98, nome: 'Empresa Teste' }} mes="2026-11" quadro={{ colunas: ['Conta', 'Valor'], linhas: [['Vendas', 'R$ 10,00']], resumo: [['Resultado', 'R$ 10,00']], avisos: [] }} />);

  expect(screen.getByText('Vendas')).toBeTruthy();
  expect(screen.getByText('Baixar as contas do mês').closest('a')!.getAttribute('href')).toBe('/advisor/cliente/98/contas?mes=2026-11');
  fireEvent.change(screen.getByLabelText('Mês'), { target: { value: '2026-10' } });
  expect(get).toHaveBeenCalledWith('/advisor/cliente/98', { mes: '2026-10' }, expect.anything());
  expect(screen.queryAllByRole('button')).toHaveLength(0);
});
