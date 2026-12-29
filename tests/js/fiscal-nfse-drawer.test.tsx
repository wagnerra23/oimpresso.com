/**
 * UC-FNFSE-19 — Clicar na linha abre a gaveta da NFS-e, na forma do protótipo.
 *
 * @covers-us UC-FNFSE-19
 *
 * Até 2026-12-11 a aba NFS-e não tinha gaveta: a linha não abria nada. A gaveta usada é a mesma
 * da aba Notas fiscais (NFSeDrawer), agora na forma do `FxNotaDrawer` do protótipo
 * (`fiscal-page.jsx`, ramo `kind === "nfse"`): título "NFS-e {número}", seção "Tomador e serviço",
 * rodapé Baixar XML · Baixar PDF com os links da linha (UC-FNFSE-16). Os botões desabilitados
 * "Reconsultar prefeitura" e "Cancelar", que o protótipo da NFS-e não tem, saíram.
 */
import { describe, expect, it, vi, afterEach } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Nfse from '@/Pages/Fiscal/Nfse';

const linha = (o: Record<string, unknown>) => ({
  id: 1, num: '101', codigoVerificacao: 'ABC123', tomador: 'TOMADOR FICTÍCIO', documentoTomador: null,
  municipio: 'Tubarão/SC', codServico: '14.05', aliquotaIss: 3, valueServico: 100, valueIss: 3,
  status: 'authorized', errorMsg: null, emittedAtIso: null, when: '10/12/2026',
  xmlUrl: '/nfse/1/xml', pdfUrl: '/nfse/1/pdf', ...o,
});

const montar = () =>
  render(
    <Nfse
      filters={{ search: '', status: 'todas', mes: '' }}
      counts={{ total: 2, autorizadas: 1, rejeitadas: 1, processando: 0, canceladas: 0, faturamento: 0 }}
      rows={{
        data: [linha({}), linha({ id: 2, num: '102', status: 'rejected', errorMsg: 'E160 · alíquota inválida', xmlUrl: null, pdfUrl: null })],
        meta: { current_page: 1, last_page: 1, total: 2, per_page: 25 },
      }}
    />,
  );

const gaveta = () => screen.getByRole('dialog');

describe('UC-FNFSE-19 · a linha abre a gaveta da NFS-e', () => {
  afterEach(() => cleanup());

  it('sem clique não há gaveta; clicar na linha abre a da nota clicada', () => {
    montar();
    expect(screen.queryByRole('dialog')).toBeNull();
    fireEvent.click(screen.getByRole('row', { name: /Abrir NFS-e 101/ }));
    expect(within(gaveta()).getByRole('heading', { name: 'NFS-e 101' })).toBeTruthy();
    expect(within(gaveta()).getByText('Tomador e serviço')).toBeTruthy();
    expect(within(gaveta()).getByText('14.05 · LC 116')).toBeTruthy();
  });

  it('Enter na linha focada também abre', () => {
    montar();
    fireEvent.keyDown(screen.getByRole('row', { name: /Abrir NFS-e 102/ }), { key: 'Enter' });
    expect(within(gaveta()).getByRole('heading', { name: 'NFS-e 102' })).toBeTruthy();
  });

  it('nota com XML e PDF: os botões são os links da linha; sem os botões que o protótipo não tem', () => {
    montar();
    fireEvent.click(screen.getByRole('row', { name: /Abrir NFS-e 101/ }));
    expect(within(gaveta()).getByRole('link', { name: 'Baixar XML' }).getAttribute('href')).toBe('/nfse/1/xml');
    expect(within(gaveta()).getByRole('link', { name: 'Baixar PDF' }).getAttribute('href')).toBe('/nfse/1/pdf');
    expect(within(gaveta()).queryByRole('button', { name: /Reconsultar prefeitura|Cancelar/ })).toBeNull();
  });

  it('nota rejeitada sem arquivos: mostra o motivo e os downloads ficam desabilitados', () => {
    montar();
    fireEvent.click(screen.getByRole('row', { name: /Abrir NFS-e 102/ }));
    expect(within(gaveta()).getByText(/E160 · alíquota inválida/)).toBeTruthy();
    expect((within(gaveta()).getByRole('button', { name: 'Baixar XML' }) as HTMLButtonElement).disabled).toBe(true);
    expect((within(gaveta()).getByRole('button', { name: 'Baixar PDF' }) as HTMLButtonElement).disabled).toBe(true);
  });
});
