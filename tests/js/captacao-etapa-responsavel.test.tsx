/**
 * Captação · Projeto — editar a etapa.
 *
 * @covers-us UC-CAPTG-01
 *
 * O servidor grava o responsável que recebe; a tela abria a edição sem ele, e mudar só o prazo
 * apagava quem era o dono da etapa. Âncora: Projeto.casos.md, UC-CAPTG-01 ("Editar troca título e prazo").
 */
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const put = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children?: React.ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router: { post: vi.fn(), get: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] }, errors: {} }, url: '/captacao/projetos/7' }),
  useForm: (inicial: Record<string, unknown>) => {
    const [data, setTudo] = useState(inicial);
    let transformar = (d: Record<string, unknown>) => d;
    return {
      data, processing: false, errors: {},
      setData: (k: string, v: unknown) => setTudo((d) => ({ ...d, [k]: v })),
      transform: (f: typeof transformar) => { transformar = f; },
      put: (url: string) => put(url, transformar(data)),
      post: vi.fn(),
    };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: React.ReactNode }) => <div>{children}</div> }));

import Projeto from '../../Modules/Captacao/Resources/js/Pages/Captacao/Projeto';

type Props = React.ComponentProps<typeof Projeto>;
const props = {
  aba: 'etapas', pode_editar: true, dias_urgente: 7,
  projeto: { id: 7, titulo: 'Projeto teste', proponente_nome: 'Associação Teste', tipo: 'edital', situacao: 'elaboracao', progresso: 0, etapas_total: 1, etapas_concluidas: 0, exigencias_total: 0, exigencias_atendidas: 0, proximo_prazo: null, prestacao_url: '#' },
  etapas: [{ id: 3, titulo: 'Ler o edital', responsavel_contact_id: 55, responsavel: 'Contato Teste', prazo: '2027-01-10', concluida_em: null, ordem: 1 }],
  exigencias: [], documentos_associacao: [],
} as unknown as Props;

afterEach(() => {
  cleanup();
  put.mockReset();
});

function editar() {
  render(<Projeto {...props} />);
  fireEvent.click(screen.getByRole('button', { name: 'Editar' }));
}

describe('Captação · editar etapa', () => {
  it('UC-CAPTG-01 · mudar só o prazo mantém o responsável', () => {
    editar();
    fireEvent.change(screen.getByLabelText('Prazo'), { target: { value: '2027-02-01' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar etapa' }));
    expect(put).toHaveBeenCalledWith('/captacao/projetos/7/etapas/3', {
      titulo: 'Ler o edital', prazo: '2027-02-01', responsavel_contact_id: 55,
    });
  });

  it('UC-CAPTG-01 · "Trocar" sem escolher outro tira o responsável de propósito', () => {
    editar();
    fireEvent.click(screen.getByRole('button', { name: 'Trocar' }));
    fireEvent.click(screen.getByRole('button', { name: 'Salvar etapa' }));
    expect(put.mock.calls[0][1]).toMatchObject({ responsavel_contact_id: null });
  });
});
