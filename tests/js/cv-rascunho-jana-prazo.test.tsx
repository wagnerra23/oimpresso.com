/**
 * Calculadora CV · o prazo que a Jana preencheu num orçamento já gravado (UC-JUNICA-34).
 *
 * A mudança é o formulário: a calculadora reabre o orçamento com o prazo novo já no campo e uma faixa com o
 * antes → depois. Nada é gravado até o Salvar, que é o de sempre (confere e grava pelo PUT) levando o id do
 * rascunho. Descartar fecha o rascunho e volta o prazo gravado. Se o prazo gravado mudou depois, nada é trocado.
 * UC-JUNICA-38: quando o servidor diz que o Salvar tem volta, a tela oferece Desfazer até a hora dada.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children }: { children: unknown }) => children,
  router: { get: vi.fn(), reload: vi.fn(), replace: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));

import { router } from '@inertiajs/react';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import Index, { type RascunhoPrazo } from '@/Pages/ComunicacaoVisual/Index';

const resposta = (status: number, corpo: unknown) => ({ ok: status < 400, status, json: () => Promise.resolve(corpo) });
type Fetch = ReturnType<typeof vi.fn>;
// Os cartões do gerente carregam sozinhos ao reabrir; ficam fora da conta.
const chamadas = () =>
  (globalThis.fetch as unknown as Fetch).mock.calls.filter((c) => !String(c[0]).includes('cartoes-do-gerente'));
/** Responde por rota: conferir, gravar (PUT) e descartar; os cartões do gerente voltam vazios. */
const servidor = (extra: Record<string, unknown> = {}, desfazer = resposta(200, { data_prazo: '2030-01-10', message: 'Desfeito: o prazo voltou para 10/01/2030.' })) =>
  vi.fn((url: string) =>
    Promise.resolve(
      url.includes('cartoes-do-gerente')
        ? resposta(200, [])
        : url.endsWith('/calcular')
          ? resposta(200, { subtotal: 60, total: 60, itens: [] })
          : url.includes('/descartar')
            ? resposta(200, { ok: true })
            : url.endsWith('/desfazer-jana')
              ? desfazer
              : resposta(200, { id: 3, numero: 'ORC-2026-00003', status: 'rascunho', ...extra }),
    ),
  ) as unknown as typeof fetch;
const comVolta = { desfazer: { rascunho: 44, ate: new Date(Date.now() + 5 * 60_000).toISOString(), rotulo: 'Desfazer: o prazo volta para 10/01/2030' } };
const botaoDesfazer = () => screen.queryByRole('button', { name: /Desfazer: o prazo volta para 10\/01\/2030/ });

const materiais = [{ id: 5, nome: 'Lona 440g', categoria: 'lona', unidade: 'm2', preco_venda_m2: 60 }];
const orcamento = {
  id: 3, numero: 'ORC-2026-00003', status: 'rascunho', desconto: 0, extras: 0, custo_instalacao: 0,
  custo_entrega: 0, total: 60, os: null, arquivos: [], data_prazo: '2030-01-10',
  itens: [{ material_id: 5, descricao: 'Placa', largura_m: 1, altura_m: 1, quantidade: 1, preco_unitario_m2: 60 }],
};
const prazo: RascunhoPrazo = {
  id: 44, motivo: 'cliente pediu para sexta', de: '2030-01-10', para: '2030-01-20', para_rotulo: '20/01/2030', vencido: false,
};
const campoPrazo = () => screen.getByLabelText('Prazo de entrega prometido') as HTMLInputElement;
const faixa = () => document.querySelector('[data-contract="rascunho-prazo-jana"]') as HTMLElement | null;

afterEach(() => {
  vi.restoreAllMocks();
});

