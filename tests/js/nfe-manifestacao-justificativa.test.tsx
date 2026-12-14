/**
 * Manifestação — desconhecer / não realizada pedem justificativa num diálogo do DS.
 *
 * @covers-us UC-NFMA-07
 *
 * Por que RENDER: o servidor já recusa justificativa curta (CU-FISC-07, testado no Pest). O que só o
 * render prova é que a TELA não deixa enviar antes do mínimo, mostra quantos caracteres faltam e
 * manda o texto que a pessoa digitou. Até 2026-12-06 isso era um `prompt()` nativo, que não mostrava
 * o mínimo e só avisava depois do erro.
 *
 * Contrato: Index.charter.md §Goals (eventos 210220/210240 exigem justificativa) · NT 2014.002 (≥15).
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => children,
  usePage: () => ({ url: '/nfe-brasil/manifestacao', props: { flash: {} } }),
  router: { post: (...a: unknown[]) => post(...a), get: vi.fn() },
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
// Painéis laterais fazem fetch e não interessam a este caso.
vi.mock('@/Pages/NfeBrasil/Manifestacao/_components/LinkedItens', () => ({ LinkedItens: () => null }));
vi.mock('@/Pages/NfeBrasil/Manifestacao/_components/LinkedFornecedor', () => ({ LinkedFornecedor: () => null }));
vi.mock('@/Pages/NfeBrasil/Manifestacao/_components/LinkedHistorico', () => ({ LinkedHistorico: () => null }));

import Index from '@/Pages/NfeBrasil/Manifestacao/Index';

const dfe = {
  id: 7, chave_44: '4'.repeat(44), cnpj_emitente: '00000000000000', nome_emitente: 'Fornecedor Teste',
  valor_total: 10, data_emissao: '2026-12-01', status_manifestacao: 'pendente' as const,
  manifestado_em: null, prazo_confirmacao_em: null, dias_ate_prazo: 30,
};

function abrirDesconhecer() {
  render(
    <Index
      itens={{ data: [dfe], meta: { total: 1, current_page: 1, last_page: 1 } }}
      filters={{ status: 'pendente', q: null }}
      kpis={{ pendentes: 1, vencendo_7d: 0, confirmadas_mes: 0 }}
      nsuState={null}
      permissions={{ canManage: true }}
    />,
  );
  fireEvent.click(screen.getByRole('button', { name: /^Desconhecer a NF-e/ }));
  return screen.getByRole('alertdialog');
}

beforeEach(() => post.mockClear());

describe('Justificativa da manifestação', () => {
  it('UC-NFMA-07 · com menos de 15 caracteres o envio fica bloqueado e a tela diz quantos faltam', () => {
    const dialogo = abrirDesconhecer();
    const campo = within(dialogo).getByLabelText('Justificativa');

    fireEvent.change(campo, { target: { value: 'curta demais' } });

    expect(dialogo.textContent).toContain('Faltam 3 caracteres');
    const enviar = within(dialogo).getByRole('button', { name: 'Desconhecer operação' });
    expect((enviar as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(enviar);
    expect(post).not.toHaveBeenCalled();
  });

  it('UC-NFMA-07 · com o mínimo, envia o texto digitado para a rota do evento', () => {
    const dialogo = abrirDesconhecer();

    fireEvent.change(within(dialogo).getByLabelText('Justificativa'), {
      target: { value: '  Não reconheço esta compra  ' },
    });
    fireEvent.click(within(dialogo).getByRole('button', { name: 'Desconhecer operação' }));

    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/nfe-brasil/manifestacao/7/desconhecer');
    expect(post.mock.calls[0][1]).toEqual({ justificativa: 'Não reconheço esta compra' });
  });
});
