// Passos que travavam a loja de roupa no percurso de 25/12/2026: o que é da tela. Servidor: UC-VLOJ-750 a 758
// (tests/Feature/Domain/Loja/PassosQueTravavamTest.php).
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn(), visit: (...a: unknown[]) => visit(...a) }, usePage: () => ({ props: {} }),
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import { enviarJson } from '@/Lib/enviarJson';
import Faccao from '@/Pages/Loja/Faccao/Index';
import Metas from '@/Pages/Loja/Metas/Index';
import Regras, { type Regra } from '@/Pages/Loja/Regras/Index';
import TrocaDeOutraLoja from '@/Pages/Loja/TrocaDeOutraLoja/Index';
import SupplierCombobox from '@/Pages/Purchase/_components/SupplierCombobox';

/** Cada endereço responde o seu; o que não estiver na lista responde vazio. */
const responde = (porUrl: Record<string, [number, unknown]>) => {
  const f = vi.fn((u: string, _o?: RequestInit) => {
    const [status, corpo] = Object.entries(porUrl).find(([p]) => u.startsWith(p))?.[1] ?? [200, []];
    return Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(corpo) });
  });
  vi.stubGlobal('fetch', f);
  return f;
};
const corpoDe = (f: ReturnType<typeof responde>, url: string) => JSON.parse(f.mock.calls.filter(([u, o]) => u === url && o?.method === 'POST').at(-1)![1]!.body as string);
const escreve = (campo: HTMLElement, valor: string) => { fireEvent.change(campo, { target: { value: valor } }); fireEvent.blur(campo); };
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
const escolher = async (rotulo: string, opcao: string) => {
  fireEvent.keyDown(screen.getByLabelText(rotulo), { key: 'Enter' });
  fireEvent.click(await screen.findByRole('option', { name: opcao }));
};
beforeAll(() => { Element.prototype.scrollIntoView = vi.fn(); Element.prototype.hasPointerCapture = vi.fn(() => false); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); visit.mockReset(); });

