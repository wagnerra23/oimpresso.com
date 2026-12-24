// Ajuda da IA (/loja/ia) e "Preencher pela foto" do cadastro. O limite, a conferência e a gravação são do servidor:
// tests/Feature/Domain/Loja/IaDaLojaTest.php. Nada aqui chama IA: o fetch é dublê.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

let uso: { respostas: number; franquia: number; parada: boolean } | null = { respostas: 3, franquia: 100, parada: false };
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: vi.fn(), get: vi.fn() }, usePage: () => ({ props: { jana: { uso } } }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import Ia, { type IaProps } from '@/Pages/Loja/Ia/Index';
import { corpoDaCompra, problemaDaCompra, totalDaCompra, type ItemLido } from '@/Pages/Loja/Ia/_components/compra';
import { PreencherPelaFoto } from '@/Pages/Produto/_components/formulario/PreencherPelaFoto';

const PROPS: IaProps = { abas: ['texto', 'compra', 'resposta'], podeSalvarDescricao: true, lojas: { 5: 'Centro' }, fornecedores: [{ id: 9, nome: 'Confecção Fictícia' }] };
const item = (m: Partial<ItemLido> = {}): ItemLido => ({ descricao: 'VEST', referencia: null, codigo_barras: null, tamanho: 'M', cor: null, quantidade: 2, custo: 40.5, peca: { variation_id: 7, nome: 'Vestido M' }, ...m });
const porUrl = (respostas: Record<string, unknown>) => vi.fn((url: string, _o?: RequestInit) => {
  const chave = Object.keys(respostas).find((k) => url.startsWith(k)) ?? '';
  return Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(respostas[chave]) });
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); uso = { respostas: 3, franquia: 100, parada: false }; });

