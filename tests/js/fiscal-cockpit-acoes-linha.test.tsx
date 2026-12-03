/**
 * Ações da linha do Painel fiscal: XML e PDF de cada nota.
 *
 * @covers-us UC-FCKP-26
 *
 * POR QUE EXISTE: até 2026-12-03 os botões XML, PDF e ↻ apareciam em toda linha e não faziam
 * nada ao clicar. Agora o servidor diz, por nota, o que existe e o que a pessoa pode abrir
 * (`xmlLote`/`xmlUrl`/`pdfUrl`, UC-FCKP-27 no `NotasUnifiedServiceAcoesTest`); a tela só desenha
 * o que veio. Aqui as linhas entram como prop.
 *
 * Controles negativos: nota sem arquivo não mostra botão; o ↻ não volta à linha; clicar o
 * botão não abre a gaveta da nota.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Cockpit from '@/Pages/Fiscal/Cockpit';

const base = {
  serie: '1', when: '02/09 10:00', doc: '12345678000199', uf: 'SC', venda: null, ref: null,
  prazoCancel: null, prazoCce: null, value: 10, rejMsg: null,
};
const nfe = (id: string, num: string, status: number, acoes: object) => ({
  ...base, id, num, cliente: 'Cliente ' + num, tipo: 'NF-e' as const, kind: 'nfe' as const, modelo: 55,
  keyOrCode: '3526' + num.padStart(40, '0'), status, statusKind: 'sefaz' as const, ...acoes,
});
const notas = [
  nfe('nfe-11', '101', 100, { xmlLote: true, xmlUrl: null, pdfUrl: '/nfe-brasil/emissoes/11/danfe-pdf' }),
  nfe('nfe-12', '102', 110, { xmlLote: false, xmlUrl: null, pdfUrl: null }),
  { ...base, id: 'nfse-5', num: '301', cliente: 'Cliente 301', tipo: 'NFS-e' as const, kind: 'nfse' as const,
    modelo: null, keyOrCode: 'ABC123', status: 'emitida', statusKind: 'nfse' as const,
    xmlLote: false, xmlUrl: '/nfse/5/xml', pdfUrl: '/nfse/5/pdf' },
];

const cena = () => ({
  kpis: {
    emitidas: 3, autorizadas: 1, autorizadasPct: 33, rejeitadas: 1,
    faturamentoFiscal: 0, dfeAguardando: 0, certificadoValidadeDias: 90,
  },
  sparklines: { emitidas: [1], autorizadas: [1], rejeitadas: [0], faturamento: [1] },
  alerts: [],
  notas,
  savedViewCounts: { todas: 3, resolver: 1, janela24: 0, processando: 0, nfse: 1, nfce: 0 },
  sefazStatus: { uf: 'SC', operacional: true, label: 'SEFAZ-SC operacional' },
});

const linha = (num: string) =>
  Array.from(document.querySelectorAll<HTMLTableRowElement>('.fx-table tbody tr'))
    .find((tr) => tr.querySelector('.fx-mono b')?.textContent === num)!;

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-FCKP-26 · a linha só oferece XML e PDF que existem, e eles fazem algo', () => {
  it('UC-FCKP-26 · NF-e autorizada: PDF abre a DANFE da nota; NFS-e: XML e PDF pelas rotas da NFS-e', () => {
    render(<Cockpit {...cena()} />);
    const pdf = screen.getByRole('link', { name: 'Abrir DANFE da NF-e 101' });
    expect(pdf.getAttribute('href')).toBe('/nfe-brasil/emissoes/11/danfe-pdf');
    expect(pdf.getAttribute('target')).toBe('_blank');
    expect(screen.getByRole('link', { name: 'Baixar XML da NFS-e 301' }).getAttribute('href')).toBe('/nfse/5/xml');
    expect(screen.getByRole('link', { name: 'Abrir PDF da NFS-e 301' }).getAttribute('href')).toBe('/nfse/5/pdf');
  });

  it('UC-FCKP-26 · nota sem arquivo não mostra botão, e o ↻ não aparece em linha nenhuma', () => {
    render(<Cockpit {...cena()} />);
    expect(linha('102').querySelector('.fx-row-actions')).toBeNull();
    expect(linha('101').querySelectorAll('.fx-row-act')).toHaveLength(2);
    expect(document.querySelector('.fx-row-act.danger')).toBeNull();
    expect(document.body.textContent).not.toContain('↻');
  });

  it('UC-FCKP-26 · XML da NF-e pede o lote com o id da emissão, sem abrir a gaveta', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ message: 'Nenhuma nota autorizada no lote.' }), {
        status: 422, headers: { 'Content-Type': 'application/json' },
      }),
    );
    vi.stubGlobal('fetch', fetchMock);
    render(<Cockpit {...cena()} />);

    fireEvent.click(screen.getByRole('button', { name: 'Baixar XML da NF-e 101' }));

    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('/nfe-brasil/emissoes/lote/xml');
    expect(JSON.parse(init.body)).toEqual({ ids: [11] });
    // A mensagem do servidor chega à tela (o botão não é mudo nem quando o arquivo falta).
    await waitFor(() => expect(document.body.textContent).toContain('Nenhuma nota autorizada no lote.'));
    // O clique no botão não abre a nota: a linha segue sem a marca de nota aberta.
    expect(linha('101').classList.contains('fx-row-focus')).toBe(false);
  });
});
