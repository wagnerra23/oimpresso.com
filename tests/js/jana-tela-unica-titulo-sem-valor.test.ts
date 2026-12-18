// Tarefas: o valor aparece uma vez só, ao lado, e não no título ([W] 2026-12-18).
import { describe, expect, it } from 'vitest';
import { quantasParcelas, tituloSemValor } from '@/Pages/Jana/_components/unica/tituloDoCartao';

describe('título do cartão sem o valor', () => {
  it('tira o valor e a contagem do título antigo de cobrança', () => {
    expect(tituloSemValor('Cobrar Gráfica Alfa: R$ 9.300,60 em 6 títulos vencidos')).toBe('Cobrar Gráfica Alfa');
    expect(tituloSemValor('Cobrar Loja Beta: R$ 1.200,00 em 1 título vencido')).toBe('Cobrar Loja Beta');
  });

  it('não mexe em título novo nem em título de outra ação', () => {
    expect(tituloSemValor('Cobrar Gráfica Alfa')).toBe('Cobrar Gráfica Alfa');
    expect(tituloSemValor('Revisar caixa: furo de R$ 1.000,00 previsto a partir de 20/12')).toBe('Revisar caixa: furo de R$ 1.000,00 previsto a partir de 20/12');
    expect(tituloSemValor('Retomar orçamento 12 de Beta: R$ 500,00 parado há 9 dias')).toBe('Retomar orçamento 12 de Beta: R$ 500,00 parado há 9 dias');
  });

  it('a contagem de parcelas vai para a linha de baixo', () => {
    expect(quantasParcelas(6)).toBe('6 parcelas vencidas');
    expect(quantasParcelas(1)).toBe('1 parcela vencida');
    expect(quantasParcelas(null)).toBeNull();
    expect(quantasParcelas(0)).toBeNull();
  });
});
