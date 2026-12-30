/** Os títulos de uma decisão num botão só, com a lista ao lado: contrato em Pages/Jana/TelaUnica.casos.md (UC-JUNICA-97). */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { reload: vi.fn(), get: vi.fn(), post: vi.fn(), delete: vi.fn(), on: vi.fn(() => () => undefined) },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Jana/_components/AssistantUiChat', () => ({
  JanaAssistantUiChat: ({ fimDaConversa }: { fimDaConversa?: (n: number, p: { vez: number; ids: number[] }) => React.ReactNode }) => (
    <div data-testid="chat-da-jana">{fimDaConversa?.(0, { vez: 0, ids: [] })}</div>
  ),
}));

import TelaUnica from '@/Pages/Jana/TelaUnica';
import { abrirAba, comoTitulos, SEM_ABAS, soRegistros } from '@/Pages/Jana/_components/unica/abas';
import TitulosAoLado from '@/Pages/Jana/_components/unica/TitulosAoLado';
import { TelasLigadas } from '@/Pages/Jana/_components/unica/FichaAoLado';

const titulo = (id: number) => ({ tipo: 'titulo', id, rotulo: 'Título', valor: 100, destaque: 'vencimento' });
const sete = [1, 2, 3, 4, 5, 6, 7].map(titulo);
const tela = (ligadas: object[], conversa = 1) => (
  <TelaUnica
    {...({
      businessNome: 'Empresa', businesses: [], usuarioNome: 'Teste', usuarioNomeCurto: 'T', usuarioEmail: '', usuarioCargo: '', usuarioIniciais: 'T',
      conversas: { fixadas: [], rotinas: [], recentes: [] }, conversa: { id: conversa, titulo: 'Conversa', status: 'ativa' }, mensagens: [], metas: [],
      podeGerenciarMetas: false, ehDono: true, resumo: null, semana: null, relatorio: null, decididas: [], motivosRecusa: [],
      objetivos: [{ chave: 'caixa', rotulo: 'Caixa', total: 1, rs_em_jogo: 0 }], envioLigado: true, emPausa: false, trabalhos: [], rotinas: [],
      desfazer: [], valoresParaConfirmar: [],
      propostas: [{
        id: 1, titulo: 'Cobrar cliente 1', objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Fictício', cliente_id: 5, rs_em_jogo: 700, chance: 0.5,
        aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
        detalhe: { quantidade: ligadas.length, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
        mensagem: { status: 'pronto', texto: 'Olá', hash: 'h1', canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
        ligadas,
      }],
    } as never)}
  />
);
const ficha = (id: number) => ({
  caminho: 'Finanças › Contas a receber', titulo: `Título 223${id}`, href: '/financeiro/unificado', rotuloDoLink: 'Abrir em Contas a receber',
  campos: [
    { chave: 'parcela', rotulo: 'Parcela', valor: `${id} de 7` },
    { chave: 'valor', rotulo: 'Valor', valor: 'R$ 100,00' },
    { chave: 'vencimento', rotulo: id === 1 ? 'Venceu em' : 'Vencimento', valor: `0${id}/12/2026` },
  ],
});
/** O servidor: o que a pessoa não pode ver responde 404; o que falha, 500. */
const servidor = ({ sem = [], falha = [] }: { sem?: number[]; falha?: number[] } = {}) => {
  const f = vi.fn((url: string) => {
    const id = Number(url.split('/').pop());
    const status = sem.includes(id) ? 404 : falha.includes(id) ? 500 : 200;
    return Promise.resolve({ ok: status === 200, status, json: async () => ficha(id) });
  });
  vi.stubGlobal('fetch', f);
  return f;
};
const clicar = (name: string | RegExp) => fireEvent.click(screen.getByRole('button', { name }));
const abas = () => screen.queryAllByRole('tab').map((t) => t.textContent);

let largura = 1200;
beforeEach(() => {
  largura = 1200;
  window.localStorage.clear();
  window.sessionStorage.clear();
  window.innerWidth = 1440;
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockImplementation(() => largura);
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-97: vários títulos num botão só', () => {
  it('UC-JUNICA-97: com um título, o botão abre o título direto', async () => {
    const f = servidor();
    render(tela([titulo(1)]));
    expect(screen.queryByRole('button', { name: /^Ver os/ })).toBeNull();
    clicar(/^Título de/);
    expect(f.mock.calls.map((c) => c[0])).toEqual(['/ia/unica/ficha/titulo/1']);
    expect(await screen.findByRole('complementary', { name: 'Título 2231' })).toBeTruthy();
  });

  it('UC-JUNICA-97: com sete, um botão abre a lista com número, vencimento e parcela, e a linha abre o título na aba dele', async () => {
    const f = servidor();
    render(tela(sete));
    expect(screen.queryByRole('button', { name: /^Título/ })).toBeNull();
    expect(screen.queryByRole('button', { name: /^Mais/ })).toBeNull();
    expect(f).not.toHaveBeenCalled();
    clicar('Ver os 7 títulos');
    const lista = await screen.findByRole('list', { name: 'Títulos desta decisão' });
    await waitFor(() => expect(within(lista).getAllByRole('button')).toHaveLength(7));
    expect(within(lista).getByRole('button', { name: /Título 2231/ }).textContent).toMatch(/Venceu em 01\/12\/2026 · parcela 1 de 7.*100,00/);
    expect(within(lista).getByRole('button', { name: /Título 2237/ }).textContent).toContain('Vencimento 07/12/2026');
    expect(f).toHaveBeenCalledTimes(7);
    expect(abas()).toEqual(['7 títulos']);
    fireEvent.click(within(lista).getByRole('button', { name: /Título 2233/ }));
    expect(await screen.findByRole('complementary', { name: 'Título 2233' })).toBeTruthy();
    expect(document.querySelector('[data-destaque="true"]')?.textContent).toContain('03/12/2026');
    expect(abas()).toEqual(['7 títulos', 'Título 2233']);
    // A lista continua na aba dela.
    fireEvent.click(screen.getByRole('tab', { name: /7 títulos/ }));
    expect(await screen.findByRole('list', { name: 'Títulos desta decisão' })).toBeTruthy();
  });

  it('UC-JUNICA-97 · [T0] sem permissão, a lista não mostra número, vencimento nem valor de título nenhum', async () => {
    servidor({ sem: [1, 2, 3, 4, 5, 6, 7] });
    render(tela(sete));
    clicar('Ver os 7 títulos');
    expect(await screen.findByText('Não encontrei estes títulos, ou você não pode vê-los.')).toBeTruthy();
    expect(screen.queryByRole('list', { name: 'Títulos desta decisão' })).toBeNull();
    expect(screen.getByRole('complementary', { name: '7 títulos' }).textContent).not.toMatch(/223|2026|100,00/);
  });

  it('UC-JUNICA-97 · [T0] os que a pessoa não pode ver só entram na conta', async () => {
    servidor({ sem: [2, 5] });
    render(tela(sete));
    clicar('Ver os 7 títulos');
    expect(await screen.findByText('2 títulos não aparecem: não encontrei, ou você não pode ver.')).toBeTruthy();
    await waitFor(() => expect(within(screen.getByRole('list', { name: 'Títulos desta decisão' })).getAllByRole('button')).toHaveLength(5));
    expect(screen.queryByText('Título 2232')).toBeNull();
  });

  it('UC-JUNICA-97: o que falhou avisa e deixa tentar de novo', async () => {
    servidor({ falha: [4] });
    render(tela(sete));
    clicar('Ver os 7 títulos');
    expect(await screen.findByText('Não consegui abrir 1 título agora.')).toBeTruthy();
    servidor();
    clicar('Tentar de novo');
    expect(await screen.findByText('Título 2234')).toBeTruthy();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('UC-JUNICA-97: lê dez por vez; Mostrar mais não relê os que já estão à vista', async () => {
    const f = servidor();
    render(tela(Array.from({ length: 12 }, (_, i) => titulo(i + 1))));
    clicar('Ver os 12 títulos');
    await screen.findByText('Título 2231');
    expect(f).toHaveBeenCalledTimes(10);
    clicar('Mostrar mais 2');
    expect(await screen.findByText('Título 22312')).toBeTruthy();
    expect(f).toHaveBeenCalledTimes(12);
    expect(screen.queryByRole('button', { name: /^Mostrar mais/ })).toBeNull();
  });

  it('UC-JUNICA-97: Mostrar mais enquanto ainda lê não interrompe as primeiras; reler traz todas as que estavam à vista', async () => {
    const soltar: (() => void)[] = [];
    const f = vi.fn((url: string) => new Promise((ok, falhou) => {
      const id = Number(url.split('/').pop());
      soltar.push(() => (sinais[id]?.aborted ? falhou(new Error('cancelado')) : ok({ ok: true, status: 200, json: async () => ficha(id) })));
    }));
    const sinais: Record<number, AbortSignal> = {};
    vi.stubGlobal('fetch', (url: string, o: { signal: AbortSignal }) => { sinais[Number(url.split('/').pop())] = o.signal; return f(url); });
    const registro = comoTitulos(Array.from({ length: 12 }, (_, i) => titulo(i + 1)))!;
    const painel = (releitura: number) => <TitulosAoLado registro={registro} onAbrir={vi.fn()} onFechar={vi.fn()} releitura={releitura} />;
    const { rerender } = render(painel(0));
    clicar('Mostrar mais 2');
    soltar.splice(0).forEach((s) => s());
    await waitFor(() => expect(screen.getAllByRole('button', { name: /^Título/ })).toHaveLength(12));
    rerender(painel(1));
    expect(f).toHaveBeenCalledTimes(24);
    soltar.splice(0).forEach((s) => s());
    await waitFor(() => expect(screen.getAllByRole('button', { name: /^Título/ })).toHaveLength(12));
  });

  it('UC-JUNICA-97: a aba da lista volta depois de a página ser montada de novo, sem guardar valor', async () => {
    servidor();
    const pagina = render(tela(sete));
    clicar('Ver os 7 títulos');
    pagina.unmount();
    expect(JSON.parse(window.sessionStorage.getItem('oimpresso.jana.abas') ?? '')).toEqual({
      1: { abas: [{ tipo: 'titulos', id: 1, rotulo: '7 títulos', itens: [1, 2, 3, 4, 5, 6, 7] }], ultima: 'titulos-1' },
    });
    render(tela(sete));
    fireEvent.click(screen.getByRole('tab', { name: /7 títulos/ }));
    expect(await screen.findByText('Título 2237')).toBeTruthy();
    cleanup();
    window.sessionStorage.setItem('oimpresso.jana.abas', '{"1":{"abas":[{"tipo":"titulos","id":1,"rotulo":"7 títulos"}],"ultima":null}}');
    render(tela(sete));
    expect(abas()).toEqual([]);
  });

  it('UC-JUNICA-97: no celular, a lista cobre a conversa e volta a ela', async () => {
    largura = 375;
    window.innerWidth = 375;
    servidor();
    render(tela(sete));
    clicar('Ver os 7 títulos');
    expect(await screen.findByText('Título 2231')).toBeTruthy();
    clicar('Voltar à conversa');
    expect(screen.queryByRole('complementary')).toBeNull();
  });

  it('UC-JUNICA-97: só junta os que têm o mesmo nome; cliente, venda e título com número seguem com o botão deles', () => {
    const abrir = vi.fn();
    const outro = (tipo: string, id: number, rotulo: string) => ({ tipo, id, rotulo, valor: null, destaque: null });
    render(<TelasLigadas ligadas={[outro('cliente', 5, 'Cliente: Fictício'), titulo(1), outro('titulo', 9, 'Título 2239'), titulo(2)]} onAbrir={abrir} />);
    expect(screen.getAllByRole('button').map((b) => b.textContent)).toEqual(['Cliente: Fictício', 'Ver os 2 títulos', 'Título 2239']);
    clicar('Ver os 2 títulos');
    expect(abrir).toHaveBeenCalledWith({ tipo: 'titulos', id: 1, rotulo: '2 títulos', valor: null, destaque: null, itens: [1, 2] });
  });

  it('UC-JUNICA-97: a lista não é registro (fica fora do rascunho ao sair), e abrir de novo troca pela de agora', () => {
    const antes = abrirAba(SEM_ABAS, comoTitulos([titulo(1), titulo(2)])!);
    const depois = abrirAba(antes, comoTitulos(sete)!);
    expect(depois.abas).toHaveLength(1);
    expect(depois.abas[0]).toMatchObject({ rotulo: '7 títulos', itens: [1, 2, 3, 4, 5, 6, 7] });
    expect(soRegistros(depois.abas)).toEqual([]);
  });
});
