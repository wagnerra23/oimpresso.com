/**
 * As telas da empresa de software (US-FORJA-030): cada aba desenha o que recebeu e pede a ação certa.
 *
 * Âncora: Modules/Forja/Resources/js/Pages/Forja/Desenvolvimento/Index.casos.md. O que NÃO prova: regra,
 * permissão e gravação — isso é do Pest (Modules/Forja/Tests/Feature/Desenvolvimento*Test.php).
 */
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { dados, fila, filtros, pode, recursos, tarefa } from './fixtures/desenvolvimento';

const { reload, get, sucesso, erro } = vi.hoisted(() => ({ reload: vi.fn(), get: vi.fn(), sucesso: vi.fn(), erro: vi.fn() }));
const menu = [{ label: 'Equipe', href: '/forja/trabalho', ghosts: [{ key: 'desenvolvimento', label: 'Desenvolvimento', href: '/forja/desenvolvimento' }] }, { label: 'Vendas', href: '/sells' }];
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...p }: { children: React.ReactNode; href: string }) => <a href={href} {...p}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  router: { reload, get, post: vi.fn(), on: vi.fn(() => () => {}) },
  usePage: () => ({ props: { errors: {}, shell: { menu } }, url: '/forja/desenvolvimento/defeitos' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('sonner', () => ({ toast: { error: erro, success: sucesso } }));

import { AvisoNoAlto, DarNota, Novidades, PlanoPublicado } from '@/Components/shared/NovidadesDoSistema';
import AcoesDoChamado from '@/Pages/VozDoCliente/_components/AcoesDoChamado';
import Desenvolvimento from '../../Modules/Forja/Resources/js/Pages/Forja/Desenvolvimento/Index';
import { lerHoras } from '../../Modules/Forja/Resources/js/Pages/Forja/Desenvolvimento/_components/comum';
import Trabalho from '../../Modules/Forja/Resources/js/Pages/Forja/Trabalho/Index';

const pedidos: Array<{ url: string; corpo: Record<string, unknown> | null }> = [];
let respostas: Record<string, { status?: number; corpo: unknown }> = {};
beforeEach(() => {
  pedidos.length = 0;
  respostas = {};
  Element.prototype.scrollIntoView = vi.fn();
  Element.prototype.hasPointerCapture = vi.fn(() => false);
  globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} } as unknown as typeof ResizeObserver;
  globalThis.fetch = vi.fn(async (url: string, init: RequestInit) => {
    pedidos.push({ url, corpo: typeof init.body === 'string' ? (JSON.parse(init.body) as Record<string, unknown>) : null });
    const r = respostas[url] ?? { corpo: { ok: true, msg: 'Salvo.' } };
    return { ok: (r.status ?? 200) < 400, status: r.status ?? 200, json: async () => r.corpo };
  }) as unknown as typeof fetch;
  window.history.pushState({}, '', '/forja/trabalho');
});
afterEach(() => { cleanup(); vi.clearAllMocks(); });

const NOMES = { defeitos: 'Defeitos no ar', ciclos: 'Ciclos', versoes: 'Versões', novidades: 'Novidades', horas: 'Horas', medidas: 'Medidas', ajustes: 'Ajustes' };
type Aba = keyof typeof dados;
const abrir = (aba: Aba, extra: Partial<typeof pode> = {}, d: unknown = dados[aba]) => render(<Desenvolvimento aba={aba} abas={NOMES} pode={{ ...pode, ...extra }} filtros={filtros} dados={d} />);
const ultimo = () => pedidos.at(-1)!;
const clicar = (nome: string | RegExp, dentro: ReturnType<typeof within> | typeof screen = screen) => fireEvent.click(dentro.getByRole('button', { name: nome }));
const janela = () => within(screen.getByRole('dialog'));

