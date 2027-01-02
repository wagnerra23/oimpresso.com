/**
 * Menu por ramo (ADR 0511): UC-SHELL-18 e UC-SHELL-22 a UC-SHELL-25 de `Layouts/AppShellV2.casos.md`.
 * O shell inteiro é montado: o que importa é o que a pessoa vê e abre, não cada peça.
 */
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const pagina = vi.hoisted(() => ({ url: '/sells', component: 'Sells/Index', props: {} as Record<string, unknown> }));
const visitar = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...resto }: Record<string, unknown>) => <a href={href as string} {...(resto as object)}>{children as React.ReactNode}</a>,
  usePage: () => pagina,
  router: { visit: visitar, post: vi.fn(), get: vi.fn(), reload: vi.fn(), on: () => () => undefined },
}));

import type React from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import SubNav from '@/Components/shared/SubNav';
import { alinharTela, desfazerAlinhamento, vigiarAlinhamento } from '@/Components/cockpit/menu-por-ramo/alinhar';
import { lembrarTela, telasRecentes } from '@/Components/cockpit/menu-por-ramo/recentes';
import { ondeEstou, procurar, quantasCabem, repartir, sugestoes, tituloDaTela, type MenuNovo, type TelaDoMenu } from '@/Components/cockpit/menu-por-ramo/menu';

const t = (nome: string, href: string, extra: Partial<TelaDoMenu> = {}): TelaDoMenu => ({ nome, href, inertia: true, ...extra });
const MENU: MenuNovo = {
  topo: [{ chave: 'visao_geral', nome: 'Visão geral', icone: 'home', telas: [t('Visão geral', '/home')], acoes: [] }],
  grupos: [
    { chave: 'cadastro', nome: 'Cadastro', icone: 'book-open', cor: 202, lugares: [
      { chave: 'clientes', nome: 'Clientes', icone: 'users', telas: [t('Clientes', '/cliente'), t('Grupos', '/customer-group')], acoes: [t('Novo cliente', '/contacts/create')] },
      { chave: 'produtos', nome: 'Produtos', icone: 'package', acoes: [], telas: [
        t('Produtos', '/products'),
        t('Cadastros de apoio', '/units', { dentro: [t('Marcas', '/units?aba=marcas'), t('Garantias', '/units?aba=garantias')] }),
      ] },
    ] },
    { chave: 'comercial', nome: 'Comercial', icone: 'shopping-cart', cor: 55, lugares: [
      { chave: 'vendas', nome: 'Vendas', icone: 'shopping-cart', acoes: [t('Nova venda', '/sells/create')], telas: [
        t('Todas as vendas', '/sells'), t('Vendas do PDV', '/pos', { antes: ['Lista de POS'] }), t('Orçamentos', '/sells/quotations'), t('Rascunhos', '/sells/drafts'),
        t('Pedidos', '/sales-order'), t('Devoluções', '/vendas/devolucoes'), t('Remessas', '/shipments', { mais: true }), t('Descontos', '/discount', { mais: true }), t('Importar vendas', '/import-sales', { mais: true }),
      ] },
      { chave: 'pdv', nome: 'PDV', icone: 'monitor', telas: [t('Abrir o PDV', '/pos/create')], acoes: [] },
    ] },
    { chave: 'fiscal', nome: 'Fiscal', icone: 'file-text', cor: 175, lugares: [{ chave: 'fiscal', nome: 'Fiscal', icone: 'file-text', acoes: [], telas: [t('Notas fiscais', '/fiscal'), t('NF-e e NFC-e', '/fiscal/nfe')] }] },
    { chave: 'estoque', nome: 'Estoque', icone: 'package', cor: 315, lugares: [
      { chave: 'compras', nome: 'Compras', icone: 'shopping-bag', acoes: [], telas: [t('Compras', '/compras'), t('Fornecedores', '/cliente?type=supplier')] },
      { chave: 'movimentacoes', nome: 'Movimentações', icone: 'arrow-left-right', acoes: [], telas: [t('Transferências', '/stock-transfers')] },
    ] },
  ],
  conta: [t('Assinatura', '/subscription')],
};
const HOJE = [{ label: 'Clientes', href: '/cliente', group: 'cadastro' }, { label: 'Vendas', href: '/sells', group: 'comercial' }];

let estreita = false;
function montar(url: string, { novo = MENU as MenuNovo | null, espaco = null as string | null, filho = <p>Conteúdo</p> as React.ReactNode, suporte = false } = {}) {
  window.history.pushState({}, '', url);
  Object.assign(pagina, { url, props: { shell: { menu: HOJE, menu_novo: novo, espaco, cockpit: { businessNome: 'Empresa Fictícia', businesses: [] }, shortcuts: { ia: false, atendimento: false } }, auth: { user: { id: 1, business_id: 98 }, switched_from: suporte ? { user_id: 7, username: 'suporte' } : null } } });
  return render(<AppShellV2>{filho}</AppShellV2>);
}
const lado = () => screen.getByRole('navigation', { name: 'Navegação principal' });

beforeEach(() => {
  estreita = false;
  localStorage.clear();
  sessionStorage.clear();
  visitar.mockClear();
  window.matchMedia = ((q: string) => ({ matches: q.includes('768') && estreita, media: q, addEventListener: () => undefined, removeEventListener: () => undefined })) as unknown as typeof window.matchMedia;
  globalThis.fetch = vi.fn(() => Promise.resolve(new Response('{}'))) as unknown as typeof fetch;
  Element.prototype.scrollIntoView = () => undefined;
  globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} } as unknown as typeof ResizeObserver;
});
afterEach(cleanup);

