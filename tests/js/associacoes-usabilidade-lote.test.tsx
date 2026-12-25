// @covers-us US-ASSOC-006 US-ASSOC-029 US-ASSOC-004
/**
 * Lote de usabilidade da Associação (2026-12-12) — medido no RENDER, não no código.
 *
 * L-01 · Empresas: "Desfazer vínculo" pede confirmação no AlertDialog antes de chamar o servidor.
 * L-02 · Meus profissionais: "Retirar o acesso" pede confirmação antes do DELETE.
 * L-03 · Painel da plataforma: a tabela tem caption e cabeçalhos com scope (leitor de tela).
 *
 * Rótulos escritos à mão de propósito (§5 2026-06-05).
 */
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

const del = vi.fn();
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: { ia: false, tarefas: false, atendimento: false } } }, url: '/associacoes' }),
  router: { delete: (...a: unknown[]) => del(...a), reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), post: vi.fn(), processing: false, errors: {} }),
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Empresas from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas';
import MeusProfissionais from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais';
import Painel from '../../resources/js/Pages/Associacoes/Painel';

beforeEach(() => { del.mockReset(); });

describe('Associação · lote de usabilidade', () => {
  it('L-01 desfazer o vínculo da empresa pede confirmação antes de chamar o servidor', () => {
    render(<Empresas fichas={[{ id: 7, nome: 'Associação Ficticia', cidade: 'Cidade Ficticia', situacao: 'ativa', empresa_id: 98, empresa: 'Empresa 98', vinculada_em: null }]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Desfazer o vínculo de Associação Ficticia' }));
    expect(del).not.toHaveBeenCalled();
    expect(screen.getByRole('alertdialog')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Desfazer vínculo' }));
    expect(del).toHaveBeenCalledTimes(1);
    expect(del.mock.calls[0][0]).toBe('/associacoes/empresas/7/vinculo');
  });

  it('L-02 retirar o acesso do profissional pede confirmação antes do DELETE', () => {
    const fetchSpy = vi.fn();
    vi.stubGlobal('fetch', fetchSpy);
    render(
      <MeusProfissionais
        token="tok"
        rotulos={{ etapas: 'As etapas do laudo' }}
        padrao={{ etapas: true }}
        convites={[]}
        linha_do_tempo={[]}
        profissionais={[{ id: 3, nome: 'Profissional Ficticio', vigente: true, permissoes: { etapas: true }, aceito_em: '2026-12-01', revogado_em: null, etapa: 'aceitou', atendimentos: 0, ultimo_atendimento: null, acessos: [] }]}
      />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Retirar o acesso de Profissional Ficticio' }));
    expect(fetchSpy).not.toHaveBeenCalled();
    expect(screen.getByRole('alertdialog')).toBeTruthy();
    vi.unstubAllGlobals();
  });

  it('L-03 a tabela do painel da plataforma tem caption e cabeçalhos com scope', () => {
    const { container } = render(
      <Painel
        alcance="plataforma"
        documentosProntidao={{}}
        prazoAtaDias={30}
        kpis={{ associacoes: 1, porSituacao: { em_adesao: 0, ativa: 1, desligada: 0 }, cidades: 1, associadasAtivas: 2, planosAtivos: 1, vinculadas: 1, premium: 0, pendencias: 0, atrasadas: 0 }}
        associadasPorAssociacao={[{ id: 1, nome: 'Associação Ficticia', cidade: 'Cidade Ficticia', plano: 'associacao', vinculada: true, ativas: 2, planosAtivos: 1, modulos: [], pendencias: 0 }]}
        pendencias={[]}
        prontidao={[]}
      />,
    );
    const tabela = screen.getByRole('table');
    expect(tabela.querySelector('caption')?.textContent).toContain('por associação');
    expect(container.querySelectorAll('th[scope="col"]').length).toBe(7);
    expect(screen.getByRole('rowheader', { name: /Associação Ficticia/ })).toBeTruthy();
  });

  it('UC-PAINEL-12 a prontidão diz o nome do documento e conta no singular', () => {
    const prontidao = [{ associacao_id: 1, associacao: 'Associação Ficticia', tem: [], oportunidades: [
      { chave: 'a', titulo: 'Pedido A', pode: false, falta: ['ata_diretoria'], a_partir_de: null },
      { chave: 'b', titulo: 'Pedido B', pode: false, falta: ['ata_diretoria', 'estatuto'], a_partir_de: null },
    ] }];
    const ficha = { id: 1, nome: 'Associação Ficticia', cidade: 'Cidade Ficticia', uf: 'SC', documentos: [], diretoria: [], contas: [], regra: { valor: 30, dia: 10, conta_id: null, auto: false }, atalhos: { assembleias: [], projetos: [] }, kpis: { ativas: 1, recebido_mes: 0, previsto_mes: 30, em_aberto: 30, inadimplentes: 1, proxima_assembleia: null } };
    const { container } = render(<Painel {...({ alcance: 'associacao', documentosProntidao: { ata_diretoria: 'Ata da diretoria', estatuto: 'Estatuto' }, prazoAtaDias: 30, prontidao, ficha } as unknown as Parameters<typeof Painel>[0])} />);
    const texto = container.querySelector('[data-contract="prontidao"]')?.textContent ?? '';
    expect(texto).toContain('Falta 1');
    expect(texto).toContain('Faltam 2');
    expect(texto).toContain('Falta: Ata da diretoria, Estatuto');
    expect(container.textContent).not.toContain('ata_diretoria');
  });
});
