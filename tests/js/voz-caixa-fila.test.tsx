// /voz-do-cliente — as três abas, a fila e o chamado aberto (UC-VOZ-19 a UC-VOZ-38, [W] 2026-12-22, ADR 0507).
// O que NÃO prova: gravação, permissão e isolamento — isso é do Pest (tests/Feature/VozDoCliente/).

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';

const { get, post, avisos, pagina } = vi.hoisted(() => ({
  get: vi.fn(), post: vi.fn(),
  avisos: Object.assign(vi.fn(), { success: vi.fn(), error: vi.fn() }),
  pagina: { menu: [] as { label: string }[] },
}));

vi.mock('sonner', () => ({ toast: avisos }));
vi.mock('@inertiajs/react', async (original) => ({
  ...(await original<typeof import('@inertiajs/react')>()),
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  Link: ({ children, href }: { children?: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { get, post, reload: vi.fn(), on: () => () => {} },
  usePage: () => ({ url: '/voz-do-cliente', props: { shell: { menu: pagina.menu } } }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import Caixa from '@/Pages/VozDoCliente/Caixa';
import type { Chamado } from '@/Pages/VozDoCliente/_components/chamado';

const chamado = (id: number, extra: Partial<Chamado> = {}): Chamado => ({
  id, empresa: 'Empresa A', quando: new Date(Date.now() - 50 * 36e5).toISOString(), autor: 'Ana', tem_quem_ouca: true, texto: `texto ${id}`,
  onde: '/sells/create', tela: 'Venda', modulo: 'Vendas', tipo: 'problema', canal: 'sistema', documento: null, fotos: [], severidade: 1,
  status: 'pending', us: null, resposta: null, vez: null, quem_faz: null, comecou: false, espera_decisao: false, historico: [], ...extra,
});
const mov = (id: number, acao: string, motivo: string | null = null) => ({ id, acao, motivo, tarefa: null, quem: 'Bia', quando: null });

type P = React.ComponentProps<typeof Caixa>;
const abrir = (itens: Chamado[], extra: Partial<P> = {}, total = itens.length) =>
  render(
    <Caixa
      filtro={{ situacao: 'pending', modulo: '', busca: '', mostrar: 20, chamado: null }}
      todas_empresas pode_decidir
      contagem={{ pending: total, triaged: 2, closed: 3 }}
      mais_antigo={itens[0]?.quando ?? null}
      sinais={{ itens, total, modulos: [{ nome: 'Vendas', n: total }] }}
      abertos={[{ id: 1, texto: 'texto 1' }, { id: 9, texto: 'texto 9' }]}
      {...extra}
    />,
  );
const janela = (nome: string) => within(screen.getByRole('dialog', { name: nome }));
const clicar = (nome: string | RegExp) => fireEvent.click(screen.getByRole('button', { name: nome }));
const responder = (como: 'onSuccess' | 'onError' | 'cai', erros = {}) => act(() => {
  const o = post.mock.calls.at(-1)![2];
  if (como === 'onSuccess') o.onSuccess();
  if (como === 'onError') o.onError(erros);
  o.onFinish();
});

beforeEach(() => { pagina.menu = [{ label: 'Vendas' }, { label: 'Equipe' }]; });
afterEach(() => { cleanup(); vi.clearAllMocks(); });

describe('UC-VOZ-19 · o topo e as abas', () => {
  it('diz há quanto tempo o mais antigo espera, e cada aba tem o seu número', () => {
    abrir([chamado(1), chamado(2)]);
    expect(screen.getByText('O mais antigo chegou há 2 dias')).toBeTruthy();
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).toEqual(['Entrada2', 'Em andamento2', 'Concluídos3']);
    fireEvent.click(screen.getByRole('tab', { name: /Concluídos/ }));
    expect(get.mock.calls[0]!.slice(0, 2)).toEqual(['/voz-do-cliente', { situacao: 'closed' }]);
  });

  it('Entrada vazia com chamado em andamento diz que está tudo cuidado, sem parecer erro', () => {
    abrir([], { contagem: { pending: 0, triaged: 2, closed: 0 } });
    expect(screen.getByText('Tudo que chegou já foi aceito')).toBeTruthy();
    expect(screen.getByText('Nenhum chamado esperando.')).toBeTruthy();
  });
});

describe('UC-VOZ-20 · fila e chamado aberto', () => {
  it('abre o primeiro da fila e troca ao clicar em outro', () => {
    abrir([chamado(1), chamado(2)]);
    expect(within(screen.getByRole('article', { name: 'Chamado 1' })).getByText('texto 1')).toBeTruthy();
    clicar(/texto 2/);
    expect(within(screen.getByRole('article', { name: 'Chamado 2' })).getByText('texto 2')).toBeTruthy();
    expect(screen.queryByRole('article', { name: 'Chamado 1' })).toBeNull();
  });

  it('o link que traz o número abre aquele chamado', () => {
    abrir([chamado(1), chamado(2)], { filtro: { situacao: 'pending', modulo: '', busca: '', mostrar: 20, chamado: 2 } });
    expect(screen.getByRole('article', { name: 'Chamado 2' })).toBeTruthy();
  });

  it.each(['javascript:alert(1)', '//fora.example/x', '/\\fora.example', 'https://fora.example'])('não transforma %s em link', (onde) => {
    abrir([chamado(1, { onde })]);
    expect(screen.queryByRole('link', { name: /Abrir esta tela/ })).toBeNull();
  });

  it('caminho do próprio sistema vira link', () => {
    abrir([chamado(1)]);
    expect(screen.getByRole('link', { name: /Abrir esta tela/ }).getAttribute('href')).toBe('/sells/create');
  });

  it('fila longa mostra mais 20 e a busca só aparece quando faz falta', () => {
    abrir([chamado(1)]);
    expect(screen.queryByRole('searchbox')).toBeNull();
    cleanup();
    abrir([chamado(1)], {}, 45);
    clicar('Mostrar mais 20');
    expect(get.mock.calls[0]![1]).toEqual({ situacao: 'pending', mostrar: 40 });
    expect(screen.getByRole('searchbox')).toBeTruthy();
  });

  it('busca espera a pessoa parar de digitar, e sem resultado dá para limpar', () => {
    vi.useFakeTimers();
    abrir([], { filtro: { situacao: 'pending', modulo: '', busca: 'lona', mostrar: 20, chamado: null } }, 12);
    const campo = screen.getByRole('searchbox');
    fireEvent.change(campo, { target: { value: 'lona f' } });
    fireEvent.change(campo, { target: { value: 'lona fosca' } });
    act(() => { vi.advanceTimersByTime(400); });
    vi.useRealTimers();
    expect(get).toHaveBeenCalledTimes(1);
    expect(get.mock.calls[0]![1]).toEqual({ situacao: 'pending', busca: 'lona fosca' });
    clicar('Limpar busca');
    expect(get.mock.calls[1]![1]).toEqual({ situacao: 'pending' });
  });
});

describe('UC-VOZ-21 · aceitar', () => {
  it('sugere o título sem usar o texto do cliente, e manda quem começa e o módulo', () => {
    abrir([chamado(1)]);
    clicar('Aceitar');
    const d = janela('Aceitar o chamado 1');
    expect((d.getByLabelText('O que precisa ser feito') as HTMLInputElement).value).toBe('Corrigir o problema em Venda');
    // Sem escolher nada vai para a equipe: o Claude só tenta quando alguém pede.
    expect(d.getByRole('radio', { name: 'Vai direto para a equipe' }).getAttribute('aria-checked')).toBe('true');
    fireEvent.click(d.getByRole('button', { name: 'Aceitar chamado' }));
    expect(post.mock.calls[0]!.slice(0, 2)).toEqual(['/voz-do-cliente/1/aceitar', { titulo: 'Corrigir o problema em Venda', modulo: 'Vendas', quem: 'equipe' }]);
  });

  it('sem título explica o que falta e não envia', () => {
    abrir([chamado(1, { tela: null, modulo: null })]);
    clicar('Aceitar');
    const d = janela('Aceitar o chamado 1');
    fireEvent.click(d.getByRole('button', { name: 'Aceitar chamado' }));
    expect(d.getByRole('alert').textContent).toBe('Escreva o que precisa ser feito.');
    expect(post).not.toHaveBeenCalled();
  });

  it('dá certo: a janela fecha e dá para desfazer', () => {
    abrir([chamado(1)]);
    clicar('Aceitar');
    fireEvent.click(janela('Aceitar o chamado 1').getByRole('button', { name: 'Aceitar chamado' }));
    responder('onSuccess');
    expect(screen.queryByRole('dialog')).toBeNull();
    const [texto, opcoes] = avisos.success.mock.calls[0]!;
    expect([texto, opcoes.action.label]).toEqual(['Chamado 1 aceito.', 'Desfazer']);
    act(() => opcoes.action.onClick());
    expect(post.mock.calls[1]![0]).toBe('/voz-do-cliente/1/reabrir');
  });

  it.each([
    ['cai', 'Não foi possível salvar. O que você escreveu continua aqui.', 'Tentar de novo'],
    ['onError', 'Outra pessoa já aceitou este chamado.', 'Aceitar chamado'],
  ] as const)('falha (%s): a janela fica com o que foi escrito', (como, aviso, botao) => {
    abrir([chamado(1)]);
    clicar('Aceitar');
    const d = janela('Aceitar o chamado 1');
    fireEvent.change(d.getByLabelText('O que precisa ser feito'), { target: { value: 'Meu título' } });
    fireEvent.click(d.getByRole('button', { name: 'Aceitar chamado' }));
    responder(como, { acao: aviso });
    expect(d.getByRole('alert').textContent).toBe(aviso);
    expect((d.getByLabelText('O que precisa ser feito') as HTMLInputElement).value).toBe('Meu título');
    expect(d.getByRole('button', { name: botao })).toBeTruthy();
  });
});

describe('UC-VOZ-22 · em andamento, a pessoa sabe com quem está', () => {
  it.each([
    [{ espera_decisao: true }, 'Espera a decisão na Jana', 'Decidir na Jana', '/ia/unica?canal=chamados'],
    [{ quem_faz: 'claude' }, 'Na fila do Claude', 'Ver na Equipe', '/forja/trabalho?q=CHAM-1'],
    [{ quem_faz: 'claude', comecou: true }, 'O Claude está resolvendo', 'Ver na Equipe', '/forja/trabalho?q=CHAM-1'],
    [{ quem_faz: 'maiara' }, 'Na fila de maiara', 'Ver na Equipe', '/forja/trabalho?q=CHAM-1'],
    [{ quem_faz: 'maiara', comecou: true }, 'maiara está resolvendo', 'Ver na Equipe', '/forja/trabalho?q=CHAM-1'],
    [{}, 'Esperando alguém da equipe pegar', 'Ver na Equipe', '/forja/trabalho?q=CHAM-1'],
  ])('%o', (extra, selo, texto, href) => {
    abrir([chamado(1, { status: 'triaged', us: 'CHAM-1', ...extra })]);
    const a = within(screen.getByRole('article', { name: 'Chamado 1' }));
    expect(a.getByText(selo)).toBeTruthy();
    expect(a.getByRole('link', { name: texto }).getAttribute('href')).toBe(href);
  });

  it('quem não abre a Equipe nem decide não recebe link para elas', () => {
    pagina.menu = [{ label: 'Chamados' }];
    abrir([chamado(1, { status: 'triaged', us: 'CHAM-1', espera_decisao: true })], { pode_decidir: false });
    expect(screen.queryByRole('link', { name: /Equipe|Jana/ })).toBeNull();
  });
});

describe('UC-VOZ-24 · concluir, fechar sem fazer e reabrir', () => {
  it('concluir exige a resposta, que é o que a pessoa vai ler', () => {
    abrir([chamado(1, { status: 'triaged', us: 'CHAM-1' })]);
    clicar('Concluir');
    const d = janela('Concluir o chamado 1');
    fireEvent.click(d.getByRole('button', { name: 'Concluir chamado' }));
    expect(d.getByRole('alert').textContent).toBe('Escreva a resposta.');
    fireEvent.change(d.getByLabelText('Resposta'), { target: { value: 'O total agora soma o frete.' } });
    fireEvent.click(d.getByRole('button', { name: 'Concluir chamado' }));
    expect(post.mock.calls[0]!.slice(0, 2)).toEqual(['/voz-do-cliente/1/fechar', { motivo: 'resolvido', resposta: 'O total agora soma o frete.' }]);
  });

  it('repetido pede qual é o outro, sem resposta, e não oferece ele mesmo', () => {
    abrir([chamado(1)]);
    clicar('Fechar sem fazer');
    const d = janela('Concluir o chamado 1');
    fireEvent.click(d.getByRole('radio', { name: 'Duplicado' }));
    expect(d.queryByLabelText('Resposta')).toBeNull();
    fireEvent.click(d.getByRole('button', { name: 'Concluir chamado' }));
    expect(d.getByRole('alert').textContent).toBe('Escolha o chamado que já existe.');
    fireEvent.keyDown(d.getByRole('combobox', { name: 'É igual a qual chamado?' }), { key: 'Enter' });
    expect(screen.getAllByRole('option').map((o) => o.textContent)).toEqual(['9 · texto 9']);
  });

  it('concluído mostra a resposta dada e só oferece reabrir', () => {
    abrir([chamado(2, { status: 'closed', resposta: 'Ficou pronto.', historico: [mov(1, 'fechado', 'Resolvido')] })]);
    const a = within(screen.getByRole('article', { name: 'Chamado 2' }));
    expect(within(a.getByRole('region', { name: 'Resposta' })).getByText('Ficou pronto.')).toBeTruthy();
    expect(a.getAllByRole('button').map((b) => b.textContent)).toEqual(['Reabrir']);
    clicar('Reabrir');
    expect(post.mock.calls[0]![0]).toBe('/voz-do-cliente/2/reabrir');
  });
});

describe('UC-VOZ-33 · elogio', () => {
  it('só pede resposta: ninguém aceita nem pergunta sobre um elogio', () => {
    abrir([chamado(1, { tipo: 'elogio' })]);
    expect(within(screen.getByRole('article', { name: 'Chamado 1' })).getAllByRole('button').map((b) => b.textContent)).toEqual(['Responder']);
    clicar('Responder');
    fireEvent.click(janela('Responder o chamado 1').getByRole('button', { name: 'Enviar resposta' }));
    expect(post.mock.calls[0]![1]).toEqual({ motivo: 'respondido', resposta: 'Obrigado! A equipe toda leu.' });
  });
});

describe('UC-VOZ-43 · quem veio do WhatsApp', () => {
  it('recebe a pergunta por lá, e a janela diz isso', () => {
    abrir([chamado(1, { tem_quem_ouca: false, canal: 'whatsapp', pelo_whatsapp: true })]);
    clicar('Perguntar');
    expect(janela('Perguntar sobre o chamado 1').getByText(/recebe a pergunta no WhatsApp/)).toBeTruthy();
  });

  it('sem o aviso ligado na empresa, não há a quem perguntar', () => {
    abrir([chamado(1, { tem_quem_ouca: false, canal: 'whatsapp', pelo_whatsapp: false })]);
    expect(screen.queryByRole('button', { name: 'Perguntar' })).toBeNull();
  });
});

describe('UC-VOZ-44 · quem da equipe', () => {
  const equipe = { parecidas: false, ia: false, esquecer: false, equipe: [{ login: 'bia', nome: 'Bia Souza' }] };
  it('mandar para a equipe pede a pessoa, e é ela que vai', () => {
    abrir([chamado(1)], { ajuda: equipe });
    clicar('Aceitar');
    const d = janela('Aceitar o chamado 1');
    fireEvent.click(d.getByLabelText('O Claude tenta primeiro'));
    expect(d.queryByLabelText('Quem da equipe')).toBeNull();
    fireEvent.click(d.getByLabelText('Vai direto para a equipe'));
    fireEvent.click(d.getByRole('button', { name: 'Aceitar chamado' }));
    expect(d.getByRole('alert').textContent).toBe('Escolha quem da equipe vai fazer.');
    expect(post).not.toHaveBeenCalled();
    fireEvent.keyDown(d.getByLabelText('Quem da equipe'), { key: 'Enter' });
    fireEvent.click(screen.getByRole('option', { name: 'Bia Souza' }));
    fireEvent.click(screen.getByRole('button', { name: 'Aceitar chamado' }));
    expect(post.mock.calls[0]![1]).toMatchObject({ quem: 'bia' });
  });
});

describe('UC-VOZ-29 · a conversa', () => {
  it('perguntar manda a pergunta, e esperando a pessoa não se pergunta de novo', () => {
    abrir([chamado(1)]);
    clicar('Perguntar');
    const d = janela('Perguntar sobre o chamado 1');
    fireEvent.change(d.getByLabelText('Pergunta'), { target: { value: 'Em qual pedido?' } });
    fireEvent.click(d.getByRole('button', { name: 'Enviar pergunta' }));
    expect(post.mock.calls[0]!.slice(0, 2)).toEqual(['/voz-do-cliente/1/perguntar', { pergunta: 'Em qual pedido?' }]);
    cleanup();
    abrir([chamado(1, { vez: 'pessoa', historico: [mov(1, 'perguntou', 'Em qual pedido?')] })]);
    const a = within(screen.getByRole('article', { name: 'Chamado 1' }));
    expect(a.getByText('Esperando quem relatou')).toBeTruthy();
    expect(within(a.getByRole('region', { name: 'Perguntas e respostas' })).getByText('Em qual pedido?', { exact: false })).toBeTruthy();
    expect(a.queryByRole('button', { name: 'Perguntar' })).toBeNull();
  });

  it('relato sem usuário não tem a quem perguntar', () => {
    abrir([chamado(1, { tem_quem_ouca: false, canal: 'web_form' })]);
    expect(screen.queryByRole('button', { name: 'Perguntar' })).toBeNull();
    expect(screen.getByText('Formulário por link')).toBeTruthy();
  });

  it('quem relatou disse que não resolveu: o motivo aparece junto do relato', () => {
    abrir([chamado(1, { historico: [mov(2, 'voltou', 'Com ilhós ainda erra.'), mov(1, 'fechado', 'Resolvido')] })]);
    expect(within(screen.getByRole('region', { name: 'Quem relatou diz que ainda não resolveu' })).getByText('Com ilhós ainda erra.')).toBeTruthy();
  });
});

describe('UC-VOZ-32 · fotos e documento', () => {
  it('a foto cresce no lugar e o pedido aparece nos dados', () => {
    abrir([chamado(1, { fotos: ['/voz-do-cliente/1/foto/5'], documento: 'OS 412' })]);
    const foto = screen.getByRole('button', { name: /Foto 1/ });
    fireEvent.click(foto);
    expect(foto.getAttribute('aria-pressed')).toBe('true');
    expect(screen.getByText('OS 412')).toBeTruthy();
  });
});

describe('UC-VOZ-41 · prazo do chamado pela gravidade', () => {
  it('mostra até quando responder, marca o que passou, e sem prazo ligado não mostra nada', () => {
    abrir([
      chamado(1, { responder_ate: new Date(Date.now() - 36e5).toISOString() }),
      chamado(2, { responder_ate: new Date(Date.now() + 36e5).toISOString() }),
      chamado(3, { responder_ate: null }),
    ]);
    const fila = within(screen.getByRole('list', { name: 'Fila de chamados' })).getAllByRole('listitem');
    expect(fila.map((li) => /Era para responder até/.test(li.textContent!) ? 'passou' : /Responder até/.test(li.textContent!) ? 'no prazo' : '')).toEqual(['passou', 'no prazo', '']);
  });
});
