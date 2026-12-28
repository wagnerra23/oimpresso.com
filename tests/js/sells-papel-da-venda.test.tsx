// Os papéis da venda: a folha é filha direta do <body>, com os dados da empresa, e a conta fecha com o total gravado.
//
// Cobre UC-VSHOW-42 e UC-VSHOW-43 (resources/js/Pages/Sells/Show.casos.md). O papel de verdade é provado no navegador por
// `e2e/sells-venda-impressa.spec.ts`; aqui se prova a condição de que a regra de impressão depende.

import { describe, it, expect, afterEach } from 'vitest';
import { render, cleanup, within } from '@testing-library/react';
import SaleReciboPrint80mm from '@/Pages/Sells/_components/SaleReciboPrint80mm';
import SaleOrcamentoA4 from '@/Pages/Sells/_components/SaleOrcamentoA4';
import SaleTranscriptPDF from '@/Pages/Sells/_components/SaleTranscriptPDF';
import { contaDoPapel, linhasDoPapel, pagamentosDoPapel } from '@/Pages/Sells/_components/papel-da-venda';

afterEach(cleanup);

const venda = {
  id: 7, invoice_no: 'V-7', transaction_date: '2026-12-01 10:00:00', final_total: 190, total_paid: 100, payment_status: 'partial',
  customer: { id: 1, name: 'Cliente Fictício', mobile: null, email: null }, location: { id: 1, name: 'Matriz' },
};
const empresa = { nome: 'Gráfica Fictícia', cnpj: '11.222.333/0001-81', ie: null, endereco: 'Rua das Provas, 5 · Tubarão/SC', telefone: null, email: null, site: null }; // pii-allowlist (número fictício de teste)
const linhas = [{ id: 1, nome: 'Banner', codigo: 'BAN-1', quantidade: 2, unidade: 'un', unitario: 100, total: 200 }];
const pagamentos = [
  { id: 1, amount: 60, method: 'custom_pay_1', paid_on: null, note: null },
  { id: 2, amount: 50, method: 'cash', paid_on: null, note: null },
  { id: 3, amount: 10, method: 'cash', paid_on: null, note: null, troco: true },
];
const semFazerNada = () => undefined;

function folha(): HTMLElement {
  const folhas = [...document.body.children].filter((f) => f.classList.contains('vd-folha'));
  expect(folhas, 'uma folha, filha direta do body').toHaveLength(1);
  return folhas[0] as HTMLElement;
}

describe('UC-VSHOW-42 · a folha que vai para o papel é filha direta do body', () => {
  it('recibo de 80mm, na bobina, e some ao fechar', () => {
    const { unmount } = render(<SaleReciboPrint80mm headline={venda} empresa={empresa} onClose={semFazerNada} detail={{ linhas, payments: pagamentos, frete: 0 }} />);
    expect(folha().className).toContain('vd-folha--bobina');
    expect(folha().querySelector('.vd-receipt-paper')).not.toBeNull();
    expect(folha().querySelector('button')).toBeNull();
    unmount();
    expect(document.querySelector('.vd-folha')).toBeNull();
  });

  it('orçamento A4', () => {
    render(<SaleOrcamentoA4 headline={venda} empresa={empresa} onClose={semFazerNada} detail={{ linhas, frete: 0, notes: null }} />);
    expect(folha().className).toContain('vd-folha--a4');
    expect(folha().querySelector('.vd-orc-page')).not.toBeNull();
  });

  it('resumo, mesmo aberto de dentro da gaveta; fechado, não há folha', () => {
    const dados = { ...venda, customer_name: 'Cliente Fictício', business_name: 'Gráfica Fictícia', payments: pagamentos,
      lines: [{ id: 1, product_name: 'Banner', product_sku: 'BAN-1', quantity: 2, unit_price: 100, subtotal: 200 }] };
    const { rerender } = render(<div role="dialog"><SaleTranscriptPDF venda={dados} open onClose={semFazerNada} /></div>);
    expect(folha().querySelector('.vd-transcript-page')).not.toBeNull();
    expect(within(folha()).getByText('Pix + Dinheiro')).toBeTruthy();
    expect(within(folha()).queryByText('ATENDIDO POR')).toBeNull();
    rerender(<div role="dialog"><SaleTranscriptPDF venda={dados} open={false} onClose={semFazerNada} /></div>);
    expect(document.querySelector('.vd-folha')).toBeNull();
  });
});

