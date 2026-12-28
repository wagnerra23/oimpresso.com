// @covers-us US-FISIO-021 US-FISIO-023
/**
 * Lote de usabilidade do Fisio (2026-12-13) — medido no RENDER.
 *
 * L-01 · Pacote: "Registrar sessão" pede confirmação antes do POST; o corpo leva só a chave que impede o débito em dobro.
 * L-02 · Pacote: "Devolver" usa o diálogo do DS (motivo obrigatório) no lugar do window.prompt.
 * L-03 · Fiscal: "Marquei como enviado" abre o diálogo do DS; o número segue opcional (null quando vazio).
 * L-04 · Confirmação pública: "Não vou poder ir" pede um segundo toque antes de desmarcar.
 *
 * Rótulos escritos à mão de propósito (§5 2026-06-05). Dados fictícios.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { errors: {}, shell: { sidebar_counts: null, shortcuts: {} } }, url: '/fisio' }),
  router: { post: (...a: unknown[]) => post(...a), get: vi.fn(), delete: vi.fn(), reload: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), post: vi.fn(), processing: false, errors: {}, isDirty: false }),
  Link: ({ href, children, ...r }: { href: string; children: ReactNode }) => <a href={href} {...r}>{children}</a>,
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Hooks/useTheme', () => ({ useTheme: () => ({ effective: 'light' }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('../../Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioPacienteHeader', () => ({ default: () => null }));
vi.mock('../../Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioAreaHeader', () => ({ default: () => null }));

import PacotePaciente from '../../Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Pacote';
import FiscalDoDia from '../../Modules/Fisio/Resources/js/Pages/Fisio/Fiscal/Index';
import Confirmacao from '../../Modules/Fisio/Resources/js/Pages/Fisio/Public/Confirmacao';

const pacote = {
  id: 5, title: 'Pacote fictício', sessions_total: 10, contratadas: 10, usadas: 3, saldo: 7, validade: null, tem_venda: true,
  venda: { acao: 'renovar' as const, link: '/vendas/nova', com_servico: true },
  sessoes: [{ id: 41, n: 3, data: '2026-12-01', nota: null, estornada: false }],
};

beforeEach(() => post.mockReset());

describe('Fisio · lote de usabilidade', () => {
  it('L-01 registrar sessão pede confirmação e só então chama o mesmo POST, com a chave que impede o débito em dobro', () => {
    render(<PacotePaciente paciente={{ id: 9, nome: 'Paciente Fictício' }} pode_editar pacote={pacote} cobranca={[]} nota={null} vendas={[]} servicos={[]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Registrar sessão' }));
    expect(post).not.toHaveBeenCalled();
    const dialogo = screen.getByRole('alertdialog');
    expect(dialogo.textContent).toContain('Saldo atual: 7');
    fireEvent.click(screen.getAllByRole('button', { name: 'Registrar sessão' }).at(-1)!);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/fisio/pacotes/5/consumir');
    // Só a chave do diálogo (UC-FGES-01): repetir o mesmo pedido não gasta outra sessão.
    expect(post.mock.calls[0][1]).toEqual({ chave: expect.any(String) });
  });

  it('L-02 devolver a sessão exige o motivo no diálogo do DS e manda o mesmo corpo de antes', () => {
    const prompt = vi.spyOn(window, 'prompt');
    render(<PacotePaciente paciente={{ id: 9, nome: 'Paciente Fictício' }} pode_editar pacote={pacote} cobranca={[]} nota={null} vendas={[]} servicos={[]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Devolver a sessão 3 ao pacote' }));
    expect(prompt).not.toHaveBeenCalled();
    const ok = screen.getByRole('button', { name: 'Devolver sessão' }) as HTMLButtonElement;
    expect(ok.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Por que devolver esta sessão ao pacote?'), { target: { value: 'lançada por engano' } });
    fireEvent.click(ok);
    expect(post).toHaveBeenCalledWith('/fisio/pacotes/lancamentos/41/estornar', { motivo: 'lançada por engano' }, expect.any(Object));
    prompt.mockRestore();
  });

  it('L-03 marcar recibo como enviado abre o diálogo; número vazio vai como null', () => {
    window.localStorage.setItem('fisio.fiscal.aba', 'pf');
    render(<FiscalDoDia dia="2026-12-01" pode_editar notas={[]} recibos={[{ payment_id: 77, patient_id: 9, pagador: 'Pagador Fictício', valor: '10.00', cpf_ok: true, cpf_fim: '00', status: 'pendente', numero: null }]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Marquei como enviado o recibo de Pagador Fictício' }));
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Marcar como enviado' }));
    expect(post).toHaveBeenCalledWith('/fisio/fiscal/recibos/77/enviado', { receipt_number: null }, expect.any(Object));
    window.localStorage.removeItem('fisio.fiscal.aba');
  });

  it('L-04 "Não vou poder ir" pede um segundo toque antes de desmarcar', () => {
    render(<Confirmacao clinica="Clínica Fictícia" quando="1/12 às 10h" profissional={null} status="agendado" aberta
      acoes={{ confirmar: '/c', nao_vou: '/n' }} remarcar={[]} resultado={null} escalas={null} prazo_horas={24} />);
    fireEvent.click(screen.getByRole('button', { name: 'Não vou poder ir' }));
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Sim, desmarcar' }));
    expect(post.mock.calls[0][0]).toBe('/n');
  });
});
