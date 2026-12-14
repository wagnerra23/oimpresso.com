/**
 * Onda F backend do Ponto (2026-12-14) — o lado do cliente do que passou a vir do servidor.
 *
 * @covers-us UC-ESPIDX-06 UC-INTIDX-05 UC-COLIDX-05 UC-COLEDT-03 UC-RELIDX-18
 *
 * Render real das telas (LC-11). Nenhum caso toca marcação, saldo, apuração ou fechamento: a marca de
 * divergência é a contagem que o servidor mandou, a trava do banco de horas só lê a escala, e o
 * relatório usa o mesmo GET de leitura.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const setData = vi.fn();
let formData: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...rest }: { children: React.ReactNode; href: string }) => <a href={href} {...rest}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { get: vi.fn(), visit: vi.fn(), reload: vi.fn(), on: () => () => undefined },
  usePage: () => ({ props: {}, url: '/ponto' }),
  useForm: () => ({ data: formData, setData: (...a: unknown[]) => setData(...a), put: vi.fn(), processing: false, errors: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Ponto/_shared/PontoAreaHeader', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', async (orig) => ({ ...(await orig<object>()), PageHeader: () => null }));

import { router } from '@inertiajs/react';
import EspelhoIndex from '@/Pages/Ponto/Espelho/Index';
import IntercorrenciasIndex from '@/Pages/Ponto/Intercorrencias/Index';
import ColaboradoresIndex from '@/Pages/Ponto/Colaboradores/Index';
import ColaboradorEdit from '@/Pages/Ponto/Colaboradores/Edit';
import RelatoriosIndex from '@/Pages/Ponto/Relatorios/Index';
import { baixarRelatorio, nomeDoArquivo } from '@/Pages/Ponto/_shared/baixarRelatorio';

const pagina = <T,>(data: T[]) => ({ data, total: data.length, current_page: 1, last_page: 1, from: 1, to: data.length, links: [] });

beforeEach(() => { vi.mocked(router.get).mockClear(); setData.mockReset(); });
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });

describe('UC-ESPIDX-06 · divergência por colaborador na lista do espelho', () => {
  const colaboradores = pagina([
    { id: 1, matricula: 'M-01', cpf: null, nome: 'Ana Ficticia', email: null, divergencias: 3 },
    { id: 2, matricula: 'M-02', cpf: null, nome: 'Bruno Ficticio', email: null, divergencias: 0 },
  ]);

  it('UC-ESPIDX-06 · cada linha mostra os dias com divergência que o servidor mandou, com texto além da cor', () => {
    render(<EspelhoIndex colaboradores={colaboradores} mes="2019-04" />);
    const [, ana, bruno] = screen.getAllByRole('row');
    expect(within(ana!).getByText('3 dias')).toBeTruthy();
    expect(within(bruno!).getByText('Nenhuma')).toBeTruthy();
    expect(screen.getByRole('columnheader', { name: 'Divergências no mês' })).toBeTruthy();
  });

  it('UC-ESPIDX-06 · "Só com divergência" e o mês pedem a lista ao servidor, mantendo o mês', () => {
    render(<EspelhoIndex colaboradores={colaboradores} mes="2019-04" />);
    fireEvent.click(screen.getByRole('button', { name: /Só com divergência/ }));
    expect(router.get).toHaveBeenLastCalledWith(
      '/ponto/espelho', { mes: '2019-04', ordem: 'matricula', divergencia: 1 },
      expect.objectContaining({ only: ['colaboradores', 'mes', 'filtros'] }),
    );
    fireEvent.change(screen.getByLabelText('Mês de referência'), { target: { value: '2019-05' } });
    expect(router.get).toHaveBeenLastCalledWith('/ponto/espelho', { mes: '2019-05', ordem: 'matricula' }, expect.anything());
  });
});

describe('UC-INTIDX-05 · busca e ordem das intercorrências no servidor', () => {
  it('UC-INTIDX-05 · digitar a busca pede ao servidor com os filtros já aplicados', () => {
    vi.useFakeTimers();
    render(<IntercorrenciasIndex intercorrencias={pagina([])} filtros={{ estado: 'PENDENTE', tipo: null, q: null, ordem: 'data_desc' }} />);
    fireEvent.change(screen.getByLabelText('Busca'), { target: { value: 'INC-2019' } });
    act(() => { vi.advanceTimersByTime(400); });
    expect(router.get).toHaveBeenLastCalledWith(
      '/ponto/intercorrencias', { estado: 'PENDENTE', q: 'INC-2019', ordem: 'data_desc' },
      expect.objectContaining({ only: ['intercorrencias', 'filtros'], replace: true }),
    );
  });

  it('UC-INTIDX-05 · a busca aplicada vira chip removível', () => {
    render(<IntercorrenciasIndex intercorrencias={pagina([])} filtros={{ estado: null, tipo: null, q: 'ana', ordem: 'data_desc' }} />);
    expect(screen.getByText('Busca: "ana"')).toBeTruthy();
  });
});

describe('UC-COLIDX-05 · ordem dos colaboradores no servidor', () => {
  it('UC-COLIDX-05 · a ordem escolhida aparece no seletor e acompanha a paginação', () => {
    const lista = { ...pagina([]), last_page: 2, links: [{ url: '/ponto/colaboradores?ordem=nome&page=2', label: '2', active: false }] };
    render(<ColaboradoresIndex colaboradores={lista} search={null} situacao={null} ordem="nome" />);
    expect(screen.getByRole('combobox', { name: 'Ordenar por' }).textContent).toContain('Nome');
    fireEvent.click(screen.getByRole('button', { name: '2' }));
    expect(router.get).toHaveBeenLastCalledWith(
      '/ponto/colaboradores?ordem=nome&page=2', {},
      expect.objectContaining({ only: ['colaboradores', 'search', 'situacao', 'ordem'] }),
    );
  });
});

describe('UC-COLEDT-03 · a chave do banco de horas respeita a escala', () => {
  const base = {
    id: 7, matricula: 'M-07', cpf: null, pis: null, nome: 'Caio Ficticio', email: null,
    controla_ponto: true, admissao: '2019-01-01', desligamento: null,
  };
  const escalas = [
    { id: 1, nome: 'Comercial', tipo: 'FIXA', permite_banco_horas: true },
    { id: 2, nome: '12x36', tipo: 'ESCALA_12X36', permite_banco_horas: false },
  ];
  const chave = () => screen.getByRole('switch', { name: 'Usa banco de horas' }) as HTMLButtonElement;

  it('UC-COLEDT-03 · escala sem banco de horas trava a chave desligada e diz o motivo', () => {
    formData = { ...base, escala_atual_id: 2, usa_banco_horas: false };
    render(<ColaboradorEdit colaborador={{ ...base, escala_atual_id: 2, usa_banco_horas: false }} escalas={escalas} />);
    expect(chave().disabled).toBe(true);
    expect(screen.getByText(/A escala 12x36 não tem banco de horas/)).toBeTruthy();
  });

  it('UC-COLEDT-03 · escala com banco de horas libera a chave', () => {
    formData = { ...base, escala_atual_id: 1, usa_banco_horas: false };
    render(<ColaboradorEdit colaborador={{ ...base, escala_atual_id: 1, usa_banco_horas: false }} escalas={escalas} />);
    expect(chave().disabled).toBe(false);
    expect(screen.queryByText(/não tem banco de horas/)).toBeNull();
  });

  it('UC-COLEDT-03 · chave já ligada em escala sem banco de horas segue destravada para desligar, sem mudar o valor sozinha', () => {
    formData = { ...base, escala_atual_id: 2, usa_banco_horas: true };
    render(<ColaboradorEdit colaborador={{ ...base, escala_atual_id: 2, usa_banco_horas: true }} escalas={escalas} />);
    expect(chave().disabled).toBe(false);
    expect(screen.getByText(/desligue a chave ou troque a escala/)).toBeTruthy();
    expect(setData).not.toHaveBeenCalled();
  });
});

describe('UC-RELIDX-18 · erro e tempo esgotado do gerador aparecem na tela', () => {
  const relatorios = [{ chave: 'aej', titulo: 'AEJ', descricao: 'd', icone: 'FileText', cor: 'blue', disponivel: true }];

  it('UC-RELIDX-18 · erro do gerador mostra a mensagem do servidor no cartão', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(
      JSON.stringify({ message: 'AEJ indisponível: CNPJ/CPF do empregador não cadastrado na empresa.' }),
      { status: 422, headers: { 'Content-Type': 'application/json' } },
    )));
    render(<RelatoriosIndex relatorios={relatorios as never} />);
    fireEvent.click(screen.getByRole('link', { name: 'Gerar AEJ' }));
    const alerta = await screen.findByRole('alert');
    expect(alerta.textContent).toBe('AEJ indisponível: CNPJ/CPF do empregador não cadastrado na empresa.');
    const [url, opcoes] = vi.mocked(fetch).mock.calls[0]!;
    expect(String(url)).toMatch(/^\/ponto\/relatorios\/aej\?periodo=\d{4}-\d{2}$/);
    expect((opcoes as RequestInit).headers).toMatchObject({ Accept: 'application/json' });
  });

  it('UC-RELIDX-18 · passado o limite, o pedido é cancelado e a tela diz que demorou demais', async () => {
    vi.stubGlobal('fetch', vi.fn((_u: string, o: RequestInit) => new Promise((_ok, falha) => {
      o.signal?.addEventListener('abort', () => falha(new DOMException('abortado', 'AbortError')));
    })));
    const r = await baixarRelatorio('/ponto/relatorios/aej', 'aej', 20);
    expect(r).toEqual({ ok: false, erro: expect.stringMatching(/demorou mais de 0 segundos e foi cancelado/) });
  });

  it('UC-RELIDX-18 · 404 e 501 têm frase própria; sucesso baixa com o nome do servidor', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{}', { status: 404, headers: { 'Content-Type': 'application/json' } })));
    expect(await baixarRelatorio('/x', 'x')).toEqual({ ok: false, erro: 'Colaborador não encontrado nesta empresa.' });
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{}', { status: 501 })));
    expect(await baixarRelatorio('/x', 'x')).toEqual({ ok: false, erro: 'O sistema ainda não gera este relatório.' });

    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() }));
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('conteudo', {
      status: 200, headers: { 'Content-Disposition': 'attachment; filename="AEJ_2019-04.txt"' },
    })));
    await waitFor(async () => expect(await baixarRelatorio('/x', 'x')).toEqual({ ok: true, nome: 'AEJ_2019-04.txt' }));
    expect(nomeDoArquivo("inline; filename*=UTF-8''espelho%20ponto.pdf")).toBe('espelho ponto.pdf');
  });
});
