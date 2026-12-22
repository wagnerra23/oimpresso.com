// Passagem da compra ao consumo na OS (T25 da régua de usabilidade), peça por peça:
//   UC-CMP-15   · a gaveta da compra leva à OS que usa o material, e a régua acende o estágio do status do núcleo;
//   UC-PCOSF-14 · a Ficha confere o material e leva ao Apontamento;
//   UC-PCAPA-09 · com um material só, ele já vem escolhido (a quantidade não).
// O que NÃO prova: o servidor (Pest ComprasOrdensDoMaterialContratoTest e UC-PCAGM-04) nem a jornada (tarefas2-producao.spec.ts).
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn() },
  usePage: () => ({ props: {} }),
}));

import FichaDaOs, { type FichaBase } from '../../Modules/Producao/Resources/js/Pages/Producao/_components/FichaDaOs';
import FormMaterial, { type Material } from '../../Modules/Producao/Resources/js/Pages/Producao/Apontamento/_components/FormMaterial';
import Drawer, { type CompraDetalhe } from '@/Pages/Compras/components/Drawer';

afterEach(() => { cleanup(); vi.restoreAllMocks(); });

const compra = (extra: Partial<CompraDetalhe>): CompraDetalhe => ({
  id: 3, ref_no: 'C-3', chave_entrada: null, transaction_date: '2026-12-10T09:00:00-03:00', type: 'purchase', status: 'received', payment_status: 'due',
  final_total: 0, total_before_tax: 0, tax_amount: 0, discount_amount: 0, shipping_charges: 0, pay_term_number: null, pay_term_type: null,
  additional_notes: null, amount_paid: 0, amount_due: 0, contact: null, location: null, lines: [], payments: [], timeline: [], ...extra,
});

describe('UC-CMP-15 · da compra à OS', () => {
  it('lista a OS com link para a Ficha dela e acende "Recebido" na régua', () => {
    render(<Drawer onClose={vi.fn()} compra={compra({ ordens: [
      { id: 7, numero: 'OP 7', produto: 'Fachada', cliente: 'Mercado', situacao: 'aguardando_material', situacao_nome: 'Aguardando material' }] })} />);
    expect(screen.getByRole('link', { name: /OP 7 · Fachada/ }).getAttribute('href')).toBe('/producao/quadro?os=7');
    expect(document.querySelector('.fsm-step.now')?.getAttribute('title')).toBe('Recebido');
  });

  it('CONTROLE: sem OS (ou sem permissão) o bloco não aparece', () => {
    render(<Drawer onClose={vi.fn()} compra={compra({ ordens: [] })} />);
    expect(document.querySelector('[data-contract="compra-ordens"]')).toBeNull();
  });
});

const ficha = (situacao: string, liberar: boolean, aponta: boolean): FichaBase => ({
  os: { id: 7, numero: 'OP 7', produto: 'Fachada', cliente: 'Mercado', venda: null, quantidade: '2', prazo: null, situacao, situacao_nome: situacao },
  etapas: [], pode: { liberar, cancelar: false, custo: false }, aponta,
});
const montar = (f: FichaBase, recarregar = vi.fn()) => { render(<FichaDaOs ficha={f} abas={{}} carregar={vi.fn()} recarregar={recarregar} />); return recarregar; };
// O mesmo fetch atende os cartões do gerente (GET) e o Conferir (POST).
const servidor = (resposta: unknown) => {
  const f = vi.fn((_url: string, o?: { method?: string }) => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(o?.method === 'POST' ? resposta : { cartoes: [] }) }));
  globalThis.fetch = f as unknown as typeof fetch;
  return f;
};

describe('UC-PCOSF-14 · conferir o material na Ficha', () => {
  it('com o material no saldo: chama o servidor, avisa e recarrega', async () => {
    const f = servidor({ situacao: 'na_fila', falta: [] });
    const recarregar = montar(ficha('aguardando_material', true, true));
    fireEvent.click(screen.getByRole('button', { name: 'Conferir material' }));
    await waitFor(() => expect(screen.getByText('Material conferido: a OS foi para Na fila.')).toBeTruthy());
    expect(f.mock.calls.filter(([, o]) => o?.method === 'POST').map(([u]) => u)).toEqual(['/producao/ordens/7/material/conferir']);
    expect(recarregar).toHaveBeenCalled();
  });

  it('ainda faltando: diz o que falta e quanto, e não recarrega', async () => {
    servidor({ situacao: 'aguardando_material', falta: [{ nome: 'Lona 440 g', necessario: '12.0000', disponivel: '8.0000', falta: '4.0000', a_caminho: '0.0000' }] });
    const recarregar = montar(ficha('aguardando_material', true, true));
    fireEvent.click(screen.getByRole('button', { name: 'Conferir material' }));
    await waitFor(() => expect(screen.getByText('Ainda falta: Lona 440 g (4).')).toBeTruthy());
    expect(recarregar).not.toHaveBeenCalled();
  });

  it('CONTROLE: sem o papel do PCP não há botão; o link do Apontamento só na fila e para quem tem etapa', () => {
    servidor({});
    montar(ficha('aguardando_material', false, true));
    expect(screen.queryByRole('button', { name: 'Conferir material' })).toBeNull();
    expect(screen.queryByRole('link', { name: 'Apontar esta OS' })).toBeNull();
    cleanup();
    montar(ficha('na_fila', false, true));
    expect(screen.getByRole('link', { name: 'Apontar esta OS' }).getAttribute('href')).toBe('/producao/apontamento');
    cleanup();
    montar(ficha('na_fila', true, false));
    expect(screen.queryByRole('link', { name: 'Apontar esta OS' })).toBeNull();
  });
});

describe('UC-PCAPA-09 · material único', () => {
  const lona: Material = { variation_id: 11, nome: 'Lona 440g', unidade: 'm²', previsto: '12.0000', apontado: '0.0000', lotes: [] };
  it('vem escolhido, com a quantidade em branco e o Baixar travado', () => {
    const onEnviar = vi.fn();
    render(<FormMaterial materiais={[lona]} onEnviar={onEnviar} />);
    expect(screen.getByRole('combobox', { name: 'Material' }).textContent).toContain('Lona 440g');
    expect((screen.getByRole('button', { name: 'Baixar' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Quantidade'), { target: { value: '12' } });
    fireEvent.click(screen.getByRole('button', { name: 'Baixar 12 m²' }));
    expect(onEnviar).toHaveBeenCalledWith({ variation_id: 11, quantidade: '12' });
  });

  it('CONTROLE: com dois materiais a pessoa escolhe', () => {
    render(<FormMaterial materiais={[lona, { ...lona, variation_id: 12, nome: 'Vinil' }]} onEnviar={vi.fn()} />);
    expect(screen.getByRole('combobox', { name: 'Material' }).textContent).toBe('Material');
  });
});
