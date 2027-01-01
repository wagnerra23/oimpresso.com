// UC-FNFSE-22: em Notas fiscais, a NFS-e recusada abre como recusada, com a saída. Até 31/12/2026 a gaveta dizia "Autorizada".
import { expect, it, vi } from 'vitest';
import { fireEvent, render, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {} }),
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import Cockpit from '@/Pages/Fiscal/Cockpit';

const abrir = (status: string) => {
  const nota = {
    id: 'nfse-1', tipo: 'NFS-e' as const, kind: 'nfse' as const, num: '701', serie: '1', when: '12/2026', cliente: 'Padaria Fictícia', doc: null, uf: null, venda: null, ref: null,
    keyOrCode: '24.01', iss: 3, status, statusKind: 'nfse' as const, rejMsg: null, modelo: null, value: 250, prazoCancel: null, prazoCce: null,
    acoes: { xmlLoteId: null, pdfUrl: null, retransmitirUrl: null },
    recusa: status === 'erro' ? { texto: 'Envie o certificado.', acao: { label: 'Enviar o certificado', url: '/fiscal/config?tab=cert' }, deNovo: { label: 'Emitir de novo pela venda', url: '/sells?open=9&aba=fiscal' } } : null,
  };
  render(
    <Cockpit
      {...({
        kpis: { emitidas: 1, autorizadas: 0, autorizadasPct: 0, rejeitadas: 1, faturamentoFiscal: 0, dfeAguardando: 0, certificadoValidadeDias: 90 },
        sparklines: { emitidas: [1], autorizadas: [0], rejeitadas: [1], faturamento: [0] }, alerts: [], notas: [nota],
        savedViewCounts: { todas: 1, resolver: 0, janela24: 0, processando: 0, nfse: 1, nfce: 0 }, sefazStatus: { uf: 'SC', operacional: true, label: 'SEFAZ-SC operacional' },
      } as unknown as React.ComponentProps<typeof Cockpit>)}
    />,
  );
  fireEvent.click(document.querySelector('.fx-table tbody tr') as HTMLElement);

  return within(document.querySelector('[role="dialog"]') as HTMLElement);
};

it('UC-FNFSE-22 · a recusada diz "Rejeitada", o que fazer e onde emitir de novo', () => {
  const gaveta = abrir('erro');
  expect(gaveta.getByText('Rejeitada')).toBeTruthy();
  expect(gaveta.queryByText('Autorizada')).toBeNull();
  expect(gaveta.queryByText('null')).toBeNull();
  expect(gaveta.getByRole('link', { name: 'Enviar o certificado' }).getAttribute('href')).toBe('/fiscal/config?tab=cert');
  expect(gaveta.getByRole('link', { name: 'Emitir de novo pela venda' }).getAttribute('href')).toBe('/sells?open=9&aba=fiscal');
});

it.each([['emitida', 'Autorizada'], ['processando', 'Processando'], ['rascunho', 'Processando'], ['cancelada', 'Cancelada']])('UC-FNFSE-22 · %s abre como %s', (status, rotulo) => {
  expect(abrir(status).getByText(rotulo)).toBeTruthy();
});
