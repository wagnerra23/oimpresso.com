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

describe('UC-FNFSE-22 · a nota recusada tem saída na própria gaveta', () => {
  afterEach(() => cleanup());

  const abrir = (recusa: unknown) => {
    render(
      <Nfse
        filters={{ search: '', status: 'todas', mes: '' }}
        counts={{ total: 1, autorizadas: 0, rejeitadas: 1, processando: 0, canceladas: 0, faturamento: 0 }}
        rows={{
          data: [linha({ id: 2, num: '102', status: 'rejected', errorMsg: 'texto cru', xmlUrl: null, pdfUrl: null, aliquotaIss: 2.79, recusa } as Record<string, unknown>)],
          meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
        }}
      />,
    );
    fireEvent.click(screen.getByRole('row', { name: /Abrir NFS-e 102/ }));
  };

  it('mostra o que fazer, o botão que resolve e o de emitir de novo, no lugar do texto cru', () => {
    abrir({
      texto: 'Envie o certificado A1 e emita de novo.',
      acao: { label: 'Enviar o certificado', url: '/fiscal/config?tab=cert' },
      deNovo: { label: 'Emitir de novo pela venda', url: '/sells?open=7&aba=fiscal' },
    });
    const g = within(gaveta());
    expect(g.getByText(/Envie o certificado A1 e emita de novo/)).toBeTruthy();
    expect(g.queryByText(/texto cru/)).toBeNull();
    expect(g.getByRole('link', { name: 'Enviar o certificado' }).getAttribute('href')).toBe('/fiscal/config?tab=cert');
    expect(g.getByRole('link', { name: 'Emitir de novo pela venda' }).getAttribute('href')).toBe('/sells?open=7&aba=fiscal');
  });

  it('sem venda não oferece emitir de novo; erro sem botão conhecido avisa a equipe', () => {
    abrir({ texto: 'Falha no esquema.', acao: { label: 'Avisar a equipe', url: null, avisar: 'x' }, deNovo: null });
    const g = within(gaveta());
    expect(g.getByRole('button', { name: 'Avisar a equipe' })).toBeTruthy();
    expect(g.queryByRole('link', { name: /Emitir de novo/ })).toBeNull();
  });

  it('UC-FNFSE-23 · o ISS sai em percentual, com vírgula', () => {
    abrir(null);
    expect(within(gaveta()).getByText('2,79%')).toBeTruthy();
    expect(screen.getByText(/ISS 2,79%/)).toBeTruthy();
  });
});
