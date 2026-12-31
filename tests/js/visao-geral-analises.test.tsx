// UC-DASH-24 e UC-DASH-25 — os números do Painel da Jana na Visão geral: o que a tela mostra com cada resposta do servidor.
// Não prova medida nem cor (jsdom não resolve CSS): isso fica para a conferência depois do deploy.

import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen, within } from '@testing-library/react';
import AnalisesPainel, { type Analises } from '@/Pages/Home/_components/AnalisesPainel';

afterEach(cleanup);

const CHEIO: Analises = {
  ticket: 150,
  vendas: 3,
  vencido: {
    total: 430,
    vendas: 3,
    faixas: [
      { faixa: 'Até 30 dias', valor: 180 },
      { faixa: '31 a 90 dias', valor: 250 },
      { faixa: '91 dias a 1 ano', valor: 0 },
      { faixa: 'Mais de 1 ano', valor: 0 },
    ],
  },
  clientes: [{ id: 1, nome: 'Cliente Dois', total: 350, parte: 78 }],
  formas: [{ forma: 'Dinheiro', total: 120, parte: 55 }],
  sumidos: [{ id: 2, nome: 'Cliente Sumido', total: 500, dias: 400 }],
};

describe('Visão geral · números do Painel da Jana', () => {
  it('UC-DASH-24 · mostra os quatro cartões, cada um com o seu número', () => {
    render(<AnalisesPainel analises={CHEIO} />);
    const cartao = (nome: string) => within(screen.getByRole('region', { name: nome }));
    expect(cartao('Vencido').getByText(/430,00/)).toBeTruthy();
    expect(cartao('Vencido').getByText('3 vendas')).toBeTruthy();
    expect(cartao('Vencido').getAllByRole('listitem')).toHaveLength(4);
    expect(cartao('Melhores clientes').getByText('Cliente Dois')).toBeTruthy();
    expect(cartao('Formas de pagamento').getByText('55%')).toBeTruthy();
    expect(cartao('Pararam de comprar').getByText('400 dias')).toBeTruthy();
  });

  it('UC-DASH-25 · sem Jana Pro fica só o vencido, sem cartão vazio no lugar dos outros', () => {
    render(<AnalisesPainel analises={{ ...CHEIO, clientes: null, formas: null, sumidos: null }} />);
    expect(screen.getAllByRole('region')).toHaveLength(1);
    expect(screen.getByRole('region', { name: 'Vencido' })).toBeTruthy();
  });

  it('UC-DASH-24 · empresa sem venda lê uma frase, não um zero em vermelho', () => {
    render(
      <AnalisesPainel
        analises={{ ticket: null, vendas: 0, vencido: { total: 0, vendas: 0, faixas: [] }, clientes: [], formas: [], sumidos: [] }}
      />,
    );
    expect(screen.getByText('Nenhuma venda vencida.')).toBeTruthy();
    expect(screen.getByText('Nenhuma venda no período.')).toBeTruthy();
    expect(screen.getByText('Nenhum pagamento lançado nas vendas.')).toBeTruthy();
    expect(screen.getByText('Nenhum cliente sumiu.')).toBeTruthy();
  });
});
