/** A lista de assuntos da tela única: contrato em Pages/Jana/TelaUnica.casos.md (UC-JUNICA-89 a 94). */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const casca = vi.hoisted(() => ({ shell: undefined as undefined | { voz_do_cliente: boolean; voz_novidades: number } }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {}, shell: casca.shell } }),
  router: { reload: vi.fn(), get: vi.fn(), post: vi.fn(), delete: vi.fn(), on: vi.fn(() => () => undefined) },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Jana/_components/AssistantUiChat', () => ({
  JanaAssistantUiChat: ({ fimDaConversa, pedidoDeFora }: { fimDaConversa?: (n: number, p: { vez: number; ids: number[] }) => React.ReactNode; pedidoDeFora?: { texto: string } | null }) => (
    <div>
      {fimDaConversa?.(0, { vez: 0, ids: [] })}
      {pedidoDeFora && <p data-testid="pedido">{pedidoDeFora.texto}</p>}
    </div>
  ),
}));

import { router } from '@inertiajs/react';
import TelaUnica from '@/Pages/Jana/TelaUnica';
import { rotuloDoDia, estadoDaDecisao, estadoDoTrabalho, guardarAberta, lerAbertas, linhasDaLista, porDia } from '@/Pages/Jana/_components/unica/linhasDaLista';
import { larguraQueCabe } from '@/Pages/Jana/_components/unica/useLarguraDaLista';
import { guardarVista } from '@/Pages/Jana/_components/unica/terminadas';

const AGORA = new Date(2026, 11, 30, 15, 0).getTime();
const em = (dia: number, hora = 9) => new Date(2026, 11, dia, hora).toISOString();

const cartao = (id: number, p: object = {}) =>
  ({
    id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
    rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
    detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null }, chegou_em: em(30),
    mensagem: { status: 'pronto', texto: 'Olá', hash: `h${id}`, canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
    ...p,
  }) as never;
const trabalho = (id: number, p: object = {}) =>
  ({ id, titulo: `Trabalho ${id}`, estado: 'trabalhando', criado_em: em(30), pode_marcar_feito: false, pode_retomar: false, trabalho_longo: null, artefato_id: null, ...p }) as never;
const conv = (id: string, p: object = {}) =>
  ({ id, titulo: `Conversa ${id}`, unread: 0, origem: 'COPI', status: 'ativa', ativa: false, preview: null, ultima_em: em(30), tem_pergunta: true, ...p }) as never;
const dono = (p: object = {}) => ({ propostas: [], decididas: [], trabalhos: [], avisos: [], ...p }) as never;
const fontes = (p: object = {}) => ({ dono: null, assuntos: [], recentes: [], abertas: new Set<string>(), vistas: [], ...p }) as never;