describe('UC-DEV-130 · as abas', () => {
  it.each(Object.keys(dados) as Aba[])('%s abre com os dados dela, sem palavra de sistema na tela', (aba) => {
    const { container } = abrir(aba);
    const texto = container.textContent ?? '';
    expect(texto).not.toMatch(/undefined|null|NaN|\[object|pending_approval|\bdoing\b|\breview\b|\bbug\b/);
    expect(screen.getByRole('tab', { name: 'Horas' }).getAttribute('href')).toBe('/forja/desenvolvimento/horas');
  });

  it('quem só vê não recebe botão de mudar', () => {
    for (const aba of ['defeitos', 'ciclos', 'versoes', 'novidades'] as Aba[]) {
      abrir(aba, { fazer: false, decidir: false, publicar: false, dono: false });
      expect(screen.queryByRole('button', { name: /Virar tarefa|Abrir ciclo|Planejar versão|Publicar|Escrever|Anotar|Tirar|Fechar ciclo/ })).toBeNull();
      cleanup();
    }
  });
});

describe('UC-DEV-131 · cada aba pede a ação certa', () => {
  it('o erro vira tarefa e a lista se atualiza', async () => {
    abrir('defeitos');
    clicar('Virar tarefa');
    clicar('Criar tarefa', janela());
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['dados'] }));
    expect(ultimo()).toEqual({ url: `/forja/desenvolvimento/defeitos/${'a'.repeat(40)}/tarefa`, corpo: { quem: null } });
  });

  it('a versão com pendência não publica; a recusa do servidor fica na janela com o que foi escrito', async () => {
    abrir('versoes');
    expect((screen.getByRole('button', { name: 'Publicar' }) as HTMLButtonElement).disabled).toBe(true);
    respostas['/forja/desenvolvimento/versoes'] = { status: 422, corpo: { ok: false, msg: 'A versão 9 já existe.' } };
    clicar('Planejar versão');
    fireEvent.change(janela().getByLabelText('Número'), { target: { value: '9' } });
    clicar('Planejar', janela());
    expect(await screen.findByText('A versão 9 já existe.')).toBeTruthy();
    expect((janela().getByLabelText('Número') as HTMLInputElement).value).toBe('9');
    expect(reload).not.toHaveBeenCalled();
  });

  it('publicar para o cliente pergunta antes e diz que nenhuma mensagem sai', async () => {
    abrir('novidades');
    clicar('Publicar');
    const d = within(screen.getByRole('alertdialog'));
    expect(d.getByText(/Nenhuma mensagem é enviada/)).toBeTruthy();
    expect(pedidos).toHaveLength(0);
    clicar('Publicar', d);
    await waitFor(() => expect(ultimo().url).toBe('/forja/desenvolvimento/novidades/8/publicar'));
  });

  it('horas: o tempo se escreve de três jeitos e o cliente se acha pelo nome', async () => {
    expect([lerHoras('1:30'), lerHoras('1,5'), lerHoras('40min'), lerHoras('2h'), lerHoras('1:75'), lerHoras('ontem')]).toEqual([90, 90, 40, 120, null, null]);
    abrir('horas');
    clicar('Lançar horas');
    const d = janela();
    fireEvent.change(d.getByLabelText('Tempo'), { target: { value: '1:30' } });
    fireEvent.change(d.getByLabelText('Cliente'), { target: { value: 'grafica' } });
    clicar('Gráfica Exemplo', d);
    clicar('Salvar', d);
    await waitFor(() => expect(ultimo().corpo).toMatchObject({ minutos: 90, cliente: 99, cobra: true }));
  });

  it('os planos das equipes mostram o que uma espera da outra', () => {
    abrir('ciclos');
    expect(document.querySelector('[data-cartao="planos"]')?.textContent).toContain('Aviso quando a nota é recusada espera Aplicativo: Aviso no celular');
  });

  it('ajustes: regra pergunta antes; o que o cliente vê escolhe as empresas; desligar é direto', async () => {
    abrir('ajustes');
    fireEvent.click(screen.getByRole('switch', { name: 'Papéis separados' }));
    clicar('Ligar', within(screen.getByRole('alertdialog')));
    await waitFor(() => expect(ultimo()).toEqual({ url: '/forja/desenvolvimento/ajustes/recursos/papeis', corpo: { ligado: true } }));
    fireEvent.click(screen.getByRole('switch', { name: 'O cliente vê o plano e apoia' }));
    clicar('Ligar', janela());
    await waitFor(() => expect(ultimo()).toEqual({ url: '/forja/desenvolvimento/ajustes/recursos/cliente_plano', corpo: { ligado: true, empresas: [] } }));
    fireEvent.click(screen.getByRole('switch', { name: 'Criar e mudar tarefa na tela' }));
    await waitFor(() => expect(ultimo()).toEqual({ url: '/forja/desenvolvimento/ajustes/recursos/tarefa_na_tela', corpo: { ligado: false } }));
  });
});

