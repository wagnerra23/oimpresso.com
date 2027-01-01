// UC-FNFE-153 · o Retransmitir recusado mostra o motivo e o botão que resolve, nas duas gavetas, na linha do Painel e no "Corrigir".
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type Visita = { onSuccess?: (p: unknown) => void; onFinish?: () => void };
let flash: Record<string, unknown> = {};
const post = vi.fn((_url: string, _corpo: unknown, o: Visita) => { o.onSuccess?.({ props: { flash } }); o.onFinish?.(); });
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {} }),
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit: vi.fn(), get: vi.fn(), reload: vi.fn(), post: (...a: unknown[]) => post(...(a as [string, unknown, Visita])) },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import Cockpit from '@/Pages/Fiscal/Cockpit';
import CorrigirRecusa from '@/Pages/Fiscal/_components/CorrigirRecusa';
import NotaDrawer, { type NotaRow } from '@/Pages/Fiscal/_components/NotaDrawer';
import NotaDrawerV2, { type NotaDrawerData } from '@/Pages/Fiscal/_components/NotaDrawerV2';

const FRASE = 'O cliente está sem CPF ou CNPJ válido no cadastro. Preencha e emita de novo.';
const recusa = { message: FRASE, acao: { label: 'Abrir o cadastro do cliente', url: '/contacts/7' } };
const daGaveta: NotaDrawerData = {
  id: 'nfe-42', num: '7', serie: 1, modelo: 55, key: null, status: 232, situacao: 'rejeitada', transactionId: 9, rejMsg: 'IE do destinatário não informada',
  dest: 'CLIENTE FICTÍCIO', cnpj: null, cpf: null, uf: 'SC', when: 'hoje', emittedAtIso: new Date().toISOString(), value: 100,
};
const daLista: NotaRow = { id: 42, num: 7, serie: 1, modelo: 55, key: null, status: 'rejeitada', cstat: 232, motivo: 'IE do destinatário não informada', value: 100, emittedAtIso: null, when: 'hoje', transactionId: 9, dest: 'CLIENTE FICTÍCIO', cnpj: null, cpf: null, uf: 'SC', items: null, cancelavel: false };

beforeEach(() => { flash = {}; post.mockClear(); vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 404, json: () => Promise.resolve({}) })); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const confirmar = () => {
  fireEvent.click(screen.getAllByRole('button', { name: 'Retransmitir' })[0]!);
  fireEvent.click(screen.getByRole('button', { name: 'Confirmar retransmissão' }));
};

describe.each([
  ['gaveta das Notas fiscais', (fechar: () => void) => <NotaDrawerV2 nota={daGaveta} onClose={fechar} />],
  ['gaveta da NF-e e NFC-e', (fechar: () => void) => <NotaDrawer nota={daLista} sefazCodes={{}} onClose={fechar} />],
])('UC-FNFE-153 · %s', (_onde, tela) => {
  it('recusado: troca a pergunta pelo motivo e pelo botão, e a gaveta continua aberta', () => {
    flash = { recusa_da_nota: recusa };
    const fechar = vi.fn();
    render(tela(fechar));
    confirmar();

    const janela = screen.getByRole('dialog', { name: 'Retransmissão não concluída' });
    expect(within(janela).getByRole('alert').textContent).toBe(FRASE);
    expect(within(janela).getByRole('link', { name: 'Abrir o cadastro do cliente' }).getAttribute('href')).toBe('/contacts/7');
    expect(screen.queryByRole('button', { name: 'Confirmar retransmissão' })).toBeNull();
    expect(fechar).not.toHaveBeenCalled();

    // Fechou o motivo: volta à nota, e Retransmitir pergunta de novo.
    fireEvent.click(within(janela).getByRole('button', { name: 'Voltar' }));
    expect(screen.queryByRole('dialog', { name: 'Retransmissão não concluída' })).toBeNull();
    fireEvent.click(screen.getAllByRole('button', { name: 'Retransmitir' })[0]!);
    expect(screen.getByRole('button', { name: 'Confirmar retransmissão' })).toBeTruthy();
  });

  it('sem recusa: fecha tudo, como antes', () => {
    const fechar = vi.fn();
    render(tela(fechar));
    confirmar();
    expect(fechar).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('dialog', { name: 'Retransmissão não concluída' })).toBeNull();
  });
});

describe('UC-FNFE-153 · fora da gaveta', () => {
  const linha = { id: 'nfe-1', tipo: 'NF-e', kind: 'nfe', num: '9001', serie: '1', when: '02/09 10:00', cliente: 'Cliente Fictício', doc: null, uf: 'SC', venda: null, ref: null, keyOrCode: '', status: 232, statusKind: 'sefaz',
    rejMsg: 'IE', modelo: 55, value: 10, prazoCancel: null, prazoCce: null, acoes: { xmlLoteId: null, pdfUrl: null, retransmitirUrl: '/fiscal/acoes/nfe/1/retransmitir' } };
  const cena = { kpis: { emitidas: 1, autorizadas: 0, autorizadasPct: 0, rejeitadas: 1, faturamentoFiscal: 0, dfeAguardando: 0, certificadoValidadeDias: 90 }, sparklines: { emitidas: [1], autorizadas: [0], rejeitadas: [1], faturamento: [0] },
    alerts: [], notas: [linha], savedViewCounts: { todas: 1, resolver: 1, janela24: 0, processando: 0, nfse: 0, nfce: 0 }, sefazStatus: { uf: 'SC', operacional: true, label: 'SEFAZ-SC' } };

  it('o ↻ da linha do Painel mostra o mesmo motivo, e Esc fecha', () => {
    flash = { recusa_da_nota: { ...recusa, acao: { label: 'Avisar a equipe', url: null, avisar: 'x' } } };
    render(<Cockpit {...(cena as never as React.ComponentProps<typeof Cockpit>)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Retransmitir NF-e 9001' }));
    fireEvent.click(screen.getByRole('button', { name: 'Retransmitir' }));
    const janela = screen.getByRole('dialog', { name: 'Retransmissão não concluída' });
    expect(within(janela).getByRole('alert').textContent).toBe(FRASE);
    expect(within(janela).getByRole('button', { name: 'Avisar a equipe' })).toBeTruthy();
    fireEvent.keyDown(window, { key: 'Escape' });
    expect(screen.queryByRole('dialog', { name: 'Retransmissão não concluída' })).toBeNull();
  });

  it('"Corrigir o cliente e enviar" mostra o botão junto do motivo', async () => {
    const resposta = (status: number, corpo: object) => ({ ok: status < 400, status, json: async () => corpo });
    vi.stubGlobal('fetch', vi.fn(async (_u: string, o: RequestInit) => (o.method === 'POST'
      ? resposta(422, { message: `Cliente corrigido. ${FRASE}`, acao: recusa.acao })
      : resposta(200, { cliente: 'Cliente', ie: '1', fonte: 'SEFAZ', mudancas: [] }))));
    render(<CorrigirRecusa emissaoId={1} cstat={232} />);
    fireEvent.click(screen.getByRole('button', { name: 'Buscar a inscrição na SEFAZ' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Corrigir o cliente e enviar' }));
    await waitFor(() => expect(screen.getByRole('link', { name: 'Abrir o cadastro do cliente' })).toBeTruthy());
    expect(screen.getByRole('status').textContent).toContain('Cliente corrigido.');
  });
});
