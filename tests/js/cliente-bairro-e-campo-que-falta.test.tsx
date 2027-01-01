// O bairro, que a NF-e exige: no cadastro em página inteira (UC-CCRE-06), pela consulta do CNPJ, e na aba Endereço
// aberta pelo botão da nota recusada, com o campo que falta em foco (UC-CIDX-57).
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useState, type ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), visit: vi.fn(), post: vi.fn(), get: vi.fn(), on: vi.fn(() => () => {}) },
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => <a href={href} {...rest}>{children}</a>,
  usePage: () => ({ props: { auth: { user: { id: 1 } } }, url: '/cliente' }),
  Head: () => null,
  useForm: (inicial: Record<string, unknown>) => {
    const [data, set] = useState(inicial);
    const setData = (campo: string, valor: unknown) => set((d) => ({ ...d, [campo]: valor }));
    return { data, setData, post: vi.fn(), put: vi.fn(), processing: false, errors: {}, transform: vi.fn(), isDirty: false };
  },
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

const EMPRESA = { razao_social: 'EMPRESA FICTICIA LTDA', logradouro: 'RUA D', numero: '5', bairro: 'VILA NOVA', municipio: 'TUBARAO', uf: 'SC', cep: '88701000' };
// A consulta em si é da DadosFiscaisBRSection; aqui importa onde a tela põe o que ela devolve.
vi.mock('@/Pages/Cliente/_form/DadosFiscaisBRSection', () => ({
  default: ({ onCnpjLookup }: { onCnpjLookup?: (d: unknown) => void }) => (
    <button type="button" onClick={() => onCnpjLookup?.(EMPRESA)}>consultar</button>
  ),
}));

import ClienteCreate from '@/Pages/Cliente/Create';
import ClienteEdit from '@/Pages/Cliente/Edit';
import ClienteIndex from '@/Pages/Cliente/Index';
import EnderecoTab from '@/Pages/Cliente/_drawer/EnderecoTab';

const campo = (nome: string) => screen.getByLabelText(nome) as HTMLInputElement;

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response('{}', { status: 200, headers: { 'Content-Type': 'application/json' } }))));
});
afterEach(() => {
  cleanup();
  window.history.replaceState(null, '', '/');
  vi.unstubAllGlobals();
});

describe('Bairro no cadastro', () => {
  const telas = {
    'Novo cliente': () => <ClienteCreate {...({ types: { customer: 'Cliente' }, customer_groups: [], selected_type: 'customer', prefill_name: '', permissions: { create_customer: true, create_supplier: true } } as never)} />,
    'Editar cliente': () => <ClienteEdit {...({ contact: { id: 5, type: 'customer', name: 'Cliente', first_name: 'Cliente', neighborhood: 'Centro' }, types: { customer: 'Cliente' }, customer_groups: [], permissions: {}, opening_balance: '0' } as never)} />,
  };
  for (const [nome, tela] of Object.entries(telas)) {
    it(`UC-CCRE-06 · ${nome}: a consulta do CNPJ põe o bairro no campo Bairro, e não na rua`, () => {
      render(tela());
      expect(campo('Bairro').value).toBe(nome === 'Novo cliente' ? '' : 'Centro');
      expect(campo('Bairro').required).toBe(false);
      fireEvent.click(screen.getByRole('button', { name: 'consultar' }));
      expect(campo('Bairro').value).toBe('VILA NOVA');
      expect(screen.getByDisplayValue('RUA D, 5')).toBeTruthy();
      expect(document.body.innerHTML).not.toContain('— VILA NOVA');
    });
  }
});