const linha = { task_id: 'DEV-41', display_id: 'DEV-41', title: 'Nota sai sem o desconto', module: 'Vendas', owner: 'ana', priority: 'p1', status: 'review', type: 'bug', estimate_h: 6, story_points: null, blocked_by: [], is_blocked: false, is_overdue: false, forja_tipo: null, forja_fase: null, forja_papel: null, forja_onda: null, frente_id: null } as const;
const lista = (r: typeof recursos | null) => render(<Trabalho titulo="" subtitle="" filtros={{}} sorts={['rank']} statuses={[]} grupos={['status']} papeis={[]} tasks={[linha as never]} recursos={r as never} dono={!!r} />);

describe('UC-DEV-131 · o que a volta pelas telas achou', () => {
  it('o segundo ciclo abre em branco, sem as metas do primeiro', async () => {
    abrir('ciclos');
    clicar('Abrir ciclo');
    fireEvent.change(janela().getByLabelText('Nome'), { target: { value: 'Quinzena 1' } });
    fireEvent.change(janela().getByLabelText('Metas menores (opcional)'), { target: { value: 'Peso na etiqueta' } });
    clicar('Abrir ciclo', janela());
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    clicar('Abrir ciclo');
    expect((janela().getByLabelText('Metas menores (opcional)') as HTMLTextAreaElement).value).toBe('');
    expect((janela().getByLabelText('Nome') as HTMLInputElement).value).toBe('');
  });

  it('o ciclo fechado diz como terminou; o erro de rotina não fala em empresa', () => {
    const c = dados.ciclos;
    abrir('ciclos', {}, { ...c, ciclo: { ...c.ciclo, situacao: 'closed', tarefas: [], fim: { entregues: 3, sobraram: 2, proximo: 'Abril', bom: 'Bom ritmo', ruim: null } } });
    expect(screen.getByText('3 tarefas entregues; 2 passaram para “Abril”.')).toBeTruthy();
    expect(screen.getByText('Bom ritmo')).toBeTruthy();
    cleanup();
    abrir('defeitos', {}, { ...dados.defeitos, erros: [{ ...dados.defeitos.erros[0]!, vezes: 1, empresas: 0 }] });
    expect(screen.getByText('1 vez numa rotina, sem empresa')).toBeTruthy();
  });
});

