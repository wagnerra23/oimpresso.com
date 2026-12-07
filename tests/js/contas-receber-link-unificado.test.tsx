// UC-CRBX-01 · Financeiro/ContasReceber — "Receber" leva o título aberto para a Visão Unificada.
//
// Pedido [W] 2026-12-07 (ROTA LIVRE): a tela Contas a Receber não dá baixa (charter, Non-Goals); o
// "Recebi" mora no Unificado. Cada título aberto ou parcial ganha um link "Receber" que abre o mesmo
// título lá, com os filtros que o `UnificadoController::parseFilters` já lê: lente=receber, busca pelo
// número e o intervalo de vencimento no dia do título (fora do mês atual ele sumiria do período padrão).
//
// Mede o componente REAL (`Index` de ContasReceber); os mocks cobrem só a casca (shell, header,
// subnav). Nenhum valor é lido nem calculado — os valores são constantes de fixture.
// Que o Unificado devolve exatamente esse título com esses filtros é provado no Pest
// `Modules/Financeiro/Tests/Feature/ContasReceberLinkUnificadoContratoTest.php` (mesmo UC).

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
  router: { visit: vi.fn(), get: vi.fn(), reload: vi.fn() },
  useForm: () => ({ post: vi.fn(), processing: false }),
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
}));
vi.mock('@/Pages/Financeiro/_shared/FinanceiroSubNav', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ children }: any) => <div>{children}</div>, PageHeaderPrimary: () => null }));

import Index from '@/Pages/Financeiro/ContasReceber/Index';
import { linkReceberNoUnificado } from '@/Pages/Financeiro/ContasReceber/_lib/link-receber';

afterEach(() => cleanup());

const base = {
  cliente_descricao: 'Cliente teste', cliente_id: null, valor_total: '100.00', valor_aberto: '100.00',
  valor_retido: '0.00', valor_liquido: '100.00', origem: 'manual', origem_id: null, boleto: null,
};
const titulos = [
  { ...base, id: 1, numero: 'CR-0001', vencimento: '2031-04-10', status: 'aberto' as const },
  { ...base, id: 2, numero: 'CR-0002', vencimento: '2031-05-15', status: 'parcial' as const },
  { ...base, id: 3, numero: 'CR-0003', vencimento: '2031-03-01', status: 'quitado' as const },
  { ...base, id: 4, numero: 'CR-0004', vencimento: '2031-03-02', status: 'cancelado' as const },
];

describe('Contas a Receber · link "Receber" para a Visão Unificada', () => {
  it('UC-CRBX-01 · título aberto e parcial ganham "Receber"; quitado e cancelado não', () => {
    render(<Index titulos={titulos} filtros={{ status: null, vence_em: null }} />);
    const links = screen.getAllByRole('link', { name: /Receber/ }).filter((a) => a.getAttribute('data-contract') === 'receber-no-unificado');
    expect(links.map((a) => a.getAttribute('href'))).toEqual([
      '/financeiro/unificado?lente=receber&busca=CR-0001&data_inicio=2031-04-10&data_fim=2031-04-10',
      '/financeiro/unificado?lente=receber&busca=CR-0002&data_inicio=2031-05-15&data_fim=2031-05-15',
    ]);
  });

  it('UC-CRBX-01 · sem vencimento o link leva só lente e número', () => {
    expect(linkReceberNoUnificado({ numero: 'CR-9', vencimento: null })).toBe('/financeiro/unificado?lente=receber&busca=CR-9');
  });
});