describe('onde a página fica no menu', () => {
  const chaves = (url: string) => { const o = ondeEstou(MENU, url); return o && [o.lugar.chave, o.aba?.nome, o.filha?.nome]; };
  it('UC-SHELL-22 · o fechamento marca o Caixa do turno; sem ele no menu da pessoa, o Caixa do dia', () => {
    const dia = t('Caixa do dia', '/vendas/caixa', { tambem: ['/cash-register'] });
    const turno = t('Caixa do turno', '/financeiro/caixa', { tambem: ['/cash-register/register-details', '/cash-register/close-register'] });
    const aba = (telas: TelaDoMenu[], url: string) => ondeEstou({ ...MENU, grupos: [{ chave: 'financas', nome: 'Finanças', icone: 'wallet', cor: 145, lugares: [{ chave: 'caixa', nome: 'Caixa', icone: 'wallet', acoes: [], telas }] }] }, url)?.aba?.nome;
    expect(['/cash-register/register-details', '/cash-register/close-register/5', '/cash-register', '/vendas/caixa'].map((u) => aba([turno, dia], u))).toEqual(['Caixa do turno', 'Caixa do turno', 'Caixa do dia', 'Caixa do dia']);
    expect(aba([dia], '/cash-register/register-details')).toBe('Caixa do dia');
  });

  it('UC-SHELL-22 · ganha o endereço mais específico, e a consulta decide entre telas do mesmo caminho', () => {
    expect(chaves('/sells/123')).toEqual(['vendas', 'Todas as vendas', undefined]);
    expect(chaves('/sells/quotations?status=1')).toEqual(['vendas', 'Orçamentos', undefined]);
    expect(chaves('/units?aba=garantias')).toEqual(['produtos', 'Cadastros de apoio', 'Garantias']);
    expect(chaves('/cliente')).toEqual(['clientes', 'Clientes', undefined]);
    expect(chaves('/cliente?type=supplier')).toEqual(['compras', 'Fornecedores', undefined]);
    expect(chaves('/sells/create')).toEqual(['vendas', undefined, undefined]);
    expect(chaves('/pos/create')).toEqual(['pdv', 'Abrir o PDV', undefined]);
    expect(chaves('/homenagem')).toBeNull();
  });
  it('UC-SHELL-22 · a ficha que a tela abre em outro caminho segue na aba dela', () => {
    const novo = structuredClone(MENU);
    novo.grupos[1]!.lugares.push({ chave: 'crm', nome: 'CRM', icone: 'user-plus', acoes: [], telas: [t('Painel', '/crm/dashboard'), t('Funil', '/crm/funil', { tambem: ['/crm/negocios'] })] });
    montar('/crm/negocios/12', { novo });
    expect(within(lado()).getByRole('link', { name: 'CRM' }).getAttribute('aria-current')).toBe('page');
    expect(within(screen.getByRole('navigation', { name: 'Telas de CRM' })).getByRole('tab', { selected: true }).textContent).toBe('Funil');
    // O negócio tem o próprio nome: o título não vira "CRM · Funil".
    expect(tituloDaTela(ondeEstou(novo, '/crm/negocios/12'), '/crm/negocios/12')).toBeUndefined();
  });
  it('UC-SHELL-22 · até 7 abas à vista; o que é de Mais só sobe quando cabe tudo', () => {
    const vendas = MENU.grupos[1]!.lugares[0]!;
    expect(repartir(vendas)).toMatchObject({ aVista: 6 });
    expect(repartir({ ...vendas, telas: vendas.telas.slice(3) }).aVista).toBe(6);
  });
  it('UC-SHELL-38 · a tela fora da faixa não é aba nem vai em Mais, mas o lugar fica marcado e a busca acha', () => {
    const novo = structuredClone(MENU);
    novo.topo.push({ chave: 'jana', nome: 'Jana', icone: 'sparkles', acoes: [], telas: [t('Memória', '/ia/memoria', { fora: true }), t('Conversa', '/ia/unica'), t('Alertas', '/ia/alertas')] });
    const jana = novo.topo[1]!;
    expect(repartir(jana).ordem.map((x) => x.nome)).toEqual(['Conversa', 'Alertas']);
    expect(ondeEstou(novo, '/ia/memoria')?.lugar.chave).toBe('jana');
    expect(procurar(novo, 'memória')[0]?.tela.href).toBe('/ia/memoria');

    montar('/ia/memoria', { novo });
    const faixa = screen.getByRole('navigation', { name: 'Telas de Jana' });
    expect(within(faixa).queryByText('Memória')).toBeNull();
    expect(within(faixa).queryByText('Mais')).toBeNull();
    expect(within(lado()).getByRole('link', { name: 'Jana' }).getAttribute('href')).toBe('/ia/unica');
    cleanup();

    // Sobrando uma aba só, a faixa some.
    jana.telas = jana.telas.slice(0, 2);
    montar('/ia/unica', { novo });
    expect(screen.queryByRole('navigation', { name: 'Telas de Jana' })).toBeNull();
  });
});

describe('abas que cabem', () => {
  it('UC-SHELL-22 · nenhuma aba aparece cortada: a que não cabe inteira vai para o Mais, e a aberta tem lugar garantido', () => {
    const larguras = [127, 119, 101, 101, 80];
    expect(quantasCabem(larguras, 0, 5, 358, 76)).toBe(2); // 127 + 119 + Mais; a terceira passaria
    expect(quantasCabem(larguras, 4, 5, 358, 76)).toBe(2); // a aberta (80) entra no lugar da segunda
    expect(quantasCabem(larguras, 0, 5, 1000, 76)).toBe(5); // cabem todas: sem Mais
    expect(quantasCabem([400, 90], 0, 2, 358, 76)).toBe(1);
  });
});

