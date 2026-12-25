/**
 * Visita técnica, dia da equipe e serviço a mais (UC-CVVIS-13..16, UC-CVRUA-14..17 · US-COMVIS-062 a 065).
 * A regra é da API (VisitaTecnicaContratoTest, EquipeDeRuaContratoTest); aqui, o que a TELA manda e mostra.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const reload = vi.fn();
const visit = vi.fn();
const post = vi.fn();
let enviado: unknown = null;
vi.mock('@inertiajs/react', () => ({
  router: { reload: (...a: unknown[]) => reload(...a), visit: (...a: unknown[]) => visit(...a), get: vi.fn() },
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children, ...p }: Record<string, unknown> & { children: never }) => <a {...p}>{children}</a>,
  usePage: () => ({ props: { errors: {} }, url: '/' }),
  useForm: () => ({ processing: false, transform: (f: () => unknown) => { enviado = f(); }, post }),
}));

import Visita, { type PropsVisita } from '@/Pages/ComunicacaoVisual/Visita';
import { Paradas, Semana } from '@/Pages/ComunicacaoVisual/Visitas';
import Dia, { type ItemDoDia } from '@/Pages/ComunicacaoVisual/Dia';
import ExtraPublico from '@/Pages/ComunicacaoVisual/ExtraPublico';
import { NoLocal, type CampoProps } from '@/Pages/ComunicacaoVisual/_components/NoLocal';
import { FotoComCotas } from '@/Pages/ComunicacaoVisual/_components/FotoComCotas';
import { GradeSemana } from '@/Pages/ComunicacaoVisual/Agenda';
import { AvisoDaFila } from '@/Pages/ComunicacaoVisual/_components/campo';
import { medidaDigitada, useFila, type Deposito, type Pendente } from '@/Pages/ComunicacaoVisual/_lib/campo';

const P: PropsVisita = {
  visita: { id: 7, tipo: 'interna', tipo_nome: 'Sinalização interna', status: 'agendada', inicio: '2026-10-21T09:00:00-03:00', fim: '2026-10-21T10:00:00-03:00', endereco: 'Rua A, 10', contato: 'Portaria', telefone: '48 90000-0000', tecnico: 'Ana', relatorio: null, cliente: 'Cliente Teste', taxa: null },
  perguntas: [{ chave: 'horario_permitido', pergunta: 'Horário em que pode instalar', opcoes: 'texto' }, { chave: 'altura_do_chao_m', pergunta: 'Altura do chão, em metros', opcoes: 'numero' }],
  respostas: {}, fotos: [], historico: [], materiais: [{ id: 3, nome: 'ACM' }], orcamento: { id: 9, numero: 'ORC-9' }, podeOrcar: true, podeCoordenar: true,
  medidas: [
    { id: 1, descricao: 'Placa', largura_m: 2, altura_m: 1, quantidade: 1, observacoes: null, material_id: null, orcamento_item_id: null, substituida_por: 2, quem: 'Ana', quando: '2026-10-21T09:10:00-03:00' },
    { id: 2, descricao: 'Placa', largura_m: 2.15, altura_m: 1, quantidade: 1, observacoes: null, material_id: 3, orcamento_item_id: null, substituida_por: null, quem: 'Beto', quando: '2026-10-21T09:20:00-03:00' },
  ],
  pecas: [{ id: 50, descricao: 'Fachada', largura_m: 4, altura_m: 1, quantidade: 1 }],
};
const responde = (status: number, corpo: unknown) => { globalThis.fetch = vi.fn().mockResolvedValue({ status, ok: status < 300, json: () => Promise.resolve(corpo) }) as unknown as typeof fetch; };
const chamada = (n = 0) => { const [url, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[n]; return [init.method, url, typeof init.body === 'string' ? JSON.parse(init.body) : init.body]; };

afterEach(() => { vi.restoreAllMocks(); reload.mockReset(); visit.mockReset(); post.mockReset(); });

describe('Visita no celular', () => {
  it('UC-CVVIS-13 · responde o roteiro com número brasileiro e mostra quantas faltam', async () => {
    responde(200, {});
    render(<Visita {...P} />);
    expect(screen.getByText('O que olhar no local (faltam 2)')).not.toBeNull();
    expect(screen.getByRole('link', { name: /Ligar para/ }).getAttribute('href')).toBe('tel:4890000-0000'.replace('-', ''));
    fireEvent.change(screen.getByLabelText('Horário em que pode instalar'), { target: { value: 'De manhã' } });
    fireEvent.change(screen.getByLabelText('Altura do chão, em metros'), { target: { value: '6,5' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar respostas' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(chamada()).toEqual(['PUT', '/comunicacao-visual/api/visitas/7/respostas', { respostas: { horario_permitido: 'De manhã', altura_do_chao_m: 6.5 } }]);
  });

  it('UC-CVVIS-14 · conferir uma peça do orçamento manda a peça e a medida; a corrigida mostra a de antes', async () => {
    responde(201, { id: 1 });
    render(<Visita {...P} />);
    expect(screen.getByText(/Antes: 2 × 1 m, por Ana/)).not.toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Conferir Fachada/ }));
    fireEvent.change(screen.getByLabelText('Largura (m)'), { target: { value: '4,15' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar medida' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(chamada()[2]).toMatchObject({ orcamento_item_id: 50, corrige: null, largura_m: 4.15, altura_m: 1, quantidade: 1 });
  });

  it('UC-CVVIS-15 · antes de mudar o orçamento mostra o valor de antes e o de depois; recusa aparece', async () => {
    render(<Visita {...P} visita={{ ...P.visita, status: 'feita' }} />);
    responde(200, { antes: '400.00', depois: '495.00', taxa_abatida: '0.00', situacao: 'aberto' });
    fireEvent.click(screen.getByRole('button', { name: 'Levar medidas ao orçamento' }));
    await waitFor(() => expect(document.querySelector('[data-contract="previa"]')?.textContent).toMatch(/De R\$\s400,00 para R\$\s495,00/));
    expect(document.querySelector('[data-contract="previa"]')?.textContent).toContain('precisa aceitar de novo');
    responde(422, { message: 'Orçamento perdido não recebe medida nova.' });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar' }));
    await screen.findByText('Orçamento perdido não recebe medida nova.');
    expect(visit).not.toHaveBeenCalled();
    responde(200, { url: '/comunicacao-visual?orcamento=9' });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar' }));
    await waitFor(() => expect(visit).toHaveBeenCalledWith('/comunicacao-visual?orcamento=9'));
  });

  it('UC-CVVIS-16 · cota na foto: dois toques e o texto, em fração da foto', () => {
    const salvar = vi.fn();
    render(<FotoComCotas foto={{ id: 1, url: '/f', legenda: null, marcacoes: [] }} podeMarcar ocupado={false} onSalvar={salvar} />);
    fireEvent.click(screen.getByRole('button', { name: 'Marcar cota' }));
    const alvo = screen.getByLabelText('Marcar ponto na foto');
    alvo.getBoundingClientRect = () => ({ left: 0, top: 0, width: 200, height: 100 }) as DOMRect;
    fireEvent.click(alvo, { clientX: 20, clientY: 50 });
    fireEvent.click(alvo, { clientX: 180, clientY: 50 });
    fireEvent.change(screen.getByLabelText('Medida ou observação'), { target: { value: '4,50 m' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar cota' }));
    expect(salvar).toHaveBeenCalledWith([{ x1: 0.1, y1: 0.5, x2: 0.9, y2: 0.5, texto: '4,50 m' }]);
  });

  it('UC-CVVIS-17 · a semana agrupa por dia e o que está parado fica em cima', () => {
    const v = { id: 1, tipo: 'Fachada', inicio: '2026-10-21T09:00:00-03:00', fim: '2026-10-21T10:00:00-03:00', endereco: null, status: 'feita', tecnico: 'Ana', cliente: 'Cliente Teste', orcamento: null };
    const { unmount } = render(<Semana semana="2026-10-19" visitas={[v]} />);
    expect(within(screen.getByRole('region', { name: 'Qua 21/10' })).getByText('Cliente Teste')).not.toBeNull();
    unmount();
    const { container } = render(<Paradas visitas={[]} />);
    expect(container.textContent).toBe('');
    render(<Paradas visitas={[v]} />);
    expect(screen.getByText('Precisa de alguém (1)')).not.toBeNull();
  });
});

describe('Equipe de rua', () => {
  const campo: CampoProps = { equipe_de_rua: true, extras_no_local: true, ida: 'instalacao', chegada_em: null, saida_em: null, minutos_no_local: 0, pede_risco: true, ocorrencias: [], extras: [] };

  it('UC-CVRUA-14 · sem internet a foto fica guardada e sobe sozinha; recusada sai da fila e aparece', async () => {
    const itens: Pendente[] = [];
    let n = 0;
    const deposito: Deposito = { ler: async () => [...itens], guardar: async (p) => { itens.push({ ...p, chave: ++n }); }, tirar: async (c) => { itens.splice(itens.findIndex((i) => i.chave === c), 1); } };
    const aoEnviar = vi.fn();
    let api: ReturnType<typeof useFila> | null = null;
    function T() { api = useFila(deposito, aoEnviar); return <span>{api.esperando.join(',')}|{api.recusa}</span>; }
    globalThis.fetch = vi.fn().mockRejectedValue(new TypeError('offline')) as unknown as typeof fetch;
    const { container } = render(<T />);
    let r: string | null = null;
    await act(async () => { r = await api!.enviar('/x', [['tipo', 'foto_antes'], ['arquivo', new File(['x'], 'a.jpg')]], 'foto antes'); });
    expect([r, container.textContent, aoEnviar.mock.calls.length]).toEqual(['guardado', 'foto antes|', 0]);
    await act(async () => { await api!.enviar('/y', { png: 'z' }, 'assinatura'); });
    globalThis.fetch = vi.fn().mockResolvedValueOnce({ status: 201, json: async () => ({}) }).mockResolvedValueOnce({ status: 422, json: async () => ({ message: 'Já foi colhida.' }) }) as unknown as typeof fetch;
    await act(async () => { window.dispatchEvent(new Event('online')); });
    await waitFor(() => expect(itens).toHaveLength(0));
    expect(chamada(0)[1]).toBe('/x');
    expect((chamada(0)[2] as FormData).get('tipo')).toBe('foto_antes');
    expect(chamada(1)).toEqual(['POST', '/y', { png: 'z' }]);
    await waitFor(() => expect(container.textContent).toBe('|assinatura: Já foi colhida.'));
    expect(aoEnviar).toHaveBeenCalledTimes(1);
  });

  it.each([[419, true], [401, true], [500, false], [503, false], [429, false]])('UC-CVRUA-23 · erro %i não perde a foto: ela fica na fila e sobe quando der', async (status, venceu) => {
    const itens: Pendente[] = [];
    let n = 0;
    const deposito: Deposito = { ler: async () => [...itens], guardar: async (p) => { itens.push({ ...p, chave: ++n }); }, tirar: async (c) => { itens.splice(itens.findIndex((i) => i.chave === c), 1); } };
    let api: ReturnType<typeof useFila> | null = null;
    const aoEnviar = vi.fn();
    function T() { api = useFila(deposito, aoEnviar); return <AvisoDaFila esperando={api.esperando} recusa={api.recusa} sessaoVenceu={api.sessaoVenceu} onMandar={() => void api!.esvaziar()} />; }
    const falha = () => { globalThis.fetch = vi.fn().mockResolvedValue({ status, json: async () => ({ message: 'x' }) }) as unknown as typeof fetch; };
    falha();
    render(<T />);
    let r: string | null = null;
    await act(async () => { r = await api!.enviar('/x', [['arquivo', new File(['x'], 'a.jpg')]], 'foto depois'); });
    expect([r, itens.length]).toEqual(['guardado', 1]); // no primeiro envio
    await act(async () => { window.dispatchEvent(new Event('online')); });
    expect(itens).toHaveLength(1); // e na nova tentativa que também falhou
    expect(screen.queryByRole('alert')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Entrar de novo' }) !== null).toBe(venceu);
    globalThis.fetch = vi.fn().mockResolvedValue({ status: 201, json: async () => ({}) }) as unknown as typeof fetch;
    if (venceu) await act(async () => { window.dispatchEvent(new Event('online')); });
    else await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Mandar agora' })); });
    await waitFor(() => expect(itens).toHaveLength(0));
    expect(screen.queryByText(/Falta mandar/)).toBeNull();
  });

  it('UC-CVRUA-20 · saída esquecida pede a hora; UC-CVRUA-19 · baixa por engano volta ao estoque', async () => {
    responde(200, {});
    const material = (dados: Record<string, unknown>, id: number) => ({ id, tipo: 'material', descricao: 'Silicone', responsavel: null, acerto: null, custo: null, resolvida: false, quando: '2026-10-20T09:00:00-03:00', dados, fotos: [] });
    render(<NoLocal id={5} campo={{ ...campo, chegada_em: '2026-10-20T08:00:00-03:00', pede_risco: false, ocorrencias: [material({ quantidade: 2 }, 31), material({ quantidade: 1, desfeito_em: '2026-10-20T10:00:00-03:00' }, 32)] }} pode />);
    fireEvent.change(screen.getByLabelText('Saiu em'), { target: { value: '2026-10-20T11:30' } });
    fireEvent.click(screen.getByRole('button', { name: 'Registrar saída' }));
    await waitFor(() => expect(chamada()).toEqual(['POST', '/comunicacao-visual/api/instalacoes/5/sair', { quando: '2026-10-20 11:30' }]));
    expect(screen.getAllByRole('button', { name: 'Foi engano, devolver' })).toHaveLength(1);
    expect(screen.getByText('Desfeito, voltou ao estoque')).not.toBeNull();
    await waitFor(() => expect(screen.getByRole('button', { name: 'Foi engano, devolver' })).toHaveProperty('disabled', false));
    fireEvent.click(screen.getByRole('button', { name: 'Foi engano, devolver' }));
    await waitFor(() => expect((globalThis.fetch as unknown as { mock: { calls: [string][] } }).mock.calls.at(-1)![0]).toBe('/comunicacao-visual/api/instalacoes/5/material/31/desfazer'));
  });

  it('UC-CVRUA-15 · chegar, análise de risco assinada e serviço a mais com o link', async () => {
    responde(200, {});
    const { rerender } = render(<NoLocal id={5} campo={campo} pode />);
    expect(screen.getByRole('button', { name: 'Registrar chegada' })).toHaveProperty('disabled', true); // a análise vem antes
    fireEvent.click(screen.getByRole('button', { name: 'Fazer a análise de risco' }));
    expect(screen.getByRole('button', { name: 'Assinar análise' })).toHaveProperty('disabled', true);
    fireEvent.click(screen.getByText('Área embaixo isolada'));
    fireEvent.change(screen.getByLabelText('Responsável que conferiu'), { target: { value: 'Ana' } });
    fireEvent.click(screen.getByRole('button', { name: 'Assinar análise' }));
    await waitFor(() => expect(chamada()[2]).toEqual({ tipo: 'risco', descricao: 'Análise de risco do dia', dados: { itens: ['Área embaixo isolada'], assinado_por: 'Ana' } }));
    rerender(<NoLocal id={5} campo={{ ...campo, risco_hoje: true }} pode />);
    await waitFor(() => expect(screen.getByRole('button', { name: 'Registrar chegada' })).toHaveProperty('disabled', false));
    fireEvent.click(screen.getByRole('button', { name: 'Registrar chegada' }));
    await waitFor(() => expect(chamada(1)[1]).toBe('/comunicacao-visual/api/instalacoes/5/chegar'));
    responde(201, { link: 'https://x/extra-cv/abc' });
    fireEvent.click(await screen.findByRole('button', { name: 'Serviço a mais' }));
    fireEvent.change(screen.getByLabelText('O que o cliente pediu'), { target: { value: 'Trocar disjuntor' } });
    fireEvent.change(screen.getByLabelText('Valor'), { target: { value: '1.120,50' } });
    fireEvent.click(screen.getByRole('button', { name: 'Gerar link' }));
    expect(((await screen.findByLabelText('Link para o cliente aceitar')) as HTMLInputElement).value).toBe('https://x/extra-cv/abc');
    expect(chamada()[2]).toEqual({ descricao: 'Trocar disjuntor', valor: 1120.5 });
  });

  it('UC-CVRUA-16 · o dia mostra a ordem, o caminho e a que dura dias', () => {
    const i = (x: Partial<ItemDoDia>): ItemDoDia => ({ tipo: 'instalacao', id: 1, titulo: 'OS 1', inicio: '2026-10-20T09:00:00-03:00', fim: '2026-10-20T12:00:00-03:00', cliente: 'Cliente A', telefone: null, endereco: 'Rua A', pessoas: ['Ana'], veiculo: null, situacao: 'agendada', chegada: null, saida: null, href: '/x', ...x });
    render(<Dia dia="2026-10-20" rota="https://mapa/rota" coordena={false} soMeu treinamentos={null} pessoas={[]} itens={[i({ id: 2, inicio: '2026-10-19T13:00:00-03:00', fim: '2026-10-21T17:00:00-03:00', cliente: 'Cliente B' }), i({})]} />);
    const itens = screen.getAllByRole('listitem');
    expect(itens.map((l) => l.querySelector('a')?.textContent)).toEqual(['Cliente B', 'Cliente A']);
    expect(itens[0]!.textContent).toContain('até 21/10');
    expect(screen.getByRole('link', { name: /Caminho do dia/ }).getAttribute('href')).toBe('https://mapa/rota');
    expect(screen.queryByText(/Por instalador/)).toBeNull();
  });

  it('UC-CVRUA-17 · o cliente só responde com o nome, e respondido não há botão', () => {
    const extra = { empresa: 'Empresa Teste', os: 'OS-1', descricao: 'Trocar disjuntor', valor: 120, situacao: 'esperando' as const };
    const { unmount } = render(<ExtraPublico token="t" extra={extra} />);
    expect(screen.getByRole('button', { name: 'Aceitar o serviço' })).toHaveProperty('disabled', true);
    fireEvent.change(screen.getByLabelText('Seu nome'), { target: { value: 'Cliente T' } });
    fireEvent.click(screen.getByRole('button', { name: 'Não quero' }));
    expect([enviado, post.mock.calls[0]?.[0]]).toEqual([{ aceita: false, nome: 'Cliente T' }, '/extra-cv/t']);
    unmount();
    render(<ExtraPublico token="t" extra={{ ...extra, situacao: 'vencido' }} />);
    expect(screen.queryByRole('button')).toBeNull();
    expect(screen.getByText(/Este link venceu/)).not.toBeNull();
  });

  it('UC-CVAG-07 · instalação de vários dias aparece em cada dia dela', () => {
    const dias = ['2026-10-19', '2026-10-20', '2026-10-21', '2026-10-22'].map((iso) => ({ rotulo: 'D', iso }));
    render(<GradeSemana hoje="2026-10-20" dias={dias} equipe={[{ id: 1, nome: 'Ana' }]} instalacoes={[{ id: 8, os_id: 1, os_numero: '1', inicio: '2026-10-19T08:00:00-03:00', fim: '2026-10-21T17:00:00-03:00', equipe: [{ id: 1, nome: 'Ana' }], veiculo: null, status: 'agendada' }]} />);
    expect(dias.map((d) => document.querySelector(`[data-celula="1:${d.iso}"] [data-instalacao]`) !== null)).toEqual([true, true, true, false]);
  });

  it('número brasileiro', () => { expect(['4,5', '4.5', '1.120,50', '1.200', '0,75', '0.125', '1200,50'].map(medidaDigitada)).toEqual([4.5, 4.5, 1120.5, 1200, 0.75, 0.125, 1200.5]); });
});
