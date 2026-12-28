// UC-SEGU-05, UC-SEGU-06 e UC-SEGU-07: as listas da tela Segurança usam a tabela comum e mostram o que a pessoa precisa.
import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  router: { get: vi.fn(), reload: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: ReactNode }) => <a href="/">{children}</a>,
  Head: () => null,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Seguranca/_components/RegrasForm', () => ({ RegrasForm: () => <p>regras</p> }));

import SegurancaIndex from '@/Pages/Seguranca/Index';

const props = {
  regras: {}, funcoes: [], meu_ip: '10.0.0.9', copia_ligada: false, alertas: [],
  filtros: { user_id: null, resultado: null, de: null, ate: null },
  resultados: { entrou: 'Entrou', senha: 'Senha errada' },
  pessoas: [{ id: 1, nome: 'Ana', usuario: 'ana', ativo: true, parada: false, segundo_fator: true, valido_ate: null }],
  aparelhos: [{ id: 'a', pessoa: 'Ana', nome: 'Chrome', canal: 'Sistema', ip: '10.0.0.1', visto_em: '2026-12-24 10:00:00', entrou_em: null, atual: false }],
  entradas: {
    data: [{ id: 9, created_at: '2026-12-24 11:30:00', first_name: 'Ana', last_name: null, usuario: 'ana', resultado: 'senha', aparelho: 'Chrome', canal: 'web', ip: '10.0.0.1' }],
    total: 1, current_page: 1, last_page: 1, from: 1, to: 1, links: [],
  },
} as unknown as Parameters<typeof SegurancaIndex>[0];

const abrir = (nome: string) => {
  const [aba] = screen.getAllByText(nome);
  fireEvent.mouseDown(aba!);
  fireEvent.click(aba!);
};

it('pessoas: data digitada fica na tela e as ações aparecem', () => {
  render(<SegurancaIndex {...props} />);
  abrir('Pessoas');
  expect(screen.getByRole('table', { name: 'Pessoas da empresa' })).toBeTruthy();
  expect(screen.getByRole('button', { name: 'Desligar fator' })).toBeTruthy();
  const ate = screen.getByLabelText<HTMLInputElement>('Acesso de Ana até');
  fireEvent.change(ate, { target: { value: '2027-01-05' } });
  expect(screen.getByLabelText<HTMLInputElement>('Acesso de Ana até').value).toBe('2027-01-05');
});

it('conexões e entradas: quem, onde e quando, no horário que o servidor mandou', () => {
  render(<SegurancaIndex {...props} />);
  abrir('Conectados');
  expect(screen.getByRole('table', { name: 'Conexões abertas' }).textContent).toContain('24/12/2026 10:00');
  expect(screen.getByRole('button', { name: 'Encerrar' })).toBeTruthy();
  abrir('Entradas');
  const entradas = screen.getByRole('table', { name: 'Entradas no sistema' });
  expect(entradas.textContent).toContain('Senha errada');
  expect(entradas.textContent).toContain('24/12/2026 11:30');
});