describe('busca', () => {
  const nomes = (q: string) => procurar(MENU, q).map((a) => a.tela.nome);
  it('UC-SHELL-23 · acha pelo nome novo, pelo antigo, sem acento e pela ação', () => {
    expect(nomes('orcamentos')[0]).toBe('Orçamentos');
    expect(procurar(MENU, 'lista de pos')[0]).toMatchObject({ tela: { href: '/pos' }, antes: 'Lista de POS' });
    expect(procurar(MENU, 'nova venda')[0]).toMatchObject({ acao: true, caminho: 'Comercial › Vendas' });
    expect(nomes('garantias')).toEqual(['Garantias']);
    expect(nomes('xyz')).toEqual([]);
    expect(nomes('  ')).toEqual([]);
  });
  it('UC-SHELL-23 · o Ctrl K abre a busca de telas, e escolher leva à tela', async () => {
    montar('/sells');
    fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
    const campo = await screen.findByPlaceholderText('Buscar tela ou ação');
    fireEvent.change(campo, { target: { value: 'lista de pos' } });
    fireEvent.click(await screen.findByText(/antes: Lista de POS/));
    expect(visitar.mock.calls[0]?.[0]).toContain('/pos');
  });
  it('UC-SHELL-23 · acha pela palavra do dia a dia que não está no nome, e diz quando não achou', async () => {
    const novo = structuredClone(MENU);
    novo.grupos[2]!.lugares[0]!.telas[1]!.busca = ['nota fiscal', 'cupom'];
    expect(procurar(novo, 'cupom').map((a) => [a.tela.href, a.antes])).toEqual([['/fiscal/nfe', undefined]]);
    montar('/sells', { novo });
    fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
    fireEvent.change(await screen.findByPlaceholderText('Buscar tela ou ação'), { target: { value: 'xyz' } });
    expect(screen.getByText('Nenhuma tela com esse nome no seu menu.')).toBeTruthy();
  });
  it('UC-SHELL-23 · entre telas que casam pela mesma palavra, vem antes a que a lista primeiro', () => {
    const novo = structuredClone(MENU);
    novo.grupos[0]!.lugares[0]!.telas[1]!.busca = ['mensalidade', 'boleto']; // Grupos
    novo.grupos[2]!.lugares[0]!.telas[0]!.busca = ['boleto']; // Notas fiscais
    expect(procurar(novo, 'boleto').map((a) => a.tela.nome)).toEqual(['Notas fiscais', 'Grupos']);
  });
  it('UC-SHELL-23 · hífen, plural e sigla não atrapalham, e a tela com o nome vem antes das que só falam dele', () => {
    const novo = structuredClone(MENU);
    novo.grupos.push({ chave: 'mais', nome: 'Gestão', icone: 'x', cor: 1, lugares: [
      { chave: 'os', nome: 'Ordens de serviço', icone: 'x', acoes: [t('Nova OS', '/os/create')], telas: [t('Atenção do dia', '/atencao'), t('Ordens', '/os')] },
      { chave: 'rel', nome: 'Relatórios', icone: 'x', acoes: [], telas: [t('Clientes e fornecedores', '/r1', { antes: ['Cliente'] }), t('Compras por produto', '/r2', { antes: ['Compra'] }), t('Custos', '/r3'), t('Conferir cobranças', '/r4'), t('Comissões', '/r5')] },
    ] });
    const hrefs = (q: string) => procurar(novo, q).map((a) => a.tela.href);
    expect(hrefs('cliente')[0]).toBe('/cliente');
    expect(hrefs('compra')[0]).toBe('/compras');
    expect(hrefs('nfe')).toEqual(['/fiscal/nfe']);
    expect(hrefs('NF-e')).toEqual(['/fiscal/nfe']);
    expect(hrefs('comissão')[0]).toBe('/r5');
    expect(hrefs('ordem de serviço')[0]).toBe('/os');
    expect(hrefs('nova os')).toEqual(['/os/create']);
    const os = hrefs('os');
    expect(os).toContain('/os');
    expect(os).toContain('/os/create');
    expect(os).not.toContain('/r3');
    expect(hrefs('de')).not.toContain('/r3');
  });
  it('UC-SHELL-23 · a palavra inteira que a tela lista vale mais que um pedaço de nome, e o relatório vem depois da tela', () => {
    const lugar = (chave: string, nome: string, telas: TelaDoMenu[]) => ({ chave, nome, icone: 'x', telas, acoes: [] });
    const menu: MenuNovo = { topo: [lugar('atendimento', 'Atendimento', [t('Conversas', '/conversas', { antes: ['Caixa unificada'] })])], conta: [], grupos: [{ chave: 'g', nome: 'Gestão', icone: 'x', cor: 1, lugares: [
      lugar('relatorios', 'Relatórios', [t('Lucro e perda', '/r-lucro'), t('Despesas', '/r-despesas'), t('Vendedores', '/r-vendedores', { busca: ['vendas por vendedor', 'comissão'] })]),
      lugar('rh', 'Pessoas e folha', [t('Feriados', '/feriados'), t('Férias e folgas', '/ferias')]),
      lugar('fab', 'Fabricação', [t('Relatório', '/fab-relatorio')]),
      lugar('crm', 'CRM', [t('Comissões de contatos', '/crm-comissoes')]),
      lugar('usuarios', 'Usuários', [t('Comissionados', '/comissionados', { busca: ['comissão'] })]),
      lugar('produtos', 'Produtos', [t('Importar estoque inicial', '/importar'), t('Preços', '/precos', { busca: ['tabela de preço'] })]),
      lugar('estoque', 'Controle do estoque', [t('Consultas', '/consultas', { busca: ['estoque'] })]),
      lugar('caixa', 'Caixa', [t('Caixa do turno', '/turno'), t('Caixa do dia', '/dia')]),
      lugar('financeiro', 'Financeiro', [t('Lançamentos', '/lancamentos', { busca: ['despesa'] })]),
      lugar('vendas', 'Vendas', [t('Devoluções', '/devolucoes', { busca: ['troca', 'trocar produto'] })]),
    ] }] };
    const primeiro = (q: string) => procurar(menu, q)[0]?.tela.href;
    const espera = { caixa: '/turno', férias: '/ferias', feriado: '/feriados', estoque: '/consultas', despesa: '/lancamentos', comissão: '/comissionados', comissões: '/comissionados', troca: '/devolucoes', 'tabela de preço': '/precos', 'vendas por vendedor': '/r-vendedores', relatório: '/r-lucro', 'trocar senha': '/perfil' };
    expect(Object.fromEntries(Object.keys(espera).map((q) => [q, primeiro(q)]))).toEqual(espera);
  });
  it('UC-SHELL-23 · na tela com busca própria o Ctrl K abre só a dela, mesmo registrada depois do menu', () => {
    montar('/sells');
    const daTela = vi.fn((e: KeyboardEvent) => e.preventDefault());
    window.addEventListener('keydown', daTela);
    fireEvent.keyDown(document.body, { key: 'k', ctrlKey: true });
    window.removeEventListener('keydown', daTela);
    expect(daTela).toHaveBeenCalledTimes(1);
    expect(screen.queryByPlaceholderText('Buscar tela ou ação')).toBeNull();
    fireEvent.keyDown(document.body, { key: 'k', ctrlKey: true });
    expect(screen.getByPlaceholderText('Buscar tela ou ação')).toBeTruthy();
  });
  it('UC-SHELL-23 · no espaço da empresa o Ctrl K segue buscando pessoas, e a busca de telas abre pelo menu', async () => {
    montar('/sells', { espaco: 'clinica' });
    fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
    expect(await screen.findByPlaceholderText('Nome, CPF ou telefone')).toBeTruthy();
    cleanup();
    montar('/sells', { espaco: 'clinica' });
    fireEvent.click(within(lado()).getByRole('button', { name: 'Buscar tela ou ação' }));
    expect(await screen.findByPlaceholderText('Buscar tela ou ação')).toBeTruthy();
  });
});

