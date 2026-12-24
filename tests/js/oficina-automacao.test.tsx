<<<<<<< HEAD
// Automação e assistente com IA da oficina: UC-OGE-09, 11, 12, 13, UC-OSH-36, UC-OHP-01 e 02.
=======
// Automação e assistente com IA da oficina: UC-OGE-09, 11, 12, 13, 14, UC-OSH-36, UC-OHP-01 e 02.
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
// Nomes, placas e valores fictícios. Nenhuma chamada sai daqui.
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
<<<<<<< HEAD
}));
=======
  usePage: () => ({ props: { jana: { uso } } }),
}));
let uso: { respostas: number; franquia: number; parada: boolean } | null = { respostas: 1, franquia: 100, parada: false };
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7

import HorarioPublico from '@/Pages/OficinaAuto/HorarioPublico';
import AssistenteDaOs from '@/Pages/OficinaAuto/_components/automacao/AssistenteDaOs';
import Automacao from '@/Pages/OficinaAuto/_components/automacao/Automacao';
import RelatorioDaFrota from '@/Pages/OficinaAuto/_components/automacao/RelatorioDaFrota';
import { linkDoWhatsapp } from '@/Pages/OficinaAuto/_components/automacao/copiar';
<<<<<<< HEAD
import type { Contexto } from '@/Pages/OficinaAuto/_components/gestao/partes';
=======
import { Equipe, Frota, type Contexto } from '@/Pages/OficinaAuto/_components/gestao/partes';
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
import type { Recurso, RecursosDaOs } from '@/Pages/OficinaAuto/_components/recursos/tipos';
import type { DetalheOs } from '@/Pages/OficinaAuto/ServiceOrders/_components/detalhe/tipos';

