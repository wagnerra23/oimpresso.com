// Consulta de vendas — pílula de prazo na coluna Pagamento.
//
// [L] 2026-12-17: a pílula compacta mostrava "● —" (em dia, sem prazo) e "-5d", que não diziam
// nada. O rótulo vai por extenso e a pílula some quando não há vencimento a mostrar.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml), passo próprio.
// Comando: npx vitest run tests/js/sells-index-prazo-pagamento.test.ts

import { describe, it, expect } from 'vitest';
import { slaShort, temPrazoAMostrar } from '@/Pages/Sells/_components/prazoPagamento';

describe('rótulo curto do prazo', () => {
  it('diz o vencimento por extenso', () => {
    expect(slaShort('fresh', 12)).toBe('vence em 12d');
    expect(slaShort('warning', 3)).toBe('vence em 3d');
    expect(slaShort('warning', 0)).toBe('vence hoje');
  });

  it('atraso sai como "atrasada Nd", sem sinal de menos', () => {
    expect(slaShort('overdue', -5)).toBe('atrasada 5d');
  });

  it('sem prazo e paga não viram traço nem glifo', () => {
    expect(slaShort('fresh', null)).toBe('sem prazo');
    expect(slaShort('paid', null)).toBe('paga');
  });
});

describe('quando a pílula aparece', () => {
  it('aparece com vencimento em aberto', () => {
    expect(temPrazoAMostrar({ sla_kind: 'fresh', days_to_due: 12 })).toBe(true);
    expect(temPrazoAMostrar({ sla_kind: 'overdue', days_to_due: -5 })).toBe(true);
  });

  it('some na venda sem prazo (era o "● —") e na venda paga', () => {
    expect(temPrazoAMostrar({ sla_kind: 'fresh', days_to_due: null })).toBe(false);
    expect(temPrazoAMostrar({ sla_kind: 'paid', days_to_due: 4 })).toBe(false);
  });
});