describe('Calculadora CV · prazo preenchido pela Jana', () => {
  it('UC-JUNICA-34 · abre com o prazo novo e o antes → depois; o Salvar grava pelo PUT com o id do rascunho', async () => {
    globalThis.fetch = servidor();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={prazo} recentes={[]} />);

    expect(faixa()!.textContent).toContain('de 10/01/2030 para 20/01/2030');
    expect(faixa()!.textContent).toContain('cliente pediu para sexta');
    expect(campoPrazo().value).toBe('2030-01-20');
    expect(chamadas()).toHaveLength(0);

    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(chamadas()).toHaveLength(2));
    expect(chamadas()[1][0]).toBe('/comunicacao-visual/api/orcamentos/3');
    expect(chamadas()[1][1].method).toBe('PUT');
    const conferido = JSON.parse(chamadas()[0][1].body);
    const { rascunho: id, total_mostrado: mostrado, ...resto } = JSON.parse(chamadas()[1][1].body);
    expect(id).toBe(44);
    expect(mostrado).toBe(60);
    expect(resto).toEqual(conferido);
    expect(resto.data_prazo).toBe('2030-01-20');
    await waitFor(() => expect(faixa()).toBeNull());
  });

  it('UC-JUNICA-34 · Descartar fecha o rascunho pela rota da Jana e volta o prazo gravado', async () => {
    globalThis.fetch = servidor();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={prazo} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Descartar' }));
    await waitFor(() => expect(faixa()).toBeNull());
    expect(chamadas()).toHaveLength(1);
    expect(chamadas()[0][0]).toBe('/ia/unica/rascunhos/44/descartar');
    expect(campoPrazo().value).toBe('2030-01-10');
  });

  it('UC-JUNICA-34 · prazo gravado mudou depois que a Jana preencheu: avisa e não troca nada', async () => {
    globalThis.fetch = servidor();
    render(
      <Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={{ ...prazo, vencido: true }} recentes={[]} />,
    );

    expect(faixa()!.textContent).toContain('O prazo mudou depois que a Jana preencheu');
    expect(campoPrazo().value).toBe('2030-01-10');
    // Sem mudança na tela, o reaberto mostra Aprovar no lugar do Salvar: nada a gravar.
    expect(screen.queryByRole('button', { name: /Salvar alterações/ })).toBeNull();
  });

  it('UC-JUNICA-38 · o Salvar com volta oferece Desfazer, que manda o rascunho e põe o prazo de antes no campo', async () => {
    globalThis.fetch = servidor(comVolta);
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={prazo} recentes={[]} />);

    expect(botaoDesfazer()).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(botaoDesfazer()).not.toBeNull());
    expect(campoPrazo().value).toBe('2030-01-20');

    fireEvent.click(botaoDesfazer()!);
    await waitFor(() => expect(chamadas()).toHaveLength(3));
    expect(chamadas()[2][0]).toBe('/comunicacao-visual/api/orcamentos/3/desfazer-jana');
    expect(chamadas()[2][1].method).toBe('POST');
    expect(JSON.parse(chamadas()[2][1].body)).toEqual({ rascunho: 44 });
    await waitFor(() => expect(campoPrazo().value).toBe('2030-01-10'));
    expect(document.querySelector('[data-contract="prazo-desfeito-jana"]')!.textContent).toContain('o prazo voltou para 10/01/2030');
    expect(botaoDesfazer()).toBeNull();
  });

  it('UC-JUNICA-38 · sem volta do servidor não há Desfazer; e a recusa do servidor não troca o prazo', async () => {
    globalThis.fetch = servidor();
    const { unmount } = render(
      <Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={prazo} recentes={[]} />,
    );
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(chamadas()).toHaveLength(2));
    await waitFor(() => expect(faixa()).toBeNull());
    expect(document.querySelector('[data-contract="desfazer-prazo-jana"]')).toBeNull();
    unmount();

    globalThis.fetch = servidor(comVolta, resposta(410, { message: 'Não dá mais para desfazer: passou o tempo ou já foi desfeito.' }));
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={prazo} recentes={[]} />);
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(botaoDesfazer()).not.toBeNull());
    fireEvent.click(botaoDesfazer()!);
    await waitFor(() => expect(screen.getByText(/Não dá mais para desfazer/)).toBeTruthy());
    expect(campoPrazo().value).toBe('2030-01-20');
    expect(botaoDesfazer()).toBeNull();
  });

  it('UC-JUNICA-37 · um colega salvou depois que a Jana preencheu: o 409 mostra o que mudou e reabre o orçamento gravado', async () => {
    const recusa = resposta(409, {
      message: 'O orçamento ORC-2026-00003 mudou depois que a Jana preencheu: Prazo de entrega era 10/01/2030 e agora é 25/01/2030. Nada foi gravado.',
      mudou: [{ campo: 'prazo', rotulo: 'Prazo de entrega', era_rotulo: '10/01/2030', agora_rotulo: '25/01/2030' }],
    });
    globalThis.fetch = vi.fn((url: string) =>
      Promise.resolve(
        url.includes('cartoes-do-gerente') ? resposta(200, []) : url.endsWith('/calcular') ? resposta(200, { subtotal: 60, total: 60, itens: [] }) : recusa,
      ),
    ) as unknown as typeof fetch;
    const visit = vi.mocked(router.visit);
    visit.mockClear();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={prazo} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(screen.getByText(/era 10\/01\/2030 e agora é 25\/01\/2030/)).toBeTruthy());
    expect(JSON.parse(chamadas()[1][1].body).rascunho).toBe(44);
    expect(visit).toHaveBeenCalledWith('/comunicacao-visual?orcamento=3', { preserveScroll: true });
    expect(botaoDesfazer()).toBeNull();
  });

  it('UC-JUNICA-37 · CONTROLE: 409 do Salvar sem rascunho da Jana não reabre a tela', async () => {
    globalThis.fetch = vi.fn((url: string) =>
      Promise.resolve(
        url.includes('cartoes-do-gerente')
          ? resposta(200, [])
          : url.endsWith('/calcular')
            ? resposta(200, { subtotal: 60, total: 60, itens: [] })
            : resposta(409, { message: 'Orçamento já virou OS.' }),
      ),
    ) as unknown as typeof fetch;
    const visit = vi.mocked(router.visit);
    visit.mockClear();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={null} recentes={[]} />);

    fireEvent.change(campoPrazo(), { target: { value: '2030-02-01' } });
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(screen.getByText('Orçamento já virou OS.')).toBeTruthy());
    expect(visit).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-38 · passou a hora que o servidor deu, o Desfazer some', async () => {
    globalThis.fetch = servidor({ desfazer: { ...comVolta.desfazer, ate: new Date(Date.now() + 50).toISOString() } });
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={prazo} recentes={[]} />);
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(chamadas()).toHaveLength(2));
    await waitFor(() => expect(document.querySelector('[data-contract="desfazer-prazo-jana"]')).toBeNull(), { timeout: 2000 });
    await new Promise((r) => setTimeout(r, 100));
    expect(botaoDesfazer()).toBeNull();
  });
});

