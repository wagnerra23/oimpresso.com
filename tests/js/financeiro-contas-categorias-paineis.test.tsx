// QA Financeiro 2026-12-10 — Contas bancárias (lista + painéis Nova/Editar conta e Configurar boleto) e
// painel de Categoria. Casos: resources/js/Pages/Financeiro/ContasBancarias/Index.casos.md (UC-CTB-16/17)
// e resources/js/Pages/Financeiro/Categorias/Index.casos.md (UC-CAT-08).
//
// Eixo cliente: o que a tela mostra e anuncia. O que se grava é coberto pelos testes de backend
// (UC-CTB-02/05..11, UC-CAT-01..05); aqui só se prova que o painel de boleto manda as MESMAS chaves.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

const estado = vi.hoisted(() => ({
  errors: {} as Record<string, string>,
  processing: false,
  inicial: null as Record<string, unknown> | null,
  post: vi.fn(),
  put: vi.fn(),
}));
const routerMock = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn(), reload: vi.fn() }));
const deferredPresente = vi.hoisted(() => new Set<string>(['accounts', 'tipos_conta']));

vi.mock('@inertiajs/react', () => ({
  router: routerMock,
  usePage: () => ({ props: {} }),
  Deferred: ({ data, fallback, children }: any) => (deferredPresente.has(data) ? children : fallback),
  useForm: (inicial: Record<string, unknown>) => {
    estado.inicial = inicial;
    return {
      data: inicial,
      setData: vi.fn(),
      errors: estado.errors,
      processing: estado.processing,
      post: estado.post,
      put: estado.put,
      transform: vi.fn(),
    };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@/Pages/Financeiro/_shared/FinanceiroAbas', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({
  PageHeader: ({ children }: any) => <div>{children}</div>,
  PageHeaderPrimary: ({ label, onClick }: any) => <button type="button" onClick={onClick}>{label}</button>,
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

import ContasPage from '@/Pages/Financeiro/ContasBancarias/Index';
import { ContaSheet } from '@/Pages/Financeiro/ContasBancarias/components/ContaSheet';
import { ConfigurarBoletoSheet } from '@/Pages/Financeiro/ContasBancarias/components/ConfigurarBoletoSheet';
import { CategoriaSheet } from '@/Pages/Financeiro/Categorias/components/CategoriaSheet';

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
  estado.errors = {};
  estado.processing = false;
  estado.inicial = null;
  deferredPresente.add('accounts');
  deferredPresente.add('tipos_conta');
});

const CONTA = {
  id: 7, name: 'Banco Teste PJ', account_number: '12345', account_type_id: null, note: null, account_details: [],
  complemento_id: 3, banco_codigo: '001', agencia: '0001', agencia_dv: '9', conta_dv: '1', carteira: '17',
  convenio: '1234567', codigo_cedente: null, beneficiario_documento: '[REDACTED]',
  beneficiario_razao_social: 'Empresa Teste', beneficiario_logradouro: null, beneficiario_bairro: null,
  beneficiario_cidade: null, beneficiario_uf: 'SC', beneficiario_cep: null, ativo_para_boleto: true,
  tipo_conta: null, metadata: null, tipo: null, subtipo: null, saldo_texto: '0,00', encerrada: false,
  gateway_configurado: true,
};

/** Campo com erro: inválido, descrito pelo FieldError, e o FieldError é role=alert com o texto do servidor. */
function esperaErroLigado(campo: HTMLElement, texto: string) {
  expect(campo.getAttribute('aria-invalid')).toBe('true');
  const ids = (campo.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean);
  const erro = ids.map((id) => document.getElementById(id)).find((el) => el?.getAttribute('role') === 'alert');
  expect(erro?.textContent).toContain(texto);
}

describe('UC-CTB-16 · Contas bancárias — lista adiada, vazio com ação e banco pelo nome', () => {
  it('UC-CTB-16 · enquanto a lista não chega, mostra esqueleto e "Carregando", nunca "Nenhuma conta"', () => {
    deferredPresente.delete('accounts');
    render(<ContasPage accounts={undefined} bancos_suportados={['001']} situacao="ativa" tipos_conta={undefined} />);
    expect(screen.getByText('Carregando contas…')).toBeTruthy();
    expect(screen.queryByText('Nenhuma conta ativa ainda.')).toBeNull();
    expect(screen.getByRole('table').getAttribute('aria-busy')).toBe('true');
  });

  it('UC-CTB-16 · sem conta ativa, o vazio oferece "Cadastrar a primeira conta"; sem encerrada, volta às ativas', () => {
    const { unmount } = render(<ContasPage accounts={[]} bancos_suportados={['001']} situacao="ativa" tipos_conta={[]} />);
    expect(screen.getByRole('button', { name: 'Cadastrar a primeira conta' })).toBeTruthy();
    unmount();

    render(<ContasPage accounts={[]} bancos_suportados={['001']} situacao="encerrada" tipos_conta={[]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Ver contas ativas' }));
    expect(routerMock.get).toHaveBeenCalledTimes(1);
    expect(routerMock.get.mock.calls[0][0]).toBe('/financeiro/contas-bancarias');
    expect(routerMock.get.mock.calls[0][1]).toEqual({});
  });

  it('UC-CTB-16 · a linha mostra o banco pelo nome, o boleto em badge e o nome abre a edição', () => {
    render(<ContasPage accounts={[CONTA as any]} bancos_suportados={['001']} situacao="ativa" tipos_conta={[]} />);
    // Coluna Banco (≥768px) e linha sob o nome (<768px): o mesmo texto nos dois lugares.
    expect(screen.getAllByText('001 · Banco do Brasil').length).toBe(2);
    expect(screen.getAllByText('Ativo · Carteira 17').length).toBe(2);
    expect(screen.getByText('Ag. 0001-9 · Conta 12345-1')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Editar a conta Banco Teste PJ' }));
    expect(screen.getByRole('dialog', { name: 'Editar conta Banco Teste PJ' })).toBeTruthy();
  });

  it('UC-CTB-01 · boleto ligado mas sem banco em Gateways: o badge não diz "Ativo" e o painel aponta para Gateways', () => {
    const semGateway = { ...CONTA, gateway_configurado: false };
    render(<ContasPage accounts={[semGateway as any]} bancos_suportados={['001']} situacao="ativa" tipos_conta={[]} />);
    expect(screen.queryByText('Ativo · Carteira 17')).toBeNull();
    expect(screen.getAllByText('Falta configurar em Gateways').length).toBe(2);
    cleanup();

    render(<ConfigurarBoletoSheet account={semGateway as any} bancosSuportados={['001']} onClose={() => {}} />);
    expect(screen.getByText(/não está ligada a nenhum banco/)).toBeTruthy();
    const link = screen.getByRole('link', { name: 'Configurar em Gateways de pagamento' });
    expect(link.getAttribute('href')).toBe('/settings/payment-gateways');
  });
});

describe('UC-CTB-18 · Contas bancárias — caixa e cartão não mostram situação de boleto', () => {
  it('UC-CTB-18 · conta do tipo Caixa ou Cartão de crédito mostra "Não emite boleto", sem aviso de Gateways', () => {
    const caixa = { ...CONTA, id: 8, name: 'Caixa 1', tipo: 'Caixa', gateway_configurado: false };
    const cartao = { ...CONTA, id: 9, name: 'Cartão Master', tipo: 'CARTÃO DE CRÉDITO', gateway_configurado: false };
    const banco = { ...CONTA, id: 10, name: 'Banco sem gateway', tipo: 'Banco', gateway_configurado: false };
    render(<ContasPage accounts={[caixa, cartao, banco] as any} bancos_suportados={['001']} situacao="ativa" tipos_conta={[]} />);
    // Duas linhas (coluna ≥768px + linha sob o nome <768px) para cada uma das duas contas.
    expect(screen.getAllByText('Não emite boleto').length).toBe(4);
    // A conta de banco segue com o aviso — só caixa e cartão saem.
    expect(screen.getAllByText('Falta configurar em Gateways').length).toBe(2);
  });
});

describe('UC-CTB-17 · Contas bancárias — painéis com título, rótulo ligado e erro anunciado', () => {
  it('UC-CTB-17 · Nova conta: título e descrição no diálogo; erro do servidor fica no campo e é anunciado', () => {
    estado.errors = { name: 'Informe o nome da conta.', opening_balance: 'Saldo inválido.' };
    render(<ContaSheet conta={null} tipos={[]} onClose={() => {}} />);
    const dialogo = screen.getByRole('dialog', { name: 'Nova conta' });
    expect(dialogo.getAttribute('aria-describedby')).toBeTruthy();
    esperaErroLigado(screen.getByRole('textbox', { name: 'Nome' }), 'Informe o nome da conta.');
    esperaErroLigado(screen.getByLabelText('Saldo de abertura'), 'Saldo inválido.');
  });

  it('UC-CTB-17 · Nova conta: enquanto salva, o botão diz "Salvando…" e fica desligado', () => {
    estado.processing = true;
    render(<ContaSheet conta={null} tipos={[]} onClose={() => {}} />);
    const salvar = screen.getByRole('button', { name: 'Salvando…' }) as HTMLButtonElement;
    expect(salvar.disabled).toBe(true);
  });

  it('UC-CTB-17 · Boleto: título acompanha o menu ("Editar boleto"), erro anunciado e o painel manda as MESMAS chaves', () => {
    estado.errors = { agencia: 'Informe a agência.' };
    render(<ConfigurarBoletoSheet account={CONTA as any} bancosSuportados={['001', '274']} onClose={() => {}} />);
    expect(screen.getByRole('dialog', { name: 'Editar boleto' })).toBeTruthy();
    esperaErroLigado(screen.getByLabelText(/^Agência/), 'Informe a agência.');
    expect(screen.getByLabelText(/^Agência/).getAttribute('aria-required')).toBe('true');
    // Só apresentação mudou: as chaves e os valores iniciais do que vai ao servidor são os de antes.
    expect(Object.keys(estado.inicial ?? {}).sort()).toEqual([
      'agencia', 'agencia_dv', 'ativo_para_boleto', 'banco_codigo', 'beneficiario_bairro', 'beneficiario_cep',
      'beneficiario_cidade', 'beneficiario_documento', 'beneficiario_logradouro', 'beneficiario_razao_social',
      'beneficiario_uf', 'carteira', 'codigo_cedente', 'conta_dv', 'convenio', 'metadata', 'variacao_carteira',
    ]);
    expect(estado.inicial?.variacao_carteira).toBe('');
    expect(estado.inicial?.metadata).toEqual({});
    fireEvent.submit(screen.getByRole('button', { name: 'Salvar dados de boleto' }).closest('form')!);
    expect(estado.post).toHaveBeenCalledTimes(1);
    expect(estado.post.mock.calls[0][0]).toBe('/financeiro/contas-bancarias/7');
  });

  it('UC-CTB-17 · Boleto de conta virtual (Asaas 274): sem agência/carteira e com o motivo escrito', () => {
    render(<ConfigurarBoletoSheet account={{ ...CONTA, complemento_id: null, banco_codigo: '274' } as any} bancosSuportados={['001', '274']} onClose={() => {}} />);
    expect(screen.getByRole('dialog', { name: 'Configurar boleto' })).toBeTruthy();
    expect(screen.queryByLabelText(/^Agência/)).toBeNull();
    // Desde o #12301 o painel tem dois avisos (role=note): o de Gateways e o da conta virtual.
    const avisos = screen.getAllByRole('note').map((n) => n.textContent ?? '');
    expect(avisos.some((t) => t.includes('não usa agência, carteira nem convênio'))).toBe(true);
  });
});

describe('UC-CAT-08 · Categorias — painel com título, rótulo ligado e erro anunciado', () => {
  it('UC-CAT-08 · erro do servidor fica junto do campo e é anunciado; cor sugerida diz o nome e se está escolhida', () => {
    estado.errors = { nome: 'O nome já existe.' };
    render(<CategoriaSheet categoria={null} planosConta={[]} onClose={() => {}} />);
    expect(screen.getByRole('dialog', { name: 'Nova categoria' })).toBeTruthy();
    esperaErroLigado(screen.getByLabelText(/^Nome/), 'O nome já existe.');
    const azul = screen.getByRole('button', { name: 'Usar azul (#3B82F6)' });
    expect(azul.getAttribute('aria-pressed')).toBe('true');
    expect(screen.getByRole('button', { name: 'Usar vermelho (#EF4444)' }).getAttribute('aria-pressed')).toBe('false');
  });

  it('UC-CAT-08 · enquanto salva, "Salvando…" desligado; editar põe o nome da categoria no título', () => {
    estado.processing = true;
    render(<CategoriaSheet categoria={{ id: 4, nome: 'Frete', cor: null, plano_conta_id: null, tipo: 'despesa', ativo: true }} planosConta={[]} onClose={() => {}} />);
    expect(screen.getByRole('dialog', { name: 'Editar categoria Frete' })).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Salvando…' }) as HTMLButtonElement).disabled).toBe(true);
  });
});