// O espaço que a tela mede: o jsdom não tem layout.
let espaco = 1200;
beforeEach(() => {
  vi.clearAllMocks();
  casca.shell = undefined;
  window.localStorage.clear();
  window.sessionStorage.clear();
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  espaco = 1200;
  window.innerWidth = 1440;
  vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockImplementation(() => espaco);
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-89: as linhas da lista', () => {
  it('UC-JUNICA-89: a ordem é só a de chegada: urgente não sobe, concluída não desce, abrir não muda o lugar', () => {
    const p = {
      dono: dono({
        propostas: [cartao(1, { chegou_em: em(29), aviso: 'imediato' }), cartao(2, { chegou_em: em(30, 8), aviso: 'nenhum' })],
        decididas: [cartao(3, { chegou_em: em(30, 11), status: 'aprovada' })],
        trabalhos: [trabalho(4, { criado_em: em(30, 10) })],
      }),
      recentes: [conv('9', { ultima_em: em(30, 12) })],
    };
    const ordem = ['c:9', 'd:3', 't:4', 'd:2', 'd:1'];
    expect(linhasDaLista(fontes(p)).map((l) => l.chave)).toEqual(ordem);
    expect(linhasDaLista(fontes({ ...p, abertas: new Set(['d:1', 'd:2']) })).map((l) => l.chave)).toEqual(ordem);
  });

  it('UC-JUNICA-89: Hoje, Ontem, o dia da semana e a data; sem hora de chegada vai para o fim', () => {
    const dias = [em(30), em(29), em(26), em(1), '2025-12-01T09:00:00'].map((d) => rotuloDoDia(Date.parse(d), AGORA));
    expect(dias.slice(0, 2)).toEqual(['Hoje', 'Ontem']);
    expect(dias[2]).toMatch(/^Sábado/);
    expect(dias.slice(3)).toEqual(['01/12', '01/12/2025']);
    const linhas = linhasDaLista(fontes({ recentes: [conv('1', { ultima_em: null }), conv('2')] }));
    expect(porDia(linhas, AGORA).map((g) => [g.dia, g.linhas.map((l) => l.chave)])).toEqual([['Hoje', ['c:2']], ['Sem data', ['c:1']]]);
  });

  it('UC-JUNICA-89: o estado da decisão', () => {
    const nada = new Set<string>();
    const e = (p: object, abertas = nada) => estadoDaDecisao(cartao(1, p), abertas);
    expect(e({})).toBe('nova');
    expect(e({}, new Set(['d:1']))).toBe('esperando');
    expect(e({ status: 'parqueada' })).toBe('adiada');
    expect(e({ status: 'aprovada' })).toBe('concluida');
    expect(e({ status: 'recusada' })).toBe('concluida');
    expect(e({ status: 'aprovada', falha_envio: { motivo: 'número errado' } })).toBe('travada');
    expect(e({ status: 'aprovada', estado: { chave: 'parado', precisa_de_voce: true } })).toBe('travada');
    // "Fora do horário comercial" sai sozinho: não é trava.
    expect(e({ status: 'aprovada', estado: { chave: 'parado', precisa_de_voce: false } })).toBe('concluida');
  });

  it('UC-JUNICA-89: o estado do trabalho; o terminado é "Pronta para conferir" até ser aberto', () => {
    expect(estadoDoTrabalho(trabalho(1), [])).toBe('trabalhando');
    expect(estadoDoTrabalho(trabalho(1, { estado: 'parado', pode_retomar: true }), [])).toBe('adiada');
    expect(estadoDoTrabalho(trabalho(1, { estado: 'parado' }), [])).toBe('travada');
    expect(estadoDoTrabalho(trabalho(1, { estado: 'precisa_de_voce', pode_marcar_feito: true }), [])).toBe('esperando');
    const feito = trabalho(1, { estado: 'feito' });
    expect(estadoDoTrabalho(feito, [])).toBe('pronta');
    expect(estadoDoTrabalho(feito, guardarVista(feito))).toBe('concluida');
  });

  it('UC-JUNICA-89: a importância some na concluída e na adiada; o valor não entra no título', () => {
    const linhas = linhasDaLista(
      fontes({ dono: dono({ propostas: [cartao(1), cartao(2, { aviso: 'resumo' })], decididas: [cartao(3, { status: 'aprovada' }), cartao(4, { status: 'parqueada' })] }) }),
    );
    expect(Object.fromEntries(linhas.map((l) => [l.chave, l.importancia]))).toEqual({ 'd:1': 'urgente', 'd:2': 'hoje', 'd:3': null, 'd:4': null });
  });

  it('UC-JUNICA-89: o que está com a equipe não aparece para o dono, e a tarefa que só espera cartões não conta duas vezes', () => {
    const equipe = cartao(1, { comQuem: { nome: 'Ana', voltou: false, pegou: false } });
    const d = dono({ propostas: [equipe, cartao(2)], trabalhos: [trabalho(5, { estado: 'precisa_de_voce' })] });
    expect(linhasDaLista(fontes({ dono: d })).map((l) => l.chave)).toEqual(['d:2']);
    // O que ele pegou para si volta à lista.
    expect(linhasDaLista(fontes({ dono: d, pegadas: new Set([1]) })).map((l) => l.chave)).toEqual(['d:1', 'd:2']);
  });

  it('UC-JUNICA-89: conversa sem pergunta fica fora, menos a de hoje; assunto de partida sem conversa só na busca', () => {
    const linhas = linhasDaLista(
      fontes({
        recentes: [conv('1', { tem_pergunta: false }), conv('2', { tem_pergunta: false }), conv('3')],
        assuntos: [{ id: 7, nome: 'Vendas', conversa_id: 27, meu: false, ultima_em: null }, { id: 8, nome: 'Feira', conversa_id: 28, meu: true, criado_em: em(30) }],
      }),
    );
    expect(linhas.filter((l) => l.chave.startsWith('c:')).map((l) => l.chave)).toEqual(['c:1', 'c:3']);
    expect(linhas.find((l) => l.chave === 's:7')?.soNaBusca).toBe(true);
    expect(linhas.find((l) => l.chave === 's:8')?.soNaBusca).toBe(false);
  });

  it('UC-JUNICA-89: "já abri" fica no navegador, e texto estragado não derruba a lista', () => {
    guardarAberta('d:1');
    expect([...guardarAberta('d:2')]).toEqual(['d:1', 'd:2']);
    window.localStorage.setItem('oimpresso.jana.abertas', '{quebrado');
    expect(lerAbertas().size).toBe(0);
  });
});

