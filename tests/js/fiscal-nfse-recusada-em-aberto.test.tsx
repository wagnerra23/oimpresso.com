// A nota de serviço recusada não some: entra em "Pra resolver hoje" (UC-FCKP-32), é avisada na virada do mês (UC-FNFSE-24), e o
// formulário da NFS-e cabe no celular (UC-NFSEM-22).
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';

const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {}, url: '/fiscal' }),
  Head: () => null,
  Link: ({ children }: { children: ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => children,
  router: { visit, get: vi.fn(), post: vi.fn() },
  useForm: (data: Record<string, unknown>) => ({ data, setData: vi.fn(), post: vi.fn(), processing: false, errors: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));

import Cockpit from '@/Pages/Fiscal/Cockpit';
import Nfse from '@/Pages/Fiscal/Nfse';
import NfseEmitir from '@/Pages/Nfse/Emitir';

afterEach(() => { cleanup(); visit.mockClear(); });

const nota = (num: string, status: string, emAberto: boolean) => ({
  id: `nfse-${num}`, tipo: 'NFS-e', kind: 'nfse', num, serie: '1', when: '12/2026', cliente: `Cliente ${num}`, doc: null, uf: null, venda: null, ref: null, keyOrCode: '24.01', iss: 3, status, emAberto,
  statusKind: 'nfse', rejMsg: null, recusa: null, modelo: null, value: 250, prazoCancel: null, prazoCce: null, acoes: { xmlLoteId: null, pdfUrl: null, retransmitirUrl: null },
});

it('UC-FCKP-32 · "Pra resolver hoje" mostra a recusada em aberto, e o topo a conta', () => {
  render(<Cockpit {...({
    kpis: { mes: '2027-01', emitidas: 0, autorizadas: 0, autorizadasPct: 0, rejeitadas: 0, faturamentoFiscal: 0, dfeAguardando: 0, certificadoValidadeDias: 90 }, nfseEmAberto: 1,
    sparklines: { emitidas: [1], autorizadas: [0], rejeitadas: [1], faturamento: [0] }, alerts: [], notas: [nota('701', 'erro', true), nota('702', 'erro', false), nota('703', 'emitida', false)],
    savedViewCounts: { todas: 3, resolver: 1, janela24: 0, processando: 0, nfse: 3, nfce: 0 }, sefazStatus: { uf: 'SC', operacional: true, label: 'SEFAZ-SC' },
  } as unknown as ComponentProps<typeof Cockpit>)} />);
  expect(document.body.textContent).toContain('1 requerem ação');
  expect(screen.getAllByText('Recusada')).toHaveLength(2);
  fireEvent.click(screen.getByText('Pra resolver hoje').closest('[role=tab], button, a') as HTMLElement);
  expect([...document.querySelectorAll('.fx-table tbody tr')].map((tr) => /Cliente (\d+)/.exec(tr.textContent ?? '')?.[1])).toEqual(['701']);
});

it('UC-FCKP-33 · a NF-e recusada há pouco não conta duas vezes no topo', () => {
  const recusada = (id: string) => ({ level: 'crit', icon: 'audit', title: `NF-e ${id} rejeitada`, sub: '', action: 'Abrir nota', goto: 'nfe', focus: id, contada: true });
  render(<Cockpit {...({
    kpis: { mes: '2027-01', emitidas: 1, autorizadas: 0, autorizadasPct: 0, rejeitadas: 1, faturamentoFiscal: 0, dfeAguardando: 0, certificadoValidadeDias: -2 }, nfseEmAberto: 1, nfeEmAberto: 4,
    sparklines: { emitidas: [1], autorizadas: [0], rejeitadas: [1], faturamento: [0] }, notas: [], alerts: [recusada('1'), recusada('2'), { level: 'crit', icon: 'shield', title: 'Certificado A1 vencido há 2 dias', sub: '', action: 'Abrir configuração', goto: 'fiscal_config' }],
    savedViewCounts: { todas: 0, resolver: 0, janela24: 0, processando: 0, nfse: 0, nfce: 0 }, sefazStatus: { uf: 'SC', operacional: true, label: 'SEFAZ-SC' },
  } as unknown as ComponentProps<typeof Cockpit>)} />);
  expect(document.body.textContent).toContain('6 requerem ação'); // 4 NF-e + 1 NFS-e + o certificado; os dois alertas de NF-e não somam
});

const tela = (x: object) => render(<Nfse {...({
  filters: { search: '', status: 'todas', mes: '2027-01' }, counts: { total: 0, autorizadas: 0, rejeitadas: 0, processando: 0, canceladas: 0, faturamento: 0 },
  rows: { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 50 } }, ...x,
} as unknown as ComponentProps<typeof Nfse>)} />);

it('UC-FNFSE-24 · mês novo e vazio, com recusadas de antes: avisa e leva a elas, sem dizer que está tudo autorizado', () => {
  tela({ recusadasAntes: [{ mes: '2026-12', total: 2 }, { mes: '2026-11', total: 1 }] });
  expect(document.body.textContent).not.toContain('tudo autorizado');
  expect(document.body.textContent).toContain('3 recusadas de antes');
  expect(screen.getByText('3 notas de serviço recusadas antes deste mês ainda não saíram.')).toBeTruthy();
  expect(screen.getByRole('button', { name: 'Ver a de novembro de 2026' })).toBeTruthy();
  fireEvent.click(screen.getByRole('button', { name: 'Ver as de dezembro de 2026' }));
  expect(visit).toHaveBeenCalledWith('/fiscal/nfse', expect.objectContaining({ data: { search: '', status: 'rejeitadas', mes: '2026-12' } }));
});

it('UC-FNFSE-24 · sem recusada de antes, não há aviso, e o mês vazio diz que está vazio', () => {
  tela({});
  expect(document.querySelector('[data-contract="fiscal-nfse-recusadas-antes"]')).toBeNull();
  expect(document.body.textContent).toContain('nenhuma nota no mês');
});

it('UC-NFSEM-22 · no celular a venda fica em cima e o formulário embaixo, na largura toda', () => {
  render(<NfseEmitir {...({ config: null, venda: { transaction_id: 9, invoice_no: 'V-9', transaction_date: '2027-01', contact_nome: 'Cliente Ficticio', contact_cnpj: null, contact_cpf: null, contact_email: null, final_total: 100 } } as unknown as ComponentProps<typeof NfseEmitir>)} />);
  const colunas = document.querySelector('[data-contract="nfse-emitir-colunas"]') as HTMLElement;
  expect(colunas.className.split(' ')).toEqual(expect.arrayContaining(['flex-col-reverse', 'lg:flex-row']));
  expect(colunas.querySelector('aside')?.className).not.toMatch(/(^| )w-72/);
});