describe('menu do lado', () => {
  it('UC-SHELL-22 · uma linha por lugar, uma só marcada, e o grupo da tela aberta abre sozinho', () => {
    montar('/compras');
    const marcados = lado().querySelectorAll('[aria-current="page"]');
    expect([...marcados].map((a) => a.textContent)).toEqual(['Compras']);
    // Fiscal tem um lugar só: não vira grupo.
    expect(within(lado()).queryByRole('button', { name: /Fiscal/ })).toBeNull();
    expect(within(lado()).getByRole('link', { name: 'Fiscal' }).getAttribute('href')).toBe('/fiscal');
  });
  it('UC-SHELL-22 · o item aberto sai de baixo da seta e da busca fixa', () => {
    // Lista de 400 com 1000 dentro; o item aberto está a `y` do alto da lista.
    const medir = (y: number, rolado = 0) => {
      const r = (top: number, height: number) => ({ top, bottom: top + height, height, left: 0, right: 260, width: 260 }) as DOMRect;
      const espia = vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) { return this.matches('nav.sb-body') ? r(0, 400) : r(y, 32); });
      const alturas = [vi.spyOn(HTMLElement.prototype, 'scrollHeight', 'get').mockReturnValue(1000), vi.spyOn(HTMLElement.prototype, 'clientHeight', 'get').mockReturnValue(400)];
      const topo = vi.spyOn(HTMLElement.prototype, 'scrollTop', 'get').mockReturnValue(rolado);
      const rolou = vi.spyOn(HTMLElement.prototype, 'scrollTop', 'set').mockImplementation(() => undefined);
      montar('/compras');
      const foi = rolou.mock.calls.length > 0;
      [espia, topo, rolou, ...alturas].forEach((x) => x.mockRestore());
      cleanup();
      return foi;
    };
    expect(medir(100)).toBe(false);
    expect(medir(350)).toBe(true); // cabe na lista (382 de 400), mas embaixo da seta
    expect(medir(20, 300)).toBe(true); // debaixo da busca fixa
    expect(medir(350, 600)).toBe(false); // no fim da lista não há seta
  });
  it('UC-SHELL-22 · fechar um grupo fica gravado, inclusive o da tela aberta', () => {
    const { unmount } = montar('/cliente');
    fireEvent.click(within(lado()).getByRole('button', { name: /Comercial/ }));
    expect(within(lado()).queryByRole('link', { name: 'PDV' })).toBeNull();
    unmount();
    montar('/cliente');
    expect(within(lado()).queryByRole('link', { name: 'PDV' })).toBeNull();
    fireEvent.click(within(lado()).getByRole('button', { name: /Cadastro/ }));
    expect(within(lado()).queryByRole('link', { name: 'Produtos' })).toBeNull();
  });
  it('UC-SHELL-18 · ninguém vê a opção de voltar, e a escolha antiga gravada no navegador não vale mais', () => {
    localStorage.setItem('oimpresso.menu', 'anterior');
    montar('/sells');
    expect(screen.getByRole('navigation', { name: 'Telas de Vendas' })).toBeTruthy();
    expect(document.body.textContent).not.toMatch(/menu anterior|menu novo/i);
    expect(document.querySelector('[aria-label*="menu anterior"]')).toBeNull();
  });
  it('UC-SHELL-18 · sem menu do servidor (quem não é pessoa da empresa), o lado fica vazio e nenhum outro menu aparece', () => {
    montar('/sells', { novo: null });
    expect(screen.queryByText('Buscar tela ou ação')).toBeNull();
    expect(document.querySelector('[data-contract="barra-do-lugar"]')).toBeNull();
    expect(lado().querySelectorAll('a, button')).toHaveLength(0);
  });
  it('UC-INICIO-05 · no espaço da associação, o lado mostra só o grupo dela, na ordem do servidor', () => {
    const lugar = (nome: string, href: string) => ({ chave: href, nome, icone: 'users', telas: [t(nome, href)], acoes: [] });
    montar('/associacoes/associadas', { espaco: 'associacao', novo: {
      topo: [lugar('Início', '/associacoes/inicio')],
      grupos: [{ chave: 'espaco', nome: 'Associação', icone: 'heart-handshake', cor: 340, lugares: [lugar('Associados', '/associacoes/associadas'), lugar('Saúde', '/linha-cuidado'), lugar('Direitos', '/meus-direitos')] }],
      conta: [],
    } });
    expect(within(lado()).getAllByRole('link').map((a) => a.textContent?.trim())).toEqual(['Início', 'Associados', 'Saúde', 'Direitos']);
    expect(within(lado()).getAllByRole('button', { name: /Associação/ })).toHaveLength(1);
  });
});

