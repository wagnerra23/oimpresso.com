// Data de outro ano e medida fora do comum perguntam antes de gravar, e não barram: UC-FUNI-51 (baixa do Financeiro) e
// UC-CVSAL-13 (medida do orçamento). A venda (UC-S23) e a compra (UC-PURCRE-29) estão nos testes das telas delas.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const enviados = vi.hoisted(() => ({ feitos: [] as Record<string, unknown>[] }));
vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    Head: () => null,
    Deferred: ({ children }: { children: unknown }) => children,
    Link: ({ children }: { children: unknown }) => children,
    router: { visit: vi.fn(), get: vi.fn(), reload: vi.fn(), replace: vi.fn() },
    usePage: () => ({ props: { shell: { menu: [] } }, url: '/' }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setDados] = React.useState(inicial);
      return {
        data, errors: {}, processing: false, setError: vi.fn(), transform: vi.fn(), post: () => { enviados.feitos.push(data); },
        setData: (a: string | Record<string, unknown>, b?: unknown) => setDados((d) => (typeof a === 'string' ? { ...d, [a]: b } : a)),
      };
    },
  };
});
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));

import { dataDistante } from '@/Lib/data-distante';
import { FinBaixaSheet } from '@/Pages/Financeiro/Unificado/_components/FinBaixaSheet';
import Orcamento from '@/Pages/ComunicacaoVisual/Index';

const HOJE = new Date(2027, 0, 1, 10, 0, 0);
beforeEach(() => { vi.useFakeTimers({ now: HOJE, toFake: ['Date'] }); enviados.feitos = []; });
afterEach(() => { cleanup(); vi.useRealTimers(); vi.restoreAllMocks(); });
const aberta = () => document.querySelector('[data-contract="confirmar-acao"]')?.textContent?.replace(/\s/g, ' ') ?? '';
const clicar = (nome: string | RegExp) => fireEvent.click(screen.getByRole('button', { name: nome }));

describe('dataDistante', () => {
  it.each([
    ['02/01/2026 18:00', '02/01/2026, há 12 meses'], ['2028-01-01', '01/01/2028, daqui a 12 meses'], ['01/01/2023', '01/01/2023, há 4 anos'], ['0027-01-01', '01/01/0027, há 2002 anos'],
    ['31/12/2026', null], ['2026-10-05', null], ['2027-01-31', null], ['', null], [null, null], ['amanhã', null],
  ])('%s: %s', (valor, dito) => {
    expect(dataDistante(valor, HOJE)).toBe(dito);
  });
});

it('UC-FUNI-51 · recebimento em 2026 é perguntado; confirmado, vai com a data digitada; perto de hoje, não pergunta', () => {
  render(
    <FinBaixaSheet
      open onClose={() => {}} planos={[]} contas={[{ id: 1, nome: 'Caixa' }]}
      lancamento={{ id: 42, kind: 'receivable', contraparte: 'Cliente Teste', valor: 45, valor_aberto: 45, plano_conta_id: null }}
    />,
  );
  fireEvent.change(screen.getByLabelText(/Data do recebimento/), { target: { value: '2026-01-02' } });
  clicar('Confirmar recebimento');
  expect(aberta()).toContain('A data do recebimento é 02/01/2026, há 12 meses.');
  expect(enviados.feitos).toHaveLength(0);
  clicar('Cancelar');
  expect(aberta()).toBe('');
  clicar('Confirmar recebimento');
  clicar('Está certa, salvar');
  expect(enviados.feitos.map((f) => f.data_baixa)).toEqual(['2026-01-02']);

  fireEvent.change(screen.getByLabelText(/Data do recebimento/), { target: { value: '2026-12-20' } });
  clicar('Confirmar recebimento');
  expect(enviados.feitos).toHaveLength(2);
});

it('UC-FUNI-51 · a pergunta abre por cima da gaveta, e não atrás dela', () => {
  const tela = document.body.appendChild(document.createElement('div'));
  tela.className = 'cockpit';
  render(
    <FinBaixaSheet open onClose={() => {}} planos={[]} contas={[{ id: 1, nome: 'Caixa' }]}
      lancamento={{ id: 42, kind: 'receivable', contraparte: 'Cliente Teste', valor: 45, valor_aberto: 45, plano_conta_id: null }} />,
    { container: tela },
  );
  fireEvent.change(screen.getByLabelText(/Data do recebimento/), { target: { value: '2026-01-02' } });
  clicar('Confirmar recebimento');
  const pergunta = screen.getByRole('alertdialog'); // escondida dos leitores de tela, não seria achada
  const gaveta = document.querySelector('[data-slot="sheet-content"]')!;
  expect(gaveta.compareDocumentPosition(pergunta) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  cleanup();
  tela.remove();
});

it('UC-CVSAL-13 · medida de 120 metros é perguntada uma vez ao salvar; medida comum, não', async () => {
  const resposta = (corpo: unknown) => ({ ok: true, status: 200, json: () => Promise.resolve(corpo) });
  const chamadas = vi.fn().mockImplementation((u: string) => Promise.resolve(resposta(u.includes('calcular') ? { subtotal: 1, total: 1, itens: [] } : { id: 12, numero: 'ORC-1', status: 'rascunho' })));
  vi.stubGlobal('fetch', chamadas);
  const abrir = (largura: number) => render(
    <Orcamento podeCriar bizName="Gráfica Teste" materiais={[{ id: 5, nome: 'Lona 440g', categoria: 'lona', unidade: 'm2', preco_venda_m2: 60 }]} recentes={[]}
      rascunhoJana={{ id: 31, motivo: 'x', cliente: { id: 9, nome: 'Cliente', celular: null }, itens: [{ material_id: 5, descricao: 'Banner', largura_m: largura, altura_m: 0.8, quantidade: 1, preco_unitario_m2: 60, acabamentos: [] }] }} />,
  );
  abrir(120);
  clicar(/Salvar orçamento/);
  expect(aberta()).toContain('120 × 0,8 m');
  expect(chamadas).not.toHaveBeenCalled();
  clicar('Está certa, salvar');
  await waitFor(() => expect(chamadas).toHaveBeenCalledTimes(2));
  cleanup(); chamadas.mockClear();

  abrir(1.2);
  clicar(/Salvar orçamento/);
  await waitFor(() => expect(chamadas).toHaveBeenCalledTimes(2));
  expect(aberta()).toBe('');
});