describe('Passos que travavam', () => {
  it('UC-VLOJ-752 · a regra ligada oferece mostrar as peças que já têm saldo, e só faz no clique', async () => {
    const f = responde({ '/loja/regras/ligar-pecas': [200, { ligadas: 6 }] });
    const r: Regra = { chave: 'peca_vende_onde_chegou', nome: 'Vender onde a peça chegou', texto: 'x', ligada: true, valor: null, numero: null, avisos: [],
      acao: { texto: '6 peças já têm saldo em lojas onde não aparecem na venda (cada loja conta uma vez).', rotulo: 'Mostrar estas 6 na venda', url: '/loja/regras/ligar-pecas' } };
    render(<Regras empresa={{ id: 98, nome: 'Loja' }} empresas={null} grupos={[{ nome: 'Rede', regras: [r] }]} historico={[]} />);
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(botao('Mostrar estas 6 na venda'));
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['grupos'] }));
    expect(corpoDe(f, '/loja/regras/ligar-pecas')).toEqual({ empresa: 98 });
  });

  it('UC-VLOJ-753 · quem tem mais de uma loja só abre a troca depois de dizer qual recebe', async () => {
    responde({ '/loja/troca-de-outra-loja': [200, { vendas: [{ id: 55, numero: '0006', data: '2026-12-25', loja: 'Centro' }] }] });
    render(<TrocaDeOutraLoja lojas={[{ id: 1, nome: 'Centro' }, { id: 2, nome: 'Praia' }]} />);
    escreve(screen.getByLabelText(/Número da venda/), '0006');
    fireEvent.click(botao('Procurar'));
    const receber = (await screen.findByRole('button', { name: /Receber a troca da venda 0006/ })) as HTMLButtonElement;
    expect(receber.disabled).toBe(true);
    expect(screen.getByText(/Escolha acima a loja que está recebendo/)).toBeTruthy();
    await escolher('Loja que está recebendo a peça', 'Praia');
    fireEvent.click(botao(/Receber a troca da venda 0006/));
    expect(visit).toHaveBeenCalledWith('/vendas/devolucoes/venda/55?loja=2');
  });

  it('UC-VLOJ-754 · sem as faixas no plano, Metas explica onde fica o percentual e não mostra comissão zero', () => {
    const r = { vendas: 1, bruto: 100, devolvido: 0, vendido: 100, ticket: 100, pecas_por_venda: 1, meta: null, pct: null, falta: null, por_dia: null };
    const painel = { mes: '2026-12', dias_restantes: 7, total: r, vendedoras: [{ ...r, id: 1, nome: 'Ana', comissao: { pct: 0, valor: 0 }, proxima: null }], lojas: [] };
    const { rerender } = render(<Metas gere faixasUrl={null} semFaixas={{ usuariosUrl: '/users' }} painel={painel} />);
    expect(screen.queryByRole('link', { name: 'Metas e faixas de comissão' })).toBeNull();
    expect(screen.getByText(/Comissão sobre a venda \(%\)/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir Usuários' }).getAttribute('href')).toBe('/users');
    expect(screen.queryByText(/^Comissão:/)).toBeNull();
    rerender(<Metas gere faixasUrl="/hrm/sales-target" semFaixas={null} painel={painel} />);
    expect(screen.getByRole('link', { name: 'Metas e faixas de comissão' })).toBeTruthy();
    expect(screen.getByText(/^Comissão:/)).toBeTruthy();
  });

  it('UC-VLOJ-755 e 756 · sem a Fabricação no plano, a tela diz o que falta e pede sem ficha técnica, com mão de obra', async () => {
    const f = responde({
      '/loja/faccao/pecas': [200, [{ product_id: 7, variation_id: 70, peca: 'Vestido', nome: 'Vestido P' }]],
      '/loja/faccao/grade/7': [200, [{ variation_id: 70, nome: 'P', tem_ficha: false }]], '/loja/faccao': [200, { id: 3 }],
    });
    render(<Faccao ordens={[]} aberta={null} lojas={{ 1: 'Centro' }} situacoes={{}} faccoes={[{ id: 5, nome: 'Costura Fictícia' }]} fichas={{ noPlano: false, url: null }} />);
    expect(screen.getByText(/fica no módulo Fabricação, que não está no plano/)).toBeTruthy();
    fireEvent.click(botao('Nova ordem'));
    fireEvent.change(screen.getByLabelText('Peça a confeccionar'), { target: { value: 'vest' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Vestido' }));
    const tamanho = (await screen.findByLabelText('P')) as HTMLInputElement;
    expect(tamanho.disabled).toBe(true);
    expect(screen.queryByRole('link', { name: /Receitas/ })).toBeNull(); // o link daria 403
    fireEvent.click(screen.getByRole('checkbox', { name: /Pedir sem ficha técnica/ }));
    escreve(tamanho, '6');
    await escolher('Facção', 'Costura Fictícia');
    expect(botao(/Criar ordem/).disabled).toBe(true); // falta a mão de obra
    expect(screen.getByText(/Diga a mão de obra por peça/)).toBeTruthy();
    escreve(screen.getByLabelText('Mão de obra por peça boa'), '8,00');
    fireEvent.click(botao('Criar ordem de 6 peças'));
    await waitFor(() => expect(corpoDe(f, '/loja/faccao')).toMatchObject({ sem_ficha: true, product_id: 7, contact_id: 5, grade: [{ variation_id: 70, quantidade: 6, mao_de_obra: 8 }] }));
  });

  it('UC-VLOJ-757 · fornecedor que não existe é cadastrado dali e já fica escolhido; sem permissão, não oferece', async () => {
    const f = responde({ '/purchases/get_suppliers': [200, []], '/contacts': [200, { success: true, data: { id: 31, name: 'Confecções Fictícia' } }] });
    const escolheu = vi.fn();
    const enviouATela = vi.fn((e: { preventDefault: () => void }) => e.preventDefault());
    const { rerender } = render(<form onSubmit={enviouATela}><SupplierCombobox value={null} onChange={escolheu} podeCadastrar /></form>);
    fireEvent.change(screen.getByRole('combobox'), { target: { value: 'Confecções Fictícia' } });
    fireEvent.click(await screen.findByText('Cadastrar “Confecções Fictícia” como fornecedor'));
    expect(await screen.findByRole('heading', { name: 'Cadastrar fornecedor' })).toBeTruthy();
    expect((screen.getByTestId('quickadd-name') as HTMLInputElement).value).toBe('Confecções Fictícia');
    fireEvent.submit(document.getElementById('quickadd-cliente')!);
    await waitFor(() => expect(escolheu).toHaveBeenCalledWith({ id: 31, label: 'Confecções Fictícia' }));
    expect(corpoDe(f, '/contacts')).toMatchObject({ type: 'supplier', first_name: 'Confecções Fictícia' });
    expect(enviouATela).not.toHaveBeenCalled(); // cadastrar o fornecedor não grava a compra

    rerender(<form><SupplierCombobox key="b" value={null} onChange={escolheu} /></form>);
    fireEvent.change(screen.getByRole('combobox'), { target: { value: 'Ninguém' } });
    expect(await screen.findByText(/Nenhum fornecedor encontrado para/)).toBeTruthy();
    expect(screen.queryByText(/como fornecedor/)).toBeNull();
  });

  it('UC-VLOJ-759 · no meio de uma publicação a mensagem não culpa a internet, e a nova tentativa leva a mesma chave', async () => {
    const f = responde({ '/loja/ajustes': [503, { message: 'Service Unavailable' }] });
    const r = await enviarJson('/loja/ajustes', { linha: 9 });
    expect(r.erros).toEqual({ geral: 'O sistema está sendo atualizado, tente de novo em instantes.' });
    await enviarJson('/loja/ajustes', { linha: 9 });
    const chaves = f.mock.calls.map(([, o]) => (o!.headers as Record<string, string>)['X-Chave-De-Envio']);
    expect(chaves[1]).toBe(chaves[0]);
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('rede')));
    expect((await enviarJson('/loja/ajustes', { linha: 10 })).erros).toEqual({ geral: 'Não deu para salvar. Confira a internet e tente de novo.' });
  });

  it('UC-VLOJ-759 · campo estreito fica estreito: a largura pedida vence a do campo padrão', () => {
    // `.cw-input{width:100%}` está fora de camada e vencia `w-20`; com "!" vence a classe, só onde foi pedido.
    render(<Regras empresa={{ id: 98, nome: 'Loja' }} empresas={null} historico={[]} grupos={[{ nome: 'Estoque', regras: [{ chave: 'reposicao_do_salao', nome: 'Repor o salão', texto: 'x', ligada: false, valor: null, avisos: [],
      numero: { rotulo: 'Peças', sufixo: 'peças', casas: 0, maximo: 99, obrigatorio: false } }] }]} />);
    expect(screen.getByLabelText('Peças (peças)').className).toContain('w-28!');
  });
});
