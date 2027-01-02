/**
 * Filtros da lista de NFS-e: páginas, limpar a busca e o número dos chips.
 *
 * @covers-us UC-FNFSE-26, UC-FNFSE-27, UC-FNFSE-28
 *
 * Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';

const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {}, url: '/fiscal/nfse' }),
  Head: () => null,
  Link: ({ children }: { children: ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => children,
  router: { visit, get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));

import Nfse from '@/Pages/Fiscal/Nfse';

afterEach(() => { cleanup(); visit.mockClear(); });

const nota = {
  id: 1, num: '9001', codigoVerificacao: null, tomador: 'Cliente Ficticio', documentoTomador: null, municipio: null, codServico: null,
  aliquotaIss: 0, valueServico: 10, valueIss: 0, status: 'authorized', errorMsg: null, emittedAtIso: null, when: '05/01 10:00', xmlUrl: null, pdfUrl: null,
};
const contagem = (total: number, autorizadas: number) => ({ total, autorizadas, rejeitadas: 0, processando: 0, canceladas: 0, faturamento: 0 });
const tela = (x: object = {}, pagina = 1, paginas = 1, total = 1) => render(<Nfse {...({
  filters: { search: '', status: 'autorizadas', mes: '2027-01' }, counts: contagem(55, 55),
  rows: { data: [nota], meta: { current_page: pagina, last_page: paginas, total, per_page: 50 } }, ...x,
} as unknown as ComponentProps<typeof Nfse>)} />);

const rodape = () => document.querySelector('[data-contract="paginacao-nfse"]');
const botao = (name: string | RegExp) => screen.getByRole('button', { name }) as HTMLButtonElement;
const busca = () => screen.getByRole('searchbox');

describe('UC-FNFSE-26 · páginas da lista', () => {
  it('UC-FNFSE-26 · Próxima pede só a lista, com os filtros aplicados e a página seguinte', () => {
    tela({}, 1, 2, 55);
    expect(rodape()?.textContent).toContain('1–50 de 55');
    expect(botao('Anterior').disabled).toBe(true);
    fireEvent.change(busca(), { target: { value: 'digitado sem Enter' } });
    fireEvent.click(botao('Próxima'));
    expect(visit).toHaveBeenCalledTimes(1);
    expect(visit).toHaveBeenCalledWith('/fiscal/nfse', expect.objectContaining({
      only: ['rows'], data: { search: '', status: 'autorizadas', mes: '2027-01', page: 2 },
    }));
  });

  it('UC-FNFSE-26 · na última página Próxima desliga e a faixa fecha no total', () => {
    tela({}, 2, 2, 55);
    expect(rodape()?.textContent).toContain('51–55 de 55');
    expect(botao('Próxima').disabled).toBe(true);
    fireEvent.click(botao('Anterior'));
    expect(visit.mock.calls[0]?.[1].data.page).toBe(1);
  });

  it('UC-FNFSE-26 · trocar o filtro volta para a primeira página, e uma página só não mostra rodapé', () => {
    tela({}, 2, 2, 55);
    fireEvent.click(botao(/^Todas/));
    expect(visit.mock.calls[0]?.[1].data).not.toHaveProperty('page');
    cleanup();
    tela();
    expect(rodape()).toBeNull();
  });
});

it('UC-FNFSE-27 · limpar a busca refaz a lista na hora; digitar espera o Enter', () => {
  tela({ filters: { search: 'alfa', status: 'autorizadas', mes: '2027-01' } });
  fireEvent.change(busca(), { target: { value: 'alfa 2' } });
  expect(visit).not.toHaveBeenCalled();
  fireEvent.change(busca(), { target: { value: '' } });
  expect(visit).toHaveBeenCalledTimes(1);
  expect(visit).toHaveBeenCalledWith('/fiscal/nfse', expect.objectContaining({ data: { search: '', status: 'autorizadas', mes: '2027-01' } }));
});

it('UC-FNFSE-28 · o chip mostra o que a busca acha e o cabeçalho segue com o mês', () => {
  tela({ filters: { search: '9001', status: 'todas', mes: '2027-01' }, chips: contagem(1, 1) });
  expect(botao(/^Todas/).textContent).toBe('Todas 1');
  expect(botao(/^Autorizadas/).textContent).toBe('Autorizadas 1');
  expect(document.body.textContent).toContain('55 no período');
  fireEvent.click(botao(/^Todas/));
  expect(visit.mock.calls[0]?.[1].only).toContain('chips');
});