describe('Calculadora CV · desconto preenchido pela Jana', () => {
  const desconto: RascunhoPrazo = {
    id: 45, motivo: 'cliente fecha hoje', de: null, para: null, para_rotulo: null, desconto: { de: 0, para: 10 }, vencido: false,
  };
  const campoDesconto = () => screen.getByLabelText('Desconto (R$)') as HTMLInputElement;
  const faixaDesconto = () => document.querySelector('[data-contract="rascunho-desconto-jana"]') as HTMLElement | null;

  it('UC-JUNICA-34/36 · abre com o desconto no campo, o total antes → depois e o aviso sem volta; o Salvar leva o rascunho e o total visto', async () => {
    globalThis.fetch = servidor();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={desconto} recentes={[]} />);

    const texto = faixaDesconto()!.textContent!.replace(/\s/g, ' ');
    expect(texto).toContain('de R$ 0,00 para R$ 10,00');
    expect(texto).toContain('O total vai de R$ 60,00 para R$ 50,00');
    expect(texto).toContain('não volta pelo Desfazer');
    expect(faixa()!.textContent).not.toContain('preencheu o prazo');
    expect(parseDecimalPtBR(campoDesconto().value)).toBe(10);
    expect(campoPrazo().value).toBe('2030-01-10');
    expect(chamadas()).toHaveLength(0);

    globalThis.fetch = vi.fn((url: string) =>
      Promise.resolve(
        url.includes('cartoes-do-gerente')
          ? resposta(200, [])
          : url.endsWith('/calcular')
            ? resposta(200, { subtotal: 60, desconto: 10, total: 50, itens: [] })
            : resposta(200, { id: 3, numero: 'ORC-2026-00003', status: 'rascunho' }),
      ),
    ) as unknown as typeof fetch;
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(chamadas()).toHaveLength(2));
    const corpo = JSON.parse(chamadas()[1][1].body);
    expect(corpo.rascunho).toBe(45);
    expect(corpo.desconto).toBe(10);
    expect(corpo.total_mostrado).toBe(50);
    expect(corpo.data_prazo).toBe('2030-01-10');
  });

  it('UC-JUNICA-34 · Descartar volta o desconto gravado', async () => {
    globalThis.fetch = servidor();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={desconto} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Descartar' }));
    await waitFor(() => expect(faixa()).toBeNull());
    expect(chamadas()[0][0]).toBe('/ia/unica/rascunhos/45/descartar');
    expect(parseDecimalPtBR(campoDesconto().value)).toBe(0);
  });

  it('UC-JUNICA-34 · desconto gravado mudou depois que a Jana preencheu: avisa e não troca nada', () => {
    globalThis.fetch = servidor();
    render(
      <Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={{ ...desconto, vencido: true }} recentes={[]} />,
    );

    expect(faixa()!.textContent).toContain('O orçamento mudou depois que a Jana preencheu');
    expect(parseDecimalPtBR(campoDesconto().value)).toBe(0);
    expect(screen.queryByRole('button', { name: /Salvar alterações/ })).toBeNull();
  });
});

