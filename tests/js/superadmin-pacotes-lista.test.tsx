// @covers-us US-SUPER-002
/**
 * Pacotes de assinatura em lista (desenho aprovado por [W] em 2026-12-22): medido no RENDER.
 *
 * UC-SAPAC-13 · pacote e contrato separados; contratos iguais numa linha só.
 * UC-SAPAC-14 · busca por pacote, cliente ou módulo.
 * UC-SAPAC-15 · comparação de módulos.
 * UC-SAPAC-16 · detalhe inteiro, com Editar.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/superadmin/packages' }),
  router: { get: (...a: unknown[]) => get(...a), reload: vi.fn(), visit: vi.fn(), post: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), post: vi.fn(), put: vi.fn(), transform: vi.fn(), processing: false, errors: {}, clearErrors: vi.fn(), reset: vi.fn() }),
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Index from '../../Modules/Superadmin/Resources/js/Pages/superadmin/Pacotes/Index';

const base = {
  descricao: '', preco: 0, intervalo: 'months', intervalo_count: 1, trial_dias: 30,
  locais: 0, usuarios: 0, produtos: 0, faturas: 0, ativo: true, privado: true, avulso: false,
};
const auditoria = { modulos: ['Trilha de Auditoria'], modulo_chaves: ['auditoria_module'] };
const pacotes = [
  { ...base, id: 1, nome: 'Balcão', descricao: 'Para loja', assinantes: 16, locais: 1, usuarios: 3, modulos: ['Notas de serviço', 'Trilha de Auditoria', 'antigo_module'], modulo_chaves: ['nfse_module', 'auditoria_module', 'antigo_module'] },
  { ...base, id: 2, nome: 'Contrato Alfa', assinantes: 1, ...auditoria },
  { ...base, id: 3, nome: 'Contrato Beta', assinantes: 2, ...auditoria },
  { ...base, id: 4, nome: 'Contrato Gama', assinantes: 1, usuarios: 5, ...auditoria },
  { ...base, id: 5, nome: 'Vazio', assinantes: 0, modulos: [], modulo_chaves: [] },
];
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const Tela = Index as any;
const montar = () => render(<Tela pacotes={pacotes} editando={null} formPacote={null} />);
const secao = (nome: string) => within(screen.getByRole('region', { name: nome }));
const linha = (nome: string) => within(screen.getByRole('button', { name: nome }).closest('tr') as HTMLElement);
const buscar = (texto: string) => fireEvent.change(screen.getByRole('searchbox', { name: 'Buscar pacote' }), { target: { value: texto } });

beforeEach(() => get.mockClear());

describe('Superadmin · Pacotes', () => {
  it('UC-SAPAC-13 separa pacotes e contratos, e junta só os contratos iguais', () => {
    montar();
    expect(screen.getByText('2 pacotes e 3 contratos de cliente')).toBeTruthy();
    expect(secao('Pacotes').queryByRole('button', { name: /Contrato/ })).toBeNull();
    const contratos = secao('Contratos de cliente');
    // Gama tem teto de usuários: não é igual aos outros dois.
    expect(contratos.getByRole('button', { name: 'Contrato Gama' })).toBeTruthy();
    expect(contratos.queryByRole('button', { name: 'Contrato Alfa' })).toBeNull();
    expect(linha('2 contratos iguais').getByText('3')).toBeTruthy();

    fireEvent.click(contratos.getByRole('button', { name: '2 contratos iguais' }));
    expect(contratos.getByRole('button', { name: 'Contrato Alfa' })).toBeTruthy();
    expect(contratos.getByRole('button', { name: 'Contrato Beta' })).toBeTruthy();
  });

  it('UC-SAPAC-13 a linha mostra só o teto que existe e avisa pacote sem módulo', () => {
    montar();
    expect(linha('Balcão').getByText('1 local, 3 usuários')).toBeTruthy();
    expect(linha('Vazio').getByText('Sem limites')).toBeTruthy();
    expect(linha('Vazio').getByText('Nenhum módulo')).toBeTruthy();
  });

  it('UC-SAPAC-14 busca sem acento por módulo e por cliente, e abre o grupo achado', () => {
    montar();
    buscar('balcao');
    expect(screen.getByRole('button', { name: 'Balcão' })).toBeTruthy();
    expect(screen.queryByRole('region', { name: 'Contratos de cliente' })).toBeNull();
    buscar('NFS-E'); // nome curto da tela, não o rótulo do backend
    expect(screen.getByText('1 de 2 pacotes e 3 contratos de cliente')).toBeTruthy();
    buscar('contrato');
    expect(screen.getByRole('button', { name: 'Contrato Beta' })).toBeTruthy();
    buscar('inexistente');
    expect(screen.getByText('Nada encontrado')).toBeTruthy();
  });

  it('UC-SAPAC-15 compara os módulos e esconde os que todos liberam', () => {
    montar();
    fireEvent.click(screen.getByRole('radio', { name: 'Contratos' }));
    fireEvent.click(screen.getByRole('radio', { name: 'Comparar módulos' }));
    const tabela = within(screen.getByRole('table', { name: 'Módulos por pacote' }));
    expect(tabela.getAllByRole('columnheader').map((c) => c.textContent)).toEqual(expect.arrayContaining(['Módulo', 'Contrato Gama1 módulo', '2 contratos iguais1 módulo']));
    expect(tabela.getAllByText('liberado')).toHaveLength(2);

    fireEvent.click(screen.getByRole('switch', { name: 'Só diferenças' }));
    expect(screen.getByText('Os pacotes mostrados liberam os mesmos módulos.')).toBeTruthy();
    fireEvent.click(screen.getByRole('radio', { name: 'Todos' }));
    const todos = within(screen.getByRole('table', { name: 'Módulos por pacote' }));
    expect(todos.getByRole('rowheader', { name: 'NFS-e' })).toBeTruthy();
  });

  it('UC-SAPAC-16 o detalhe traz limites por extenso e módulos por área, e Editar abre o formulário', () => {
    montar();
    fireEvent.click(screen.getByRole('button', { name: 'Balcão' }));
    const painel = within(screen.getByRole('dialog', { name: 'Balcão' }));
    for (const texto of ['1 local', '3 usuários', 'produtos ilimitados', 'faturas ilimitadas', 'privado', 'ativo', '30 dias', 'Fiscal', 'NFS-e', 'Sem nome no sistema', 'antigo_module']) {
      expect(painel.getByText(texto)).toBeTruthy();
    }
    fireEvent.click(painel.getByRole('button', { name: 'Editar pacote' }));
    expect(screen.queryByRole('dialog', { name: 'Balcão' })).toBeNull();
    expect(get.mock.calls[0][1]).toEqual({ pacote: 1 });
  });
});