describe('UC-VSHOW-43 · o papel diz o que está gravado, e a conta fecha', () => {
  it('sai o cadastro da empresa; o que falta no cadastro não vira linha', () => {
    render(<SaleOrcamentoA4 headline={venda} empresa={empresa} onClose={semFazerNada} detail={{ linhas, frete: 0, notes: 'Entrega em 10 dias.' }} />);
    const texto = folha().textContent ?? '';
    expect(texto).toContain('Gráfica Fictícia');
    expect(texto).toContain('CNPJ 11.222.333/0001-81'); // pii-allowlist (número fictício de teste)
    expect(texto).toContain('Rua das Provas, 5');
    expect(texto).toContain('Entrega em 10 dias.');
    expect(texto).not.toMatch(/IE |null|undefined|Válido até|Prazo de entrega|impostos/);
  });

  it('sem observação na venda, o orçamento não promete condição nenhuma', () => {
    render(<SaleOrcamentoA4 headline={venda} empresa={empresa} onClose={semFazerNada} detail={{ linhas, frete: 0, notes: null }} />);
    expect(folha().querySelector('.vd-orc-cond')).toBeNull();
  });

  it('o recibo lista cada forma de pagamento já sem o troco e o que falta pagar', () => {
    render(<SaleReciboPrint80mm headline={venda} empresa={empresa} onClose={semFazerNada} detail={{ linhas, payments: pagamentos, frete: 0 }} />);
    const texto = (folha().textContent ?? '').replace(/R\$\s/g, '=');
    expect(texto).toContain('PIX=60,00');
    expect(texto).toContain('DINHEIRO=40,00');
    expect(texto).toContain('FALTA PAGAR=90,00');
    expect(texto).toContain('DESCONTO-=10,00');
  });

  it('itens, frete e diferença somam sempre o total gravado', () => {
    for (const [itens, total, frete] of [[[200], 190, 0], [[200], 200, 0], [[100, 50.5], 171, 20], [[33.33, 33.33, 33.33], 100, 0]] as const) {
      const conta = contaDoPapel(itens.map((t) => ({ total: t })), total, frete);
      if (conta.length) expect(conta.reduce((s, l) => s + l.valor, 0)).toBeCloseTo(total, 2);
      else expect(itens.reduce((s, t) => s + t, 0)).toBeCloseTo(total, 2);
    }
  });

  it('item importado sem cadastro e mão de obra entram na lista', () => {
    const lista = linhasDoPapel({
      lines: [{ id: 1, product_name: 'Camiseta', variacao: 'P · Azul', product_sku: 'C1', quantity: 2, subtotal: 80, unit: 'un' }],
      itens_texto: [{ id: 9, codigo: 'PS2', descricao: 'Placa PS', quantidade: 3, unidade: 'UN', valor_unitario: 10 }],
      valores_a_parte: [{ nome: 'Mão de obra', valor: 50 }],
    });
    expect(lista.map((l) => [l.nome, l.total])).toEqual([['Camiseta · P · Azul', 80], ['Placa PS', 30], ['Mão de obra', 50]]);
  });

  it('forma repetida soma numa linha só', () => {
    expect(pagamentosDoPapel([{ amount: 10, method: 'cash' }, { amount: 5, method: 'cash' }])).toEqual([{ forma: 'Dinheiro', valor: 15 }]);
  });
});
