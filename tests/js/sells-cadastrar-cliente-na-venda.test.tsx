// Cadastrar o cliente sem sair da venda (Sells/_components/QuickAddCustomerSheet + busca).
//
// Cobre UC-SCLI-01 e UC-SCLI-02 (resources/js/Pages/Sells/Create.casos.md).
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-cadastrar-cliente-na-venda.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import QuickAddCustomerSheet from '@/Pages/Sells/_components/QuickAddCustomerSheet';
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';

function responder(corpo: unknown, status = 200) {
  const fetchFalso = vi.fn().mockImplementation(async () =>
    new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } }),
  );
  vi.stubGlobal('fetch', fetchFalso);
  return fetchFalso;
}

function abrirPainel() {
  const onCreated = vi.fn();
  const onClose = vi.fn();
  render(<QuickAddCustomerSheet open onClose={onClose} prefillName="Maria UX98" onCreated={onCreated} />);
  return { onCreated, onClose };
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-SCLI-01 · painel de cadastro na venda', () => {
  it('UC-SCLI-01 o botão envia o formulário (Enter também) e o cliente volta para a venda', async () => {
    const fetchFalso = responder({ success: true, data: { id: 77, name: 'Maria UX98' } });
    const { onCreated, onClose } = abrirPainel();

    // O Enter só envia se o botão de enviar pertence ao formulário do nome.
    const botao = screen.getByTestId('quickadd-submit') as HTMLButtonElement;
    const form = (screen.getByTestId('quickadd-name') as HTMLInputElement).form!;
    expect(botao.type).toBe('submit');
    expect(botao.form).toBe(form);

    fireEvent.submit(form);
    await waitFor(() => expect(onCreated).toHaveBeenCalledWith(expect.objectContaining({ id: 77, text: 'Maria UX98' })));
    expect(onClose).toHaveBeenCalled();
    expect(fetchFalso).toHaveBeenCalledTimes(1);
  });

  it('UC-SCLI-01 recusa com 200 {success:false}: mostra a mensagem do servidor e não diz que cadastrou', async () => {
    responder({ success: false, msg: 'Algo deu errado, tente novamente.' });
    const { onCreated, onClose } = abrirPainel();

    fireEvent.click(screen.getByTestId('quickadd-submit'));
    expect(await screen.findByText('Algo deu errado, tente novamente.')).toBeTruthy();
    expect(screen.queryByText(/Cadastro feito/)).toBeNull();
    expect(onCreated).not.toHaveBeenCalled();
    expect(onClose).not.toHaveBeenCalled();
  });
});

describe('UC-SCLI-02 · sem permissão de cadastrar cliente', () => {
  const buscar = (podeCadastrar?: boolean) => {
    responder([]);
    render(
      <QueryClientProvider client={new QueryClient()}>
        <CustomerSearchAutocomplete defaultName="Cliente padrão" onSelect={() => {}} podeCadastrar={podeCadastrar} />
      </QueryClientProvider>,
    );
    fireEvent.change(screen.getByLabelText('Buscar cliente'), { target: { value: 'Novo UX98' } });
  };

  it('UC-SCLI-02 a busca sem resultado não oferece "Cadastrar"', async () => {
    buscar(false);
    expect(await screen.findByText(/Nenhum cliente encontrado/)).toBeTruthy();
    expect(screen.queryByTestId('customer-cadastrar-inline')).toBeNull();
  });

  it('UC-SCLI-02 controle: sem a informação (balcão, OS), a busca segue oferecendo', async () => {
    buscar(undefined);
    expect(await screen.findByTestId('customer-cadastrar-inline')).toBeTruthy();
  });
});
