/**
 * Cancelar título com pagamento (decisão [W] 2026-12-10) — UC-FCAN-03, UC-FCAN-04 e UC-FCAN-05.
 *
 * Renderiza o `FinCancelarLoteSheet` de produção. Confere o que a pessoa vê: com só títulos
 * pagos selecionados, o botão Cancelar fica desabilitado e a explicação aparece; na seleção
 * mista, cancela só os livres e diz quantos ficam de fora e por quê. A trava real é no
 * servidor (`CancelarTituloComBaixaContratoTest`); aqui é a explicação na tela.
 */
import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { FinCancelarLoteSheet } from '@/Pages/Financeiro/Unificado/_components/FinCancelarLoteSheet';
import {
  MSG_CANCELAR_COM_PAGAMENTO,
  separarParaCancelar,
  type LancamentoParaCancelar,
} from '@/Pages/Financeiro/Unificado/_lib/cancelar-lote';

afterEach(cleanup);

const brl = (v: number) => `R$ ${v.toFixed(2)}`;
const lanc = (id: number, extra: Partial<LancamentoParaCancelar> = {}): LancamentoParaCancelar => ({
  id,
  status: 'aberto',
  valor: 100,
  valor_aberto: 100,
  tem_baixa_ativa: false,
  ...extra,
});

const botaoCancelar = () => screen.getByRole('button', { name: /^Cancelar \d+ título/ }) as HTMLButtonElement;

describe('Cancelar em lote — título com pagamento', () => {
  it('UC-FCAN-05: só título com pagamento ativo → botão desabilitado com a explicação', () => {
    const onConfirmar = vi.fn();
    render(
      <FinCancelarLoteSheet
        open
        onClose={() => {}}
        selecionados={[lanc(1, { status: 'parcial', valor_aberto: 40, tem_baixa_ativa: true })]}
        onConfirmar={onConfirmar}
        brl={brl}
      />,
    );

    const botao = botaoCancelar();
    expect(botao.disabled).toBe(true);
    expect(botao.getAttribute('title')).toBe(MSG_CANCELAR_COM_PAGAMENTO);
    expect(screen.getByRole('note').textContent).toBe(MSG_CANCELAR_COM_PAGAMENTO);
    fireEvent.click(botao);
    expect(onConfirmar).not.toHaveBeenCalled();
  });

  it('UC-FCAN-04: seleção mista cancela só os livres e conta os pulados com o motivo', () => {
    const onConfirmar = vi.fn();
    render(
      <FinCancelarLoteSheet
        open
        onClose={() => {}}
        selecionados={[
          lanc(1, { valor_aberto: 80 }),
          lanc(2, { status: 'parcial', valor_aberto: 30, tem_baixa_ativa: true }),
          lanc(3, { status: 'recebido', valor_aberto: 0, tem_baixa_ativa: true }),
        ]}
        onConfirmar={onConfirmar}
        brl={brl}
      />,
    );

    const botao = botaoCancelar();
    expect(botao.textContent).toContain('Cancelar 1 título');
    expect(botao.disabled).toBe(false);
    expect(screen.getByTestId('fin-cancelar-com-pagamento').textContent).toContain('1 selecionado com pagamento registrado');
    expect(screen.getByText(/R\$ 80\.00/)).toBeTruthy();
    expect(screen.queryByRole('note')).toBeNull();
    fireEvent.click(botao);
    expect(onConfirmar).toHaveBeenCalledTimes(1);
  });

  it('UC-FUNI-49: receber e pagar juntos não se somam na confirmação', () => {
    const { container } = render(
      <FinCancelarLoteSheet open onClose={() => {}} onConfirmar={() => {}} brl={brl}
        selecionados={[lanc(1, { kind: 'receivable', valor_aberto: 160 }), lanc(2, { kind: 'payable', valor_aberto: 999.99 })]} />,
    );
    const texto = (container.ownerDocument.body.textContent ?? '');
    expect(texto).toContain('com R$ 160.00 a receber e R$ 999.99 a pagar');
    expect(texto).not.toContain('1159.99');
  });

  it('UC-FCAN-03: título com pagamento estornado (tem_baixa_ativa=false) segue cancelável', () => {
    const r = separarParaCancelar([lanc(1, { tem_baixa_ativa: false }), lanc(2, { tem_baixa_ativa: true })]);
    expect(r.elegiveis.map((l) => l.id)).toEqual([1]);
    expect(r.comPagamento.map((l) => l.id)).toEqual([2]);
    expect(r.total).toBe(100);
  });
});