describe('UC-DEV-132 · a tarefa na lista da Equipe', () => {
  it('com tudo desligado a lista é a de sempre', () => {
    lista(null);
    expect(screen.queryByTestId('trabalho-abrir')).toBeNull();
    expect(screen.queryByRole('checkbox')).toBeNull();
    expect(screen.queryByTestId('trabalho-por-resultado')).toBeNull();
    expect(screen.queryByTestId('forja-ajustes')).toBeNull();
    expect(screen.getByTestId('forja-novo-issue').getAttribute('href')).toBe('/forja/triagem');
  });

  it('o título abre a gaveta; conferir manda e relê; mudar várias manda só o que foi escolhido', async () => {
    respostas['/forja/tarefas/DEV-41'] = { corpo: { ok: true, tarefa, pode } };
    lista(recursos);
    expect(screen.getByRole('listitem')).toBeTruthy();
    fireEvent.click(screen.getByTestId('trabalho-abrir'));
    const g = within(await screen.findByRole('dialog'));
    await g.findByText('2 clientes esperam');
    clicar('Conferi, está bom', g);
    await waitFor(() => expect(pedidos.map((p) => p.url)).toEqual(['/forja/tarefas/DEV-41', '/forja/tarefas/DEV-41/conferir', '/forja/tarefas/DEV-41']));
    fireEvent.change(g.getByLabelText('Como foi testado'), { target: { value: 'Emiti duas notas com desconto.' } });
    clicar('Salvar', g);
    await waitFor(() => expect(pedidos.some((p) => p.corpo?.como_testado === 'Emiti duas notas com desconto.')).toBe(true));
  });

  it('o histórico diz de quê para quê, guarda o texto de antes, e a versão desfeita não diz que vai sair', async () => {
    const ev = (campo: string, de: string, para: string, antes: string | null = null) => ({ event_type: 'field_updated', author: 'ana', campo, from_value: de, to_value: para, note: null, occurred_at: '2027-03-17 09:00:00', texto_antes: antes });
    respostas['/forja/tarefas/DEV-41'] = { corpo: { ok: true, pode, tarefa: { ...tarefa, versao: { produto: 'online', numero: '9.1', situacao: 'desfeita', publicada_em: null },
      historico: [ev('Prioridade', 'p2', 'p1'), ev('Detalhes', 'A nota', 'O boleto', 'A nota sai sem o desconto')] } } };
    lista(recursos);
    fireEvent.click(screen.getByTestId('trabalho-abrir'));
    const g = within(await screen.findByRole('dialog'));
    expect(await g.findByText('Desfeita na 9.1')).toBeTruthy();
    expect(g.getByText(/ana mudou prioridade de Normal para Alta/)).toBeTruthy();
    expect(g.getByText('A nota sai sem o desconto')).toBeTruthy();
  });

  it('trazer planilha é de quem decide; a tarefa que espera decisão aparece com esse nome', () => {
    const espera = { ...linha, status: 'pending_approval', type: 'task' };
    const ver = (decidir: boolean) => render(<Trabalho titulo="" subtitle="" filtros={{}} sorts={['rank']} statuses={[]} grupos={['status']} papeis={[]} tasks={[espera as never]} recursos={{ ...recursos, pode: { ...pode, decidir } } as never} dono={false} />);
    const { container } = ver(false);
    expect(screen.queryByRole('button', { name: 'trazer planilha' })).toBeNull();
    expect(container.textContent).toContain('Espera decisão');
    expect(container.textContent).toContain('Função nova');
    expect(container.textContent).not.toContain('pending_approval');
    cleanup();
    ver(true);
    expect(screen.getByRole('button', { name: 'trazer planilha' })).toBeTruthy();
  });

  it('nova tarefa sem título não sai; parecida aparece enquanto se escreve', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    respostas['/forja/tarefas/parecidos'] = { corpo: { ok: true, parecidos: [{ id: 'DEV-41', titulo: 'Nota sai sem o desconto', situacao: 'review' }] } };
    lista(recursos);
    fireEvent.click(screen.getByTestId('forja-nova-tarefa'));
    clicar('Criar tarefa', janela());
    expect(await screen.findByText('Escreva o que precisa ser feito.')).toBeTruthy();
    expect(pedidos).toHaveLength(0);
    fireEvent.change(janela().getByLabelText('O que precisa ser feito?'), { target: { value: 'Nota sem desconto' } });
    await act(async () => { vi.advanceTimersByTime(700); });
    expect(await screen.findByText('Já existe algo parecido?')).toBeTruthy();
    vi.useRealTimers();
  });

  it('o modelo do defeito pede o passo a passo; o filtro guardado volta', () => {
    lista(recursos);
    fireEvent.click(screen.getByTestId('forja-nova-tarefa'));
    clicar('Usar o modelo', janela());
    expect((janela().getByLabelText('Detalhes (opcional)') as HTMLTextAreaElement).value).toContain('O que a pessoa consegue fazer depois');
    cleanup();
    localStorage.clear();
    window.history.pushState({}, '', '/forja/trabalho?saude=p0&equipe=2');
    lista(recursos);
    fireEvent.click(screen.getByTestId('trabalho-salvar-visao'));
    cleanup();
    lista(recursos);
    fireEvent.click(screen.getByTitle('aplicar visão'));
    expect(get).toHaveBeenCalledWith('/forja/trabalho?saude=p0&equipe=2');
    localStorage.clear();
  });

  it('a fila por resultado mostra a conta', async () => {
    respostas['/forja/tarefas/fila'] = { corpo: { ok: true, ...fila } };
    lista(recursos);
    fireEvent.click(screen.getByTestId('trabalho-por-resultado'));
    fireEvent.click(await screen.findByRole('button', { name: '68 pontos' }));
    expect(screen.getByText(/2 clientes esperam: 20 \+ Gravidade 4: 40 .*Total: 68/)).toBeTruthy();
    expect(screen.getByText('sai entre 19/03 e 23/03')).toBeTruthy();
  });
});

