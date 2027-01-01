// UC-VCAN-20 — a pergunta do "Cancelar" diz em português o que acontece, e só fala em avisar o cliente quando avisa.
// Âncora: resources/js/Pages/Sells/Show.casos.md.

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('sonner', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));

import FsmActionPanel from '@/Pages/Sells/_components/FsmActionPanel';

const acao = (key: string, has_side_effect = true) => ({
  key, label: 'Cancelar', target_stage: { key: 'cancelado', name: 'Cancelado', color: null }, is_critical: true,
  requires_confirmation: true, exige_motivo: false, has_side_effect, can_execute: true,
});

async function abrir(a: ReturnType<typeof acao>) {
  vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 200, json: async () => ({
    transaction_id: 7, in_pipeline: true, process: { name: 'Gráfica · Orçamento e venda' },
    current_stage: { key: 'aprovado', name: 'Aprovado', color: null, is_terminal: false, is_cancelled: false },
    stages: [{ key: 'aprovado', name: 'Aprovado', is_terminal: false, is_cancelled: false }, { key: 'cancelado', name: 'Cancelado', is_terminal: true, is_cancelled: true }],
    actions: [a],
  }) }) as Response));
  render(<FsmActionPanel saleId={7} enabled />);
  fireEvent.click(await screen.findByRole('button', { name: /Cancelar/ }));
  await screen.findByText(a.key.startsWith('cancelar') ? 'Cancelar esta venda?' : /^Confirmar: /);
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('Cancelar a venda pela gaveta', () => {
  it('UC-VCAN-20 no fluxo pronto diz o que volta e não promete aviso ao cliente', async () => {
    await abrir(acao('cancelar'));
    expect(screen.getByText(/O estoque volta e a conta a receber é cancelada/)).toBeTruthy();
    expect(screen.queryByText(/aviso|notificação|efeitos colaterais/)).toBeNull();
    // Um botão volta, o outro cancela: "Cancelar" não aparece com dois sentidos.
    expect(screen.getByRole('button', { name: 'Voltar' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Cancelar a venda' })).toBeTruthy();
  });

  it('UC-VCAN-20 no fluxo antigo, que avisa, a pergunta conta isso', async () => {
    await abrir(acao('cancelar_venda'));
    expect(screen.getByText(/O cliente pode receber um aviso/)).toBeTruthy();
  });

  it('as outras ações com efeito seguem com o texto de antes', async () => {
    await abrir(acao('faturar'));
    expect(screen.getByText(/efeitos colaterais/)).toBeTruthy();
  });
});