describe('Ajuda da IA', () => {
  it('UC-IAL-01 · com o limite acabado, ou sem limite, o botão fica apagado e a tela diz por quê', () => {
    uso = { respostas: 100, franquia: 100, parada: true };
    const { unmount } = render(<Ia {...PROPS} abas={['texto']} />);
    expect((screen.getByRole('button', { name: 'Escrever descrição e legenda' }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByText(/chegou no limite de IA deste mês/)).toBeTruthy();
    unmount();
    uso = null;
    render(<Ia {...PROPS} abas={['compra']} />);
    expect(screen.getByText(/ainda não tem limite de IA definido/)).toBeTruthy();
  });

  it('UC-IAL-02 · escreve o texto, a pessoa muda e grava o que ela escreveu', async () => {
    const fetch = porUrl({ '/loja/ia/pecas': [{ product_id: 4, variation_id: 7, peca: 'Vestido Aurora', nome: 'Vestido Aurora M' }], '/loja/ia/texto/salvar': { ok: true }, '/loja/ia/texto': { descricao: 'Da IA', legenda: 'Post', com_foto: false } });
    vi.stubGlobal('fetch', fetch);
    render(<Ia {...PROPS} abas={['texto']} />);
    fireEvent.change(screen.getByLabelText('Peça'), { target: { value: 'aur' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Vestido Aurora' }));
    fireEvent.click(screen.getByRole('button', { name: 'Escrever descrição e legenda' }));
    fireEvent.change(await screen.findByLabelText('Descrição da peça'), { target: { value: 'Minha versão' } });
    expect(screen.getByText(/não tem foto no cadastro/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Gravar na peça' }));
    expect(await screen.findByText('Descrição gravada em Vestido Aurora.')).toBeTruthy();
    const salvar = fetch.mock.calls.find((c) => c[0] === '/loja/ia/texto/salvar')!;
    expect(JSON.parse(salvar[1]!.body as string)).toEqual({ product_id: 4, descricao: 'Minha versão' });
  });

  it('UC-IAL-03 · a compra só grava com fornecedor, loja, peça, quantidade e custo em cada linha', () => {
    expect(totalDaCompra([item(), item({ quantidade: 5 })])).toBe(283.5); // 81,00 + 202,50
    expect(problemaDaCompra(null, 5, [item()])).toBe('Escolha o fornecedor.');
    expect(problemaDaCompra(9, null, [item()])).toBe('Escolha a loja.');
    expect(problemaDaCompra(9, 5, [item({ peca: null })])).toMatch(/Escolha a peça de cada linha/);
    expect(problemaDaCompra(9, 5, [item({ quantidade: null })])).toMatch(/quantidade/);
    expect(problemaDaCompra(9, 5, [item({ custo: null })])).toMatch(/custo/);
    expect(problemaDaCompra(9, 5, [])).toMatch(/Não há item/);
    expect(problemaDaCompra(9, 5, [item()])).toBeNull();
    expect(corpoDaCompra(9, 5, 'NF-7', [item()])).toEqual({ contact_id: 9, location_id: 5, numero: 'NF-7', itens: [{ variation_id: 7, quantidade: 2, custo: 40.5 }] });
  });

  it('UC-IAL-04 · a foto vai como arquivo e a diferença para o total do papel aparece', async () => {
    const fetch = porUrl({ '/loja/ia/compra': { fornecedor: 'Confecção Fictícia', contact_id: 9, numero: 'NF-7', total: 100, itens: [item()] } });
    vi.stubGlobal('fetch', fetch);
    render(<Ia {...PROPS} abas={['compra']} />);
    fireEvent.change(screen.getByLabelText('Foto da nota ou do pedido do fornecedor'), { target: { files: [new File(['x'], 'nota.jpg', { type: 'image/jpeg' })] } });
    fireEvent.click(screen.getByRole('button', { name: 'Ler a foto' }));
    expect(await screen.findByText(/No papel: R\$\s100,00\. Confira a diferença/)).toBeTruthy();
    const o = fetch.mock.calls[0]![1]!;
    expect(o.body).toBeInstanceOf(FormData);
    expect((o.headers as Record<string, string>)['Content-Type']).toBeUndefined();
  });

  it('UC-IAL-05 · no cadastro, a IA só preenche o que está vazio', async () => {
    vi.stubGlobal('fetch', porUrl({ '/loja/ia/peca': { nome: 'Vestido midi', category_id: 3, categoria: 'Vestidos', cores: ['Azul'], descricao: 'Vestido.' } }));
    const definir = vi.fn();
    const foto = new File(['x'], 'v.jpg', { type: 'image/jpeg' });
    const { unmount } = render(<PreencherPelaFoto data={{ name: '', category_id: '', product_description: '', image: null } as never} definir={definir} />);
    expect((screen.getByRole('button', { name: 'Preencher pela foto' }) as HTMLButtonElement).disabled).toBe(true);
    unmount();
    render(<PreencherPelaFoto data={{ name: 'Meu nome', category_id: '', product_description: '', image: foto } as never} definir={definir} />);
    fireEvent.click(screen.getByRole('button', { name: 'Preencher pela foto' }));
    await waitFor(() => expect(definir).toHaveBeenCalledTimes(2));
    expect(definir).toHaveBeenCalledWith('category_id', 3);
    expect(definir).toHaveBeenCalledWith('product_description', 'Vestido.');
    expect(screen.getByText(/Cores que ela viu: Azul/)).toBeTruthy();
  });

  it('UC-IAL-06 · nota já lançada só grava se a pessoa confirmar, com a mesma chave de envio nos dois pedidos', async () => {
    const pedidos: { url: string; corpo: Record<string, unknown> | null }[] = [];
    vi.stubGlobal('fetch', vi.fn((url: string, o?: RequestInit) => {
      const corpo = typeof o?.body === 'string' ? (JSON.parse(o.body) as Record<string, unknown>) : null;
      pedidos.push({ url, corpo });
      const r = url !== '/loja/ia/compra/gravar' ? { status: 200, json: { fornecedor: 'Confecção Fictícia', contact_id: 9, numero: 'NF-7', total: 81, itens: [item()] } }
        : corpo?.confirmar_repetida ? { status: 200, json: { id: 3, numero: 'C-3', total: 81 } } : { status: 422, json: { errors: { repetida: ['A nota NF-7 já está na compra C-1.'] } } };
      return Promise.resolve({ ok: r.status === 200, status: r.status, json: () => Promise.resolve(r.json) });
    }));
    render(<Ia {...PROPS} abas={['compra']} />);
    fireEvent.change(screen.getByLabelText('Foto da nota ou do pedido do fornecedor'), { target: { files: [new File(['x'], 'nota.jpg', { type: 'image/jpeg' })] } });
    fireEvent.click(screen.getByRole('button', { name: 'Ler a foto' }));
    fireEvent.click(await screen.findByRole('button', { name: /^(Criar|Gravar|Lançar).*compra/ }));
    expect((await screen.findByRole('alert')).textContent).toContain('A nota NF-7 já está na compra C-1. Nada foi gravado.');
    fireEvent.click(screen.getByRole('button', { name: 'É outra nota: lançar mesmo assim' }));
    await waitFor(() => expect(pedidos).toHaveLength(3));
    const [primeiro, segundo] = pedidos.slice(1).map((p) => p.corpo!);
    expect(primeiro!.confirmar_repetida).toBeUndefined();
    expect(segundo).toEqual({ ...primeiro, confirmar_repetida: true });
    expect(String(primeiro!.chave).length).toBeGreaterThan(10);
    await waitFor(() => expect(screen.queryByRole('alert')).toBeNull());
  });
});
