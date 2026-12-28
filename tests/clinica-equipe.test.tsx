// @vitest-environment jsdom
// Equipe da clínica (UC-CLINEQ-04 e 05): quem já entra no sistema vai para a equipe sem criar login. A tela não
// pede nem manda nome, e-mail, usuário ou senha dessa pessoa, e sem ninguém disponível fica como sempre foi.
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const chamar = vi.fn();
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }));
vi.mock('../Modules/Clinica/Resources/js/Pages/Clinica/_components/api', async (original) => ({ ...(await original<object>()), chamar: (...a: unknown[]) => chamar(...a) }));
vi.mock('../Modules/Clinica/Resources/js/Pages/Clinica/_components/Escolha', () => ({
  Escolha: ({ id, valor, opcoes, aoMudar }: { id: string; valor: string; opcoes: { chave: string; rotulo: string }[]; aoMudar: (v: string) => void }) => (
    <select id={id} data-testid={id} value={valor} onChange={(e) => aoMudar(e.target.value)}>
      {opcoes.map((o) => <option key={o.chave} value={o.chave}>{o.rotulo}</option>)}
    </select>
  ),
}));

import ClinicaEquipe from '../Modules/Clinica/Resources/js/Pages/Clinica/Equipe';

const base = { membros: [], niveis: [{ chave: 'profissional', rotulo: 'Profissional' }], profissoes: [{ chave: 'fisioterapia', rotulo: 'Fisioterapia' }] };
afterEach(() => { cleanup(); chamar.mockReset(); });

it('quem já tem login entra só com o nível, e sai da lista depois', async () => {
  chamar.mockResolvedValue({ ok: true, status: 201, json: { membros: [{ id: 7, nome: 'Nina Fixture', nivel: 'profissional', profissao: 'fisioterapia', supervisor_user_id: null }], pessoas: [] } });
  render(<ClinicaEquipe {...base} pessoas={[{ chave: '7', rotulo: 'Nina Fixture' }]} />);
  expect(screen.getByLabelText('Senha inicial')).toBeTruthy();
  fireEvent.change(screen.getByTestId('eq-quem'), { target: { value: '7' } });
  expect(screen.queryByLabelText('Senha inicial')).toBeNull();
  fireEvent.click(screen.getByRole('button', { name: /Adicionar/ }));
  await waitFor(() => expect(screen.getByRole('status').textContent).toContain('a senha que já usa'));
  const corpo = chamar.mock.calls[0][2] as Record<string, unknown>;
  expect(corpo).toMatchObject({ user_id: 7, nivel: 'profissional', profissao: 'fisioterapia' });
  expect(Object.keys(corpo).filter((k) => ['nome', 'email', 'usuario', 'senha'].includes(k))).toEqual([]);
  expect(screen.queryByTestId('eq-quem')).toBeNull();
});

it('sem ninguém disponível, a tela pede os dados da pessoa nova', () => {
  render(<ClinicaEquipe {...base} pessoas={[]} />);
  expect(screen.queryByTestId('eq-quem')).toBeNull();
  expect(screen.getByLabelText('Usuário')).toBeTruthy();
});

it('UC-CLINEQ-04: o caminho para a Segurança só aparece quando o servidor manda', () => {
  const { rerender } = render(<ClinicaEquipe {...base} pessoas={[]} seguranca="/seguranca" />);
  expect(screen.getByRole('link', { name: 'Segurança' }).getAttribute('href')).toBe('/seguranca');
  rerender(<ClinicaEquipe {...base} pessoas={[]} seguranca={null} />);
  expect(screen.queryByRole('link', { name: 'Segurança' })).toBeNull();
});

it('o estado do conselho é escolhido na tela e vai com o número', async () => {
  chamar.mockResolvedValue({ ok: true, status: 201, json: { membros: [], pessoas: [] } });
  render(<ClinicaEquipe {...base} pessoas={[{ chave: '7', rotulo: 'Nina Fixture' }]} />);
  fireEvent.change(screen.getByTestId('eq-quem'), { target: { value: '7' } });
  fireEvent.change(screen.getByLabelText('Número no conselho'), { target: { value: '0001234' } });
  fireEvent.change(screen.getByTestId('eq-ufc'), { target: { value: 'RS' } });
  fireEvent.click(screen.getByRole('button', { name: /Adicionar/ }));
  await waitFor(() => expect(chamar).toHaveBeenCalled());
  expect(chamar.mock.calls[0][2]).toMatchObject({ numero: '0001234', uf_conselho: 'RS' });
});