let respostas: Record<string, unknown> = {};
let recusa: { status: number; json: unknown } | null = null;
const pedidos: Array<{ url: string; metodo: string; corpo: unknown }> = [];
beforeEach(() => {
<<<<<<< HEAD
=======
  uso = { respostas: 1, franquia: 100, parada: false };
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
  respostas = {}; recusa = null; pedidos.length = 0;
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  vi.stubGlobal('fetch', vi.fn(async (url: string, o?: { method?: string; body?: string | FormData }) => {
    pedidos.push({ url, metodo: o?.method ?? 'GET', corpo: typeof o?.body === 'string' ? JSON.parse(o.body) : (o?.body ?? null) });
    if (recusa) return { ok: false, status: recusa.status, json: async () => recusa?.json };
    const chave = Object.keys(respostas).find((k) => url.includes(k));
    return { ok: true, status: 200, json: async () => (chave ? respostas[chave] : { ok: true }) };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const contexto = (ligadas: Recurso[], abrir = vi.fn()): Contexto => ({ on: (r) => ligadas.includes(r), gerente: true, veValores: true, veUnidades: true, hoje: '2026-06-10', abrir, vez: 0 });
const vazias = { 'automacao/dia': { partes: [] }, 'automacao/mensagens': { mensagens: [] }, 'automacao/pedidos': { pedidos: [], link: 'https://x/pedir-horario/abc' }, 'fora-do-normal': { avisos: [] }, previsoes: { previsoes: [] }, repetidos: { carros: [], modelos: [] } };

describe('Aba Automação', () => {
  it('UC-OGE-09 · mostra o texto pronto, abre a conversa sem enviar e tira da lista o que foi resolvido', async () => {
    respostas = { ...vazias, 'automacao/mensagens': { mensagens: [
      { chave: 'pronto|7|2026-06-10', titulo: 'Pronto desde 10/06, sem aviso', os: 7, cliente: 'Cliente Teste', placa: 'TST1A23', celular: '(48) 90000-0000', texto: 'Olá, Cliente Teste! O veículo está pronto.' },
      { chave: 'recusado|2|1', titulo: 'Serviço recusado: Palheta', os: null, cliente: 'Outro', placa: 'TST4B56', celular: null, texto: 'Quer refazer o orçamento?' }] } };
    render(<Automacao c={contexto(['automacao'])} />);
    const zap = await screen.findByRole('link', { name: 'Abrir no WhatsApp' });
    expect(zap.getAttribute('href')).toBe('https://wa.me/5548900000000?text=Ol%C3%A1%2C%20Cliente%20Teste!%20O%20ve%C3%ADculo%20est%C3%A1%20pronto.');
    expect(screen.getByRole('button', { name: 'Copiar texto' })).toBeTruthy(); // sem celular, só copiar
    expect(pedidos.every((p) => p.metodo === 'GET')).toBe(true);
    fireEvent.click(screen.getAllByRole('button', { name: 'Já enviei' })[0]!);
    await waitFor(() => expect(pedidos.find((p) => p.metodo === 'POST')?.corpo).toEqual({ chave: 'pronto|7|2026-06-10', usada: true }));
  });

  it('UC-OGE-11 · aceitar um pedido oferece os horários livres, e placa sem cadastro pede o cadastro', async () => {
    const abrir = vi.fn();
    const base = { nome: 'Cliente Teste', celular: '48900000000', dia: '2026-06-12', periodo: 'manha', motivo: 'Freio' };
    respostas = { ...vazias, 'automacao/horarios': { horarios: [{ inicio: '2026-06-12T08:00', box: 'Box 1', mecanico_id: 5, mecanico: 'Ana' }, { inicio: '2026-06-12T08:00', box: 'Box 2', mecanico_id: 6, mecanico: 'Rui' }] },
      'automacao/pedidos': { pedidos: [{ ...base, id: 1, placa: 'TST1A23', vehicle_id: 3 }, { ...base, id: 2, placa: 'TST9Z99', vehicle_id: null }], link: 'https://x/p' } };
    render(<Automacao c={contexto(['automacao'], abrir)} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Marcar' }));
    await waitFor(() => expect(abrir).toHaveBeenCalled());
    const acao = abrir.mock.calls[0]![0];
    expect(acao.campos[0].opcoes[0].nome).toBe('12/06 às 08:00 · Ana · Box 1');
    expect(new Set(acao.campos[0].opcoes.map((x: { valor: string }) => x.valor)).size).toBe(3); // dois mecânicos na mesma hora são duas opções
    expect(acao.corpo({ livre: '1' })).toEqual({ inicio: '2026-06-12T08:00', box_label: 'Box 2', mecanico_id: 6 });
    expect(acao.corpo({ livre: 'outro', inicio: '2026-06-12T10:00' })).toEqual({ inicio: '2026-06-12T10:00' });
    expect(screen.getByRole('link', { name: 'Cadastrar' })).toBeTruthy();
  });

  it('UC-OGE-12 · a resposta diz como a pergunta foi entendida', async () => {
    respostas = { perguntar: { situacao: 'prontas', dias: 3, termo: null, ordens: [{ os: 7, placa: 'TST1A23', servico: 'Freio', desde: '2026-06-01' }] } };
    render(<Automacao c={contexto(['ia'])} />);
    fireEvent.change(screen.getByLabelText('Sua pergunta'), { target: { value: 'Quais estão prontos há 3 dias?' } });
    fireEvent.click(screen.getByRole('button', { name: 'Perguntar' }));
    expect(await screen.findByText('Procurei: Carros prontos, há 3 dias ou mais.')).toBeTruthy();
    expect(within(screen.getByRole('table')).getByText('TST1A23')).toBeTruthy();
    expect(pedidos.some((p) => p.url.includes('automacao/'))).toBe(false); // só a função ligada lê
  });
});

describe('Assistente da OS', () => {
  const os = { id: 7, number: 'OS-00007', status: 'aberta', items: [] } as unknown as DetalheOs;
  const d = (recursos: Recurso[]) => ({ recursos, ve_valores: true, fechada: false }) as unknown as RecursosDaOs;

  it('UC-OSH-36 · serviço sugerido só entra na OS com o clique', async () => {
    respostas = { 'assistente/servicos': { servicos: [{ id: 4, nome: 'Troca de pastilhas', total: 220, motivo: 'Barulho no freio' }], faltando: ['Retífica'] } };
    const mudou = vi.fn();
    render(<AssistenteDaOs os={os} d={d(['ia', 'orcamento'])} onMudou={mudou} />);
    fireEvent.click(screen.getByRole('button', { name: 'Sugerir serviços' }));
    expect(await screen.findByText('Barulho no freio')).toBeTruthy();
    expect(screen.getByText('Não está nos serviços prontos: Retífica.')).toBeTruthy();
    expect(mudou).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Lançar' }));
    expect(await screen.findByText('Feito')).toBeTruthy();
    expect(pedidos.at(-1)).toMatchObject({ url: '/oficina-auto/ordens-servico/7/servico', corpo: { servico_id: 4 } });
    expect(mudou).toHaveBeenCalledOnce();
  });

  it('UC-OSH-36 · texto aponta o número que não estava nos dados, e a recusa aparece escrita', async () => {
    respostas = { 'assistente/escrever': { texto: 'Fica em 350 reais.', conferir: ['350'] } };
    render(<AssistenteDaOs os={os} d={d(['ia'])} onMudou={vi.fn()} />);
    expect(screen.queryByRole('button', { name: 'Sugerir serviços' })).toBeNull(); // sem a função orçamento
    fireEvent.click(screen.getByRole('button', { name: 'Explicar ao cliente' }));
    fireEvent.click(screen.getByRole('button', { name: 'Escrever para o cliente' }));
    expect(await screen.findByText('Confira antes de usar: 350 não está nos dados da OS.')).toBeTruthy();
    recusa = { status: 422, json: { message: 'A IA não respondeu agora.' } };
    fireEvent.click(screen.getByRole('button', { name: 'Mais' }));
    fireEvent.click(screen.getByRole('button', { name: 'Causas possíveis' }));
    expect((await screen.findByRole('alert')).textContent).toBe('A IA não respondeu agora.');
    recusa = { status: 429, json: { message: 'A sua empresa chegou no limite de IA deste mês.', limite_ia: { parada: true } } };
    fireEvent.click(screen.getByRole('button', { name: 'Causas possíveis' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toBe('A sua empresa chegou no limite de IA deste mês.'));
  });

<<<<<<< HEAD
=======
  it('UC-OSH-36 · no limite, ou sem limite definido, a tela explica antes do clique', () => {
    uso = { respostas: 100, franquia: 100, parada: true };
    const { unmount } = render(<AssistenteDaOs os={os} d={d(['ia'])} onMudou={vi.fn()} />);
    expect(screen.getByText('O limite de IA deste mês acabou. Volta no dia 1º.')).toBeTruthy();
    expect(screen.queryAllByRole('button')).toEqual([]);
    unmount();
    uso = null;
    render(<AssistenteDaOs os={os} d={d(['ia'])} onMudou={vi.fn()} />);
    expect(screen.getByText(/ainda não tem limite de IA definido/)).toBeTruthy();
  });

>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
  it('UC-OSH-36 · a foto vai como arquivo e o item só entra na vistoria com o clique', async () => {
    respostas = { 'assistente/foto': { descricao: 'Correia trincada', severity: 'critico', servicos: [] } };
    render(<AssistenteDaOs os={os} d={d(['ia'])} onMudou={vi.fn()} />);
    fireEvent.change(screen.getByLabelText('Foto da peça'), { target: { files: [new File(['x'], 'p.jpg', { type: 'image/jpeg' })] } });
    expect(await screen.findByText('Correia trincada')).toBeTruthy();
    expect(pedidos[0]!.corpo).toBeInstanceOf(FormData);
    fireEvent.click(screen.getByRole('button', { name: 'Pôr na vistoria' }));
    await waitFor(() => expect(pedidos.at(-1)).toMatchObject({ url: '/oficina-auto/ordens-servico/7/dvi', corpo: { descricao: 'Correia trincada', severity: 'critico', categoria: 'outro' } }));
  });
});

<<<<<<< HEAD
=======
describe('Km e horas da frota', () => {
  it('UC-OGE-14 · cola a planilha no cliente escolhido; o endereço do rastreador é só do gerente', async () => {
    const abrir = vi.fn();
    respostas = { 'planos-vencidos': { vencidos: [] } };
    const c = { ...contexto(['frota'], abrir), veValores: false };
    const { unmount } = render(<Frota c={{ ...c, gerente: false }} />);
    expect(screen.queryByRole('button', { name: 'Ligar rastreador' })).toBeNull();
    unmount();
    render(<Frota c={c} />);
    fireEvent.click(screen.getByRole('button', { name: 'Trazer km da frota' }));
    fireEvent.click(screen.getByRole('button', { name: 'Ligar rastreador' }));
    const [km, rastreador] = abrir.mock.calls.map((x) => x[0]);
    const v = { cliente: { id: 9, nome: 'Frota Teste' }, planilha: 'TST1A23;;84.200' };
    expect([km.urlDe(v), km.corpo(v)]).toEqual(['frotas/9/leituras', { planilha: 'TST1A23;;84.200' }]);
    expect(rastreador.urlDe(v)).toBe('frotas/9/link-de-leituras');
  });

  it('o turno igual em vários dias vira uma linha', async () => {
    const t = (dia_semana: number, fim = '18:00') => ({ dia_semana, inicio: '08:00', fim });
    respostas = { lotacao: { boxes: [], mecanicos: [] }, escalas: { escalas: [{ user_id: 1, nome: 'Ana', dias: [1, 2, 3, 4, 5].map((x) => t(x)).concat(t(6, '12:00')) }] } };
    render(<Equipe c={contexto(['equipe'])} />);
    expect(await screen.findByText('Seg a Sex 08:00 às 18:00, Sáb 08:00 às 12:00')).toBeTruthy();
  });
});

>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
describe('Resumo da frota e pedido de horário', () => {
  it('UC-OGE-13 · escreve o mês escolhido e deixa editar', async () => {
    respostas = { relatorio: { texto: 'O TST1A23 gastou mais.', conferir: [] } };
    render(<RelatorioDaFrota contato={3} cliente="Frota Teste" hoje="2026-06-10" />);
    fireEvent.click(screen.getByRole('button', { name: 'Resumo do mês' }));
    fireEvent.click(screen.getByRole('button', { name: 'Escrever resumo' }));
    expect(((await screen.findByLabelText('Resumo do mês')) as HTMLTextAreaElement).value).toBe('O TST1A23 gastou mais.');
    expect(pedidos[0]).toMatchObject({ url: '/oficina-auto/frotas/3/relatorio', corpo: { mes: '2026-06' } });
  });

  it('UC-OHP-01 · envia o pedido e diz que falta a confirmação', async () => {
    render(<HorarioPublico pedido={{ oficina: 'Oficina Exemplo', de: '2026-06-10', ate: '2026-08-09' }} />);
    for (const [rotulo, value] of [['Seu nome', 'Cliente Teste'], ['Celular', '48900000000'], ['Placa', 'TST1A23'], ['Melhor dia', '2026-06-12'], ['O que o carro precisa', 'Freio']] as const) fireEvent.change(screen.getByLabelText(rotulo), { target: { value } });
    fireEvent.click(screen.getByRole('radio', { name: 'Tarde' }));
    fireEvent.click(screen.getByRole('button', { name: 'Pedir horário' }));
    expect(await screen.findByText('Oficina Exemplo vai falar com você para confirmar o horário.')).toBeTruthy();
    expect(pedidos[0]!.corpo).toEqual({ nome: 'Cliente Teste', celular: '48900000000', placa: 'TST1A23', dia: '2026-06-12', periodo: 'tarde', motivo: 'Freio' });
  });

  it('UC-OHP-02 · link que não vale mostra só isso', () => {
    render(<HorarioPublico pedido={null} />);
    expect(screen.getByText('Este link não vale mais')).toBeTruthy();
    expect(screen.queryByRole('button')).toBeNull();
  });

  it('celular incompleto não vira link', () => {
    expect(linkDoWhatsapp('9000', 'x')).toBeNull();
    expect(linkDoWhatsapp('+55 48 90000-0000', 'x')).toBe('https://wa.me/5548900000000?text=x');
  });
});