describe('barra do lugar', () => {
  it('UC-SHELL-22 · mostra as abas do lugar, marca a aberta e leva sem recarregar', () => {
    montar('/sells/quotations');
    const barra = screen.getByRole('navigation', { name: 'Telas de Vendas' });
    expect(within(barra).getAllByRole('tab').map((a) => a.textContent)).toEqual(['Todas as vendas', 'Vendas do PDV', 'Orçamentos', 'Rascunhos', 'Pedidos', 'Devoluções']);
    expect(within(barra).getByRole('tab', { selected: true }).textContent).toBe('Orçamentos');
    expect(within(barra).getByRole('button', { name: /Mais 3/ })).toBeTruthy();
    fireEvent.click(within(barra).getByRole('tab', { name: 'Rascunhos' }));
    expect(visitar.mock.calls[0]?.[0]).toContain('/sells/drafts');
  });
  it('UC-SHELL-22 · segunda linha com a tela aberta marcada', () => {
    montar('/units?aba=marcas');
    const linha = screen.getByRole('list', { name: 'Telas de Cadastros de apoio' });
    expect(within(linha).getAllByRole('link').map((a) => a.textContent)).toEqual(['Todas', 'Marcas', 'Garantias']);
    expect(linha.querySelector('[aria-current="page"]')?.textContent).toBe('Marcas');
  });
  it('UC-SHELL-22 · endereço que abre uma das filhas começa a segunda linha por elas, sem Todas, e a busca acha cada uma', () => {
    const novo = structuredClone(MENU);
    novo.grupos[0]!.lugares[1]!.telas[1]!.abre_filha = true;
    montar('/units?aba=marcas', { novo });
    const linha = screen.getByRole('list', { name: 'Telas de Cadastros de apoio' });
    expect(within(linha).getAllByRole('link').map((x) => x.textContent)).toEqual(['Marcas', 'Garantias']);
    expect(procurar(novo, 'marcas')[0]?.tela.href).toBe('/units?aba=marcas');
  });
  it('UC-SHELL-22 · a barra secundária da tela some quando tudo dela já está no alto, e fica quando sobra algo', () => {
    const itens = [{ label: 'Lista X', href: '/sells' }, { label: 'Lista Y', href: '/sells/drafts' }];
    montar('/sells', { filho: <SubNav items={itens} /> });
    expect(screen.queryByText('Lista X')).toBeNull();
    cleanup();
    montar('/sells', { filho: <SubNav items={[...itens, { label: 'Lista Z', href: '/z1' }, { label: 'Lista W', href: '/z2' }]} /> });
    expect(screen.getByText('Lista X')).toBeTruthy();
  });
  it('UC-SHELL-22 · um clique na aba abre a tela uma vez só, sem recarregar, também quando ela ainda é antiga', () => {
    const novo = structuredClone(MENU);
    for (const x of novo.grupos[1]!.lugares[0]!.telas) x.inertia = false;
    montar('/sells', { novo });
    fireEvent.click(screen.getByRole('tab', { name: 'Rascunhos' }));
    expect(visitar).toHaveBeenCalledTimes(1);
    expect(visitar.mock.calls[0]?.[0]).toContain('/sells/drafts');
    fireEvent.click(screen.getByRole('tab', { name: 'Pedidos' }), { ctrlKey: true });
    expect(visitar).toHaveBeenCalledTimes(1);
  });
  it('UC-SHELL-22 · o título do alto fala o lugar e a aba, e a tela de dentro fica com o dela', () => {
    const titulo = () => screen.getByRole('heading', { level: 1 }).textContent;
    montar('/sells/quotations?pagina=2', { filho: <PageHeader title="Cotações" suffix=" · Lista" /> });
    expect(titulo()).toBe('Vendas · Orçamentos');
    cleanup();
    montar('/sells/quotations/12', { filho: <PageHeader title="Cotação 12" /> });
    expect(titulo()).toBe('Cotação 12');
    cleanup();
    montar('/sells/quotations', { novo: null, filho: <PageHeader title="Cotações" /> });
    expect(titulo()).toBe('Cotações');
  });
  it('UC-SHELL-22 · no título, o nome que já diz o outro fica sozinho, e a segunda linha fala da aba', () => {
    const tem = (url: string) => { const x = tituloDaTela(ondeEstou(MENU, url), url); return x && x.title + (x.suffix ?? ''); };
    expect(tem('/cliente')).toBe('Clientes');
    expect(tem('/sells')).toBe('Todas as vendas');
    expect(tem('/units?aba=marcas')).toBe('Cadastros de apoio · Marcas');
    expect(tem('/sells/123')).toBeUndefined();
    const novo: MenuNovo = { topo: [{ chave: 'jana', nome: 'Jana', icone: 'x', acoes: [], telas: [t('Conversa', '/ia/unica'), t('Metas', '/ia/metas', { abre: '/ia/unica?lado=metas' })] }], grupos: [], conta: [] };
    expect(['/ia/unica', '/ia/unica?lado=metas'].map((u) => tituloDaTela(ondeEstou(novo, u), u)?.suffix)).toEqual([' · Conversa', ' · Metas']);
  });
  it('UC-SHELL-22 · lugar de uma tela só não ganha barra', () => {
    montar('/stock-transfers');
    expect(document.querySelector('[data-contract="barra-do-lugar"]')).toBeNull();
  });
  it('UC-SHELL-22 · as abas que a tela já tinha não se repetem, e o número delas sobe para a barra', async () => {
    const filho = <PageHeaderTabs primary={{ label: 'Nova', href: '/sells/create' }} activeGhostKey="a" ghosts={[{ key: 'a', label: 'Antiga A', href: '/sells' }, { key: 'b', label: 'Antiga B', href: '/sells/drafts', badge: 4 }]} />;
    montar('/sells', { filho });
    expect(screen.queryByText('Antiga A')).toBeNull();
    expect(screen.getByRole('link', { name: /Nova$/ })).toBeTruthy();
    await waitFor(() => expect(screen.getByRole('tab', { name: /Rascunhos/ }).textContent).toBe('Rascunhos4'));
    act(() => localStorage.clear());
    cleanup();
    montar('/sells', { filho, novo: null });
    expect(screen.getByText('Antiga A')).toBeTruthy();
  });
});

