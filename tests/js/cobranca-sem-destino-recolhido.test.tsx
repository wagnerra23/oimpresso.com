/**
 * UC-COB-08 — o aviso dos boletos pagos que não baixaram nenhum título abre RECOLHIDO.
 *
 * Decisão [W] 2026-12-09: uma linha com a quantidade e o total; a lista (data, cliente,
 * título, motivo, valor e as ações) só aparece ao clicar em "Ver pagamentos". O botão diz
 * o estado por `aria-expanded` e aponta a lista por `aria-controls`.
 *
 * Importa o componente de produção; o mock cobre só o `@inertiajs/react` (Link/router).
 */
import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
  router: { post: vi.fn(), reload: vi.fn() },
}));

import { router } from '@inertiajs/react';
import PagamentosSemDestino from '@/Pages/Financeiro/Cobranca/_components/PagamentosSemDestino';

const dados = {
  qtd: 2,
  total: 30,
  itens: [
    { id: 1, cobranca_id: 11, titulo_id: 101, titulo_numero: 'R-101', titulo_href: '/financeiro/unificado/101', cliente: 'Cliente A', motivo: 'titulo_cancelado', valor_pago: 10, valor_restante: 10, precisa_conta: false, paga_em: '2026-12-08' },
    { id: 2, cobranca_id: 12, titulo_id: 102, titulo_numero: 'R-102', titulo_href: '/financeiro/unificado/102', cliente: 'Cliente B', motivo: 'titulo_quitado', valor_pago: 20, valor_restante: 20, precisa_conta: false, paga_em: '2026-12-07' },
  ],
};

afterEach(() => { cleanup(); vi.clearAllMocks(); });

describe('UC-COB-08 · aviso de boletos pagos sem título', () => {
  it('abre recolhido: quantidade e total numa linha, sem a lista nem as ações', () => {
    render(<PagamentosSemDestino dados={dados} />);
    expect(screen.getByText('2 boletos pagos que não baixaram nenhum título')).toBeTruthy();
    const botao = screen.getByRole('button', { name: 'Ver pagamentos' });
    expect(botao.getAttribute('aria-expanded')).toBe('false');
    expect(botao.getAttribute('aria-controls')).toBe('cob-sem-destino-lista');
    expect(screen.queryByText('Cliente A')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Baixar em outro título' })).toBeNull();
  });

  it('ao clicar em "Ver pagamentos" mostra cada pagamento com as ações, e "Esconder" recolhe de novo', () => {
    render(<PagamentosSemDestino dados={dados} />);
    fireEvent.click(screen.getByRole('button', { name: 'Ver pagamentos' }));
    const esconder = screen.getByRole('button', { name: 'Esconder' });
    expect(esconder.getAttribute('aria-expanded')).toBe('true');
    expect(document.getElementById('cob-sem-destino-lista')).not.toBeNull();
    expect(screen.getByText('Cliente A')).toBeTruthy();
    expect(screen.getAllByRole('button', { name: 'Baixar em outro título' })).toHaveLength(2);
    fireEvent.click(esconder);
    expect(screen.queryByText('Cliente A')).toBeNull();
  });

  it('sem pendência não renderiza nada', () => {
    const { container } = render(<PagamentosSemDestino dados={{ qtd: 0, total: 0, itens: [] }} />);
    expect(container.innerHTML).toBe('');
  });
});

describe('UC-COB-23 · o banco devolveu o pagamento ao cliente', () => {
  const devolvido = { ...dados.itens[0], id: 7, motivo: 'devolvido_pelo_banco', valor_pago: 100, valor_restante: 100 };

  it('oferece só as saídas que servem, e "Cobrar de novo" manda a decisão', () => {
    render(<PagamentosSemDestino dados={{ qtd: 1, total: 100, itens: [devolvido] }} />);
    expect(screen.getByText('1 pagamento devolvido pelo banco espera decisão')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ver pagamentos' }));
    expect(screen.getByText('O banco devolveu ao cliente')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Baixar em outro título' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Decidir' }));
    expect(screen.getByRole('button', { name: 'Só registrar a saída' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'O dinheiro ficou com a empresa' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Cobrar de novo' }));
    expect(router.post).toHaveBeenCalledWith('/financeiro/cobranca/sem-destino/7/devolvido-pelo-banco',
      { decisao: 'cobrar_de_novo', conta_bancaria_id: null }, expect.anything());
  });
});
