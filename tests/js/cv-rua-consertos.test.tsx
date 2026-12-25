// @covers-us US-COMVIS-062
// @covers-us US-COMVIS-064
// @covers-us US-COMVIS-065
// @covers-us US-COMVIS-069
// @covers-us US-COMVIS-073
// @covers-us US-COMVIS-075
// @covers-us US-COMVIS-076
/**
 * O que o percurso de 24/12 travou ou confundiu no trabalho de rua. A regra é da API (VisitaTecnica, EquipeDeRua,
 * Manutencao, RedeDeLojas e PontosETerceirizados ContratoTest); aqui, o que a TELA mostra e manda.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null, Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>, Link: ({ children, href, ...x }: { children: React.ReactNode; href: string }) => <a href={href} {...x}>{children}</a>,
  router: { reload: vi.fn(), visit: vi.fn(), get: vi.fn() }, usePage: () => ({ props: { errors: {} }, url: '/' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ title, subtitle }: { title: string; subtitle?: string }) => <header><h1>{title}</h1><p>{subtitle}</p></header> }));

import { FormAgendar } from '@/Pages/ComunicacaoVisual/Agenda';
import Campanha, { NovaLoja, RespostaDasLojas, type DadosDaCampanha } from '@/Pages/ComunicacaoVisual/Campanha';
import { AbrirChamado, Contratos, LinhaChamado, type Chamado, type Contrato } from '@/Pages/ComunicacaoVisual/Manutencao';
import { UmLocal, type Ponto } from '@/Pages/ComunicacaoVisual/Pontos';
import { UmTerceirizado, type Terceirizado } from '@/Pages/ComunicacaoVisual/Terceirizados';
import Visita, { type PropsVisita } from '@/Pages/ComunicacaoVisual/Visita';
import { Marcar } from '@/Pages/ComunicacaoVisual/Visitas';
import { Pendencias, type Mudancas } from '@/Pages/ComunicacaoVisual/_components/MudancasDaOs';
import { NoLocal, type CampoProps } from '@/Pages/ComunicacaoVisual/_components/NoLocal';

const API = '/comunicacao-visual/api';
const responde = (corpo: unknown, status = 200) => vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } })));
const chamadas = () => (fetch as unknown as { mock: { calls: [string, RequestInit][] } }).mock.calls.map(([url, i]) => [i.method, url, typeof i.body === 'string' ? JSON.parse(i.body) : i.body]);
const clicar = (nome: string | RegExp) => fireEvent.click(screen.getByRole('button', { name: nome }));
const escrever = (rotulo: string, valor: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value: valor } });
const escolher = async (rotulo: string, opcao: string | RegExp) => { fireEvent.keyDown(screen.getByLabelText(rotulo), { key: 'Enter' }); fireEvent.click(await screen.findByRole('option', { name: opcao })); };

beforeEach(() => {
  responde({});
  Element.prototype.scrollIntoView = vi.fn();
  Element.prototype.hasPointerCapture = vi.fn(() => false);
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.useRealTimers(); });
const emHoje = (d: Date) => vi.useFakeTimers({ toFake: ['Date'], now: d });

describe('Visita técnica', () => {
  const V: PropsVisita = {
    visita: { id: 7, tipo: 'fachada', tipo_nome: 'Fachada', status: 'agendada', inicio: '2026-10-21T09:00:00-03:00', fim: '2026-10-21T10:00:00-03:00', endereco: 'Rua A, 10', contato: null, telefone: null, tecnico: 'Ana', relatorio: null, cliente: 'Cliente T', taxa: null },
    perguntas: [{ chave: 'superficie', pergunta: 'Superfície', opcoes: ['alvenaria', 'metal'] }, { chave: 'energia_no_ponto', pergunta: 'Tem ponto de energia no lugar?', opcoes: 'sim_nao' }, { chave: 'acesso', pergunta: 'Como a equipe chega', opcoes: 'texto' }],
    respostas: {}, medidas: [], fotos: [], historico: [], materiais: [], pecas: [], orcamento: null, podeOrcar: true, podeCoordenar: true, formasDaTaxa: { pix: 'Pix', dinheiro: 'Dinheiro' },
  };
  const medida = (id: number, x = {}) => ({ id, descricao: `Peça ${id}`, largura_m: 3.5, altura_m: 1.2, quantidade: 1, observacoes: null, material_id: null, orcamento_item_id: null, substituida_por: null, quem: 'Ana', quando: '2026-10-21T09:10:00-03:00', ...x });

  it.each([['a semana de hoje', '2026-12-21', '2026-12-24'], ['uma semana à frente', '2026-12-28', '2026-12-28']])('UC-CVVIS-25 · com %s aberta, marcar começa num dia que a API aceita', (_c, semana, esperado) => {
    emHoje(new Date(2026, 11, 24, 20, 0));
    render(<Marcar semana={semana} tipos={{ fachada: 'Fachada' }} tecnicos={[]} clientes={[]} orcamentos={[]} />);
    expect([(screen.getByLabelText('Dia') as HTMLInputElement).value, (screen.getByLabelText('Dia') as HTMLInputElement).min]).toEqual([esperado, '2026-12-24']);
  });

  it('UC-CVVIS-24 · salvar respostas confirma; concluída, quem orça ainda lê o que foi visto', async () => {
    const { unmount } = render(<Visita {...V} />);
    expect(screen.getByRole('button', { name: 'Medir uma peça' })).toBeTruthy(); // nada medido ainda: não é "outra"
    expect(screen.getByRole('link', { name: 'Todas as visitas' }).getAttribute('href')).toBe('/comunicacao-visual/visitas?dia=2026-10-21');
    escrever('Como a equipe chega', 'Andaime');
    clicar('Salvar respostas');
    await screen.findByText('Respostas salvas.');
    escrever('Como a equipe chega', 'Escada');
    expect(screen.queryByText('Respostas salvas.')).toBeNull();
    unmount();
    render(<Visita {...V} visita={{ ...V.visita, status: 'feita' }} respostas={{ superficie: 'alvenaria', energia_no_ponto: false, acesso: 'Andaime' }} />);
    const lista = screen.getByText('O que foi visto no local').closest('[data-contract="respostas"]')!;
    expect([...lista.querySelectorAll('dd')].map((d) => d.textContent)).toEqual(['alvenaria', 'Não', 'Andaime']);
  });

  it('UC-CVVIS-21 · retirar a medida pede o motivo, e a retirada sai da lista e fica no histórico', async () => {
    render(<Visita {...V} medidas={[medida(1), medida(2, { retirada: { motivo: 'Lançada duas vezes', quem: 'Beto', em: '2026-10-21T09:30:00-03:00' } })]} />);
    expect(screen.getByText(/Retirada: Peça 2, 3,5 × 1,2 m, por Beto, 21\/10 09:30: Lançada duas vezes/)).toBeTruthy();
    clicar('Retirar a medida Peça 1');
    expect(screen.getByRole('button', { name: 'Retirar medida' })).toHaveProperty('disabled', true);
    escrever('Por que sai', 'Era de outra loja');
    clicar('Retirar medida');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/visitas/7/medidas/1/retirar`, { motivo: 'Era de outra loja' }]));
  });

  it('UC-CVVIS-23 · UC-CVVIS-26 · a taxa diz que está a receber, pergunta como veio, avisa que já entra no Financeiro e o engano se desfaz', async () => {
    render(<Visita {...V} visita={{ ...V.visita, status: 'ausente', taxa: { valor: 80, paga: false, abatida: false } }} />);
    expect(screen.getByText(/Taxa da visita: R\$\s80,00, a receber/)).toBeTruthy();
    expect(screen.getByText('Marcar nova data')).toBeTruthy(); // o formulário da ausente tem cartão e título
    clicar('Já recebi a taxa');
    expect(screen.getByText(/já entra no Financeiro de hoje: não lance de novo/)).toBeTruthy();
    clicar('Pix');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/visitas/7/taxa-paga`, { forma: 'pix' }]));
    cleanup();
    render(<Visita {...V} visita={{ ...V.visita, taxa: { valor: 80, paga: true, abatida: true } }} />);
    expect(screen.queryByRole('button', { name: 'Foi engano' })).toBeNull(); // já abatida no orçamento
    cleanup();
    render(<Visita {...V} visita={{ ...V.visita, taxa: { valor: 80, paga: true, abatida: false } }} />);
    clicar('Foi engano');
    clicar('Desfazer');
    await waitFor(() => expect(chamadas().at(-1)).toEqual(['POST', `${API}/visitas/7/taxa-desfazer`, {}]));
  });

  it('UC-CVVIS-27 · visita cancelada: a taxa recebida se devolve por aqui, e a que não foi paga não se cobra', async () => {
    render(<Visita {...V} visita={{ ...V.visita, status: 'cancelada', taxa: { valor: 80, paga: true, abatida: false } }} />);
    clicar('Devolvi a taxa');
    expect(screen.getByText(/Só registra o que você já devolveu/)).toBeTruthy();
    clicar('Registrar devolução');
    await waitFor(() => expect(chamadas().at(-1)).toEqual(['POST', `${API}/visitas/7/taxa-desfazer`, {}]));
    cleanup();
    render(<Visita {...V} visita={{ ...V.visita, status: 'cancelada', taxa: { valor: 80, paga: false, abatida: false } }} />);
    expect(screen.getByText(/80,00, não cobrada/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Já recebi a taxa' })).toBeNull();
  });

  it('UC-CVMAN-15 · a ida de manutenção mostra o pedido, não pede medida e só conclui contando o que foi feito', async () => {
    render(<Visita {...V} visita={{ ...V.visita, tipo: 'manutencao', tipo_nome: 'Manutenção' }} perguntas={[]} chamado={{ id: 3, descricao: 'Metade apagada', servico: null, quem: 'Zeladora', prazo_em: '2026-10-22T18:00:00-03:00' }} />);
    expect(screen.getByText('Metade apagada')).toBeTruthy();
    expect(screen.queryByText('Medidas')).toBeNull();
    expect(screen.getByRole('button', { name: 'Concluir a ida' })).toHaveProperty('disabled', true);
    escrever('O que foi feito', 'Trocou a fonte');
    clicar('Concluir a ida');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/visitas/7/concluir`, { relatorio: 'Trocou a fonte' }]));
  });
});

describe('No local da instalação', () => {
  const campo: CampoProps = { equipe_de_rua: true, extras_no_local: true, ida: 'instalacao', chegada_em: null, saida_em: null, minutos_no_local: 0, pede_risco: false, ocorrencias: [], extras: [] };

  it('UC-CVRUA-25 · o instalador vê o que falta, marca ali mesmo e a chegada libera; conferido mostra quem e quando', async () => {
    const p = (id: number, x = {}) => ({ id, tipo: 'seguranca', descricao: `Item ${id}`, resolvida: false, por: null, em: null, ...x });
    const { rerender } = render(<NoLocal id={5} campo={{ ...campo, pendencias: [p(1), p(2, { tipo: 'carga', resolvida: true, por: 'Ana', em: '2026-10-20T08:15:00-03:00' })] }} pode />);
    expect(screen.getByText('Confira antes de começar (falta 1)')).toBeTruthy();
    expect(screen.getByText('Ana, 20/10 às 08:15')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Registrar chegada' })).toHaveProperty('disabled', true);
    fireEvent.click(screen.getByLabelText('Item 1'));
    await waitFor(() => expect(chamadas()[0]).toEqual(['PUT', `${API}/instalacoes/5/pendencias/1`, { resolvida: true }]));
    rerender(<NoLocal id={5} campo={{ ...campo, pendencias: [p(1, { resolvida: true })] }} pode />);
    await waitFor(() => expect(screen.getByRole('button', { name: 'Registrar chegada' })).toHaveProperty('disabled', false));
  });

  it('UC-CVRUA-27 · o link do serviço a mais tem Copiar e WhatsApp, e o perdido se gera de novo ou se cancela', async () => {
    const extra = (id: number, situacao: string) => ({ id, descricao: `Serviço ${id}`, valor: 120.5, situacao, decidido_por: null });
    responde({ link: 'https://x/extra-cv/novo' });
    render(<NoLocal id={5} campo={{ ...campo, extras: [extra(1, 'vencido'), extra(2, 'aceito'), extra(3, 'cancelado')] }} pode telefone="48 90000-0000" />);
    expect(screen.getAllByRole('button', { name: 'Gerar o link de novo' })).toHaveLength(1); // só no que espera resposta
    clicar('Gerar o link de novo');
    expect(((await screen.findByLabelText('Link para o cliente aceitar')) as HTMLInputElement).value).toBe('https://x/extra-cv/novo');
    expect(screen.getByText(/O link anterior não abre mais/)).toBeTruthy();
    const zap = screen.getByRole('link', { name: 'Mandar no WhatsApp' }).getAttribute('href')!;
    expect([zap.startsWith('https://wa.me/5548900000000?text='), decodeURIComponent(zap).endsWith('https://x/extra-cv/novo')]).toEqual([true, true]);
    expect(screen.getByRole('button', { name: 'Copiar' })).toBeTruthy();
    clicar('Cancelar o pedido');
    await waitFor(() => expect(chamadas().map((c) => c[1])).toEqual([`${API}/extras/1/link`, `${API}/extras/1/cancelar`]));
    await waitFor(() => expect(screen.queryByLabelText('Link para o cliente aceitar')).toBeNull());
  });

  it('UC-CVRUA-28 · busca sem resultado avisa, e o dano se acerta na própria tela, mesmo com a obra concluída', async () => {
    const dano = { id: 9, tipo: 'dano', descricao: 'Vidro trincado', responsavel: 'grafica', acerto: null, custo: 35.9, resolvida: false, quando: '2026-10-20T09:00:00-03:00', dados: null, fotos: [] };
    responde({ data: [] });
    const { rerender } = render(<NoLocal id={5} campo={campo} pode />);
    clicar('Material gasto');
    fireEvent.change(screen.getByLabelText('Procurar material'), { target: { value: 'parafuzo' } });
    clicar('Procurar');
    await screen.findByText(/Não achei “parafuzo” no estoque/);
    rerender(<NoLocal id={5} campo={{ ...campo, ocorrencias: [dano], pode_acertar: true }} pode={false} />);
    clicar('Marcar como acertado');
    escrever('O que foi combinado', 'Trocamos o vidro');
    clicar('Dano acertado');
    await waitFor(() => expect(chamadas().at(-1)).toEqual(['POST', `${API}/ocorrencias/9/acerto`, { acerto: 'Trocamos o vidro' }]));
    rerender(<NoLocal id={5} campo={{ ...campo, ocorrencias: [dano] }} pode />);
    expect(screen.queryByRole('button', { name: 'Marcar como acertado' })).toBeNull(); // quem é só da rua não acerta
  });
});

describe('Material gasto no local', () => {
  const campo: CampoProps = { equipe_de_rua: true, extras_no_local: false, ida: 'instalacao', chegada_em: null, saida_em: null, minutos_no_local: 0, pede_risco: false, ocorrencias: [], extras: [] };
  const achado = (x = {}) => ({ data: [{ id: 30, nome: 'Lona', unidade: 'm²', local: 2, locais: [{ id: 2, nome: 'Fábrica', saldo: 90 }, { id: 1, nome: 'Loja', saldo: 0 }], ...x }] });
  const procurar = async () => { clicar('Material gasto'); clicar('Procurar'); await screen.findByLabelText('Material'); await escolher('Material', 'Lona'); };

  it('UC-CVRUA-31 · com mais de uma unidade a tela pergunta de onde saiu, já com a sugerida, e diz a medida', async () => {
    responde(achado());
    render(<NoLocal id={5} campo={campo} pode />);
    await procurar();
    expect(chamadas()[0]![1]).toBe(`${API}/equipe-de-rua/materiais?q=&instalacao=5`);
    expect(screen.getByLabelText('De onde saiu').textContent).toContain('Fábrica: 90 m²');
    escrever('Quanto gastou (m²)', '0,5');
    clicar('Dar baixa');
    await waitFor(() => expect(chamadas().at(-1)).toEqual(['POST', `${API}/instalacoes/5/material`, { variation_id: 30, quantidade: 0.5, location_id: 2 }]));
  });

  it('UC-CVRUA-34 · a baixa gravada diz a quantidade com vírgula, a medida e a unidade de onde saiu', () => {
    const baixa = (dados: object) => ({ id: 4, tipo: 'material', descricao: 'Lona Front', responsavel: null, acerto: null, custo: 5, resolvida: true, quando: '2026-12-25T12:34:00-03:00', dados, fotos: [] });
    const { rerender, container } = render(<NoLocal id={5} campo={{ ...campo, ocorrencias: [baixa({ quantidade: 0.5, unidade: 'm²', local: 'Matriz T' })] } as CampoProps} pode />);
    expect(container.textContent).toContain('0,5 m² · saiu de Matriz T');
    rerender(<NoLocal id={5} campo={{ ...campo, ocorrencias: [baixa({ quantidade: 0.5 })] } as CampoProps} pode />); // baixa de antes, sem a unidade guardada
    expect(container.textContent).toContain('· 0,5');
    expect(container.textContent).not.toContain('saiu de');
  });

  it('UC-CVRUA-31 · com uma unidade só, não pergunta', async () => {
    responde(achado({ local: 1, locais: [{ id: 1, nome: 'Loja', saldo: 4 }] }));
    render(<NoLocal id={5} campo={campo} pode />);
    await procurar();
    expect(screen.queryByLabelText('De onde saiu')).toBeNull();
  });
});

describe('Antes de instalar, na OS', () => {
  it('UC-CVRUA-26 · licença vencida aparece como vencida, renova na linha e pode sair, com o aviso do que fica', async () => {
    emHoje(new Date(2026, 11, 24, 9, 0));
    const enviar = vi.fn(async () => ({}));
    const m = { pendencias: [{ id: 1, tipo: 'documento', descricao: 'Licença', validade: '2026-12-20', resolvida: true, numero: 'L-1', responsavel: null, horario: null, hora_de: null, hora_ate: null, resolvida_por: 'Ana', resolvida_em: '2026-12-10' }] } as unknown as Mudancas;
    render(<Pendencias osId={4} m={m} podeMudar ocupado={false} agir={(f) => void f()} enviar={enviar} />);
    expect(screen.getByText('Venceu em 20/12/2026')).toBeTruthy();
    expect(screen.getByText('conferido por Ana em 10/12/2026')).toBeTruthy();
    expect(screen.getByText(/não deixam a equipe registrar a chegada nem concluir/)).toBeTruthy();
    clicar('Renovar');
    escrever('Vale até', '2027-12-20');
    clicar('Salvar o documento');
    await waitFor(() => expect(enviar).toHaveBeenCalledWith(`${API}/pendencias/1`, { resolvida: true, validade: '2027-12-20', numero: 'L-1', responsavel: '', hora_de: '', hora_ate: '' }, 'PUT'));
    await screen.findByRole('button', { name: 'Tirar Licença' }); // a linha só fecha a edição depois que a resposta chega
    clicar('Tirar Licença');
    expect(screen.getByText(/ficam em "O que mudou"/)).toBeTruthy();
    clicar('Tirar da lista');
    await waitFor(() => expect(enviar).toHaveBeenLastCalledWith(`${API}/pendencias/1`, {}, 'DELETE'));
    await escolher('Tipo de pendência', 'Documento');
    for (const r of ['Vale até', 'Número', 'Responsável técnico', 'Só permite trabalhar das', 'até as']) expect(screen.getByText(r).tagName).toBe('LABEL'); // rótulo à vista, não só no leitor de tela
  });
});

describe('Agenda', () => {
  const form = (dia: string) => render(<FormAgendar equipe={[{ id: 7, nome: 'Alfa' }]} os={[{ id: 41, numero: 'OS-41', etapa: 'instalacao', cliente: 'Padaria Exemplo' }]} diaPadrao={dia} osInicial="41" />);

  it('UC-CVAG-11 · hoje começa na próxima hora, hora passada avisa sem impedir, e a OS diz de quem é', () => {
    emHoje(new Date(2026, 11, 24, 20, 10));
    form('2026-12-24');
    expect([(screen.getByLabelText('Início') as HTMLInputElement).value, (screen.getByLabelText('Fim') as HTMLInputElement).value]).toEqual(['21:00', '23:00']);
    expect(document.querySelector('[data-contract="hora-passada"]')).toBeNull();
    escrever('Início', '08:00');
    expect(screen.getByText(/Este horário de hoje já passou/)).toBeTruthy();
    expect(screen.getByLabelText('OS').textContent).toContain('OS-41 · Padaria Exemplo');
    cleanup();
    form('2026-12-28');
    expect((screen.getByLabelText('Início') as HTMLInputElement).value).toBe('08:00');
  });

  it('UC-CVRUA-29 · a recusa por treinamento leva ao cadastro', async () => {
    responde({ message: 'O treinamento de trabalho em altura (NR-35) de Alfa venceu em 20/12/2026. Cadastre em Dia da equipe, no cartão Treinamentos.' }, 422);
    form('2027-01-04');
    fireEvent.click(screen.getByLabelText('Alfa'));
    clicar('Agendar');
    expect((await screen.findByRole('link', { name: 'Abrir o cadastro de treinamentos' })).getAttribute('href')).toBe('/comunicacao-visual/dia#treinamentos');
  });

  it('UC-CVAG-12 · a recusa e o "agendada" aparecem logo acima do botão, não no alto do cartão', async () => {
    const antesDoBotao = () => screen.getByRole('button', { name: 'Agendar' }).previousElementSibling?.textContent;
    responde({ message: 'Horário ocupado: Alfa já está na instalação #2.' }, 422);
    form('2027-01-04');
    fireEvent.click(screen.getByLabelText('Alfa'));
    clicar('Agendar');
    await waitFor(() => expect(antesDoBotao()).toContain('Alfa já está na instalação #2.'));
    responde({ id: 9 }, 201);
    clicar('Agendar');
    await waitFor(() => expect(antesDoBotao()).toBe('Instalação agendada para 04/01, das 08:00 às 10:00.'));
  });

  it('UC-CVRUA-33 · marcar altura marca a análise de risco, e ela não se desmarca', async () => {
    responde({ id: 9 }, 201);
    render(<FormAgendar equipe={[{ id: 7, nome: 'Alfa' }]} os={[{ id: 41, numero: 'OS-41', etapa: 'instalacao', cliente: null }]} diaPadrao="2027-01-04" osInicial="41" comExigencias />);
    const risco = () => screen.getByLabelText('Análise de risco no dia');
    expect(risco().getAttribute('aria-checked')).toBe('false');
    fireEvent.click(screen.getByLabelText('Treinamento de altura'));
    expect([risco().getAttribute('aria-checked'), (risco() as HTMLButtonElement).disabled]).toEqual(['true', true]);
    fireEvent.click(screen.getByLabelText('Alfa'));
    clicar('Agendar');
    await waitFor(() => expect(chamadas().at(-1)![2]).toMatchObject({ exige: ['altura', 'risco'] }));
  });
});

describe('Manutenção', () => {
  const C: Chamado = { id: 3, cliente: 'Cliente T', os_id: null, os: null, ponto: null, contrato: null, origem: 'contrato', descricao: 'Visita do contrato', servico: null, parte: null, em_garantia: false, quem: null, telefone: null, situacao: 'aberto', prazo_em: '2026-12-25T20:23:00-03:00', estourou: false,
    volta_em: null, volta: null, instalacao_id: null, orcamento_id: null, solucao: null, aberto_em: null, resolvido_em: null };
  const linha = (x: Partial<Chamado> = {}) => render(<ul><LinhaChamado c={{ ...C, ...x }} equipe={[{ id: 7, nome: 'Alfa' }, { id: 8, nome: 'Beta' }]} pode veValor /></ul>);

  it('UC-CVMAN-15 · cliente sem OS tem "Marcar a ida", com uma pessoa, e avisa quando passa do prazo', async () => {
    linha();
    clicar('Marcar a ida');
    escrever('Dia', '2026-12-25');
    expect(screen.queryByText(/Passa do prazo/)).toBeNull(); // 25/12 às 10:00 ainda cabe
    escrever('Dia', '2026-12-28');
    expect(screen.getByText(/Passa do prazo combinado, que é até 25\/12 às 20:23/)).toBeTruthy();
    await escolher('Quem vai', 'Beta');
    clicar('Marcar');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/chamados/3/agendar`, { inicio: '2026-12-28 09:00', fim: '2026-12-28 10:00', equipe: [8] }]));
    cleanup();
    linha({ visita_id: 12, volta: 'agendada', volta_em: '2026-12-28T09:00:00-03:00' });
    expect(screen.getByRole('link', { name: 'Abrir a ida' }).getAttribute('href')).toBe('/comunicacao-visual/visitas/12');
    expect(screen.queryByRole('button', { name: 'Marcar a ida' })).toBeNull();
    cleanup();
    linha({ visita_id: 12, volta: 'cancelada', volta_em: '2026-12-28T09:00:00-03:00' });
    expect(screen.getByRole('button', { name: 'Marcar a ida' })).toBeTruthy();
  });

  it('UC-CVMAN-19 · o chamado diz que a OS foi entregue e oferece fechar com o texto pronto', async () => {
    linha({ orcamento_id: 9, os_do_servico: { id: 70, numero: 'OS-2026-00007', entregue: true, cancelada: false } });
    expect(screen.getByRole('link', { name: 'OS-2026-00007' }).getAttribute('href')).toBe('/comunicacao-visual/ordens/70');
    clicar('Fechar o chamado');
    clicar('Está resolvido');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/chamados/3/fechar`, { solucao: 'Feito na OS-2026-00007' }]));
  });

  it('UC-CVMAN-18 · o serviço vem da lista do contrato do cliente da OS; sem garantia cadastrada, a tela explica', async () => {
    render(<AbrirChamado partes={[]} clientes={[{ id: 5, nome: 'Cliente T' }]} ordens={[{ id: 70, nome: 'OS-7 · Cliente T', contato_id: 5 }]} servicos={{ 5: ['Troca de fonte', 'Limpeza'] }} />);
    expect(document.querySelector('[data-contract="sem-garantia"]')?.textContent).toContain('nenhum chamado sai como garantia');
    expect(screen.queryByLabelText('Serviço do contrato')).toBeNull(); // sem cliente, não há lista
    await escolher('OS entregue', 'OS-7 · Cliente T');
    await escolher('Serviço do contrato', 'Troca de fonte');
    escrever('O que aconteceu', 'Apagou');
    clicar('Abrir');
    await waitFor(() => expect(chamadas()[0]![2]).toMatchObject({ os_id: 70, servico: 'Troca de fonte', descricao: 'Apagou' }));
  });

  it('UC-CVMAN-18 · [V0] o contrato mostra quanto cobra por mês, separado dos serviços com preço', () => {
    const contrato = { id: 1, contato_id: 5, cliente: 'Cliente T', nome: 'Mensal', inicio: '2026-12-01', fim: null, a_cada_meses: 1, proxima_visita: '2027-01-01', prazo_horas: 24, ativo: true, chamados: 1, estourados: 0, medicoes: [], por_mes: '1200.50',
      precos: [{ servico: 'Mensalidade', valor: '1200.50', vale_de: null, vale_ate: null, mensal: true }, { servico: 'Troca de fonte', valor: '150.50', vale_de: null, vale_ate: null }] } as Contrato;
    render(<Contratos contratos={[contrato]} clientes={[]} />);
    expect(screen.getByText(/próxima visita 01\/01\/2027 · atende em 24 h · R\$\s1\.200,50 por mês · 1 serviço com preço/)).toBeTruthy();
  });
});

describe('Rede de lojas', () => {
  const c = (x: Partial<DadosDaCampanha> = {}): DadosDaCampanha => ({ id: 7, nome: 'Verão', cliente: 'Rede T', prazo: null, arte_versao: 1, piloto_id: null, piloto_aprovado_por: null, modelos: {}, resumo: {}, previsao: { termina: null, por_dia: 0, atrasa: false }, lojas: [], ...x });
  const materiais = [{ id: 1, nome: 'Lona' }];
  const abrir = (x: Partial<DadosDaCampanha> = {}) => render(<Campanha campanha={c(x)} podeMudar podeOrcar campos={{ loja: 'Loja' }} tipos={{}} materiais={materiais} equipe={[]} />);

  it('UC-CVRED-18 · cadastra a loja sem planilha: itens próprios pedem medida, e com modelo basta o nome', async () => {
    const { unmount } = render(<NovaLoja c={c()} materiais={materiais} fechar={() => {}} />);
    escrever('Nome da loja', 'Loja Centro');
    escrever('Item', 'Testeira');
    await escolher('Material', 'Lona');
    expect(screen.getByRole('button', { name: 'Salvar a loja' })).toHaveProperty('disabled', true); // faltam as medidas
    escrever('Largura (m)', '3,5');
    escrever('Altura (m)', '1.2');
    clicar('Salvar a loja');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/campanhas/7/lojas`, { nome: 'Loja Centro', codigo: null, cidade: null, uf: null, regiao: null, endereco: null, responsavel: null, telefone: null, itens: [{ descricao: 'Testeira', material_id: 1, largura_m: 3.5, altura_m: 1.2, quantidade: 1 }] }]));
    await screen.findByText(/Loja Centro entrou na campanha/);
    unmount();
    render(<NovaLoja c={c({ modelos: { Pequena: [] } })} materiais={materiais} fechar={() => {}} />);
    escrever('Nome da loja', 'Loja Praia');
    clicar('Salvar a loja');
    await waitFor(() => expect(chamadas().at(-1)![2]).toMatchObject({ nome: 'Loja Praia', modelo: 'Pequena' }));
  });

  it('UC-CVRED-21 · sem loja não oferece link, etiqueta nem relatório, e mostra os dois caminhos de cadastrar', () => {
    abrir();
    for (const r of ['Etiquetas', 'Relatório com fotos']) expect(screen.queryByRole('link', { name: r })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Link do cliente' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Nova loja' })).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Baixar o modelo de planilha' }).getAttribute('href')).toBe('/comunicacao-visual/rede/planilha-modelo');
    clicar(/^Modelos de loja/);
    escrever('Nome, como vem na planilha', 'Pequena');
    escrever('Item', 'Faixa');
    expect(screen.getByRole('button', { name: 'Salvar o modelo' })).toHaveProperty('disabled', true);
  });

  it('UC-CVRED-20 · trocar a arte mostra quem muda, guarda o arquivo antes e não troca num clique só', async () => {
    responde({ versao: 2, feitas: [], recusadas: [] });
    abrir();
    clicar('Trocar a arte (versão 1)');
    expect(chamadas()).toEqual([]);
    expect(screen.getByRole('button', { name: 'Trocar para a versão 2' })).toHaveProperty('disabled', true); // sem arquivo não troca
    expect(screen.getByText(/Nenhuma loja espera impressão agora\. Não dá para desfazer/)).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Arquivo da arte nova (PDF ou imagem)'), { target: { files: [new File(['x'], 'arte.pdf', { type: 'application/pdf' })] } });
    clicar('Trocar para a versão 2');
    await screen.findByText('A arte agora é a versão 2. Nenhuma loja esperava impressão: as próximas já saem com ela.');
    expect(chamadas().map((x) => x[1])).toEqual([`${API}/fotos`, `${API}/campanhas/7/arte`]);
    expect([(chamadas()[0]![2] as FormData).get('dono'), (chamadas()[0]![2] as FormData).get('legenda')]).toEqual(['arte', 'Arte, versão 2']);
    cleanup();
    render(<RespostaDasLojas r={{ feitas: [] }} fechar={() => {}} />);
    expect(screen.getByText('Nenhuma loja mudou.')).toBeTruthy();
  });
});

describe('Pontos instalados', () => {
  const ponto = (x: Partial<Ponto> = {}): Ponto => ({ id: 1, numero: 1, tipo: 'porta', descricao: 'Porta 204', texto: 'Sala', material: null, instalado_em: '2026-01-10', vida_util_meses: 12, x: null, y: null, conferencia: {}, falhas: ['Falta braile e relevo.'], situacao: 'instalado', os_id: null, os: null, trocar_em: null, trocar: false, quebras: 1, fotos: [], historico: [], ...x });
  const abrir = (pontos: Ponto[]) => render(<UmLocal a={{ local: { id: 9, nome: 'Prédio', endereco: null, cidade: null, uf: null }, planta: null, pontos }} tipos={{ porta: 'Porta' }} pode comManutencao ia={false} />);

  it('UC-CVPTO-09 · placa instalada fora da regra tem o selo Conferir, e o local vazio diz o que fazer', () => {
    abrir([ponto()]);
    expect([screen.getByText('Instalada'), screen.getByText('Conferir')]).toHaveLength(2);
    cleanup();
    abrir([]);
    expect(screen.getByText(/Nenhuma placa neste local\. Toque em Novo ponto/)).toBeTruthy();
  });

  it('UC-CVPTO-08 · abrir chamado pergunta o que houve, avisa que abriu, e o histórico leva até ele', async () => {
    abrir([ponto({ historico: [{ quando: '2026-12-24', o_que: 'Descolou', solucao: null, chamado_id: 31, situacao: 'aberto' }, { quando: '2026-01-24', o_que: 'Riscada', solucao: 'Trocada', chamado_id: 2, situacao: 'resolvido' }] })]);
    fireEvent.click(screen.getByRole('button', { name: /Porta 204/ }));
    const h = screen.getByLabelText('Histórico do ponto 1');
    expect(within(h).getByRole('link', { name: 'Ver o chamado' }).getAttribute('href')).toBe('/comunicacao-visual/manutencao#chamado-31');
    expect([within(h).getByText('Aberto'), within(h).getByText('Resolvido')]).toHaveLength(2);
    clicar('Abrir chamado');
    expect(chamadas()).toEqual([]); // nada abre antes de contar o que houve
    expect(screen.getByText(/já tem um chamado em andamento/)).toBeTruthy();
    escrever('O que houve com a placa', 'Quebrou o canto');
    clicar('Abrir o chamado');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/chamados`, { ponto_id: 1, descricao: 'Placa 1, Porta 204: Quebrou o canto' }]));
    await screen.findByText(/Chamado aberto/);
  });
});

describe('Terceirizados', () => {
  const T: Terceirizado = { id: 4, contato_id: null, nome: 'Instala T', cidade: null, telefone: '48 90000-0000', valor_servico: '150.00', ativo: true, a_pagar: '0.00', documentos: [{ nome: 'NR-35', validade: '2026-12-20', vencido: true, arquivo: '/f/1' }, { nome: 'NR-10', validade: '2027-12-20', vencido: false, arquivo: null }],
    servicos: [{ id: 88, os: 'OS-2026-00006', cliente: 'Padaria Exemplo', dia: '2026-12-26T09:00:00-03:00', fim: '2026-12-26T11:00:00-03:00', status: 'agendada', valor: '150.00' }] };

  it('UC-CVTER-11 · vencido diz que venceu, o certificado abre ou se anexa, e o serviço diz o cliente', async () => {
    render(<UmTerceirizado t={T} os={[]} />);
    expect(screen.getByText('NR-35 venceu em 20/12/2026')).toBeTruthy();
    expect(screen.getByText('NR-10 vale até 20/12/2027')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir NR-35' }).getAttribute('href')).toBe('/f/1');
    expect(screen.getByText('Padaria Exemplo')).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Anexar NR-10'), { target: { files: [new File(['x'], 'nr10.pdf', { type: 'application/pdf' })] } });
    await waitFor(() => expect(chamadas()[0]![1]).toBe(`${API}/fotos`));
    const f = chamadas()[0]![2] as FormData;
    expect([f.get('dono'), f.get('dono_id'), f.get('legenda')]).toEqual(['parceiro', '4', 'NR-10']);
  });

  it('UC-CVTER-10 · mudar o dia parte do que está marcado, e desmarcar pede o motivo', async () => {
    render(<UmTerceirizado t={T} os={[]} />);
    clicar('Mudar o dia');
    escrever('Dia', '2026-12-29');
    escrever('Motivo', 'Chuva');
    clicar('Salvar o novo dia');
    await waitFor(() => expect(chamadas()[0]).toEqual(['POST', `${API}/terceirizados/servicos/88/remarcar`, { inicio: '2026-12-29 09:00', fim: '2026-12-29 11:00', motivo: 'Chuva' }]));
    await waitFor(() => expect(screen.queryByLabelText('Motivo')).toBeNull());
    clicar('Desmarcar');
    const form = screen.getByRole('form', { name: 'Desmarcar o serviço' });
    expect(within(form).getByRole('button', { name: 'Desmarcar' })).toHaveProperty('disabled', true);
    escrever('Motivo', 'Vai a nossa equipe');
    fireEvent.click(within(form).getByRole('button', { name: 'Desmarcar' }));
    await waitFor(() => expect(chamadas()[1]).toEqual(['POST', `${API}/terceirizados/servicos/88/desmarcar`, { motivo: 'Vai a nossa equipe' }]));
  });

  it('UC-CVTER-12 · desmarcado, o link que não abre mais sai da tela; renovado o documento, a recusa antiga também', async () => {
    responde({ link: 'https://x.test/l/1' });
    render(<UmTerceirizado t={T} os={[{ id: 1, numero: 'OS-1', cliente: null, prazo: null }]} />);
    clicar('Novo link');
    await screen.findByRole('button', { name: /Copiar/ });
    clicar('Desmarcar');
    escrever('Motivo', 'Chuva');
    fireEvent.click(within(screen.getByRole('form', { name: 'Desmarcar o serviço' })).getByRole('button', { name: 'Desmarcar' }));
    await waitFor(() => expect(screen.queryByRole('button', { name: /Copiar/ })).toBeNull());
    responde({ message: 'O documento "NR-35" venceu em 20/12/2026: renove antes de escalar.' }, 422);
    clicar('Novo link');
    await screen.findByText(/renove antes de escalar/);
    responde({});
    clicar('Editar');
    clicar('Salvar');
    await waitFor(() => expect(screen.queryByText(/renove antes de escalar/)).toBeNull());
  });
});
