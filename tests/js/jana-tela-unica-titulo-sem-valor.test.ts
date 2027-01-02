// Tarefas: o valor aparece uma vez só, ao lado, e não no título ([W] 2026-12-18).
import { describe, expect, it } from 'vitest';
import { quantasParcelas, tituloSemValor } from '@/Pages/Jana/_components/unica/tituloDoCartao';

describe('título do cartão sem o valor', () => {
  it('tira o valor e a contagem do título antigo de cobrança', () => {
    expect(tituloSemValor('Cobrar Gráfica Alfa: R$ 9.300,60 em 6 títulos vencidos')).toBe('Cobrar Gráfica Alfa');
    expect(tituloSemValor('Cobrar Loja Beta: R$ 1.200,00 em 1 título vencido')).toBe('Cobrar Loja Beta');
  });

  it('sem valor ao lado, não mexe em título novo nem em título de outra ação', () => {
    expect(tituloSemValor('Cobrar Gráfica Alfa')).toBe('Cobrar Gráfica Alfa');
    expect(tituloSemValor('Revisar caixa: furo de R$ 1.000,00 previsto a partir de 20/12')).toBe('Revisar caixa: furo de R$ 1.000,00 previsto a partir de 20/12');
    expect(tituloSemValor('Retomar orçamento 12 de Beta: R$ 500,00 parado há 9 dias')).toBe('Retomar orçamento 12 de Beta: R$ 500,00 parado há 9 dias');
  });

  it('UC-JUNICA-102 · tira o valor que a linha já mostra ao lado', () => {
    expect(tituloSemValor('Revisar caixa: furo de R$ 1.000,00 previsto a partir de 20/12', 1000)).toBe('Revisar caixa: furo previsto a partir de 20/12');
    expect(tituloSemValor('Retomar orçamento 12 de Beta: R$ 500,00 parado há 9 dias', 500)).toBe('Retomar orçamento 12 de Beta: parado há 9 dias');
    expect(tituloSemValor('Orçamento da OS 502 espera resposta há 13 dias e o link venceu, R$ 1.200,00', 1200)).toBe('Orçamento da OS 502 espera resposta há 13 dias e o link venceu');
    expect(tituloSemValor('Aprovar pagamento: Papelaria, R$ 500,00, vence amanhã', 500)).toBe('Aprovar pagamento: Papelaria, vence amanhã');
  });

  it('UC-JUNICA-102 · guarda o valor diferente do que está ao lado e o que a frase precisa', () => {
    expect(tituloSemValor('Revisar caixa: furo de R$ 1.000,00 previsto a partir de 20/12', 900)).toContain('R$ 1.000,00');
    expect(tituloSemValor('Retomar orçamento 12: R$ 1.500,00 parado há 9 dias', 500)).toContain('R$ 1.500,00');
    for (const t of ['Revisar preço de Banner: R$ 500,00 de prejuízo em 3 vendas nos últimos 30 dias', 'Repor estoque: 2 itens abaixo do mínimo, R$ 500,00 em vendas em risco', 'Lembrar Beta: R$ 500,00 em 2 títulos, o primeiro vence amanhã']) {
      expect(tituloSemValor(t, 500)).toBe(t);
    }
  });

  it('UC-JUNICA-102 · R$ 0,00 nunca aparece no título', () => {
    expect(tituloSemValor('Avisar Gráfica Alfa: OS-602 atrasada há 3 dias, R$ 0,00')).toBe('Avisar Gráfica Alfa: OS-602 atrasada há 3 dias');
    expect(tituloSemValor('Avisar Gráfica Alfa: OS-602 atrasada há 3 dias, R$ 500,00')).toContain('R$ 500,00');
  });

  it('a contagem de parcelas vai para a linha de baixo', () => {
    expect(quantasParcelas(6)).toBe('6 parcelas vencidas');
    expect(quantasParcelas(1)).toBe('1 parcela vencida');
    expect(quantasParcelas(null)).toBeNull();
    expect(quantasParcelas(0)).toBeNull();
  });
});