describe('UC-DEV-174 e UC-DEV-175 · a aparência que as fotos mostraram', () => {
  it('a lista mostra o nome, não o login; com a função desligada, fica como era', () => {
    lista(recursos);
    const dono = () => screen.getByTestId('trabalho-linha').querySelector('.fj-owner');
    expect(dono()?.textContent).toBe('Ana Souza');
    expect(dono()?.getAttribute('title')).toBe('Humano: Ana Souza');
    cleanup();
    lista(null);
    expect(dono()?.textContent).toBe('ana');
  });

  it('quando as abas não cabem, a faixa rola até a aberta', () => {
    const caixa = vi.spyOn(Element.prototype, 'getBoundingClientRect').mockImplementation(function (this: Element) {
      return (this.getAttribute('aria-selected') === 'true' ? { left: 600, width: 80 } : { left: 0, width: 360 }) as DOMRect;
    });
    const largo = vi.spyOn(Element.prototype, 'scrollWidth', 'get').mockReturnValue(700);
    abrir('ajustes');
    expect(screen.getByRole('tablist', { name: 'Desenvolvimento' }).scrollLeft).toBe(460);
    caixa.mockRestore();
    largo.mockRestore();
  });

  it('com a gaveta aberta, o botão do menu sai da frente; a estrela fica na linha do título', () => {
    const css = (f: string) => readFileSync(`resources/css/${f}.css`, 'utf8');
    expect(css('cockpit')).toMatch(/body:has\(\[data-slot="sheet-content"\][^{]*\.sb-mobile-toggle \{ display: none; \}/);
    expect(css('cowork-forja-bundle')).toMatch(/\.fj-list \.fj-row \.fj-star\{ order:-1; \}/);
  });

  it('o gráfico de entregas diz a escala e de quando a quando vai', () => {
    const { container } = abrir('medidas');
    expect(container.querySelector('[data-chart-axis]')?.textContent).toMatch(/\d/);
    expect(screen.getByText(/^Cada barra é uma semana, de \d\d\/\d\d até \d\d\/\d\d\.$/)).toBeTruthy();
  });

  it('a gaveta abre com o foco nela, sem moldura no botão de fechar', async () => {
    respostas['/forja/tarefas/DEV-41'] = { corpo: { ok: true, tarefa } };
    lista(recursos);
    fireEvent.click(screen.getByTestId('trabalho-abrir'));
    await screen.findByText('Quem faz');
    expect(document.activeElement?.getAttribute('data-contract')).toBe('forja.tarefa.gaveta');
  });

  it('nos Ajustes, o nome da função sai no tamanho do texto, não no de rótulo', () => {
    abrir('ajustes');
    expect(screen.getByText('Criar e mudar tarefa na tela').className).toContain('text-sm');
  });
});

describe('UC-DEV-134 · ajuda no chamado', () => {
  const c = { id: 7, texto: 'A nota sai sem o desconto da venda', tipo: 'problema', status: 'pending', modulo: null, autor: 'Ana', tem_quem_ouca: true, us: null, vez: null, espera_decisao: false, historico: [] } as never;
  const montar = (ajuda?: { parecidas: boolean; ia: boolean; esquecer: boolean }) => render(<AcoesDoChamado c={c} decideDireto abertos={[]} ajuda={ajuda} />);

  it('desligada, a janela é a de sempre e nada é pedido', () => {
    montar({ parecidas: false, ia: false, esquecer: false });
    clicar('Aceitar');
    expect(janela().queryByRole('button', { name: 'Sugerir com a IA' })).toBeNull();
    expect(pedidos).toHaveLength(0);
  });

  it('ligada, mostra a parecida e a IA só preenche: quem aceita é a pessoa', async () => {
    respostas['/forja/tarefas/parecidos'] = { corpo: { ok: true, parecidos: [{ id: 'DEV-41', titulo: 'Nota sem desconto' }] } };
    respostas['/forja/tarefas/sugerir'] = { corpo: { ok: true, sugestao: { titulo: 'Levar o desconto para a nota', modulo: 'Vendas' } } };
    montar({ parecidas: true, ia: true, esquecer: false });
    clicar('Aceitar');
    expect(await screen.findByText('Nota sem desconto')).toBeTruthy();
    clicar('Sugerir com a IA', janela());
    await waitFor(() => expect((janela().getByLabelText('O que precisa ser feito') as HTMLInputElement).value).toBe('Levar o desconto para a nota'));
    expect(pedidos.map((p) => p.url)).toEqual(['/forja/tarefas/parecidos', '/forja/tarefas/sugerir']);
  });

  it('a IA procura o pedido igual com outras palavras, só no clique, e o da Entrada aparece com o número', async () => {
    respostas['/forja/tarefas/parecidos'] = { corpo: { ok: true, parecidos: [] } };
    respostas['/forja/tarefas/parecidos-ia'] = { corpo: { ok: true, parecidos: [{ id: 'chamado 12', titulo: 'Abatimento some ao emitir', situacao: 'entrada' }] } };
    montar({ parecidas: true, ia: true, esquecer: false });
    clicar('Aceitar');
    clicar('Procurar igual com a IA', janela());
    expect(await screen.findByText('Na Entrada, chamado 12: Abatimento some ao emitir')).toBeTruthy();
    expect(pedidos.at(-1)).toMatchObject({ url: '/forja/tarefas/parecidos-ia', corpo: { chamado: 7 } });
  });

  it('antes de apagar, a tela diz que o histórico protegido guarda o registro antigo', async () => {
    const fechado = { ...(c as object), status: 'closed' } as never;
    render(<AcoesDoChamado c={fechado} decideDireto abertos={[]} ajuda={{ parecidas: false, ia: false, esquecer: true }} />);
    clicar(/Apagar/);
    expect((await screen.findByText(/guarda o registro antigo, sem acesso pelas telas/)).textContent).toContain('não diga que tudo foi apagado');
  });

  it('sem limite de IA, a tela diz por quê', async () => {
    respostas['/forja/tarefas/parecidos'] = { corpo: { ok: true, parecidos: [] } };
    respostas['/forja/tarefas/parecidos-ia'] = { status: 429, corpo: { message: 'A IA volta em 01/04; o resto funciona.' } };
    montar({ parecidas: true, ia: true, esquecer: false });
    clicar('Aceitar');
    clicar('Procurar igual com a IA', janela());
    expect((await screen.findByRole('alert')).textContent).toBe('A IA volta em 01/04; o resto funciona.');
  });
});

describe('UC-DEV-133 · o que o cliente vê', () => {
  it('novidade aberta conta como lida, uma vez; a nota e o apoio vão para o servidor', async () => {
    const n = { id: 1, tipo: 'novidade', titulo: 'Relatório por dia', texto: 'Fica em Relatórios.', inicio: null, fim: null, publicada_em: '2027-03-17 09:00:00', resolvida_em: null, atualizacoes: [], lida: false };
    respostas['/novidades'] = { corpo: { novidades: [n], plano: [{ id: 4, titulo: 'Nota em lote', situacao: 'Em andamento', prazo: '2027-04-02', apoiei: false }] } };
    render(<Novidades />);
    expect(await screen.findByText('Relatório por dia')).toBeTruthy();
    await waitFor(() => expect(pedidos.filter((p) => p.url === '/novidades/lidas')).toHaveLength(1));
    cleanup();
    render(<PlanoPublicado />);
    fireEvent.click(await screen.findByRole('button', { name: 'Também preciso: Nota em lote' }));
    await waitFor(() => expect(pedidos.some((p) => p.url === '/novidades/plano/4')).toBe(true));
    cleanup();
    respostas['/novidades/nota/CHAM-3'] = { corpo: { ok: true, msg: 'Obrigado por contar.' } };
    render(<DarNota tarefa="CHAM-3" nota={null} />);
    fireEvent.click(screen.getByRole('button', { name: 'Nota 4 de 5' }));
    expect(await screen.findByText('Obrigado por contar.')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Nota 4 de 5' }).getAttribute('aria-pressed')).toBe('true');
  });

  it('o aviso no alto só existe com aviso', () => {
    const { container, rerender } = render(<AvisoNoAlto aviso={null} />);
    expect(container.innerHTML).toBe('');
    rerender(<AvisoNoAlto aviso={{ id: 7, tipo: 'manutencao', titulo: 'Manutenção no sábado', texto: '', inicio: '2027-03-20 22:00:00', fim: '2027-03-20 23:00:00' }} />);
    expect(screen.getByRole('status').textContent).toContain('De 20/03/2027 às 22:00 a 20/03/2027 às 23:00');
  });
});
