// Financeiro — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-FUNI-20 (Unificado) e UC-COB-20 (Cobrança). A baixa, o título novo e a cobrança nova sugeriam o dia seguinte.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/financeiro-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { HOJE, noiteEmBrasilia, ultimoEnvio } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import { FinBaixaSheet } from '@/Pages/Financeiro/Unificado/_components/FinBaixaSheet';
import { TituloCreateSheet } from '@/Pages/Financeiro/Unificado/_components/TituloCreateSheet';
import SheetNovaCobranca from '@/Pages/Financeiro/Cobranca/_components/SheetNovaCobranca';

const datas = () => [...document.querySelectorAll<HTMLInputElement>('input[type="date"]')].map((i) => i.value);

describe('UC-FUNI-20 · UC-COB-20 · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-FUNI-20');

  it('UC-FUNI-20 a baixa sugere a data de hoje', () => {
    render(
      <FinBaixaSheet
        open onClose={() => {}} planos={[]} contas={[{ id: 1, nome: 'Caixa' }]}
        lancamento={{ id: 42, kind: 'receivable', contraparte: 'Cliente Teste', valor: 100, valor_aberto: 100, plano_conta_id: null }}
      />,
    );
    expect(datas()).toEqual([HOJE]);
  });

  it('UC-FUNI-20 o título novo nasce com emissão e vencimento de hoje', () => {
    render(<TituloCreateSheet open onClose={() => {}} tipo="receber" categorias={[]} planos={[]} />);
    expect(datas().filter(Boolean)).not.toHaveLength(0);
    expect(new Set(datas().filter(Boolean))).toEqual(new Set([HOJE]));
  });

  it('UC-COB-20 a cobrança nova vai ao servidor vencendo 7 dias depois de hoje', () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data: [] }), { status: 200 })));
    render(<SheetNovaCobranca accounts={[{ id: 7, name: 'Conta teste', driver: 'inter' }] as never} onClose={() => {}} />);
    const avancar = () => fireEvent.click(screen.getByRole('button', { name: /Avançar/ }));
    fireEvent.click(screen.getByText('Boleto'));
    avancar();
    fireEvent.change(screen.getByPlaceholderText(/Busque pelo nome, CPF ou CNPJ/), { target: { value: 'Cliente Teste' } });
    avancar();
    const valor = screen.getByLabelText('Valor (R$)');
    fireEvent.focus(valor);
    fireEvent.change(valor, { target: { value: '10' } });
    fireEvent.blur(valor);
    avancar();
    fireEvent.click(screen.getByRole('button', { name: /Emitir cobrança/ }));
    expect(ultimoEnvio()?.dados.vencimento).toBe('2026-12-27');
  });
});