describe('celular', () => {
  beforeEach(() => { estreita = true; });
  it('UC-SHELL-25 · barra fixa com menu, nome da empresa e busca, no lugar do botão flutuante; a ação é o botão da tela', () => {
    montar('/sells');
    const barra = document.querySelector('[data-contract="barra-do-celular"]') as HTMLElement;
    expect(barra.textContent).toBe('Empresa Fictícia');
    expect(within(barra).queryByRole('link')).toBeNull();
    expect(within(barra).getByRole('button', { name: 'Buscar tela ou ação' })).toBeTruthy();
    expect(document.querySelector('.sb-mobile-toggle')).toBeNull();
    fireEvent.click(within(barra).getByRole('button', { name: 'Abrir menu' }));
    expect(document.querySelector('.cockpit')?.getAttribute('data-mobile-menu')).toBe('open');
  });
  it('UC-SHELL-25 · Esc fecha a gaveta e devolve o foco ao botão; o Esc que já fechou uma lista não a fecha', () => {
    montar('/sells');
    const gaveta = () => document.querySelector('.cockpit')?.getAttribute('data-mobile-menu');
    fireEvent.click(screen.getByRole('button', { name: 'Abrir menu' }));
    const tratado = new KeyboardEvent('keydown', { key: 'Escape', cancelable: true, bubbles: true });
    tratado.preventDefault();
    act(() => { window.dispatchEvent(tratado); });
    expect(gaveta()).toBe('open');
    fireEvent.keyDown(window, { key: 'Escape' });
    expect(gaveta()).toBe('closed');
    expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Abrir menu' }));
  });
  it('UC-SHELL-25 · no acesso de suporte o shell e a gaveta começam embaixo da faixa', () => {
    const faixa = () => document.querySelector<HTMLElement>('.cockpit')!.style.getPropertyValue('--faixa-do-suporte');
    montar('/sells', { suporte: true });
    expect(faixa()).toBe('32px');
    expect(screen.getByRole('alert', { name: 'Voltar para suporte' }).style.height).toBe('32px');
    // A busca do menu e as gavetas abrem fora da moldura: a medida também está na página.
    expect(document.documentElement.style.getPropertyValue('--faixa-do-suporte')).toBe('32px');
    cleanup();
    montar('/sells');
    expect([faixa(), document.documentElement.style.getPropertyValue('--faixa-do-suporte')]).toEqual(['', '']);
  });
  it('UC-SHELL-25 · na gaveta fica aberto um grupo por vez', () => {
    montar('/sells');
    expect(within(lado()).getByRole('link', { name: 'PDV' })).toBeTruthy();
    fireEvent.click(within(lado()).getByRole('button', { name: /Cadastro/ }));
    expect(within(lado()).getByRole('link', { name: 'Clientes' })).toBeTruthy();
    expect(within(lado()).queryByRole('link', { name: 'PDV' })).toBeNull();
  });
});

describe('menu por ramo na tela antiga', () => {
  it('UC-SHELL-26 · monta o menu, as abas e a busca, e abre com carga completa', async () => {
    const ir = vi.fn();
    vi.stubGlobal('location', { pathname: '/pos', search: '', origin: 'http://x', assign: ir, reload: vi.fn() });
    const { MenuNaTelaAntiga } = await import('@/menu-na-tela-antiga');
    const barra = document.body.appendChild(document.createElement('div'));
    const casa = { businessNome: 'Empresa Fictícia', usuarioNome: 'Pessoa Fictícia', usuarioCargo: 'Vendas', usuarioIniciais: 'PF', businesses: [
      { id: 98, nome: 'Empresa Fictícia', iniciais: 'EF', ativa: true, trocaUrl: null }, { id: 99, nome: 'Outra Empresa', iniciais: 'OE', ativa: false, trocaUrl: '/minhas-empresas/99/entrar' },
    ] };
    render(<MenuNaTelaAntiga menu={MENU} casa={casa} barra={barra} />);
    fireEvent.click(screen.getByRole('button', { name: /Trocar de empresa/ }));
    expect(screen.getByRole('button', { name: 'Outra Empresa' }).getAttribute('formaction')).toBe('/minhas-empresas/99/entrar');
    fireEvent.click(screen.getByRole('button', { name: /menu da conta/ }));
    expect(['Meu perfil', 'Assinatura', 'Sair'].map((n) => screen.getByRole('link', { name: n }).getAttribute('href'))).toEqual(['/perfil', '/subscription', '/logout']);
    expect(within(lado()).getByRole('link', { name: 'Vendas' }).getAttribute('aria-current')).toBe('page');
    expect(within(barra).getByRole('tab', { selected: true }).textContent).toBe('Vendas do PDV');
    fireEvent.click(within(barra).getByRole('tab', { name: 'Rascunhos' }));
    expect(ir.mock.calls).toEqual([['/sells/drafts']]);
    expect(visitar).not.toHaveBeenCalled();
    fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
    fireEvent.change(await screen.findByPlaceholderText('Buscar tela ou ação'), { target: { value: 'nova venda' } });
    fireEvent.click(await screen.findByText('Nova venda'));
    expect(ir).toHaveBeenLastCalledWith('/sells/create');
    barra.remove();
    vi.unstubAllGlobals();
  });
});

