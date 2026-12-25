/**
 * Calculadora CV · o orçamento que a Jana preencheu (UC-JUNICA-39).
 *
 * A mudança é o formulário, não um cartão: a calculadora abre com as peças e o cliente do rascunho, nada é
 * gravado até o Salvar, e o Salvar é o de sempre (confere e grava pelo servidor) levando o id do rascunho.
 * O valor não muda por isso: o payload gravado é o conferido, mais o id do rascunho.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children }: { children: unknown }) => children,
  router: { get: vi.fn(), reload: vi.fn(), replace: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));

import Index, { type RascunhoJana } from '@/Pages/ComunicacaoVisual/Index';

const resposta = (status: number, corpo: unknown) => ({ ok: status < 400, status, json: () => Promise.resolve(corpo) });
type Fetch = ReturnType<typeof vi.fn>;
const chamadas = () => (globalThis.fetch as unknown as Fetch).mock.calls;

const materiais = [{ id: 5, nome: 'Lona 440g', categoria: 'lona', unidade: 'm2', preco_venda_m2: 60 }];
const rascunho: RascunhoJana = {
  id: 31,
  motivo: 'pediu na conversa',
  cliente: { id: 9, nome: 'Gráfica Alfa', celular: null },
  itens: [{ material_id: 5, descricao: 'Banner', largura_m: 3, altura_m: 1.5, quantidade: 2, preco_unitario_m2: 60, acabamentos: [] }],
};

afterEach(() => {
  vi.restoreAllMocks();
});

describe('Calculadora CV · orçamento preenchido pela Jana', () => {
  it('UC-JUNICA-39 · abre com as peças do rascunho; o Salvar confere e grava o mesmo payload com o id do rascunho', async () => {
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce(resposta(200, { subtotal: 540, total: 540, itens: [] }))
      .mockResolvedValueOnce(resposta(201, { id: 12, numero: 'ORC-2026-00012', status: 'rascunho' })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} rascunhoJana={rascunho} recentes={[]} />);

    const aviso = document.querySelector('[data-contract="rascunho-jana"]') as HTMLElement;
    expect(aviso.textContent).toContain('A Jana preencheu este orçamento');
    expect(aviso.textContent).toContain('pediu na conversa');
    expect((screen.getByLabelText('Preço por metro quadrado') as HTMLInputElement).value).toBe('60,00');
    expect(chamadas()).toHaveLength(0);

    fireEvent.click(screen.getByRole('button', { name: /Salvar orçamento/ }));
    await waitFor(() => expect(chamadas()).toHaveLength(2));
    expect(chamadas()[0][0]).toBe('/comunicacao-visual/api/calcular');
    expect(chamadas()[1][0]).toBe('/comunicacao-visual/api/orcamentos');
    const conferido = JSON.parse(chamadas()[0][1].body);
    const gravado = JSON.parse(chamadas()[1][1].body);
    expect(conferido.contato_id).toBe(9);
    expect(conferido.itens[0]).toMatchObject({ material_id: 5, largura_m: 3, altura_m: 1.5, quantidade: 2, preco_unitario_m2: 60 });
    const { rascunho: id, total_mostrado: mostrado, ...resto } = gravado;
    expect(id).toBe(31);
    // UC-JUNICA-36: leva o total que a tela mostrou, o da conferência.
    expect(mostrado).toBe(540);
    expect(resto).toEqual(conferido);
    await waitFor(() => expect(document.querySelector('[data-contract="rascunho-jana"]')).toBeNull());
  });

  it('UC-JUNICA-36 · o valor mudou entre mostrar e salvar: nada gravado, a tela mostra o novo total e o 2º Salvar leva esse', async () => {
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce(resposta(200, { subtotal: 540, total: 540, itens: [] }))
      .mockResolvedValueOnce(
        resposta(409, {
          message: 'O valor mudou desde que a tela mostrou. Nada foi gravado. Confira o novo total e salve de novo.',
          era: 540,
          agora: 600,
          recalculado: { subtotal: 600, total: 600, itens: [] },
        }),
      )
      .mockResolvedValueOnce(resposta(201, { id: 12, numero: 'ORC-2026-00012', status: 'rascunho' })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} rascunhoJana={rascunho} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: /Salvar orçamento/ }));
    // O aviso do rascunho também diz que nada foi gravado: espera a frase da recusa.
    await screen.findByText(/O valor mudou desde que a tela mostrou/);
    expect(chamadas()).toHaveLength(2);
    // O rascunho continua aberto e a tela passa a mostrar o total do servidor.
    expect(document.querySelector('[data-contract="rascunho-jana"]')).not.toBeNull();
    expect(screen.getByText(/Conferido:/).textContent).toMatch(/600/);

    fireEvent.click(screen.getByRole('button', { name: /Salvar orçamento/ }));
    await waitFor(() => expect(chamadas()).toHaveLength(3));
    // Não confere de novo: grava com o total que está na tela agora.
    expect(chamadas()[2][0]).toBe('/comunicacao-visual/api/orcamentos');
    expect(JSON.parse(chamadas()[2][1].body).total_mostrado).toBe(600);
    await waitFor(() => expect(document.querySelector('[data-contract="rascunho-jana"]')).toBeNull());
  });

  it('UC-JUNICA-39 · Descartar fecha o rascunho pela rota da Jana e esvazia a calculadora', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(200, { ok: true })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} rascunhoJana={rascunho} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Descartar' }));
    await waitFor(() => expect(document.querySelector('[data-contract="rascunho-jana"]')).toBeNull());
    expect(chamadas()).toHaveLength(1);
    expect(chamadas()[0][0]).toBe('/ia/unica/rascunhos/31/descartar');
    expect((screen.getByLabelText('Preço por metro quadrado') as HTMLInputElement).value).toBe('0,00');
  });

  it('UC-JUNICA-39 · orçamento reaberto vale mais que o rascunho: sem aviso da Jana', () => {
    render(
      <Index
        podeCriar
        bizName="Gráfica Teste"
        materiais={materiais}
        rascunhoJana={rascunho}
        recentes={[]}
        orcamento={{
          id: 3, numero: 'ORC-2026-00003', status: 'rascunho', desconto: 0, extras: 0, custo_instalacao: 0,
          custo_entrega: 0, total: 60, os: null, arquivos: [],
          itens: [{ material_id: 5, descricao: 'Placa', largura_m: 1, altura_m: 1, quantidade: 1, preco_unitario_m2: 60 }],
        }}
      />,
    );

    expect(document.querySelector('[data-contract="rascunho-jana"]')).toBeNull();
  });
});
