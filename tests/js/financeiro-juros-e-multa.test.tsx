// UC-VLOJ-139 a 143 na gaveta "Receber lançamento": a tela propõe principal + multa + juros e mostra a conta.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';

const enviado = vi.fn();
vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: Record<string, unknown>) => {
    const [data, setDataState] = useState(inicial);
    let muda = (d: Record<string, unknown>) => d;
    return {
      data, errors: {}, processing: false,
      setData: (k: string | Record<string, unknown>, v?: unknown) => setDataState((d) => (typeof k === 'string' ? { ...d, [k]: v } : k)),
      transform: (f: typeof muda) => { muda = f; },
      post: (url: string) => enviado(url, muda(data)),
    };
  },
  router: { post: vi.fn() },
  Link: ({ href, children }: any) => <a href={href}>{children}</a>,
}));

import { FinBaixaSheet } from '@/Pages/Financeiro/Unificado/_components/FinBaixaSheet';
import { calcularAcrescimo } from '@/Pages/Financeiro/Unificado/_lib/acrescimo';

const semEspaco = (t: string | null | undefined) => (t ?? '').replace(/\s/g, ' ');
const haDias = (n: number) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
const gaveta = (acrescimo: { multa_pct: number; juros_mes_pct: number; pode_dispensar: boolean } | null, kind: 'receivable' | 'payable' = 'receivable') =>
  render(
    <FinBaixaSheet open onClose={() => {}} contas={[{ id: 1, nome: 'Caixa' }]} planos={[]} acrescimo={acrescimo}
      lancamento={{ id: 9, kind, contraparte: 'Cliente Fictícia', valor: 100, valor_aberto: 100, plano_conta_id: null, vencimento: haDias(30) }} />,
  );
const valor = () => semEspaco((screen.getByLabelText(/^Valor/) as HTMLInputElement).value);

afterEach(() => { cleanup(); enviado.mockClear(); });

describe('conta de multa e juros, igual à do servidor', () => {
  it('100,00 há 30 dias a 2% e 8% = 2,00 + 8,00; 250,00 há 11 dias a 1,99% = 5,00 + 1,82', () => {
    expect(calcularAcrescimo(10000, '2026-11-24', '2026-12-24', { multa_pct: 2, juros_mes_pct: 8 })).toEqual({ dias: 30, multa: 200, juros: 800 });
    expect(calcularAcrescimo(25000, '2026-12-13', '2026-12-24', { multa_pct: 2, juros_mes_pct: 1.99 })).toEqual({ dias: 11, multa: 500, juros: 182 });
  });
  it('em dia é zero; o resto de uma baixa em partes não paga multa de novo', () => {
    expect(calcularAcrescimo(10000, '2026-12-24', '2026-12-24', { multa_pct: 2, juros_mes_pct: 8 }).multa).toBe(0);
    expect(calcularAcrescimo(5000, '2026-11-24', '2027-01-08', { multa_pct: 2, juros_mes_pct: 8 }, '2026-12-24')).toEqual({ dias: 45, multa: 0, juros: 200 });
  });
});

describe('gaveta de recebimento', () => {
  it('ligada: propõe 110,00, mostra a conta e envia o total', () => {
    gaveta({ multa_pct: 2, juros_mes_pct: 8, pode_dispensar: false });
    expect(valor()).toBe('R$ 110,00');
    expect(semEspaco(document.querySelector('[data-contract="acrescimo-por-atraso"]')?.textContent)).toContain('Vencida há 30 dias: R$ 100,00 + multa R$ 2,00 + juros R$ 8,00 = R$ 110,00');
    expect(screen.queryByLabelText('Dispensar multa e juros')).toBeNull();
    fireEvent.click(screen.getByText('Confirmar recebimento'));
    expect(enviado.mock.calls[0]?.[1]).toMatchObject({ valor_baixa: 110 });
    expect(enviado.mock.calls[0]?.[1]).not.toHaveProperty('dispensar_acrescimo');
  });
  it('com permissão, dispensar volta o valor para 100,00 e avisa o servidor', () => {
    gaveta({ multa_pct: 2, juros_mes_pct: 8, pode_dispensar: true });
    fireEvent.click(screen.getByLabelText('Dispensar multa e juros'));
    expect(valor()).toBe('R$ 100,00');
    fireEvent.click(screen.getByText('Confirmar recebimento'));
    expect(enviado.mock.calls[0]?.[1]).toMatchObject({ valor_baixa: 100, dispensar_acrescimo: 1 });
  });
  it('desligada, ou conta a pagar: a gaveta de sempre', () => {
    gaveta(null);
    expect(valor()).toBe('R$ 100,00');
    expect(document.querySelector('[data-contract="acrescimo-por-atraso"]')).toBeNull();
    fireEvent.click(screen.getByText('Confirmar recebimento'));
    expect(Object.keys(enviado.mock.calls[0]?.[1] as object).sort()).toEqual(['conta_bancaria_id', 'data_baixa', 'idempotency_key', 'meio_pagamento', 'plano_conta_id', 'valor_baixa']);
    cleanup();
    gaveta({ multa_pct: 2, juros_mes_pct: 8, pode_dispensar: true }, 'payable');
    expect(valor()).toBe('R$ 100,00');
  });
});