it('UC-SHELL-26 · o título da tela antiga sobe para a faixa com o nome da aba, sem a frase fixa, e o papel segue com ele', async () => {
  document.body.innerHTML = '<div class="cabecalho-antigo"><div><div><button>Avisos</button></div></div></div><section class="content-header"><h1>Impostos <small>Gerenciar</small><span id="ajuda">?</span></h1></section>';
  const { tituloNaFaixa } = await import('@/Components/cockpit/menu-por-ramo/titulo-na-faixa');
  tituloNaFaixa({ title: 'Configurações', suffix: ' · Impostos' });
  const naFaixa = document.querySelector('.cabecalho-antigo h1')!;
  expect(naFaixa.textContent).toBe('Configurações · Impostos ?');
  expect(naFaixa.querySelector('.sai-no-celular')).toBeNull();
  expect(document.querySelectorAll('#ajuda')).toHaveLength(1);
  expect(document.querySelector('.content-header')!.className).toContain('secao-sem-titulo');
  expect(document.querySelector('.content-header h1.visible-print-block')?.textContent).toContain('Impostos');
  document.body.innerHTML = '';
});

it('UC-SHELL-26 · na tela antiga, o nome que não cabe no celular fica só com a aba', async () => {
  document.body.innerHTML = '<div class="cabecalho-antigo"><div><div></div></div></div><section class="content-header"><h1>Descontos</h1></section>';
  const { tituloNaFaixa } = await import('@/Components/cockpit/menu-por-ramo/titulo-na-faixa');
  tituloNaFaixa({ title: 'Promoções e fidelidade', suffix: ' · Descontos' });
  const naFaixa = document.querySelector('.titulo-na-faixa')!;
  expect(naFaixa.textContent?.trim()).toBe('Promoções e fidelidade · Descontos');
  expect(naFaixa.querySelector('.sai-no-celular')?.textContent).toBe('Promoções e fidelidade · ');
  expect(naFaixa.querySelector('.aba-do-titulo')?.textContent).toBe('Descontos');
  // No papel sai o nome inteiro.
  expect(document.querySelector('.visible-print-block.titulo-na-faixa')).toBeNull();
  document.body.innerHTML = '';
});

it('UC-SHELL-26 · o estilo do menu não registra variável na página: vira valor de partida só dentro dele', async () => {
  const { estiloIsolado } = await import('@/Components/cockpit/menu-por-ramo/estilo-isolado');
  const css = estiloIsolado(':root{--a:1}@property --tw-gradient-from{syntax:"<color>";inherits:false;initial-value:#0000}@property --tw-ring-color{syntax:"*";inherits:false}.x{color:red}');
  expect(css).not.toContain('@property');
  expect(css).toBe('@layer properties{*,::before,::after,::backdrop{--tw-gradient-from:#0000;--tw-ring-color:initial}}:host{--a:1}.x{color:red}');
});

it('UC-SHELL-26 · na tela antiga o lugar mostra o número, como nas novas', async () => {
  const { MenuNaTelaAntiga } = await import('@/menu-na-tela-antiga');
  const barra = document.body.appendChild(document.createElement('div'));
  const novo = structuredClone(MENU);
  novo.topo.unshift({ chave: 'jana', nome: 'Jana', icone: 'sparkles', acoes: [], telas: [t('Conversa', '/ia/unica')] });
  render(<MenuNaTelaAntiga menu={novo} casa={{ businessNome: 'Empresa Fictícia', usuarioNome: 'P', usuarioCargo: '', usuarioIniciais: 'P', businesses: [] }} numeros={{ jana: 3, atendimento: 0 }} barra={barra} />);
  expect(within(lado()).getByRole('link', { name: /Jana/ }).textContent).toBe('Jana3');
  barra.remove();
});

