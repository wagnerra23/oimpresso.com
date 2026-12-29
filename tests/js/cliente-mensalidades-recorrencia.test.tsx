// Gaveta do cliente › Operações › Assinaturas — a mensalidade da Cobrança Recorrente (UC-CIDX-51,
// resources/js/Pages/Cliente/Index.casos.md). Desenho: prototipo-ui/cowork/Wagner/cliente-drawer760.jsx
// (sub-aba "subscriptions", bloco `cd-assin`).
//
// Mordida: com o SubscriptionsTab anterior (só a recorrência antiga), os casos 1 e 2 falham.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/cliente-mensalidades-recorrencia.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
}));

import SubscriptionsTab from '@/Pages/Cliente/_show/SubscriptionsTab';

const legadoUm = [
  {
    id: 501,
    subscription_no: 'SUB-ANTIGA',
    transaction_date: '2026-01-10T10:00:00-03:00',
    recur_interval: 1,
    recur_interval_type: 'months',
    recur_repetitions: 0,
    recur_stopped_on: null,
    location_name: 'Matriz',
    generated_count: 3,
  },
];

const mensalidades = {
  disponivel: true,
  busca: 'Cliente Sintético',
  assinaturas: [
    {
      id: 77,
      plano: 'Suporte mensal',
      valor: 180,
      valor_origem: 'plano',
      ciclo: 'mensal',
      proxima_cobranca: '2031-05-05',
      status: 'active',
      situacao: 'ativa',
      tipo_nota: 'nfse',
      faturas: [
        { id: 3, numero: 'F3', vencimento: '2031-04-05', valor: 180, situacao: 'vencida', nfse: null },
        { id: 2, numero: 'F2', vencimento: '2031-03-05', valor: 180, situacao: 'paga', nfse: { id: null, situacao: 'pendente', numero: null, url: null } },
        { id: 1, numero: 'F1', vencimento: '2031-02-05', valor: 180, situacao: 'paga', nfse: { id: 9, situacao: 'emitida', numero: '9001', url: '/nfse/9' } },
      ],
    },
  ],
};

function responder(porUrl: Record<string, unknown>) {
  vi.stubGlobal(
    'fetch',
    vi.fn((url: string) => {
      const chave = Object.keys(porUrl).find((k) => url.includes(k));
      return Promise.resolve(
        new Response(JSON.stringify(chave ? porUrl[chave] : []), { status: 200, headers: { 'Content-Type': 'application/json' } }),
      );
    }),
  );
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-CIDX-51 · Assinaturas na gaveta mostram a mensalidade da Recorrência', () => {
  it('UC-CIDX-51 assinatura com valor, ciclo, próxima cobrança, situação, nota e faturas com a NFS-e', async () => {
    responder({ 'subscriptions-json': legadoUm, 'mensalidades-json': mensalidades });
    render(<SubscriptionsTab contactId={10} />);

    const card = await screen.findByTestId('mensalidade-card');
    expect(within(card).getByText('Suporte mensal')).toBeTruthy();
    expect(card.textContent).toMatch(/R\$\s?180,00 · mensal · próxima cobrança 05\/05\/2031/);
    expect(within(card).getByTestId('mensalidade-situacao').textContent).toBe('ativa');
    expect(within(card).getByTestId('mensalidade-nota').textContent).toBe('Nota: NFS-e');

    const linhas = within(card).getAllByTestId('mensalidade-fatura');
    expect(linhas).toHaveLength(3);
    expect(linhas[0].textContent).toContain('vencida');
    expect(linhas[1].textContent).toContain('pendente');
    const nota = within(linhas[2]).getByTestId('mensalidade-nfse-link');
    expect(nota.getAttribute('href')).toBe('/nfse/9');
    expect(nota.textContent).toContain('emitida nº 9001');

    const abrir = within(card).getByText('abrir').closest('a');
    expect(abrir?.getAttribute('href')).toBe('/recurring-billing?q=Cliente%20Sint%C3%A9tico');
  });

  it('UC-CIDX-51 a recorrência antiga continua, separada e rotulada', async () => {
    responder({ 'subscriptions-json': legadoUm, 'mensalidades-json': mensalidades });
    render(<SubscriptionsTab contactId={10} />);

    await screen.findByTestId('mensalidade-card');
    expect(screen.getByTestId('subscriptions-legado-titulo').textContent).toBe('Vendas recorrentes (modelo antigo)');
    expect(screen.getByText('SUB-ANTIGA')).toBeTruthy();
    expect(screen.getByText('Ativa')).toBeTruthy();
  });

  it('UC-CIDX-51 sem o pacote ou sem permissão, o bloco da Recorrência não aparece', async () => {
    responder({ 'subscriptions-json': legadoUm, 'mensalidades-json': { disponivel: false, assinaturas: [] } });
    render(<SubscriptionsTab contactId={10} />);

    await screen.findByText('SUB-ANTIGA');
    expect(screen.queryByTestId('mensalidades-root')).toBeNull();
    expect(screen.queryByText('Cobrança Recorrente')).toBeNull();
  });

  it('UC-CIDX-51 sem nada nos dois lados, o vazio de sempre', async () => {
    responder({ 'subscriptions-json': [], 'mensalidades-json': { disponivel: true, assinaturas: [] } });
    render(<SubscriptionsTab contactId={10} />);

    await waitFor(() => expect(screen.getByTestId('subscriptions-tab-empty')).toBeTruthy());
    expect(screen.getByText('Nenhuma assinatura registrada.')).toBeTruthy();
  });
});
