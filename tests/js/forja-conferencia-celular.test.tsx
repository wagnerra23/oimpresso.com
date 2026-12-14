/**
 * Conferência das cobranças: o financeiro digita o celular do cliente na linha (UC-MOTOR-391) e vê o
 * que pode fazer, sem o botão "Está certo", que é só do dono (UC-MOTOR-390).
 *
 * Âncora: Conferencia.casos.md (UC-MOTOR-390, UC-MOTOR-391) e Conferencia.charter.md (Regras · Quem
 * faz o quê). Os props abaixo têm a forma que ConferenciaController::index entrega, escrita à mão.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

const post = vi.fn();

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { post: (...args: unknown[]) => post(...args), get: vi.fn(), reload: vi.fn(), on: vi.fn(() => () => {}) },
  usePage: () => ({ props: { errors: {}, shell: { menu: [] } }, url: '/forja/motor/conferencia' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import CelularNaConferencia from '../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CelularNaConferencia';
import MotorConferencia from '../../Modules/Forja/Resources/js/Pages/Forja/Motor/Conferencia';

const semCelular = {
  id: 41, numero: 'R-41', cliente_id: 12, cliente: 'Papelaria Gama', vencimento: '2026-12-01',
  valor_total: 200, valor_aberto: 200, status: 'aberto',
  href: '/financeiro/unificado?lente=receber&busca=R-41&data_campo=vencimento&data_inicio=2026-12-01&data_fim=2026-12-01',
  celular_editavel: true,
  motivos: [{ motivo: 'sem_celular', rotulo: 'Cliente sem celular', explicacao: 'O cliente não tem celular cadastrado, então não dá para cobrar por mensagem.' }],
};

const totais = [{ motivo: 'sem_celular', rotulo: 'Cliente sem celular', quantidade: 1, valor: 200 }];

afterEach(() => {
  post.mockReset();
});

describe('Conferência · celular do cliente na linha', () => {
  it('UC-MOTOR-391 · celular com DDD vai para o servidor só com os dígitos', () => {
    render(<CelularNaConferencia tituloId={41} cliente="Papelaria Gama" />);

    fireEvent.change(screen.getByLabelText('Celular de Papelaria Gama'), { target: { value: '(48) 9 9123-4567' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar celular' }));

    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/forja/motor/conferencia/41/celular');
    expect(post.mock.calls[0][1]).toEqual({ celular: '48991234567' });
  });

  it('UC-MOTOR-391 · número curto demais não sai da tela e explica o que falta', () => {
    render(<CelularNaConferencia tituloId={41} cliente="Papelaria Gama" />);

    fireEvent.change(screen.getByLabelText('Celular de Papelaria Gama'), { target: { value: '9912' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar celular' }));

    expect(post).not.toHaveBeenCalled();
    expect(screen.getByRole('alert').textContent).toBe('Digite o celular com DDD, por exemplo (48) 99999-1234.');
  });

  it('UC-MOTOR-391 · erro do servidor aparece na linha', () => {
    post.mockImplementation((_url: string, _dados: unknown, opcoes: { onError: (e: Record<string, string>) => void; onFinish: () => void }) => {
      opcoes.onError({ celular: 'Este título não tem cliente cadastrado. Ligue o título a um cliente no financeiro.' });
      opcoes.onFinish();
    });
    render(<CelularNaConferencia tituloId={41} cliente="Papelaria Gama" />);

    fireEvent.change(screen.getByLabelText('Celular de Papelaria Gama'), { target: { value: '48991234567' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar celular' }));

    expect(screen.getByRole('alert').textContent).toBe('Este título não tem cliente cadastrado. Ligue o título a um cliente no financeiro.');
    expect((screen.getByRole('button', { name: 'Salvar celular' }) as HTMLButtonElement).disabled).toBe(false);
  });
});

describe('Conferência · o que o financeiro vê', () => {
  const pagina = (pode: { papel: 'dono' | 'financeiro'; marcar_certo: boolean; editar_celular: boolean; corrigir_no_financeiro: boolean }) =>
    render(
      <MotorConferencia
        titulos={[semCelular]}
        totais={totais}
        geral={{ quantidade: 1, valor: 200 }}
        conferidos={0}
        hoje="2026-12-14"
        pode={pode}
      />,
    );

  it('UC-MOTOR-390 · financeiro arruma, mas não diz "Está certo"', () => {
    pagina({ papel: 'financeiro', marcar_certo: false, editar_celular: true, corrigir_no_financeiro: true });

    expect(screen.getByText('O que você pode fazer aqui')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Está certo' })).toBeNull();
    expect(screen.getByText('Se este título está certo do jeito que está, avise o dono: só ele libera a cobrança assim.')).toBeTruthy();
    expect(screen.getByLabelText('Celular de Papelaria Gama')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Arrumar no financeiro' }).getAttribute('href')).toBe(semCelular.href);
    expect(screen.queryByRole('link', { name: 'Voltar às decisões' })).toBeNull();
  });

  it('UC-MOTOR-390 · sem permissão de editar cliente nem lançamento, a tela diz a quem pedir', () => {
    pagina({ papel: 'financeiro', marcar_certo: false, editar_celular: false, corrigir_no_financeiro: false });

    expect(screen.queryByLabelText('Celular de Papelaria Gama')).toBeNull();
    expect(screen.getByText('Cliente sem celular: peça a quem edita clientes para cadastrar o celular.')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Ver no financeiro' })).toBeTruthy();
  });

  it('UC-MOTOR-390 · o dono segue com "Está certo" e sem o aviso do financeiro', () => {
    pagina({ papel: 'dono', marcar_certo: true, editar_celular: true, corrigir_no_financeiro: true });

    expect(screen.getByRole('button', { name: 'Está certo' })).toBeTruthy();
    expect(screen.queryByText('O que você pode fazer aqui')).toBeNull();
    expect(screen.getByRole('link', { name: 'Voltar às decisões' })).toBeTruthy();
  });
});