describe('Calculadora CV · peças mudadas pela Jana', () => {
  const pecas: RascunhoPrazo = {
    id: 46, motivo: 'cliente quer mais', de: null, para: null, para_rotulo: null,
    itens: [{ posicao: 1, campo: 'quantidade', de: 1, para: 3 }, { posicao: 1, campo: 'largura_m', de: 1, para: 1.5 }], vencido: false,
  };
  // Pode haver mais de um campo com o mesmo rótulo (celular e tela larga); a peça 1 é o primeiro.
  const campo = (rotulo: string) => screen.getAllByLabelText(rotulo)[0] as HTMLInputElement;
  const faixaPecas = () => document.querySelector('[data-contract="rascunho-pecas-jana"]') as HTMLElement | null;

  it('UC-JUNICA-34/36 · abre com a quantidade e a medida na peça, o total antes → depois e o aviso sem volta; o Salvar leva o rascunho e o total visto', async () => {
    globalThis.fetch = servidor();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={pecas} recentes={[]} />);

    const texto = faixaPecas()!.textContent!.replace(/\s/g, ' ');
    expect(texto).toContain('quantidade da peça 1 (Placa): de 1 para 3');
    expect(texto).toContain('largura da peça 1 (Placa): de 1 m para 1,5 m');
    expect(texto).toContain('O total vai de R$ 60,00 para R$ 270,00');
    expect(texto).toContain('não volta pelo Desfazer');
    expect(parseDecimalPtBR(campo('Quantidade de peças').value)).toBe(3);
    expect(parseDecimalPtBR(campo('Largura em metros').value)).toBe(1.5);
    expect(parseDecimalPtBR(campo('Altura em metros').value)).toBe(1);
    expect(chamadas()).toHaveLength(0);

    globalThis.fetch = vi.fn((url: string) =>
      Promise.resolve(
        url.includes('cartoes-do-gerente')
          ? resposta(200, [])
          : url.endsWith('/calcular')
            ? resposta(200, { subtotal: 270, total: 270, itens: [] })
            : resposta(200, { id: 3, numero: 'ORC-2026-00003', status: 'rascunho' }),
      ),
    ) as unknown as typeof fetch;
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    await waitFor(() => expect(chamadas()).toHaveLength(2));
    const corpo = JSON.parse(chamadas()[1][1].body);
    expect(corpo.rascunho).toBe(46);
    expect(corpo.total_mostrado).toBe(270);
    expect(corpo.itens[0]).toMatchObject({ quantidade: 3, largura_m: 1.5, altura_m: 1 });
  });

  it('UC-JUNICA-34 · Descartar volta a peça gravada', async () => {
    globalThis.fetch = servidor();
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={pecas} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Descartar' }));
    await waitFor(() => expect(faixa()).toBeNull());
    expect(chamadas()[0][0]).toBe('/ia/unica/rascunhos/46/descartar');
    expect(parseDecimalPtBR(campo('Quantidade de peças').value)).toBe(1);
    expect(parseDecimalPtBR(campo('Largura em metros').value)).toBe(1);
  });

  it('UC-JUNICA-34 · peça gravada mudou depois que a Jana preencheu: avisa e não troca nada', () => {
    globalThis.fetch = servidor();
    render(
      <Index podeCriar bizName="Gráfica Teste" materiais={materiais} orcamento={orcamento} rascunhoPrazo={{ ...pecas, vencido: true }} recentes={[]} />,
    );

    expect(faixa()!.textContent).toContain('as peças gravadas já são outras');
    expect(parseDecimalPtBR(campo('Quantidade de peças').value)).toBe(1);
    expect(screen.queryByRole('button', { name: /Salvar alterações/ })).toBeNull();
  });
});
