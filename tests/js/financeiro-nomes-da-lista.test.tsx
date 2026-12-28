// UC-FUNI-38 · A lista chama a venda pelo número dela, conta no singular e diz quanto falta da parcial.
// @covers-us US-FIN-102
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { visit: (u: string) => visit(u) } }));

import { FinCrossLinkify } from '@/Pages/Financeiro/Unificado/_components/FinCrossLinkify';
import { FinPartyHistory } from '@/Pages/Financeiro/Unificado/_components/FinPartyHistory';
import { faltaDaParcial, quemE, semMarcaDaOrigem, titulos } from '@/Pages/Financeiro/Unificado/_lib/nomes';

afterEach(cleanup);

describe('UC-FUNI-38 · nomes da lista', () => {
  it('mostra "Venda 1001" e continua abrindo a venda certa', () => {
    render(<FinCrossLinkify text="Padaria Teste · #V-5" nomes={{ '#V-5': 'Venda 1001' }} />);
    expect(screen.queryByText('#V-5')).toBeNull();
    fireEvent.click(screen.getByText('Venda 1001'));
    expect(visit).toHaveBeenCalledWith('/sells/5');
  });

  it('sem o nome, a marca sai como está', () => {
    render(<FinCrossLinkify text="Banner #OS-7" />);
    expect(screen.getByText('#OS-7')).toBeTruthy();
  });

  it('a contraparte sai sem a marca', () => {
    expect(semMarcaDaOrigem('Padaria Teste · #V-5', { '#V-5': 'Venda 1001' })).toBe('Padaria Teste');
    expect(semMarcaDaOrigem('#V-5', { '#V-5': 'Venda 1001' })).toBe('Venda 1001');
    expect(semMarcaDaOrigem('Padaria Teste', null)).toBe('Padaria Teste');
  });

  it('conta no singular e no plural', () => {
    expect([titulos(0), titulos(1), titulos(2)]).toEqual(['0 títulos', '1 título', '2 títulos']);
  });

  it('a parcial diz quanto falta; a aberta e a quitada, não', () => {
    const base = { valor: 2000, valor_aberto: 1000, status: 'vencendo', tem_baixa_ativa: true };
    expect(faltaDaParcial(base)).toBe(1000);
    expect(faltaDaParcial({ ...base, valor_aberto: 2000, tem_baixa_ativa: false })).toBeNull();
    expect(faltaDaParcial({ ...base, status: 'recebido', valor_aberto: 0 })).toBeNull();
  });
});

describe('UC-FUNI-42 · Contraparte mostra a pessoa', () => {
  const texto = 'Ana Teste · Sistema Básico · RB-7-2031-01';

  it('mostra o nome do cadastro; sem ele, o texto gravado sem a marca da venda', () => {
    expect(quemE({ contraparte: texto, pessoa: 'Ana Teste' })).toBe('Ana Teste');
    expect(quemE({ contraparte: 'Padaria Teste · #V-5', pessoa: null, referencias: { '#V-5': 'Venda 1001' } })).toBe('Padaria Teste');
  });

  it('o histórico diz o nome da pessoa', () => {
    render(<FinPartyHistory currentRow={{ id: 1, contraparte: quemE({ contraparte: texto, pessoa: 'Ana Teste' }) }} all={[]} />);
    expect(screen.getByText('Ana Teste')).toBeTruthy();
  });
});