describe('UC-JUNICA-90: a lista na tela', () => {
  const base = {
    businessNome: 'Empresa', businesses: [], usuarioNome: 'Teste', usuarioNomeCurto: 'T', usuarioEmail: '', usuarioCargo: '', usuarioIniciais: 'T',
    conversas: { fixadas: [], rotinas: [], recentes: [conv('1'), conv('2', { titulo: 'Fechar o mês' }), conv('3', { titulo: 'Conversa guardada', status: 'arquivada' })] },
    conversa: { id: 1, titulo: 'Conversa', status: 'ativa' }, mensagens: [], metas: [], podeGerenciarMetas: false,
  };
  const comoDono = {
    ehDono: true, resumo: null, semana: null, relatorio: null, propostas: [cartao(1), cartao(2, { aviso: 'resumo' })], decididas: [], motivosRecusa: [],
    objetivos: [{ chave: 'caixa', rotulo: 'Caixa', total: 2, rs_em_jogo: 0 }], envioLigado: true, emPausa: false, trabalhos: [], rotinas: [], desfazer: [], valoresParaConfirmar: [],
    assuntosLigados: true, assuntos: [{ id: 4, nome: 'Cobrança', conversa_id: 24, meu: false, decisoes: ['cobrar_cliente'], ultima_em: null, criado_em: em(30) }], assunto: null,
  };
  const abrirLista = (p: object) => {
    const r = render(<TelaUnica {...(base as never)} {...(p as never)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
    return r;
  };
  const linha = (chave: string) => document.querySelector(`[data-linha="${chave}"]`) as HTMLElement;

  it('UC-JUNICA-90: a linha tem módulo, título, importância e estado, também para quem ouve a tela', () => {
    abrirLista(comoDono);
    expect(linha('d:1').textContent).toBe('Cobrança: Cobrar cliente 1, urgente, Nova');
    expect(linha('d:1').title).toBe('Cobrança: Cobrar cliente 1 · Nova');
    expect(linha('d:1').querySelector('[data-importancia="urgente"] svg')).toBeTruthy();
    expect(linha('d:2').querySelector('[data-importancia="hoje"] svg')).toBeTruthy();
    expect(linha('d:1').querySelector('[data-estado="nova"] svg')).toBeTruthy();
    expect(linha('c:1').getAttribute('aria-current')).toBe('true');
  });

  it('UC-JUNICA-90: tocar numa decisão abre a conversa do assunto dela, e ela deixa de ser nova', () => {
    abrirLista(comoDono);
    fireEvent.click(linha('d:2'));
    expect(router.get).toHaveBeenCalledWith('/ia/unica', { conversa: '24' }, expect.anything());
    // A lista continua ao lado: só o botão fecha.
    expect(linha('d:2').querySelector('[data-estado="esperando"]')).toBeTruthy();
    expect(linha('d:1').querySelector('[data-estado="nova"]')).toBeTruthy();
  });

  it('UC-JUNICA-90: sem assunto, a decisão tocada vem para a frente na conversa de hoje', () => {
    abrirLista({ ...comoDono, assuntos: [] });
    expect(screen.getByRole('heading', { name: 'Cobrar cliente 1' })).toBeTruthy();
    fireEvent.click(linha('d:2'));
    expect(router.get).not.toHaveBeenCalled();
    expect(screen.getByRole('heading', { name: 'Cobrar cliente 2' })).toBeTruthy();
    expect(screen.queryByRole('heading', { name: 'Cobrar cliente 1' })).toBeNull();
  });

  it('UC-JUNICA-90: quem não é o dono vê só as conversas dele', () => {
    abrirLista({ ehDono: false });
    expect(Array.from(document.querySelectorAll('[data-linha]')).map((n) => n.getAttribute('data-linha'))).toEqual(['c:1', 'c:2']);
  });

  it('UC-JUNICA-90: procurar acha decisão e conversa pelo título, sem acento; nada achado é dito', () => {
    abrirLista(comoDono);
    const campo = screen.getByRole('searchbox', { name: 'Buscar conversas' });
    fireEvent.change(campo, { target: { value: 'mes' } });
    expect(Array.from(document.querySelectorAll('[data-linha]')).map((n) => n.getAttribute('data-linha'))).toEqual(['c:2']);
    fireEvent.change(campo, { target: { value: 'cliente 2' } });
    expect(linha('d:2')).toBeTruthy();
    fireEvent.change(campo, { target: { value: 'zzz' } });
    expect(screen.getByText('Nada encontrado.')).toBeTruthy();
  });

  const linhas = () => Array.from(document.querySelectorAll('[data-linha]')).map((n) => n.getAttribute('data-linha'));
  const filtrar = (nome: RegExp) => {
    fireEvent.keyDown(screen.getByRole('button', { name: /^Filtrar/ }), { key: 'Enter' });
    fireEvent.click(screen.getByRole('menuitemradio', { name: nome }));
  };

  it('UC-JUNICA-91: o filtro mostra os sete estados e os módulos presentes, com a contagem', () => {
    abrirLista(comoDono);
    fireEvent.keyDown(screen.getByRole('button', { name: 'Filtrar' }), { key: 'Enter' });
    const grupo = (name: string) => Array.from(screen.getByRole('group', { name }).querySelectorAll('[role="menuitemradio"]')).map((n) => n.textContent?.replace(/\s+/g, ' ').trim());
    expect(grupo('Estado')).toEqual(['Nova 2', 'Esperando você 0', 'A Jana está trabalhando 0', 'Pronta para conferir 0', 'Adiada 0', 'Concluída 2', 'Travada 0', 'Arquivadas 1']);
    expect(grupo('Módulo')).toEqual(['Cobrança 2', 'Conversas 2']);
    expect(screen.queryByRole('menuitem', { name: /Mostrar tudo/ })).toBeNull();
  });

  it('UC-JUNICA-91: estado e módulo se somam, a busca diz onde procura, e Mostrar tudo limpa', () => {
    abrirLista(comoDono);
    filtrar(/^Nova/);
    expect(linhas()).toEqual(['d:1', 'd:2']);
    filtrar(/^Conversas/);
    expect(linhas()).toEqual([]);
    expect(screen.getByText('Nada encontrado.')).toBeTruthy();
    expect(screen.getByRole('searchbox', { name: 'Buscar em Nova · Conversas' })).toBeTruthy();
    fireEvent.keyDown(screen.getByRole('button', { name: 'Filtrar: Nova · Conversas' }), { key: 'Enter' });
    fireEvent.click(screen.getByRole('menuitem', { name: /Mostrar tudo/ }));
    expect(linhas()).toHaveLength(4);
  });

  it('UC-JUNICA-91: as arquivadas só aparecem no filtro delas, e o filtro continua ao reabrir a lista', () => {
    abrirLista({ ehDono: false });
    expect(linhas()).toEqual(['c:1', 'c:2']);
    filtrar(/^Arquivadas/);
    expect(linhas()).toEqual(['c:3']);
    fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
    expect(linhas()).toEqual([]);
    fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
    expect(linhas()).toEqual(['c:3']);
  });

  it('UC-JUNICA-92: Pedir uma conferência leva o pedido para a conversa; só o dono pede', () => {
    abrirLista(comoDono);
    fireEvent.keyDown(screen.getByRole('button', { name: 'Novo' }), { key: 'Enter' });
    fireEvent.click(screen.getByRole('menuitem', { name: 'Pedir uma conferência' }));
    const campo = screen.getByRole('textbox', { name: 'O que a Jana deve conferir?' }) as HTMLInputElement;
    expect(campo.maxLength).toBe(80);
    fireEvent.submit(campo.closest('form')!);
    expect(screen.queryByTestId('pedido')).toBeNull();
    fireEvent.change(campo, { target: { value: ' notas de dezembro ' } });
    fireEvent.submit(campo.closest('form')!);
    expect(screen.getByTestId('pedido').textContent).toBe('Confira para mim e traga os dados: notas de dezembro');
    expect(router.post).not.toHaveBeenCalled();
    cleanup();
    window.localStorage.clear();

    abrirLista({ ehDono: false });
    fireEvent.keyDown(screen.getByRole('button', { name: 'Novo' }), { key: 'Enter' });
    expect(screen.queryByRole('menuitem', { name: 'Pedir uma conferência' })).toBeNull();
  });

  it('UC-JUNICA-90: só o título que não cabe termina em degradê', () => {
    vi.spyOn(HTMLElement.prototype, 'scrollWidth', 'get').mockImplementation(function (this: HTMLElement) {
      return this.textContent?.includes('Fechar o mês') ? 1300 : 100;
    });
    abrirLista({ ehDono: false });
    expect(linha('c:2').querySelector('[data-titulo]')!.hasAttribute('data-corta')).toBe(true);
    expect(linha('c:1').querySelector('[data-titulo]')!.hasAttribute('data-corta')).toBe(false);
  });

  const caixa = () => document.querySelector('[data-contract="unica-historico"]') as HTMLElement | null;
  const divisor = () => screen.queryByRole('separator', { name: 'Largura da lista' });

  it('UC-JUNICA-93: a largura vai de 200 a 480 px e não aperta a conversa nem o painel', () => {
    expect([100, 248, 900].map((px) => larguraQueCabe(px, 1400, false))).toEqual([200, 248, 480]);
    expect(larguraQueCabe(480, 800, false)).toBe(380);
    expect(larguraQueCabe(480, 1000, true)).toBe(340);
    expect(larguraQueCabe(480, 600, false)).toBe(200);
  });

  it('UC-JUNICA-93: a lista abre ao lado com 248 px; setas, Home, End e duplo clique mudam, e fica guardado', () => {
    abrirLista({ ehDono: false });
    expect(caixa()!.style.width).toBe('248px');
    const tecla = (key: string) => {
      fireEvent.keyDown(divisor()!, { key });
      return caixa()!.style.width;
    };
    expect(['ArrowRight', 'ArrowLeft', 'End', 'Home'].map(tecla)).toEqual(['264px', '248px', '480px', '200px']);
    expect(divisor()!.getAttribute('aria-valuenow')).toBe('200');
    fireEvent.doubleClick(divisor()!);
    expect(caixa()!.style.width).toBe('248px');
    tecla('End');
    cleanup();
    // Reabre como a pessoa deixou: aberta e na mesma largura, sem tirar o foco de onde ele está.
    render(<TelaUnica {...(base as never)} ehDono={false} />);
    expect(caixa()!.style.width).toBe('480px');
    expect(document.activeElement).toBe(document.body);
  });

  it('UC-JUNICA-93: arrastar segue o ponteiro só enquanto puxa', () => {
    abrirLista({ ehDono: false });
    fireEvent.pointerMove(divisor()!, { clientX: 400 });
    expect(caixa()!.style.width).toBe('248px');
    fireEvent.pointerDown(divisor()!, { button: 0, pointerId: 1 });
    fireEvent(divisor()!, new MouseEvent('pointermove', { bubbles: true, clientX: 320 }));
    expect(caixa()!.style.width).toBe('320px');
    fireEvent.lostPointerCapture(divisor()!);
    fireEvent(divisor()!, new MouseEvent('pointermove', { bubbles: true, clientX: 420 }));
    expect(caixa()!.style.width).toBe('320px');
  });

  it('UC-JUNICA-93: com o painel, a lista passa por cima só quando não cabem os três', () => {
    espaco = 900;
    abrirLista(comoDono);
    expect(caixa()!.dataset.porCima).toBeUndefined();
    fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
    expect(caixa()!.dataset.porCima).toBe('true');
    expect(divisor()).toBeNull();
    cleanup();
    window.localStorage.clear();
    espaco = 1200;
    abrirLista(comoDono);
    fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
    expect(caixa()!.dataset.porCima).toBeUndefined();
    expect(divisor()).toBeTruthy();
  });

  it('UC-JUNICA-93: no celular a lista cobre a conversa, nasce fechada, e escolher uma linha mostra a conversa', () => {
    window.localStorage.setItem('oimpresso.jana.lista.aberta', '1');
    espaco = 375;
    window.innerWidth = 375;
    render(<TelaUnica {...(base as never)} ehDono={false} />);
    expect(caixa()).toBeNull();
    fireEvent.keyDown(document.body, { code: 'KeyC', altKey: true, shiftKey: true });
    expect(caixa()!.dataset.porCima).toBe('true');
    fireEvent.click(linha('c:2'));
    expect(router.get).toHaveBeenCalledWith('/ia/unica', { conversa: '2' }, expect.anything());
    expect(caixa()).toBeNull();
    // Fechar no celular não muda o que ficou guardado para a tela larga.
    expect(window.localStorage.getItem('oimpresso.jana.lista.aberta')).toBe('1');
  });

  describe('UC-JUNICA-94: chamados e quem responde por uma área', () => {
    const chamado = (id: number, p: object = {}) =>
      ({
        id, texto: 'O total saiu errado', tipo: 'problema', tela: null, quando: em(20), respondido_em: em(30), situacao: 'fim', fim: 'Resolvido', bom: true,
        resposta: 'Já soma o acabamento.', nova: true, pode_voltar: true, conversa: [], fotos: [], ...p,
      }) as never;
    const caminhos: Array<[string, unknown]> = [];
    const servidor = (respostas: Record<string, unknown>) => {
      caminhos.length = 0;
      vi.stubGlobal('fetch', vi.fn(async (url: string, o?: RequestInit) => {
        caminhos.push([url, o?.body ? JSON.parse(String(o.body)) : null]);
        return { ok: true, status: 200, json: async () => respostas[url] ?? { ok: true } };
      }));
    };
    const estado = (l: Element) => l.querySelector('[data-estado]')?.getAttribute('data-estado');

    const chegar = (chave: string) => vi.waitFor(() => { expect(linha(chave)).toBeTruthy(); return linha(chave); });

    it('UC-JUNICA-94: o chamado entra quando a equipe fala, na hora em que falou, e não antes', () => {
      const linhas = linhasDaLista(fontes({
        chamados: [
          chamado(83),
          chamado(84, { nova: false, respondido_em: em(28) }),
          chamado(85, { situacao: 'pergunta', resposta: null, respondido_em: em(29) }),
          chamado(86, { situacao: 'recebido', resposta: null, nova: false }),
          chamado(87, { situacao: 'resolvendo', resposta: null, nova: false }),
        ],
      }));
      expect(linhas.map((l) => [l.chave, l.titulo, l.estado])).toEqual([
        ['ch:83', 'Seu chamado 83 foi respondido', 'nova'],
        ['ch:85', 'A equipe tem uma pergunta sobre o chamado 85', 'esperando'],
        ['ch:84', 'Seu chamado 84 foi respondido', 'concluida'],
      ]);
      expect(linhas.every((l) => l.modulo.nome === 'Chamados')).toBe(true);
    });

    it('UC-JUNICA-94: tocar no chamado mostra a resposta na conversa e marca só ele como lido', async () => {
      casca.shell = { voz_do_cliente: true, voz_novidades: 1 };
      servidor({ '/voz-do-cliente/meus': { get chamados() { return [chamado(83, { nova: !caminhos.some(([u]) => u === '/voz-do-cliente/meus/lidos') })]; } } });
      abrirLista({ ehDono: false });
      fireEvent.click(await chegar('ch:83'));
      expect(document.querySelector('[data-contract="jana-chamado-na-conversa"]')?.textContent).toContain('Já soma o acabamento.');
      await vi.waitFor(() => expect(estado(linha('ch:83'))).toBe('concluida'));
      expect(caminhos).toContainEqual(['/voz-do-cliente/meus/lidos', { id: 83 }]);
      // Quem não é o dono da plataforma nem pergunta o que espera decisão.
      expect(caminhos.map(([u]) => u)).not.toContain('/voz-do-cliente/decisoes');
    });

    it('UC-JUNICA-94: abrir a pergunta da equipe não a dá por lida, e Responder abre a janela', async () => {
      casca.shell = { voz_do_cliente: true, voz_novidades: 1 };
      servidor({ '/voz-do-cliente/meus': { chamados: [chamado(85, { situacao: 'pergunta', resposta: null, conversa: [{ equipe: true, texto: 'Em qual pedido?' }] })] } });
      const abriu = vi.fn();
      window.addEventListener('oi:relatar', abriu);
      abrirLista({ ehDono: false });
      fireEvent.click(await chegar('ch:85'));
      fireEvent.click(screen.getByRole('button', { name: 'Responder' }));
      window.removeEventListener('oi:relatar', abriu);
      expect(abriu).toHaveBeenCalledTimes(1);
      expect(estado(linha('ch:85'))).toBe('esperando');
      expect(caminhos.map(([u]) => u)).not.toContain('/voz-do-cliente/meus/lidos');
    });

    it('UC-JUNICA-94: o dono da plataforma vê o que espera a decisão dele, e tocar abre o canal Chamados', async () => {
      servidor({ '/voz-do-cliente/decisoes': { decisoes: [
        { id: 90, etapa: 'entrega', titulo: 'Boleto no extrato', chegou_em: em(30) },
        { id: 91, etapa: 'comecar', titulo: 'Busca por CNPJ', chegou_em: em(29) },
      ] } });
      abrirLista({ ...comoDono, assuntosLigados: true, assuntos: [{ id: 7, nome: 'Chamados', meu: false, conversa_id: 70 }] });
      expect(estado(await chegar('cd:90:entrega'))).toBe('pronta');
      expect(estado(linha('cd:91:comecar'))).toBe('nova');
      fireEvent.click(linha('cd:91:comecar'));
      expect(router.get).toHaveBeenCalledWith('/ia/unica', { conversa: '70' }, expect.anything());
      expect(estado(linha('cd:91:comecar'))).toBe('esperando');
    });

    it('UC-JUNICA-94: trocar de um chamado para outro não derruba a tela no navegador em que a rolagem devolve promessa', async () => {
      const antes = HTMLElement.prototype.scrollIntoView;
      HTMLElement.prototype.scrollIntoView = vi.fn(() => Promise.resolve()) as never;
      try {
        casca.shell = { voz_do_cliente: true, voz_novidades: 0 };
        servidor({ '/voz-do-cliente/meus': { chamados: [chamado(83, { nova: false }), chamado(84, { nova: false, resposta: 'A outra resposta.' })] } });
        const r = abrirLista({ ehDono: false });
        fireEvent.click(await chegar('ch:83'));
        fireEvent.click(linha('ch:84'));
        expect(document.querySelector('[data-contract="jana-chamado-na-conversa"]')?.textContent).toContain('A outra resposta.');
        expect(() => r.unmount()).not.toThrow();
      } finally {
        HTMLElement.prototype.scrollIntoView = antes;
      }
    });

    const doCanal = { ...comoDono, propostas: [], objetivos: [], assuntos: [{ id: 7, nome: 'Chamados', meu: false, conversa_id: 70 }] };
    const topo = () => document.querySelector('[data-contract="unica-estado"]')?.textContent;

    it('UC-JUNICA-100: com a lista fechada, a saudação e o topo contam o chamado que espera, e o botão leva a ele', async () => {
      servidor({ '/voz-do-cliente/decisoes': { decisoes: [{ id: 91, etapa: 'comecar', titulo: 'Busca por CNPJ', chegou_em: em(29) }] } });
      render(<TelaUnica {...(base as never)} {...(doCanal as never)} />);
      const ver = await screen.findByRole('button', { name: 'Ver o chamado' });
      const fala = document.querySelector('[data-contract="jana-fala"]')?.textContent;
      expect(fala).toContain('1 chamado espera a sua decisão.');
      expect(fala).not.toContain('Nada precisa de você');
      expect(topo()).toBe('Esperando você');
      fireEvent.click(ver);
      expect(router.get).toHaveBeenCalledWith('/ia/unica', { conversa: '70' }, expect.anything());
    });

    it('UC-VOZ-45: só as novidades da semana esperando também aparece na saudação e no topo', async () => {
      servidor({ '/voz-do-cliente/decisoes': { decisoes: [], novidade: { id: 7 } } });
      render(<TelaUnica {...(base as never)} {...(doCanal as never)} />);
      expect(await screen.findByRole('button', { name: 'Ver as novidades' })).toBeTruthy();
      expect(document.querySelector('[data-contract="jana-fala"]')?.textContent).toContain('As novidades da semana esperam o seu sim.');
      expect(topo()).toBe('Esperando você');
    });

    it('UC-JUNICA-100: sem chamado esperando segue "Nada", e quem não tem o canal nem pergunta', async () => {
      servidor({ '/voz-do-cliente/decisoes': { decisoes: [] } });
      const r = render(<TelaUnica {...(base as never)} {...(doCanal as never)} />);
      await vi.waitFor(() => expect(caminhos.map(([u]) => u)).toContain('/voz-do-cliente/decisoes'));
      expect(document.querySelector('[data-contract="jana-fala"]')?.textContent).toContain('Nada precisa de você agora.');
      expect(topo()).toBe('Nada esperando você');
      r.unmount();
      caminhos.length = 0;
      render(<TelaUnica {...(base as never)} {...({ ...doCanal, assuntos: [] } as never)} />);
      expect(caminhos.map(([u]) => u)).not.toContain('/voz-do-cliente/decisoes');
    });

    it('UC-JUNICA-94: quem responde por uma área vê o que ela adiou e aprovou, e tocar mostra na conversa', () => {
      abrirLista({
        ehDono: false,
        responsavel: { areas: ['Financeiro'], propostas: [cartao(1)], decididas: [cartao(2, { status: 'parqueada' }), cartao(3, { status: 'aprovada' })], motivosRecusa: [], envioLigado: true, emPausa: false },
      });
      expect(['d:1', 'd:2', 'd:3'].map((c) => estado(linha(c)))).toEqual(['nova', 'adiada', 'concluida']);
      fireEvent.click(linha('d:2'));
      expect(document.querySelector('[data-contract="jana-decisao-passada"]')?.textContent).toContain('Você deixou para depois.');
    });
  });
});
