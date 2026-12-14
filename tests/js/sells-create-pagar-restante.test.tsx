// Venda de balcão — "Pagar o restante em …" acrescenta o 2º pagamento com 1 clique.
//
// Cobre UC-S09 (resources/js/Pages/Sells/Create.casos.md). Fonte: teste de usabilidade por tarefa,
// T1 (memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md §7: "falta o método escolhido de
// 1 toque") e o protótipo da tela (prototipo-ui/cowork/Wagner/vendas-create-page.jsx, vc-pay-grid:
// o método é escolhido com 1 clique num cartão).
//
// O valor da linha nova NÃO é calculado aqui: vem do handleAddPayment da tela, que não mudou
// (`amount: Math.max(-saldoPagamento, 0)`). O componente só diz QUAL método.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-create-pagar-restante.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

import PagarRestanteEm from '@/Pages/Sells/_components/PagarRestanteEm';
import { metodosRapidos } from '@/Pages/Sells/_components/metodosRapidos';

// Formato que o UltimatePOS entrega em `paymentTypes` (TransactionUtil::payment_types).
const TIPOS = {
  cash: 'Dinheiro',
  card: 'Cartão',
  cheque: 'Cheque',
  bank_transfer: 'Transferência bancária',
  custom_pay_1: 'PIX',
  custom_pay_2: 'Boleto',
};

// Texto opaco: o componente só repete o que a tela formatou; não é valor de verdade.
const FALTA = 'falta-x';

afterEach(() => cleanup());

describe('UC-S09 · Pagar o restante com 1 clique', () => {
  it('UC-S09 oferece dinheiro, cartão e PIX, nessa ordem', () => {
    expect(metodosRapidos(TIPOS)).toEqual([
      ['cash', 'Dinheiro'],
      ['card', 'Cartão'],
      ['custom_pay_1', 'PIX'],
    ]);
  });

  it('UC-S09 empresa sem PIX cadastrado: só os métodos que existem', () => {
    expect(metodosRapidos({ cash: 'Dinheiro', card: 'Cartão' })).toEqual([
      ['cash', 'Dinheiro'],
      ['card', 'Cartão'],
    ]);
    expect(metodosRapidos({})).toEqual([]);
    expect(metodosRapidos(null)).toEqual([]);
  });

  it('UC-S09 1 clique em "Restante em Cartão" escolhe o cartão', () => {
    const escolher = vi.fn();
    render(<PagarRestanteEm paymentTypes={TIPOS} restanteTexto={FALTA} onEscolher={escolher} />);

    fireEvent.click(screen.getByRole('button', { name: 'Restante em Cartão' }));

    expect(escolher).toHaveBeenCalledTimes(1);
    expect(escolher).toHaveBeenCalledWith('card');
  });

  it('UC-S09 o grupo diz quanto falta e nenhum botão se chama "Adicionar pagamento"', () => {
    render(<PagarRestanteEm paymentTypes={TIPOS} restanteTexto={FALTA} onEscolher={() => {}} />);

    expect(screen.getByRole('group', { name: `Pagar o restante (${FALTA})` })).toBeTruthy();
    // O botão "Adicionar pagamento" da tela continua único: o roteiro T1 e quem usa o teclado
    // procuram por esse nome.
    expect(screen.queryAllByRole('button', { name: /Adicionar pagamento/i })).toHaveLength(0);
  });
});
