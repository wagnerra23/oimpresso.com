// Usabilidade Financeiro — onda 2 (2026-12-12). Só apresentação.
//
//   - UC-ASS-02 · Atualizar cobrança: o de→para aparece antes de salvar, com rótulos legíveis
//     (Cartão, Trimestral), e o PATCH só sai depois da confirmação explícita no AlertDialog.
//   - Portal do Contador (login): mostrar/esconder senha sem perder o que foi digitado.
//   - Portal do Contador (painel): busca por nome quando há mais de 6 clientes; cartão sem
//     nenhuma visão liberada explica o que pedir ao cliente.
//   - Link de pagamento: navegador sem área de transferência mostra como copiar à mão.
//
// Componentes REAIS. Os mocks cobrem só a casca (shell, header) e o Inertia, para observar a
// chamada sem rede. Nenhum valor é calculado nem asserido (REGRA MESTRE, memory/proibicoes.md):
// o payload conferido é o que a pessoa digitou, sem conta nenhuma.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';

const routerMock = vi.hoisted(() => ({ patch: vi.fn(), post: vi.fn(), get: vi.fn(), reload: vi.fn() }));
const formMock = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@/Components/PageHeader', () => ({
  PageHeader: ({ title, actions, children }: any) => (
    <div>
      <h1>{title}</h1>
      {actions}
      {children}
    </div>
  ),
  PageHeaderPrimary: () => null,
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), warning: vi.fn() } }));
vi.mock('@inertiajs/react', async () => {
  const React = await import('react');
  return {
    router: routerMock,
    usePage: () => ({ props: { errors: {} } }),
    Head: () => null,
    Link: ({ href, children, ...rest }: any) => (
      <a href={href} {...rest}>
        {children}
      </a>
    ),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setDataState] = React.useState(inicial);
      return {
        data,
        setData: (k: string, v: unknown) => setDataState((d: any) => ({ ...d, [k]: v })),
        errors: {},
        processing: false,
        post: formMock.post,
        reset: () => {},
      };
    },
  };
});

import AssinaturaAtualizar from '@/Pages/Financeiro/AssinaturaAtualizar';
import AdvisorLogin from '@/Pages/Financeiro/Advisor/Login';
import AdvisorDashboard from '@/Pages/Financeiro/Advisor/Dashboard';
import PagamentoPublico from '@/Pages/Financeiro/PagamentoPublico';

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const ASSINATURAS = [
  {
    id: 7,
    plano: 'Plano Teste',
    status: 'ativa',
    next_due_date: '2026-12-20',
    valor_atual: 10,
    ciclo_atual: 'mensal',
    forma_pagamento_atual: 'boleto',
  },
];

