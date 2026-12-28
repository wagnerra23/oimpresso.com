/**
 * Devolução — relatório por causa (/vendas/devolucoes/por-causa) — o que a TELA faz.
 *
 * @covers-us UC-DVCAU-01 UC-DVCAU-02 UC-DVCAU-03 UC-DVCAU-06 UC-DVOC-38
 *
 * O Pest (DevolucaoPorCausaRelatorioTest) prova o servidor: as somas por causa (300,00 + 50,00 +
 * 25,00 = 375,00), o período, as canceladas fora e o isolamento entre empresas. Aqui é o que o
 * operador vê e clica: uma tabela por grupo com o total, o grupo vazio, o mês a mês só com mais de
 * um mês, os filtros (Ver, Este mês, local) e o botão "Por causa" na lista de devoluções.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: vi.fn(), reload: vi.fn(), get: (...a: unknown[]) => get(...a), post: vi.fn() },
  usePage: () => ({ url: '/vendas/devolucoes/por-causa', props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

import { AbasDoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import DevolucoesPorCausa from '@/Pages/SellReturn/PorCausa/Index';
import OcorrenciasIndex from '@/Pages/SellReturn/Ocorrencias/Index';

afterEach(() => {
  cleanup();
  get.mockReset();
});

const CAUSAS = [
  { causa: 'producao', rotulo: 'Produção' },
  { causa: 'arte', rotulo: 'Arte' },
  { causa: 'comercial', rotulo: 'Comercial' },
  { causa: 'transporte', rotulo: 'Transporte' },
  { causa: 'cliente', rotulo: 'Cliente' },
];

const zero = { ocorrencias: 0, devolvido: 0, abatido: 0, valor: 0, retrabalho: 0 };

/** A conta à mão do Pest: Produção 300,00 · Comercial 50,00 · Transporte 25,00; aguardando Produção 200,00. */
function relatorio(over: Record<string, unknown> = {}) {
  const efetivadas: Record<string, typeof zero> = {
    producao: { ocorrencias: 1, devolvido: 300, abatido: 0, valor: 300, retrabalho: 0 },
    comercial: { ocorrencias: 1, devolvido: 0, abatido: 50, valor: 50, retrabalho: 0 },
    transporte: { ocorrencias: 1, devolvido: 25, abatido: 0, valor: 25, retrabalho: 0 },
  };
  return {
    periodo: { inicio: '2026-12-01', fim: '2026-12-31' },
    causas: CAUSAS,
    grupos: [
      {
        grupo: 'efetivadas' as const,
        rotulo: 'Efetivadas',
        linhas: CAUSAS.map((c) => ({ ...c, ...(efetivadas[c.causa] ?? zero) })),
        total: { ocorrencias: 2, devolvido: 325, abatido: 50, valor: 375, retrabalho: 0 },
      },
      {
        grupo: 'aguardando' as const,
        rotulo: 'Aguardando recebimento',
        linhas: CAUSAS.map((c) => ({ ...c, ...(c.causa === 'producao' ? { ocorrencias: 1, devolvido: 200, abatido: 0, valor: 200, retrabalho: 0 } : zero) })),
        total: { ocorrencias: 1, devolvido: 200, abatido: 0, valor: 200, retrabalho: 0 },
      },
    ],
    meses: [{ mes: '2026-12', por_causa: {}, total: { ocorrencias: 2, valor: 375 } }],
    ...over,
  };
}

function props(over: Record<string, unknown> = {}) {
  return {
    relatorio: relatorio(),
    filtros: { inicio: '2026-12-01', fim: '2026-12-31', local: null, cortado: false },
    locais: [{ id: 1, nome: 'Loja' }],
    so_as_minhas: false,
    ...over,
  };
}

const texto = (sel: string) => document.querySelector(sel)?.textContent?.replace(/\s+/g, ' ') ?? '';

