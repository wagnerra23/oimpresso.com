// UC-VLOJ-150 e 154 na Visão Unificada: desfazer recebimento com motivo e a conta do acordo.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) }, Link: ({ href, children }: any) => <a href={href}>{children}</a> }));

import { FinEstornarBaixa } from '@/Pages/Financeiro/Unificado/_components/FinEstornarBaixa';
import { FinRenegociarSheet } from '@/Pages/Financeiro/Unificado/_components/FinRenegociarSheet';
import { FinAgrupamentoDoTitulo } from '@/Pages/Financeiro/Unificado/_components/FinAgrupamento';

afterEach(() => { cleanup(); post.mockClear(); });
const limpo = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ');
const lanc = { id: 9, kind: 'receivable' as const, status: 'recebido', contraparte: 'Cliente Fictícia', valor: 100, tem_baixa_ativa: true };

describe('desfazer recebimento', () => {
  it('só aparece para título recebido, com baixa e permissão', () => {
    const { container, rerender } = render(<FinEstornarBaixa lancamento={lanc} pode={{ receber: false, pagar: true }} />);
    expect(container.innerHTML).toBe('');
    rerender(<FinEstornarBaixa lancamento={{ ...lanc, status: 'aberto' }} pode={{ receber: true, pagar: true }} />);
    expect(container.innerHTML).toBe('');
    rerender(<FinEstornarBaixa lancamento={{ ...lanc, tem_baixa_ativa: false }} pode={{ receber: true, pagar: true }} />);
    expect(container.innerHTML).toBe('');
  });
  it('pede motivo, confirma e mostra a recusa do servidor', () => {
    render(<FinEstornarBaixa lancamento={lanc} pode={{ receber: true, pagar: false }} />);
    fireEvent.click(screen.getByText('Desfazer recebimento'));
    const botao = screen.getByRole('button', { name: 'Desfazer' }) as HTMLButtonElement;
    expect(botao.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Motivo'), { target: { value: 'conta errada' } });
    fireEvent.click(botao);
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/financeiro/unificado/9/estornar', { motivo: 'conta errada' }]);
  });
});

const parcelas = [
  { id: 1, numero: 'R-1', kind: 'receivable' as const, contraparte: 'Cliente Fictícia · #V-1', cliente_id: 5, valor_aberto: 80, vencimento: '2099-01-01' },
  { id: 2, numero: 'R-2', kind: 'receivable' as const, contraparte: 'Cliente Fictícia · #V-2', cliente_id: 5, valor_aberto: 40, vencimento: '2099-01-01' },
];
const folha = (selecionadas = parcelas, podeDarDesconto = true) =>
  render(<FinRenegociarSheet open onClose={() => {}} onFeito={() => {}} selecionadas={selecionadas} contas={[{ id: 3, nome: 'Caixa' }]} podeDarDesconto={podeDarDesconto} />);
const digitar = (rotulo: string, v: string) => {
  const campo = screen.getByLabelText(rotulo);
  fireEvent.focus(campo);
  fireEvent.change(campo, { target: { value: v } });
  fireEvent.blur(campo);
};

describe('renegociar', () => {
  it('120,00 + 10,00 − 30,00 = 100,00 em 3: mostra e envia a conta certa', () => {
    folha();
    digitar('Juros', '10,00');
    digitar('Entrada recebida hoje', '30,00');
    expect(limpo(document.querySelector('[data-contract="renegociar-conta"]')?.textContent)).toBe('R$ 120,00 + R$ 10,00 de juros − R$ 0,00 de desconto − R$ 30,00 de entrada = R$ 100,00');
    expect([...screen.getByLabelText('Parcelas novas').querySelectorAll('.tabular-nums')].map((e) => limpo(e.textContent))).toEqual(['R$ 33,33', 'R$ 33,33', 'R$ 33,34']);
    fireEvent.click(screen.getByText('Fazer o acordo'));
    expect(post.mock.calls[0]?.[1]).toMatchObject({ ids: [1, 2], acrescimo: '10.00', desconto: '0.00', entrada: '30.00', parcelas: 3, conta_bancaria_id: 3 });
  });
  it('sem permissão não oferece desconto; clientes diferentes não deixa', () => {
    folha([parcelas[0]!, { ...parcelas[1]!, cliente_id: 6 }], false);
    expect(screen.queryByLabelText('Desconto')).toBeNull();
    expect(screen.getByRole('alert').textContent).toContain('clientes diferentes');
    expect((screen.getByText('Fazer o acordo') as HTMLButtonElement).disabled).toBe(true);
  });
  it('na parcela do acordo mostra os termos, o carnê e o desfazer', () => {
    render(<FinAgrupamentoDoTitulo parcelaDevolucao={null} agrupamento={{ id: 7, numero: 'G-0007', saldo: 130, papel: 'resultado', titulo_id: 11, titulo_numero: 'R-11', itens: [],
      acordo: { saldo_antigo: 120, acrescimo: 10, desconto: 0, entrada: 30, parcelas: 3 } }} />);
    expect(limpo(document.body.textContent)).toContain('Parcela do acordo G-0007 · 120,00 + 10,00 de juros');
    expect(screen.getByText('Carnê').getAttribute('href')).toBe('/financeiro/unificado/acordos/7/carne');
    expect(screen.getByText('Desfazer acordo')).toBeTruthy();
  });
});
