// Financeiro/Cobranca — "Nova cobrança": o valor digitado em formato brasileiro chega certo ao servidor.
//
// ── POR QUE ESTE ARQUIVO EXISTE ──────────────────────────────────────────────
// Auditoria de usabilidade do Financeiro (2026-12-11, V1): o wizard convertia o valor com
// `parseFloat(valor.replace(',', '.'))`. O `replace` troca só a 1ª vírgula, então "1.234,56"
// virava "1.234.56" e o `parseFloat` parava em 1.234 → 123 centavos. O servidor aceitava
// (mínimo 100 centavos) e a cobrança saía ~1000× menor. O conserto troca o campo de texto
// pelo `NumericInputPtBR` canônico (parse por `parseDecimalPtBR`).
//
// ── O QUE ELE MEDE (componente REAL) ─────────────────────────────────────────
// Renderiza o `SheetNovaCobranca` de produção, percorre os 4 passos como o usuário faz e lê o
// payload que vai para `router.post('/financeiro/cobranca/emitir')`. Os mocks cobrem só a
// casca (Inertia, Radix Select, toast); o campo e a conversão são os de verdade.
//
// ── A MORDIDA ────────────────────────────────────────────────────────────────
// Com o arquivo antigo no lugar, os casos com ponto de milhar ficam VERMELHOS (123 e 100 centavos
// em vez de 123456 e 100000) — medido no PR.
//
// ── O QUE NÃO PROVA ──────────────────────────────────────────────────────────
// Nada sobre o servidor: que o `CobrancaController@store` grava `valor_centavos` como inteiro
// sem reescalar é conferido à mão no PR (prova 2 da regra de valor).

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  router: { post: (...args: unknown[]) => post(...args), visit: vi.fn() },
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/Components/ui/select', () => ({
  Select: ({ children }: any) => <div>{children}</div>,
  SelectContent: ({ children }: any) => <div>{children}</div>,
  SelectItem: ({ children }: any) => <div>{children}</div>,
  SelectTrigger: ({ children }: any) => <div>{children}</div>,
  SelectValue: () => null,
}));

import SheetNovaCobranca from '@/Pages/Financeiro/Cobranca/_components/SheetNovaCobranca';

const accounts = [{ id: 7, name: 'Conta teste', driver: 'inter' }] as any;

function avancar() {
  fireEvent.click(screen.getByRole('button', { name: /Avançar/ }));
}

/** Percorre Tipo → Pagador → Valores com o texto dado no campo de valor. */
function preencherAteValores(textoValor: string, contas = accounts) {
  render(<SheetNovaCobranca accounts={contas} onClose={() => {}} />);
  fireEvent.click(screen.getByText('Boleto'));
  avancar();
  // Pagador pelo ClienteCombobox (UC-COB-19); texto livre basta para avançar.
  fireEvent.change(screen.getByPlaceholderText(/Busque pelo nome, CPF ou CNPJ/), { target: { value: 'Cliente Teste' } });
  avancar();
  const campo = screen.getByLabelText('Valor (R$)');
  fireEvent.focus(campo);
  fireEvent.change(campo, { target: { value: textoValor } });
  fireEvent.blur(campo);
}

function emitirELerCentavos(): number {
  avancar();
  fireEvent.click(screen.getByRole('button', { name: /Emitir cobrança/ }));
  expect(post).toHaveBeenCalledTimes(1);
  const [url, payload] = post.mock.calls[0] as [string, { valor_centavos: number }];
  expect(url).toBe('/financeiro/cobranca/emitir');
  return payload.valor_centavos;
}

describe('Nova cobrança — valor em formato brasileiro', () => {
  beforeEach(() => {
    post.mockReset();
    // A busca de clientes do combobox não sai para a rede no teste.
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data: [] }), { status: 200 })));
  });
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it.each([
    ['1.234,56', 123456],
    ['1234,56', 123456],
    ['1.000', 100000],
    ['10', 1000],
    ['0,50', 50],
    ['147.77', 14777],
  ])('"%s" vai ao servidor como %i centavos', (texto, centavos) => {
    preencherAteValores(texto);
    expect(emitirELerCentavos()).toBe(centavos);
  });

  it('a tela Revisar mostra o mesmo valor que vai ao servidor', () => {
    preencherAteValores('1.234,56');
    avancar();
    expect(screen.getByText(/1\.234,56/)).toBeTruthy();
  });

  it('sem valor não deixa avançar para Revisar', () => {
    preencherAteValores('');
    const botao = screen.getByRole('button', { name: /Avançar/ }) as HTMLButtonElement;
    expect(botao.disabled).toBe(true);
  });
});

describe('UC-COB-25 · Nova cobrança — a conta destino é a que tem banco ligado', () => {
  beforeEach(() => {
    post.mockReset();
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data: [] }), { status: 200 })));
  });
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it('UC-COB-25 · já vem na 1ª conta com banco ligado, não na 1ª da lista', () => {
    preencherAteValores('10', [{ id: 3, name: 'Caixa', driver: null }, { id: 9, name: 'Conta C6', driver: 'c6' }] as any);
    emitirELerCentavos();
    expect((post.mock.calls[0] as [string, { account_id: number }])[1].account_id).toBe(9);
  });

  it('UC-COB-25 · sem conta com banco ligado não deixa avançar', () => {
    preencherAteValores('10', [{ id: 3, name: 'Caixa', driver: null }] as any);
    expect((screen.getByRole('button', { name: /Avançar/ }) as HTMLButtonElement).disabled).toBe(true);
  });
});
