/**
 * Onda F de usabilidade do Ponto (2026-12-14) — o que muda no cliente, SÓ apresentação.
 *
 * @covers-us UC-ESPIDX-04 UC-ESPIDX-05 UC-BHIDX-05 UC-IMPIDX-04 UC-IMPCRE-03 UC-PTF-08 UC-PTF-09 UC-RELIDX-17 UC-PWEL-02
 *
 * Nenhum caso aqui toca marcação, saldo, apuração ou fechamento: desde a onda F backend (2026-12-14) as
 * buscas, filtros e ordens das listas são pedidos ao SERVIDOR (todas as páginas) e o valor exibido é o
 * que ele mandou, e o fechamento manda a MESMA rota e o MESMO payload —
 * o que muda é o diálogo segurar o 2º envio. Render real das telas (não cópia da regra) — LC-11.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';

// Barramento de eventos do router, para simular a carga deferida que falha (UC-ESPIDX-05).
const ouvintes: Record<string, Array<(e?: unknown) => unknown>> = {};
const post = vi.fn();
const reload = vi.fn();
const setData = vi.fn();
let deferidoPronto = true;

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...rest }: { children: React.ReactNode; href: string }) => <a href={href} {...rest}>{children}</a>,
  Deferred: ({ children, fallback }: { children: React.ReactNode; fallback: React.ReactNode }) =>
    (deferidoPronto ? children : fallback),
  router: {
    get: vi.fn(),
    visit: vi.fn(),
    delete: vi.fn(),
    reload: (...a: unknown[]) => reload(...a),
    post: (...a: unknown[]) => post(...a),
    on: (evento: string, fn: (e?: unknown) => unknown) => {
      (ouvintes[evento] ??= []).push(fn);
      return () => { ouvintes[evento] = (ouvintes[evento] ?? []).filter((f) => f !== fn); };
    },
  },
  usePage: () => ({ props: {}, url: '/ponto' }),
  useForm: (inicial: Record<string, unknown>) => {
    const data = { ...inicial };
    return { data, setData: (...a: unknown[]) => setData(...a), post: vi.fn(), processing: false, errors: {}, progress: null, reset: vi.fn() };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/Pages/Ponto/_shared/PontoSubNav', () => ({ default: () => null }));
vi.mock('@/Pages/Ponto/_shared/PontoAreaHeader', () => ({ default: () => null }));
vi.mock('@/Hooks/usePageProps', () => ({ useBusiness: () => null, useAuth: () => ({ user: null }) }));

import EspelhoIndex from '@/Pages/Ponto/Espelho/Index';
import BancoHorasIndex from '@/Pages/Ponto/BancoHoras/Index';
import ImportacoesIndex from '@/Pages/Ponto/Importacoes/Index';
import FechamentoIndex from '@/Pages/Ponto/Fechamento/Index';
import RelatoriosIndex from '@/Pages/Ponto/Relatorios/Index';
import PontoWelcome from '@/Pages/Ponto/Welcome';
import ImportacoesCreate from '@/Pages/Ponto/Importacoes/Create';

afterEach(() => {
  cleanup();
  post.mockReset();
  reload.mockReset();
  setData.mockReset();
  deferidoPronto = true;
  for (const k of Object.keys(ouvintes)) delete ouvintes[k];
});

const pagina = <T,>(data: T[], last_page = 1) => ({
  data, total: data.length, current_page: 1, last_page, from: 1, to: data.length, links: [],
});

// UC-ESPIDX-04 reescrito na onda F backend (2026-12-14): a busca deixou de filtrar só a página
// carregada e passou ao SERVIDOR (todas as páginas). O caso segue cobrindo campo ativo, sem resultado
// com próximo passo e o texto de ajuda — agora contra o pedido ao servidor.
describe('UC-ESPIDX-04 · a busca do espelho vai ao servidor e vale para todas as páginas', () => {
  const colaboradores = pagina([
    { id: 1, matricula: 'M-01', cpf: null, nome: 'Ana Ficticia', email: null },
    { id: 2, matricula: 'M-02', cpf: null, nome: 'Bruno Ficticio', email: null },
  ]);

  it('UC-ESPIDX-04 · o campo Buscar está ativo e pede ao servidor a busca por nome ou matrícula', async () => {
    vi.useFakeTimers();
    const { router } = await import('@inertiajs/react');
    vi.mocked(router.get).mockClear();
    render(<EspelhoIndex colaboradores={colaboradores} mes="2026-06" />);
    const campo = screen.getByLabelText(/Buscar/);
    expect((campo as HTMLInputElement).disabled).toBe(false);
    expect(campo.getAttribute('placeholder')).not.toMatch(/em breve/i);
    fireEvent.change(campo, { target: { value: 'm-02' } });
    act(() => { vi.advanceTimersByTime(400); });
    expect(router.get).toHaveBeenLastCalledWith(
      '/ponto/espelho',
      { mes: '2026-06', ordem: 'matricula', q: 'm-02' },
      expect.objectContaining({ only: ['colaboradores', 'mes', 'filtros'], preserveState: true }),
    );
    vi.useRealTimers();
  });

  it('UC-ESPIDX-04 · sem resultado no servidor diz o próximo passo e Limpar filtros volta à lista inteira', async () => {
    const { router } = await import('@inertiajs/react');
    vi.mocked(router.get).mockClear();
    render(<EspelhoIndex colaboradores={pagina([])} mes="2026-06" filtros={{ q: 'zzz', ordem: 'matricula', divergencia: false }} />);
    expect(screen.getByText('Nenhum resultado')).toBeTruthy();
    expect(screen.getByText(/“zzz”/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Limpar filtros' }));
    expect(router.get).toHaveBeenLastCalledWith('/ponto/espelho', { mes: '2026-06' }, expect.anything());
  });

  it('UC-ESPIDX-04 · com mais de uma página, a ajuda diz que a busca procura em todos', () => {
    render(<EspelhoIndex colaboradores={{ ...colaboradores, last_page: 3, total: 60 }} mes="2026-06" />);
    expect(screen.getByText('Procura em todos os colaboradores. Esc limpa a busca.')).toBeTruthy();
    expect(screen.queryByText('Procura nos colaboradores desta página.')).toBeNull();
  });
});

describe('UC-ESPIDX-05 · carga deferida que falha mostra erro com Tentar de novo', () => {
  it('UC-ESPIDX-05 · erro do servidor troca o skeleton por erro acionável e pede de novo as mesmas props', () => {
    deferidoPronto = false;
    render(<EspelhoIndex mes="2026-06" />);
    expect(screen.queryByText('Tentar de novo')).toBeNull();
    let cancelou: unknown;
    act(() => { cancelou = ouvintes.httpException?.[0]?.(); });
    expect(cancelou).toBe(false); // cancela o modal de erro do Inertia
    const alerta = screen.getByRole('alert');
    expect(within(alerta).getByText('Não foi possível carregar os colaboradores')).toBeTruthy();
    expect(within(alerta).getByText(/Nada foi alterado/)).toBeTruthy();
    fireEvent.click(within(alerta).getByRole('button', { name: 'Tentar de novo' }));
    expect(reload).toHaveBeenCalledWith({ only: ['colaboradores'] });
  });
});

describe('UC-BHIDX-05 · busca e ordem pelo saldo, sem mexer no saldo', () => {
  const saldos = pagina([
    { colaborador_id: 1, matricula: 'A1', nome: 'Ana Ficticia', saldo_minutos: 30, atualizado_em: null },
    { colaborador_id: 2, matricula: 'B2', nome: 'Bruno Ficticio', saldo_minutos: -90, atualizado_em: null },
    { colaborador_id: 3, matricula: 'C3', nome: 'Caio Ficticio', saldo_minutos: 120, atualizado_em: null },
  ]);
  const totais = { credito_total: 150, debito_total: 90, colaboradores_credito: 2, colaboradores_debito: 1 };
  const nomes = () => screen.getAllByRole('row').slice(1).map((r) => within(r).getAllByRole('cell')[1]?.textContent);

  // Reescrito na onda F backend (2026-12-14): ordem e busca vão ao SERVIDOR (todos os saldos). O
  // valor exibido segue sendo o que veio do servidor — a tela não recalcula nada.
  it('UC-BHIDX-05 · ordenar pelo saldo pede a ordem ao servidor e exibe o saldo como veio', async () => {
    const { router } = await import('@inertiajs/react');
    vi.mocked(router.get).mockClear();
    const { rerender } = render(<BancoHorasIndex saldos={saldos} totais={totais} />);
    expect(nomes()).toEqual(['Ana Ficticia', 'Bruno Ficticio', 'Caio Ficticio']);
    expect(screen.getByRole('columnheader', { name: /Saldo atual/ }).getAttribute('aria-sort')).toBe('descending');
    fireEvent.click(screen.getByRole('button', { name: /Saldo atual/ }));
    expect(router.get).toHaveBeenLastCalledWith(
      '/ponto/banco-horas', { ordem: 'saldo_asc' },
      expect.objectContaining({ only: ['saldos', 'filtros'] }),
    );
    rerender(<BancoHorasIndex saldos={saldos} totais={totais} filtros={{ q: null, ordem: 'saldo_asc' }} />);
    expect(screen.getByRole('columnheader', { name: /Saldo atual/ }).getAttribute('aria-sort')).toBe('ascending');
    expect(screen.getByText('−01:30', { exact: false })).toBeTruthy(); // o mesmo valor que veio, sem conta
  });

  it('UC-BHIDX-05 · a busca vai ao servidor; o débito tem marca além da cor e os totais seguem da empresa', async () => {
    vi.useFakeTimers();
    const { router } = await import('@inertiajs/react');
    vi.mocked(router.get).mockClear();
    render(<BancoHorasIndex saldos={pagina([saldos.data[1]!])} totais={totais} filtros={{ q: 'b2', ordem: 'saldo_desc' }} />);
    expect(nomes()).toEqual(['Bruno Ficticio']);
    expect(screen.getByText('(débito)', { exact: false })).toBeTruthy();
    expect(screen.getByText(/os totais acima são da empresa toda/)).toBeTruthy();
    fireEvent.change(screen.getByLabelText(/Buscar colaborador/), { target: { value: 'c3' } });
    act(() => { vi.advanceTimersByTime(400); });
    expect(router.get).toHaveBeenLastCalledWith('/ponto/banco-horas', { q: 'c3', ordem: 'saldo_desc' }, expect.anything());
    vi.useRealTimers();
  });
});

describe('UC-IMPIDX-04 · filtro por estado e busca do arquivo no servidor, em todas as páginas', () => {
  const imp = (id: number, nome: string, estado: string) => ({
    id, tipo: 'AFD', nome_arquivo: nome, tamanho_bytes: 1024, estado,
    linhas_processadas: 10, linhas_criadas: 8, created_at: null, created_at_human: null, usuario: null,
  });
  const importacoes = pagina([imp(1, 'AFD_JUNHO.txt', 'CONCLUIDA'), imp(2, 'AFD_JULHO.txt', 'FALHOU')]);

  // Reescrito na onda F backend (2026-12-14): estado e busca vão ao SERVIDOR (todas as páginas).
  it('UC-IMPIDX-04 · o estado pede o filtro ao servidor e Limpar devolve tudo', async () => {
    const { router } = await import('@inertiajs/react');
    vi.mocked(router.get).mockClear();
    render(<ImportacoesIndex importacoes={importacoes} />);
    fireEvent.click(screen.getByRole('button', { name: 'Erro' }));
    expect(router.get).toHaveBeenLastCalledWith(
      '/ponto/importacoes', { estado: 'erro', ordem: 'recentes' },
      expect.objectContaining({ only: ['importacoes', 'filtros'] }),
    );
    // O que o servidor grava (CONCLUIDA / FALHOU) chega com o selo certo.
    expect(screen.getAllByText('Sucesso')).toHaveLength(2); // chip do filtro + selo da linha
  });

  it('UC-IMPIDX-04 · filtro sem resultado oferece Limpar filtros; a linha diz "de N lidas"', async () => {
    const { router } = await import('@inertiajs/react');
    render(<ImportacoesIndex importacoes={importacoes} />);
    expect(screen.getAllByText('de 10 lidas').length).toBe(2);
    cleanup();
    vi.mocked(router.get).mockClear();
    render(<ImportacoesIndex importacoes={pagina([])} filtros={{ q: 'dezembro', estado: null, ordem: 'recentes' }} />);
    expect(screen.getByText('Nenhum resultado')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Limpar filtros' }));
    expect(router.get).toHaveBeenLastCalledWith('/ponto/importacoes', {}, expect.anything());
  });
});

describe('UC-PTF-08/09 · fechamento: navegar de mês e não enviar duas vezes', () => {
  const base = { competencia: '2026-06', fechada: null, pode_fechar: true, bloqueios: [] };

  it('UC-PTF-08 · Mês anterior e Mês seguinte levam à competência vizinha', async () => {
    const { router } = await import('@inertiajs/react');
    render(<FechamentoIndex {...base} />);
    fireEvent.click(screen.getByRole('button', { name: 'Mês anterior' }));
    expect(router.get).toHaveBeenLastCalledWith('/ponto/fechamento', { competencia: '2026-05' }, { preserveScroll: true });
    fireEvent.click(screen.getByRole('button', { name: 'Mês seguinte' }));
    expect(router.get).toHaveBeenLastCalledWith('/ponto/fechamento', { competencia: '2026-07' }, { preserveScroll: true });
  });

  it('UC-PTF-09 · confirmado, envia o mesmo payload uma vez e segura o diálogo em "Fechando…"', () => {
    render(<FechamentoIndex {...base} />);
    fireEvent.click(screen.getByRole('button', { name: /Fechar competência/ }));
    const dialogo = screen.getByRole('alertdialog');
    fireEvent.click(within(dialogo).getByRole('button', { name: 'Fechar competência' }));
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0]?.[0]).toBe('/ponto/fechamento');
    expect(post.mock.calls[0]?.[1]).toEqual({ competencia: '2026-06', aceitar_bloqueios: false });
    const segurado = screen.getByRole('alertdialog');
    expect((within(segurado).getByRole('button', { name: 'Fechando…' }) as HTMLButtonElement).disabled).toBe(true);
    expect((within(segurado).getByRole('button', { name: 'Cancelar' }) as HTMLButtonElement).disabled).toBe(true);
  });
});

describe('UC-RELIDX-17 · relatório indisponível não tem botão morto', () => {
  it('UC-RELIDX-17 · o indisponível vem marcado, sem botão, e depois dos disponíveis', () => {
    const relatorios = [
      { chave: 'x', titulo: 'Relatório que não gera', descricao: 'd', icone: 'FileText', cor: 'blue', disponivel: false },
      { chave: 'y', titulo: 'Relatório que gera', descricao: 'd', icone: 'FileText', cor: 'blue', disponivel: true },
    ];
    render(<RelatoriosIndex relatorios={relatorios as never} />);
    expect(screen.getByText('Indisponível')).toBeTruthy();
    expect(screen.queryByText(/Em breve|Em desenvolvimento/)).toBeNull();
    expect(screen.getByText(/O sistema ainda não gera este relatório/)).toBeTruthy();
    expect(screen.getAllByRole('link', { name: /^Gerar/ })).toHaveLength(1);
    const titulos = screen.getAllByText(/^Relatório que/).map((n) => n.textContent);
    expect(titulos).toEqual(['Relatório que gera', 'Relatório que não gera']);
  });
});

describe('UC-PWEL-02 · a porta de entrada leva a todas as áreas do ponto', () => {
  it('UC-PWEL-02 · nove áreas por link, agrupadas, sem pedir dado ao servidor', () => {
    render(<PontoWelcome />);
    const hrefs = screen.getAllByRole('link').map((a) => a.getAttribute('href'));
    expect(hrefs).toEqual(expect.arrayContaining([
      '/ponto', '/ponto/aprovacoes', '/ponto/intercorrencias', '/ponto/espelho', '/ponto/banco-horas',
      '/ponto/relatorios', '/ponto/colaboradores', '/ponto/escalas', '/ponto/importacoes',
    ]));
    expect(screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent)).toEqual(['Dia a dia', 'Fechar o mês', 'Cadastros e arquivos']);
    expect(reload).not.toHaveBeenCalled();
  });
});

describe('UC-IMPCRE-03 · arrastar e soltar entrega o arquivo ao mesmo campo', () => {
  it('UC-IMPCRE-03 · soltar o arquivo na área preenche o campo "arquivo"; sem arquivo, o motivo do envio travado está escrito', () => {
    render(<ImportacoesCreate />);
    expect(screen.getByText('Escolha o arquivo para liberar o envio.')).toBeTruthy();
    expect((screen.getByRole('button', { name: /Enviar e processar/ }) as HTMLButtonElement).disabled).toBe(true);
    const arquivo = new File(['0000000001'], 'AFD_TESTE.txt', { type: 'text/plain' });
    fireEvent.drop(screen.getByTestId('arquivo-soltar'), { dataTransfer: { files: [arquivo] } });
    expect(setData).toHaveBeenCalledWith('arquivo', arquivo);
  });
});