describe('O botão da nota recusada', () => {
  const linha = (id: number) => ({
    id, name: 'Cliente do Link', tax_number_masked: '***', contact_id: null, mobile: null, total_os: 0, os_abertas: 0, os_atrasadas: 0, valor_aberto: 0,
    status: 'active' as const, last_os_at: null, tipo: 'PF' as const, cidade: 'Tubarao', uf: 'SC', address_line_1: 'Rua D', city: 'Tubarao', state: 'SC',
  });
  const tela = (id: number) => (
    <main>
      <ClienteIndex {...({
        activeType: 'customer', contatoDoLink: linha(id),
        kpis: { total: 1, com_os_aberta: 0, com_atraso: 0, com_saldo: 0, vips: 0, sem_compra_90d: 0, novos_mes: 0, valor_total_aberto: 0 },
        tab_counts: { all: 1, customer: 1, supplier: 0, employee: 0, representative: 0, other: 0 },
        customers: { data: [linha(id)], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1, from: 1, to: 1, sort: 'recent', dir: 'desc' } },
        permissions: { create: true, view: true, import: true, delete: true, update: true, view_all: true },
      } as never)} />
    </main>
  );

  for (const [pedido, id] of [['bairro', 'ed-bairro'], ['endereco', 'ed-endereco'], ['uf', 'ed-uf']] as const) {
    it(`UC-CIDX-57 · abre a aba Endereço já editando, com "${pedido}" em foco`, async () => {
      window.history.replaceState(null, '', `/cliente?contact_id=77&tab=endereco&campo=${pedido}`);
      render(tela(77));
      await waitFor(() => expect(document.activeElement?.id).toBe(id));
    });
  }

  // jsdom não mede: guarda a classe que segura a gaveta na largura da tela. A medida está nas fotos do PR.
  it('UC-CIDX-57 · no celular a gaveta não passa da tela', async () => {
    window.history.replaceState(null, '', '/cliente?contact_id=77&tab=endereco&campo=bairro');
    render(tela(77));
    await waitFor(() => expect(document.querySelector('[data-contract="drawer-de-detalhe"]')).toBeTruthy());
    expect(document.querySelector('[data-contract="drawer-de-detalhe"]')!.classList.contains('max-[760px]:w-full')).toBe(true);
  });

  // O servidor diz o que continua valendo (EnderecoDoContato::gravar); a ficha mostra o mesmo.
  const respondeOServidor = (contact: Record<string, unknown>) => vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ success: true, contact }), { status: 200, headers: { 'Content-Type': 'application/json' } })));
  const corpos = () => vi.mocked(fetch).mock.calls.filter(([u]) => String(u).endsWith('/endereco')).map(([, i]) => JSON.parse(String(i?.body)));
  const ficha = () => render(<EnderecoTab focar="endereco" contact={{ id: 77, address_line_1: 'Rua Velha', numero: '77', neighborhood: 'Oficinas', city: 'Tubarao', state: 'SC', zip_code: '88701000' }} />);

  it('UC-CEDI-08 · trocada a rua na ficha, número, bairro e CEP da rua antiga saem da tela', async () => {
    respondeOServidor({ address_line_1: 'Av. Nova, 500', numero: null, neighborhood: null, zip_code: null });
    ficha();
    fireEvent.change(campo('Logradouro'), { target: { value: 'Av. Nova, 500' } });
    fireEvent.blur(campo('Logradouro'));
    await waitFor(() => expect(campo('Bairro').value).toBe(''));
    expect([campo('Logradouro').value, campo('Número').value, campo('CEP').value, campo('Cidade').value]).toEqual(['Av. Nova, 500', '', '', 'Tubarao']);
    expect(corpos()).toEqual([{ address_line_1: 'Av. Nova, 500' }]);
  });

  it('UC-CEDI-08 · o que a pessoa já escreveu para a rua nova vai junto com ela e fica na tela', async () => {
    respondeOServidor({ address_line_1: 'Av. Nova', numero: '500', neighborhood: null, zip_code: null });
    ficha();
    fireEvent.change(campo('Número'), { target: { value: '500' } });
    fireEvent.change(campo('Logradouro'), { target: { value: '' } }); // no meio da digitação não grava rua vazia
    fireEvent.change(campo('Logradouro'), { target: { value: 'Av. Nova' } });
    fireEvent.blur(campo('Logradouro'));
    await waitFor(() => expect(campo('Bairro').value).toBe(''));
    expect(campo('Número').value).toBe('500');
    expect(corpos()).toContainEqual({ address_line_1: 'Av. Nova', numero: '500' });
  });

  it('UC-CIDX-57 · sem o campo no link, o endereço abre fechado, como antes', async () => {
    window.history.replaceState(null, '', '/cliente?contact_id=77&tab=endereco');
    render(tela(77));
    await waitFor(() => expect(screen.getByTestId('endereco-principal')).toBeTruthy());
    expect(document.getElementById('ed-bairro')).toBeNull();
  });
});