describe('UC-SHELL-22 · título e blocos na linha das abas', () => {
  // O jsdom não desenha: a posição sai da margem e do recuo escritos em cada caixa, como o navegador faria com blocos empilhados.
  const n = (v: string) => Number.parseFloat(v) || 0;
  let largura = 1156;
  const caixa = (el: HTMLElement): [number, number] => {
    if (el.classList.contains('main-body')) return [260, 260 + largura];
    const pai = el.parentElement;
    if (!pai) return [0, 0];
    const [e, d] = caixa(pai);
    const dentro: [number, number] = [e + n(pai.style.paddingLeft), d - n(pai.style.paddingRight)];
    const max = n(el.style.maxWidth);
    const cabe = dentro[1] - dentro[0];
    if (max > 0 && cabe > max) {
      const inicio = el.style.marginLeft === '' ? dentro[0] + (cabe - max) / 2 : dentro[0] + n(el.style.marginLeft);
      return [inicio, inicio + max];
    }
    return [dentro[0] + n(el.style.marginLeft), dentro[1] - n(el.style.marginRight)];
  };
  beforeEach(() => {
    largura = 1156;
    vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
      const [left, right] = caixa(this);
      return { left, right, width: right - left, top: 0, bottom: 40, height: 40, x: left, y: 0, toJSON: () => ({}) } as DOMRect;
    });
    vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockImplementation(function (this: HTMLElement) { const [e, d] = caixa(this); return d - e; });
  });
  afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });
  const tela = (html: string) => {
    document.body.innerHTML = `<main class="main-body">${html}</main>`;
    const corpo = document.querySelector<HTMLElement>('.main-body')!;
    alinharTela(corpo);
    const onde = (id: string) => { const el = document.getElementById(id)!; const [e, d] = caixa(el); return [e + n(el.style.paddingLeft) - 260, 260 + largura - d + n(el.style.paddingRight)]; };
    return { corpo, onde };
  };

  it('margem que a tela dá em volta: título e blocos vão juntos para 24', () => {
    const { onde } = tela('<div id="fora" style="padding-left:14px;padding-right:14px"><header id="cab"><h1>A</h1></header><div id="bloco"><p>x</p></div></div>');
    expect([onde('cab'), onde('bloco')]).toEqual([[24, 24], [24, 24]]);
  });
  it('cabeçalho e bloco cada um com o seu recuo: os dois em 24, e a tabela de ponta a ponta fica', () => {
    const { onde } = tela('<div><header id="cab" style="padding-left:20px;padding-right:20px"><h1>A</h1></header><div id="kpis" style="padding-left:16px;padding-right:16px"></div><table id="lista"></table></div>');
    expect([onde('cab'), onde('kpis'), onde('lista')]).toEqual([[24, 24], [24, 24], [0, 0]]);
  });
  it('cartão guarda o recuo de dentro; painel ao lado e ícone no meio não se mexem', () => {
    const { onde } = tela('<div style="padding-left:24px;padding-right:24px"><header><h1>A</h1></header><div id="cartao" style="border-left:1px solid #ccc;padding-left:16px"></div><i id="icone" class="mx-auto" style="max-width:40px"></i></div>');
    expect(onde('cartao')[0]).toBe(40);
    expect(onde('icone')[0]).toBeGreaterThan(400);
  });
  it('margem nenhuma, em dobro ou solta: cartão, linha de abas e bloco param na mesma linha', () => {
    const { onde } = tela('<div id="cab" class="os-page-h"><h1>A</h1></div><div id="cartao" style="border-left:1px solid #ccc;border-top-left-radius:8px;padding-left:16px"></div><p id="solto" style="margin-left:4px">x</p>');
    expect([onde('cab')[0], onde('cartao')[0], onde('solto')[0]]).toEqual([24, 40, 24]);
    const dobro = tela('<div style="padding-left:24px;padding-right:24px"><header id="cab"><h1>A</h1></header><div id="dobro" style="padding-left:24px;padding-right:24px"></div></div>');
    expect(dobro.onde('dobro')).toEqual([24, 24]);
  });
  it('caixa centralizada vai para a esquerda, e a que só limitava a tela ocupa a largura', () => {
    const { onde } = tela('<div id="fora" class="mx-auto" style="max-width:1100px;padding-left:24px;padding-right:24px"><header id="cab"><h1>A</h1></header></div>');
    expect(onde('cab')).toEqual([24, 24]);
    const form = tela('<div id="fora" class="mx-auto" style="max-width:672px;padding-left:32px"><header id="cab"><h1>A</h1></header></div>');
    expect(form.onde('cab')[0]).toBe(24);
    expect(document.getElementById('fora')!.style.maxWidth).toBe('672px');
  });
  it('lista comprida anda inteira, com o mesmo custo para 60 ou 5.000 linhas', () => {
    const medir = HTMLElement.prototype.getBoundingClientRect as unknown as ReturnType<typeof vi.fn>;
    const com = (linhas: number) => {
      medir.mockClear();
      const t2 = tela(`<div><header id="cab"><h1>A</h1></header><div id="lista">${'<div style="padding-left:16px;padding-right:16px">x</div>'.repeat(linhas)}</div></div>`);
      const n1 = medir.mock.calls.length;
      return { custo: n1, margem: t2.onde('lista')[0], linhas: [...document.querySelectorAll<HTMLElement>('#lista > div')].filter((l) => l.style.paddingLeft !== '16px').length };
    };
    const [poucas, muitas] = [com(60), com(5000)];
    expect(muitas).toEqual({ ...poucas, margem: 8, linhas: 0 }); // 8 da caixa + 16 da linha = 24
  });
  it('muitas mudanças no mesmo quadro viram uma medida só', async () => {
    const { corpo } = tela('<div id="fora" style="padding-left:14px"><header id="cab"><h1>A</h1></header></div>');
    const parar = vigiarAlinhamento(corpo);
    const quadros: FrameRequestCallback[] = [];
    vi.stubGlobal('requestAnimationFrame', (f: FrameRequestCallback) => quadros.push(f));
    for (let i = 0; i < 5; i++) {
      document.getElementById('fora')!.append(Object.assign(document.createElement('p'), { textContent: 'novo' }));
      await Promise.resolve();
    }
    expect(quadros).toHaveLength(1);
    parar();
    vi.unstubAllGlobals();
    expect(document.getElementById('fora')!.style.paddingLeft).toBe('14px');
  });
  it('no celular a linha é 16; repetir não muda nada, e desligar devolve a margem da tela', () => {
    largura = 390;
    const { corpo, onde } = tela('<div id="fora" style="padding-left:24px;padding-right:24px"><header id="cab"><h1>A</h1></header></div>');
    expect(onde('cab')).toEqual([16, 16]);
    const antes = corpo.innerHTML;
    alinharTela(corpo);
    expect(corpo.innerHTML).toBe(antes);
    desfazerAlinhamento();
    expect(document.getElementById('fora')!.style.paddingLeft).toBe('24px');
  });
});

it('UC-SHELL-23 · antes de digitar, as últimas telas abertas sem a de agora, e uma ação por lugar', () => {
  localStorage.clear();
  for (const url of ['/cliente', '/sells/drafts', '/units?aba=marcas', '/sells']) lembrarTela(ondeEstou(MENU, url));
  expect(telasRecentes()).toEqual(['/sells', '/units?aba=marcas', '/sells/drafts', '/cliente']);
  const { recentes, acoes } = sugestoes(MENU, [...telasRecentes(), '/tela-que-saiu'], '/sells');
  expect(recentes.map((a) => a.tela.nome)).toEqual(['Marcas', 'Rascunhos', 'Clientes']);
  expect(acoes.map((a) => a.tela.nome).slice(0, 2)).toEqual(['Novo cliente', 'Nova venda']);
});
