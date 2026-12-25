/** O link de pagar mostra o total de hoje e de onde ele vem. Servidor: MultaEmTodaPortaTest.php (UC-VLOJ-629). */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ Head: () => null, usePage: () => ({ props: { errors: {} } }), useForm: () => ({ post: vi.fn(), processing: false }) }));
import PagamentoPublico from '@/Pages/Financeiro/PagamentoPublico';

afterEach(cleanup);
const titulo = { empresa: 'Loja Fictícia', numero: 'T-1', vencimento: '2026-11-10', valor_aberto: 100, situacao: 'aberto' as const, meio: null };
const valor = (c: HTMLElement) => c.querySelector('[data-contract="valor"]')!.textContent!.replace(/\u00a0/g, ' ');

describe('Pagamento pelo link', () => {
  it('UC-VLOJ-629 · parcela vencida mostra 112,67 = 100,00 + 2,00 + 10,67; sem multa, só o valor em aberto', () => {
    const a = render(<PagamentoPublico token="x" gerado={null} titulo={{ ...titulo, acrescimo: { dias: 40, multa: 2, juros: 10.67, total: 112.67 } }} />);
    expect(valor(a.container)).toBe('Valor a pagarR$ 112,67R$ 100,00 + R$ 2,00 de multa + R$ 10,67 de juros, hoje');
    cleanup();
    expect(valor(render(<PagamentoPublico token="x" gerado={null} titulo={titulo} />).container)).toBe('Valor a pagarR$ 100,00');
  });
});