describe('Devoluções por causa', () => {
  it('UC-DVCAU-01 · efetivadas: uma linha por causa com o valor e a linha de total', () => {
    render(<DevolucoesPorCausa {...props()} />);

    const producao = texto('[data-contract="grupo-efetivadas"] tr[data-causa="producao"]');
    expect(producao).toMatch(/Produção/);
    expect(producao).toMatch(/R\$\s*300,00/);
    expect(texto('[data-contract="grupo-efetivadas"] tr[data-causa="comercial"]')).toMatch(/R\$\s*50,00/);
    expect(texto('[data-contract="grupo-efetivadas"] tr[data-causa="transporte"]')).toMatch(/R\$\s*25,00/);
    const total = texto('[data-contract="total-efetivadas"]');
    expect(total).toMatch(/Total/);
    expect(total).toMatch(/R\$\s*375,00/);
    expect(total).toMatch(/R\$\s*325,00/);
    // As cinco causas aparecem, mesmo as zeradas.
    expect(document.querySelectorAll('[data-contract="grupo-efetivadas"] tbody tr')).toHaveLength(5);
    expect(texto('[data-contract="nota-contagem"]')).toMatch(/conta em cada causa/);
  });

  it('UC-DVCAU-02 · aguardando recebimento em tabela própria; grupo vazio mostra o aviso', () => {
    render(<DevolucoesPorCausa {...props()} />);
    expect(texto('[data-contract="total-aguardando"]')).toMatch(/R\$\s*200,00/);
    // A tabela das aguardando não tem a coluna de retrabalho (ainda não há OS).
    expect(texto('[data-contract="grupo-aguardando"] thead')).not.toMatch(/Retrabalho/);
    cleanup();

    const r = relatorio();
    r.grupos[1] = { ...r.grupos[1], linhas: CAUSAS.map((c) => ({ ...c, ...zero })), total: zero };
    render(<DevolucoesPorCausa {...props({ relatorio: r })} />);
    expect(texto('[data-contract="grupo-aguardando"]')).toMatch(/Nada aguardando recebimento no período\./);
    expect(document.querySelector('[data-contract="total-aguardando"]')).toBeNull();
  });

  it('UC-DVCAU-03 · mês a mês só com mais de um mês; "Ver" e "Este mês" pedem a rota com o período', () => {
    render(<DevolucoesPorCausa {...props()} />);
    expect(document.querySelector('[data-contract="mes-a-mes"]')).toBeNull();
    cleanup();

    const doisMeses = relatorio({
      meses: [
        { mes: '2026-11', por_causa: { transporte: { ocorrencias: 1, valor: 25 } }, total: { ocorrencias: 1, valor: 25 } },
        {
          mes: '2026-12',
          por_causa: { producao: { ocorrencias: 1, valor: 300 }, comercial: { ocorrencias: 1, valor: 50 } },
          total: { ocorrencias: 1, valor: 350 },
        },
      ],
    });
    render(<DevolucoesPorCausa {...props({ relatorio: doisMeses })} />);
    expect(texto('[data-contract="mes-a-mes"] tr[data-mes="2026-11"]')).toMatch(/nov\/2026.*R\$\s*25,00/);
    expect(texto('[data-contract="mes-a-mes"] tr[data-mes="2026-12"]')).toMatch(/R\$\s*350,00 \(1\)/);

    fireEvent.change(screen.getByLabelText('De'), { target: { value: '2026-11-01' } });
    fireEvent.click(screen.getByRole('button', { name: 'Ver' }));
    expect(get).toHaveBeenLastCalledWith('/vendas/devolucoes/por-causa', { inicio: '2026-11-01', fim: '2026-12-31', local: undefined }, { preserveScroll: true });

    fireEvent.click(screen.getByRole('button', { name: 'Este mês' }));
    const [rota, params] = get.mock.calls.at(-1) as [string, { inicio: string; fim: string }];
    const hoje = new Date();
    const mes = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}`;
    expect(rota).toBe('/vendas/devolucoes/por-causa');
    expect(params.inicio).toBe(`${mes}-01`);
    expect(params.fim.startsWith(mes)).toBe(true);
  });

  it('UC-DVCAU-06 · avisos de período cortado e "só as minhas"; local só com mais de um, e vai na rota', () => {
    render(<DevolucoesPorCausa {...props({ filtros: { inicio: '2024-12-31', fim: '2026-12-31', local: null, cortado: true }, so_as_minhas: true })} />);
    expect(texto('[data-contract="avisos"]')).toMatch(/limitado a 2 anos/);
    expect(texto('[data-contract="avisos"]')).toMatch(/só as devoluções que você registrou/);
    expect(document.querySelector('[data-contract="filtro-local"]')).toBeNull();
    cleanup();

    render(
      <DevolucoesPorCausa
        {...props({
          filtros: { inicio: '2026-12-01', fim: '2026-12-31', local: 2, cortado: false },
          locais: [
            { id: 1, nome: 'Loja' },
            { id: 2, nome: 'Fábrica' },
          ],
        })}
      />,
    );
    expect(document.querySelector('[data-contract="filtro-local"]')).not.toBeNull();
    expect(document.querySelector('[data-contract="avisos"]')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Ver' }));
    expect(get).toHaveBeenLastCalledWith('/vendas/devolucoes/por-causa', { inicio: '2026-12-01', fim: '2026-12-31', local: '2' }, { preserveScroll: true });
  });

  it('UC-DVCAU-01 · sem o relatório ainda (deferido), mostra o carregamento', () => {
    render(<DevolucoesPorCausa {...props({ relatorio: undefined })} />);
    expect(screen.getAllByLabelText('Carregando o relatório').length).toBeGreaterThan(0);
  });
});

describe('Lista de devoluções', () => {
  it('UC-DVOC-38 · o cabeçalho tem o botão "Por causa" para o relatório', () => {
    render(
      <OcorrenciasIndex
        abas={[{ estado: 'concluida', rotulo: 'Concluída', n: 0 }]}
        anteriores={0}
        kpis={{ registradas_mes: 0, em_andamento: 0, valor_mes: 0, a_pagar: 0 }}
        ocorrencias={{ data: [], total: 0, current_page: 1, last_page: 1, per_page: 25, from: null, to: null, links: [] } as never}
        detalhe={null}
        filtros={{ estado: '', q: '' }}
        permissions={{ registrar: true, configurar: false }}
      />,
    );
    const link = document.querySelector('[data-contract="link-por-causa"]') as HTMLAnchorElement;
    expect(link).not.toBeNull();
    expect(link.getAttribute('href')).toBe('/vendas/devolucoes/por-causa');
    expect(link.textContent).toMatch(/Por causa/);
  });

  it('UC-DVOC-38 · com o menu por ramo, "Por causa" e "RMA" já são abas no alto e saem do cabeçalho', () => {
    render(
      <AbasDoShell.Provider value={{ enderecos: new Set(['/vendas/devolucoes/por-causa', '/vendas/devolucoes/rma']), tela: '/vendas/devolucoes', anotar: () => undefined }}>
        <OcorrenciasIndex
          abas={[]}
          anteriores={0}
          kpis={{ registradas_mes: 0, em_andamento: 0, valor_mes: 0, a_pagar: 0 }}
          ocorrencias={{ data: [], total: 0, current_page: 1, last_page: 1, per_page: 25, from: null, to: null, links: [] } as never}
          detalhe={null}
          filtros={{ estado: '', q: '' }}
          permissions={{ registrar: true, configurar: true }}
        />
      </AbasDoShell.Provider>,
    );
    expect(document.querySelector('[data-contract="link-por-causa"], [data-contract="link-rma"]')).toBeNull();
    expect(screen.getByRole('link', { name: 'Nova devolução de venda' })).toBeTruthy();
  });
});