describe('Atualizar cobrança — preview e confirmação', () => {
  it('UC-ASS-02: mostra o de→para com rótulos legíveis e só envia o PATCH depois de confirmar', () => {
    render(<AssinaturaAtualizar assinaturas={ASSINATURAS} />);

    // Tabela já mostra ciclo/forma legíveis e a data em pt-BR.
    const linha = screen.getByRole('radio', { name: /Selecionar assinatura #7/ }).closest('tr')!;
    expect(within(linha).getByText('Mensal')).toBeTruthy();
    expect(within(linha).getByText('Boleto')).toBeTruthy();
    expect(within(linha).getByText('20/12/2026')).toBeTruthy();

    fireEvent.click(screen.getByRole('radio', { name: /Selecionar assinatura #7/ }));
    // O foco vai para o título da edição que acabou de aparecer.
    expect(document.activeElement?.textContent).toMatch(/Editando #7/);

    const salvar = screen.getByRole('button', { name: 'Atualizar cobrança' }) as HTMLButtonElement;
    expect(salvar.disabled).toBe(true);

    fireEvent.change(screen.getByLabelText('Novo valor (R$)'), { target: { value: '12' } });
    expect(screen.getByTestId('assinatura-impacto').textContent).toMatch(/Valor:/);
    expect(salvar.disabled).toBe(false);

    fireEvent.click(salvar);
    // Abriu a confirmação; nada foi enviado ainda.
    expect(screen.getByRole('alertdialog')).toBeTruthy();
    expect(routerMock.patch).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Voltar' }));
    expect(routerMock.patch).not.toHaveBeenCalled();

    fireEvent.click(salvar);
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar alteração' }));
    expect(routerMock.patch).toHaveBeenCalledTimes(1);
    expect(routerMock.patch.mock.calls[0][0]).toBe('/financeiro/assinaturas/7');
    expect(routerMock.patch.mock.calls[0][1]).toEqual({ valor: 12 });
  });
});

describe('Portal do Contador — login', () => {
  it('mostra e esconde a senha sem perder o que foi digitado', () => {
    render(<AdvisorLogin />);
    const senha = screen.getByLabelText('Senha') as HTMLInputElement;
    fireEvent.change(senha, { target: { value: 'segredo' } });
    expect(senha.type).toBe('password');

    fireEvent.click(screen.getByRole('button', { name: 'Mostrar senha' }));
    expect(senha.type).toBe('text');
    expect(senha.value).toBe('segredo');

    fireEvent.click(screen.getByRole('button', { name: 'Esconder senha' }));
    expect(senha.type).toBe('password');
  });
});

const cliente = (i: number, extra: Record<string, unknown> = {}) => ({
  access_id: i,
  business_id: 900 + i,
  business_name: `Empresa ${i}`,
  granted_at_label: '01/12/2026',
  can_view_unificado: true,
  can_view_reports: true,
  has_consent: true,
  url_unificado: `/u/${i}`,
  url_relatorios: `/r/${i}`,
  ...extra,
});
const ADVISOR = { id: 1, nome: 'Contador Teste', email: 'contador@example.test', referral_code: 'ABC' };

describe('Portal do Contador — painel', () => {
  it('com mais de 6 clientes, a busca filtra pelo nome e o vazio oferece limpar', () => {
    const clientes = Array.from({ length: 8 }, (_, i) => cliente(i + 1));
    clientes.push(cliente(42, { business_name: 'Gráfica Alvo' }));
    render(<AdvisorDashboard advisor={ADVISOR} clientes={clientes} total_clientes={clientes.length} />);

    const busca = screen.getByLabelText('Buscar cliente');
    fireEvent.change(busca, { target: { value: 'alvo' } });
    expect(screen.getByText('Gráfica Alvo')).toBeTruthy();
    expect(screen.queryByText('Empresa 1')).toBeNull();
    expect(screen.getByText('1 de 9 clientes')).toBeTruthy();

    fireEvent.change(busca, { target: { value: 'inexistente' } });
    fireEvent.click(screen.getByRole('button', { name: 'Limpar busca' }));
    expect(screen.getByText('Empresa 1')).toBeTruthy();
  });

  it('até 6 clientes não mostra busca; cartão sem visão liberada explica o que pedir', () => {
    const clientes = [cliente(1, { can_view_unificado: false, can_view_reports: false })];
    render(<AdvisorDashboard advisor={ADVISOR} clientes={clientes} total_clientes={1} />);
    expect(screen.queryByLabelText('Buscar cliente')).toBeNull();
    expect(screen.getByText(/ainda não liberou nenhuma visão/)).toBeTruthy();
  });
});

describe('Link de pagamento — copiar código', () => {
  it('sem área de transferência no navegador, explica como copiar à mão', () => {
    const original = navigator.clipboard;
    Object.defineProperty(navigator, 'clipboard', { value: undefined, configurable: true });
    try {
      render(
        <PagamentoPublico
          token="tok"
          gerado={null}
          titulo={{
            empresa: 'Empresa Teste',
            numero: 'T-1',
            vencimento: null,
            valor_aberto: 1,
            situacao: 'aberto',
            meio: { linha_digitavel: null, pix_copia_cola: 'PIXCODIGOTESTE', boleto_url: null },
          }}
        />,
      );
      fireEvent.click(screen.getByRole('button', { name: 'Copiar pix copia e cola' }));
      expect(screen.getByText(/Não deu para copiar automaticamente/)).toBeTruthy();
    } finally {
      Object.defineProperty(navigator, 'clipboard', { value: original, configurable: true });
    }
  });
});
