// Gaveta do cliente › Operações › Extrato na forma do protótipo — UC-CIDX-49
// (resources/js/Pages/Cliente/Index.casos.md) · e o envio por e-mail na página cheia do extrato,
// para onde o "Abrir extrato completo" leva (UC-CIDX-12).
//
// Âncora: prototipo-ui/cowork/Wagner/cliente-drawer760.jsx · CdOperacoes, sub === "ledger".
// Mordida: com o `_show/LedgerTab` de volta na sub-aba (o estado antes de 2026-12-16), nenhum dos
// números, nem o botão, nem a lista aparecem — os casos de UC-CIDX-49 falham.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/cliente-extrato-resumo-gaveta.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  Head: () => null,
  router: { visit: vi.fn(), get: vi.fn() },
}));

import OssTab from '@/Pages/Cliente/_drawer/OssTab';
import ClienteLedger from '@/Pages/Cliente/Ledger';

const RESUMO = {
  totalOs: 12,
  osAbertas: 3,
  osAtrasadas: 2,
  valorTotal: 4580.5,
  saldoDevedor: 900,
  creditoAFavor: 150,
  lastPurchaseAt: '2026-12-01T10:00:00-03:00',
};

const VENDAS = {
  data: [
    { id: 41, invoice_no: '0041', ref_no: 'Banner fachada', transaction_date: '2026-12-01T10:00:00-03:00', final_total: 1200, payment_status: 'due', location_name: 'Matriz' },
    { id: 40, invoice_no: '0040', ref_no: null, transaction_date: '2026-11-20T10:00:00-03:00', final_total: 300, payment_status: 'paid', location_name: 'Matriz' },
  ],
  total: 25,
};

function responder(corpo: unknown, status = 200) {
  const fetchFalso = vi.fn().mockResolvedValue(
    new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } }),
  );
  vi.stubGlobal('fetch', fetchFalso);
  return fetchFalso;
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-CIDX-49 · Extrato da gaveta na forma do protótipo', () => {
  it('UC-CIDX-49 mostra os 4 números, o botão para o extrato completo e a linha de frescor, saldo e crédito', async () => {
    responder(VENDAS);
    render(<OssTab contact={{ id: 7, name: 'Cliente Teste' }} resumo={RESUMO} />);

    const kpis = screen.getByTestId('extrato-kpis');
    for (const rotulo of ['OS no total', 'Em aberto', 'Atrasadas', 'Valor total']) {
      expect(within(kpis).getByText(rotulo)).toBeTruthy();
    }
    expect(within(kpis).getByText('12')).toBeTruthy();
    expect(within(kpis).getByText(/4\.580,50/)).toBeTruthy();
    // Atrasadas > 0 fica em vermelho, como o `.cd-kpi.danger` do protótipo.
    expect(within(kpis).getByText('2').className).toContain('text-destructive-fg');

    const abrir = screen.getByTestId('extrato-abrir-completo');
    expect(abrir.textContent).toBe('Abrir extrato completo');
    expect(abrir.getAttribute('href')).toBe('/contacts/ledger?contact_id=7');
    expect(screen.getByText('período, formato e envio por e-mail ficam na página cheia')).toBeTruthy();

    expect(screen.getByText('Frescor')).toBeTruthy();
    expect(screen.getByText('Saldo em aberto')).toBeTruthy();
    expect(screen.getByTestId('extrato-creditos')).toBeTruthy();
    // O formulário antigo (período/formato/PDF) não está mais na gaveta.
    expect(screen.queryByText('Data inicial')).toBeNull();

    await waitFor(() => expect(screen.getByText('#0041')).toBeTruthy());
  });

  it('UC-CIDX-49 lista os lançamentos com referência ou filial, situação e aviso de lista parcial', async () => {
    const fetchFalso = responder(VENDAS);
    render(<OssTab contact={{ id: 7, name: 'Cliente Teste' }} resumo={RESUMO} />);

    await waitFor(() => expect(screen.getByText('#0041')).toBeTruthy());
    expect(fetchFalso.mock.calls[0][0]).toBe('/cliente/7/sales-json');
    const lista = screen.getByTestId('extrato-lista');
    expect(within(lista).getByText('Banner fachada')).toBeTruthy();
    // Sem referência, a linha mostra a filial.
    expect(within(lista).getByText('Matriz')).toBeTruthy();
    expect(within(lista).getByText('em aberto')).toBeTruthy();
    expect(within(lista).getByText('paga')).toBeTruthy();
    expect(within(lista).getByText('Mostrando os 2 mais recentes de 25. O extrato completo tem todos.')).toBeTruthy();
  });

  it('UC-CIDX-49 sem crédito não mostra o bloco; sem lançamento mostra o vazio do protótipo', async () => {
    responder({ data: [], total: 0 });
    render(<OssTab contact={{ id: 7, name: 'Cliente Teste' }} resumo={{ ...RESUMO, osAtrasadas: 0, creditoAFavor: 0 }} />);

    expect(screen.queryByTestId('extrato-creditos')).toBeNull();
    expect(screen.queryByText('Crédito a favor')).toBeNull();
    expect(within(screen.getByTestId('extrato-kpis')).getByText('0').className).not.toContain('text-destructive-fg');
    await waitFor(() => expect(screen.getByText('Nenhum lançamento no extrato.')).toBeTruthy());
  });
});

describe('UC-CIDX-12 · envio por e-mail na página cheia do extrato', () => {
  it('UC-CIDX-12 a página cheia abre o envio por e-mail com o e-mail do cadastro e manda os campos que o servidor lê', async () => {
    const fetchFalso = responder({ success: 1, msg: 'ok' });
    render(
      <ClienteLedger
        contact={{ id: 7, name: 'Cliente Teste', tax_number_masked: null, mobile: null, email: 'cliente@example.com', type: 'customer', opening_balance: 0, current_balance: 0 }}
        ledger={{ lines: [], total_debit: 0, total_credit: 0, balance: 0 }}
        filters={{ start_date: '2026-11-01', end_date: null, format: 'format_2', location_id: null }}
        locations={[]}
      />,
    );

    fireEvent.click(screen.getByTestId('ledger-page-email-btn'));
    const campo = screen.getByLabelText('E-mail destinatário') as HTMLInputElement;
    expect(campo.value).toBe('cliente@example.com');
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));

    await waitFor(() => expect(fetchFalso).toHaveBeenCalled());
    const [url, opcoes] = fetchFalso.mock.calls[0];
    expect(url).toBe('/contacts/send-ledger');
    const corpo = opcoes.body as FormData;
    expect(corpo.get('to_email')).toBe('cliente@example.com');
    expect(corpo.get('ledger_format')).toBe('format_2');
    expect(corpo.get('start_date')).toBe('2026-11-01');
    await waitFor(() => expect(screen.getByText('Extrato enviado por e-mail.')).toBeTruthy());
  });
});
