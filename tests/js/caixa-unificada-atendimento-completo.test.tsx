/**
 * Telas do atendimento completo: o que a empresa não ligou não aparece, e o que falhou não se perde.
 *
 * @covers-us US-WA-335
 *
 * Backend: Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { post, get, reload, formPost, erro, form } = vi.hoisted(() => ({
  post: vi.fn(), get: vi.fn(), reload: vi.fn(), formPost: vi.fn(), erro: vi.fn(), form: { data: { body: '' } as Record<string, unknown> },
}));
vi.mock('@inertiajs/react', async () => {
  const R = await import('react');
  return {
    Head: () => null,
    Link: (p: { children: React.ReactNode }) => p.children,
    Deferred: (p: { children: React.ReactNode }) => p.children,
    router: { post, get, reload, delete: vi.fn(), patch: vi.fn(), visit: vi.fn() },
    usePage: () => ({ props: {} }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = R.useState({ ...inicial, ...form.data });
      return { data, setData: (k: string, v: unknown) => set(d => ({ ...d, [k]: v })), post: formPost, reset: vi.fn(), processing: false, errors: {}, transform: vi.fn() };
    },
  };
});
vi.mock('sonner', () => ({ toast: Object.assign(vi.fn(), { success: vi.fn(), error: erro, info: vi.fn() }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: (p: { children: React.ReactNode }) => p.children }));

import Painel from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/Painel/Index';
import EntradaDeEmail from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/_components/EntradaDeEmailCard';
import Ajustes from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/Painel/_components/Ajustes';
import { lerFaixas } from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/Painel/_components/horario';
import Lado from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/LadoDoAtendimento';
import Encerrar from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/EncerrarDialog';
import Composer from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ComposerV4';
import Imprimir from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/InboxTranscriptDialog';
import { telefoneDe } from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/helpers';
import { duracao, horaCurta } from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/pedir';

const pedidos: { url: string; metodo: string; corpo: unknown }[] = [];
let responder: (url: string) => { ok: boolean; dados: unknown };

const ajustes = {
  horario: { 1: [['08:00', '12:00'], ['13:00', '18:00']] } as Record<string, [string, string][]>, texto_fora_do_horario: 'Voltamos {{volta}}', texto_do_aviso: 'Ainda precisa?', texto_do_chamado: 'Pronto', horas_do_aviso: 24, horas_para_encerrar: 48,
  minutos_de_aviso: 15, nota_baixa: 2, supervisor_id: null, em_treinamento: [], assuntos: ['Nota fiscal'], formularios: { 'Nota fiscal': ['Número da rejeição'] }, artigos_codigo: null, horas_do_chamado: { 4: 4, 3: 24, 2: 72 }, dias_de_silencio: 60, meses_para_rever: 6, robo_canais: [],
};
const lado = {
  ligados: [], atendimento: { aberto_em: '2027-01-04 09:00:00', responder_ate: null, estourou: false, esperando_cliente: false, nivel: 1, assunto: null }, anteriores: [], chamado: null, contrato: null, dados: [],
  outras_conversas: [], sistema: null, agendadas: [], posso_aprovar: false, lembretes: [], historico: [],
};
const conversa = { id: 77, channel_id: 11, contact_name: 'Fulano', phone_e164: '+5547999991234' } as never;

beforeEach(() => {
  pedidos.length = 0;
  form.data = { body: '' };
  [post, get, reload, formPost, erro].forEach(f => f.mockReset());
  responder = () => ({ ok: true, dados: { ok: true } });
  (globalThis as unknown as { route: (n: string, p?: unknown) => string }).route = (n, p) => `/${n}/${p === undefined ? '' : typeof p === 'object' ? Object.values(p as object).join('/') : String(p)}`;
  vi.stubGlobal('fetch', vi.fn(async (url: string, o: RequestInit = {}) => {
    pedidos.push({ url, metodo: o.method ?? 'GET', corpo: o.body ? JSON.parse(String(o.body)) : undefined });
    const r = responder(url);
    return { ok: r.ok, json: async () => r.dados };
  }));
  Element.prototype.scrollIntoView = vi.fn();
  Element.prototype.hasPointerCapture = vi.fn(() => false) as never;
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('US-WA-335 · painel do atendimento', () => {
  it('UC-CXU-67 · mostra quem espera, a equipe e o período anterior', () => {
    const resumo = { abertos: 12, resolvidos: 9, sem_resposta: 1, primeira_resposta_s: 300, resolver_s: 7200, prazo_medidos: 10, prazo_cumprido_pct: 92.5, notas: 4, nota_media: 4.5 };
    render(<Painel de="2027-01-01" ate="2027-01-31" por="fila"
      aoVivo={{ filas: [{ fila: 'fiscal', nome: 'Fiscal', esperando: 3, em_atendimento: 2, estourados: 1, mais_antigo: '2027-01-04 09:10:00' }], equipe: [{ id: 5, nome: 'Ana', situacao: 'ausente', motivo: 'Almoço', abertas: 1 }] }}
      numeros={{ agora: resumo, antes: { ...resumo, abertos: 8 } }} tabela={[]} emRisco={[{ contact_id: 1, nome: 'Loja Exemplo', motivos: ['2 notas baixas'] }]} amostra={[]} contratos={[]} funcoes={[]} ajustes={ajustes} equipe={[]} />);

    expect(screen.getByTestId('painel-filas').textContent).toContain('FiscalMais antigo: 04/01 09:1032104/01 09:10');
    expect(screen.getByText('Ausente: almoço')).toBeTruthy();
    expect(screen.getByText('Período anterior: 8')).toBeTruthy();
    expect(screen.getByText('92,5%')).toBeTruthy();
    expect(screen.getByTestId('painel-risco').textContent).toContain('Loja Exemplo · 2 notas baixas');
    expect(screen.queryByText('Contratos de suporte')).toBeNull(); // função desligada não aparece
  });

  it('UC-CXU-69 · ligar uma função só grava quando a pessoa salva, e avisa a que manda mensagem', () => {
    render(<Ajustes equipe={[]} ajustes={ajustes} funcoes={[{ chave: 'pesquisa', rotulo: 'Pesquisa de satisfação', ligada: false, manda_mensagem: true }, { chave: 'prazos', rotulo: 'Prazo de resposta', ligada: true, manda_mensagem: false }]} />);

    expect(screen.getAllByText('Manda mensagem ao cliente')).toHaveLength(1);
    fireEvent.click(screen.getByTestId('painel-funcao-pesquisa'));
    expect(post).not.toHaveBeenCalled();

    fireEvent.click(screen.getByTestId('painel-salvar'));
    const enviado = post.mock.calls[0]![1] as { funcoes: string[]; ajustes: Record<string, unknown> };
    expect(enviado.funcoes).toEqual(['prazos', 'pesquisa']);
    expect(enviado.ajustes.horario).toEqual({ 1: [['08:00', '12:00'], ['13:00', '18:00']] });
    expect(enviado.ajustes.formularios).toEqual({ 'Nota fiscal': ['Número da rejeição'] });
    expect(enviado.ajustes).not.toHaveProperty('artigos_codigo'); // o código do link é do servidor
  });

  it('UC-CXU-89 · com a trava de envio ligada, o painel avisa que nada sai para clientes', () => {
    const { rerender } = render(<Ajustes equipe={[]} ajustes={ajustes} funcoes={[]} envioTravado />);
    expect(screen.getByTestId('painel-envio-travado').textContent).toContain('nada sai');
    rerender(<Ajustes equipe={[]} ajustes={ajustes} funcoes={[]} />);
    expect(screen.queryByTestId('painel-envio-travado')).toBeNull();
  });

  it('UC-CXU-90 · o assistente nasce sem canal, e só responde no que a pessoa marcar', () => {
    render(<Ajustes equipe={[]} canais={[{ id: 11, nome: 'Suporte' }, { id: 12, nome: 'Comercial' }]} ajustes={ajustes} funcoes={[{ chave: 'robo_de_ajuda', rotulo: 'Assistente', ligada: true, manda_mensagem: true }]} />);
    expect((screen.getByLabelText('Suporte') as HTMLElement).getAttribute('aria-checked')).toBe('false');
    fireEvent.click(screen.getByLabelText('Comercial'));
    fireEvent.click(screen.getByText('Salvar'));
    expect((post.mock.calls[0]![1] as { ajustes: { robo_canais: number[] } }).ajustes.robo_canais).toEqual([12]);
  });

  it('UC-CXU-92 · artigo para rever só aparece na empresa que ligou, e some depois de conferido', async () => {
    const zero = { abertos: 0, resolvidos: 0, sem_resposta: 0, primeira_resposta_s: null, resolver_s: null, prazo_medidos: 0, prazo_cumprido_pct: null, notas: 0, nota_media: null };
    const painel = (ligada: boolean) => (<Painel de="2027-01-01" ate="2027-01-31" por="fila" aoVivo={{ filas: [], equipe: [] }} numeros={{ agora: zero, antes: zero }} tabela={[]} emRisco={[]} amostra={[]} contratos={[]} equipe={[]} ajustes={ajustes}
      artigosParaRever={[{ id: 8, titulo: 'Como emitir a nota', desde: '2026-05-02 10:00:00' }]} funcoes={[{ chave: 'rever_artigos', rotulo: 'Rever', ligada, manda_mensagem: false }]} />);
    const { unmount } = render(painel(false));
    expect(screen.queryByText('Artigos para rever')).toBeNull();
    unmount();
    render(painel(true));
    expect(screen.getByTestId('painel-artigos').textContent).toContain('Como emitir a nota · conferido em 02/05/2026');
    fireEvent.click(screen.getByText('Continua certo'));
    await screen.findByText('Todos os artigos estão em dia.');
    expect(pedidos[0]).toMatchObject({ url: '/atendimento.painel.conferir_artigo/8', metodo: 'POST' });
  });

  it('UC-CXU-45 · horário que não dá para entender não é gravado', () => {
    render(<Ajustes equipe={[]} ajustes={ajustes} funcoes={[]} />);
    fireEvent.change(screen.getByLabelText('Terça'), { target: { value: 'manhã' } });
    fireEvent.click(screen.getByTestId('painel-salvar'));

    expect(post).not.toHaveBeenCalled();
    expect(erro.mock.calls[0]![0]).toContain('terça');
    expect(lerFaixas('8:00-12:00, 13:00 às 18:00')).toEqual([['08:00', '12:00'], ['13:00', '18:00']]);
    expect(lerFaixas('18:00-8:00')).toBeNull();
    expect(lerFaixas('')).toEqual([]);
  });
});

it('UC-CXU-94 · o canal de e-mail mostra o endereço para copiar, e se a cópia falhar a pessoa sabe', async () => {
  const writeText = vi.fn().mockRejectedValueOnce(new Error('sem permissão')).mockResolvedValueOnce(undefined);
  Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
  render(<EntradaDeEmail email="suporte@exemplo.com.br" endereco="https://x.example/entrada" />);
  expect((screen.getByLabelText('Endereço de entrada') as HTMLInputElement).value).toBe('https://x.example/entrada');
  fireEvent.click(screen.getByText('Copiar'));
  await waitFor(() => expect(erro).toHaveBeenCalled());
  fireEvent.click(screen.getByText('Copiar'));
  await waitFor(() => expect(writeText).toHaveBeenLastCalledWith('https://x.example/entrada'));
});

describe('US-WA-335 · ao lado da conversa', () => {
  it('UC-CXU-59 · contrato, tempo e agenda só aparecem na empresa que ligou', async () => {
    responder = () => ({ ok: true, dados: lado });
    const { unmount } = render(<Lado thread={conversa} equipe={[]} />);
    await screen.findByTestId('caixa-unif-lado');
    expect(screen.queryByText('Anotar tempo')).toBeNull();
    unmount();

    responder = () => ({ ok: true, dados: { ...lado, ligados: ['contratos'] } });
    render(<Lado thread={conversa} equipe={[]} />);
    expect(await screen.findByText('Anotar tempo')).toBeTruthy();
  });

  it('UC-CXU-59 · serviço fora do contrato abre o orçamento já com o cliente', async () => {
    const cliente = { contact_id: 9, nome: 'Loja', codigo_delphi: null };
    responder = () => ({ ok: true, dados: { ...lado, ligados: ['contratos'], contrato: { tem: false, nome: null, fim: null, usados: 0, a_parte: 0, saldo: null, prazo_minutos: null } } });
    render(<Lado thread={{ ...(conversa as object), cliente } as never} equipe={[]} />);
    expect((await screen.findByText('Fazer orçamento do serviço à parte')).getAttribute('href')).toBe('/sells/create?sub_status=quotation&contact_id=9');
  });

  it('UC-CXU-59 · o orçamento leva o atendimento e o serviço, e o que já foi feito aparece', async () => {
    const cliente = { contact_id: 9, nome: 'Loja', codigo_delphi: null };
    responder = () => ({ ok: true, dados: { ...lado, ligados: ['contratos'], contrato: { tem: false, nome: null, fim: null, usados: 0, a_parte: 90, saldo: null, prazo_minutos: null },
      orcamento: { origem: 'atendimento:5', nota: 'Treinamento extra (1 h 30)', feitos: [{ id: 3, numero: 'ORC-1', situacao: 'esperando aprovação' }] } } });
    render(<Lado thread={{ ...(conversa as object), cliente } as never} equipe={[]} />);
    const url = new URL((await screen.findByText('Fazer orçamento do serviço à parte')).getAttribute('href')!, 'http://x');
    expect(Object.fromEntries(url.searchParams)).toEqual({ sub_status: 'quotation', contact_id: '9', origem: 'atendimento:5', nota: 'Treinamento extra (1 h 30)' });
    expect(screen.getByText('ORC-1').parentElement!.textContent).toBe('Orçamento ORC-1: esperando aprovação');
  });

  it('UC-CXU-57 · abrir chamado manda o relato, e se falhar o texto não se perde', async () => {
    responder = url => (url.includes('chamado') ? { ok: false, dados: { message: 'Chamados não está neste pacote.' } } : { ok: true, dados: lado });
    render(<Lado thread={conversa} equipe={[]} />);
    fireEvent.click(await screen.findByTestId('caixa-unif-abrir-chamado'));
    const relato = screen.getByLabelText('Descrição do chamado') as HTMLTextAreaElement;
    fireEvent.change(relato, { target: { value: 'A nota não sai desde ontem' } });
    fireEvent.click(screen.getByText('Abrir'));

    await waitFor(() => expect(erro).toHaveBeenCalledWith('Chamados não está neste pacote.'));
    expect(relato.value).toBe('A nota não sai desde ontem');
    expect(pedidos.find(p => p.url.includes('chamado'))).toMatchObject({ metodo: 'POST', corpo: { texto: 'A nota não sai desde ontem', gravidade: null } });
  });

  it('UC-CXU-58 · só o supervisor vê "Aprovar e enviar"', async () => {
    const agendadas = [{ id: 3, texto: 'Pode atualizar', enviar_em: '2027-01-04 10:00:00', situacao: 'aprovar', autor: 'Bia' }];
    responder = () => ({ ok: true, dados: { ...lado, agendadas } });
    const { unmount } = render(<Lado thread={conversa} equipe={[]} />);
    expect(await screen.findByText('Bia espera aprovação')).toBeTruthy();
    expect(screen.queryByText('Aprovar e enviar')).toBeNull();
    unmount();

    responder = () => ({ ok: true, dados: { ...lado, agendadas, posso_aprovar: true } });
    render(<Lado thread={conversa} equipe={[]} />);
    fireEvent.click(await screen.findByText('Aprovar e enviar'));
    await waitFor(() => expect(pedidos.some(p => p.url === '/atendimento.conversa.aprovar/77/3')).toBe(true));
  });

  it('UC-CXU-56 · resolver pede o assunto antes', () => {
    render(<Encerrar conversaId={77} open onOpenChange={vi.fn()} assuntos={['Nota fiscal']} formularios={{ 'Nota fiscal': ['Número da rejeição'] }} />);
    expect((screen.getByTestId('caixa-unif-encerrar-ok') as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-CXU-56 · com o assunto, aparecem os campos dele e a solução vai junto', async () => {
    render(<Encerrar conversaId={77} open onOpenChange={vi.fn()} assuntos={['Nota fiscal']} formularios={{ 'Nota fiscal': ['Número da rejeição'] }} sugerido="Nota fiscal" />);
    fireEvent.change(screen.getByLabelText('Número da rejeição'), { target: { value: '539' } });
    fireEvent.change(screen.getByLabelText('Como resolveu'), { target: { value: 'Corrigi o cadastro' } });
    fireEvent.click(screen.getByTestId('caixa-unif-encerrar-ok'));
    await waitFor(() => expect(pedidos[0]?.corpo).toEqual({ assunto: 'Nota fiscal', solucao: 'Corrigi o cadastro', respostas: { 'Número da rejeição': '539' } }));
  });
});

describe('US-WA-335 · resposta', () => {
  const props = { conversationId: 77, isPreview: false, isBlocked: false, channelShort: 'WhatsApp', channelLabel: 'Suporte' };

  it('UC-CXU-50 · agendar só aparece na empresa que ligou', () => {
    const { rerender } = render(<Composer {...props} />);
    expect(screen.queryByTestId('caixa-unif-composer-agendar')).toBeNull();
    rerender(<Composer {...props} ligados={['agendar']} />);
    expect(screen.getByTestId('caixa-unif-composer-agendar')).toBeTruthy();
  });

  it('UC-CXU-70 · o artigo aprovado entra na resposta para a pessoa revisar, sem enviar', async () => {
    responder = () => ({ ok: true, dados: { artigos: [{ id: 1, titulo: 'Rejeição 539', resumo: '', texto: 'Nota repetida.\nConfira a numeração.' }] } });
    render(<Composer {...props} />);
    fireEvent.click(screen.getByTestId('caixa-unif-composer-artigo'));
    fireEvent.change(screen.getByLabelText('Procurar artigo'), { target: { value: 'rejeição' } });
    fireEvent.keyDown(screen.getByLabelText('Procurar artigo'), { key: 'Enter' });
    fireEvent.click(await screen.findByText('Rejeição 539'));

    await waitFor(() => expect(screen.getByDisplayValue('Nota repetida. Confira a numeração.')).toBeTruthy());
    expect(formPost).not.toHaveBeenCalled();
  });

  it('UC-CXU-84 · marca sem valor não vai crua ao cliente, e o código do WhatsApp nunca vira telefone', () => {
    expect([telefoneDe({ customer_external_id: '123@lid' }), telefoneDe({ customer_external_id: '5547999991234@s.whatsapp.net' }), telefoneDe({ phone_e164: '+5547999991234', customer_external_id: '1@lid' })]).toEqual(['', '5547999991234', '+5547999991234']);
    form.data = { body: 'Oi {{nome}}, tudo bem?' };
    const { unmount } = render(<Composer {...props} contactName="" />);
    fireEvent.click(screen.getByRole('button', { name: /^enviar/i }));
    expect(formPost).not.toHaveBeenCalled();
    expect(erro.mock.calls[0]![0]).toContain('{{nome}}');
    unmount();

    render(<Composer {...props} contactName="Joana" />);
    fireEvent.click(screen.getByRole('button', { name: /^enviar/i }));
    expect(formPost).toHaveBeenCalledTimes(1);
  });

  it('UC-CXU-65 · escrever avisa o colega uma vez a cada 4 segundos, não a cada letra', () => {
    render(<Composer {...props} />);
    const campo = document.querySelector('[data-testid="caixa-unif-composer-input"]') ?? screen.getAllByRole('textbox')[0]!;
    ['o', 'ol', 'olá'].forEach(v => fireEvent.change(campo, { target: { value: v } }));
    expect(pedidos.filter(p => p.url.includes('digitando'))).toHaveLength(1);
  });

  it('UC-CXU-77 · imprimir leva a conversa inteira, diz o que não saiu e deixa a nota interna de fora', () => {
    const m = (id: number, extra: object) => ({ id, direction: 'outbound', is_internal_note: false, created_at: '2027-01-04T12:00:00Z', body: `mensagem ${id}`, media_url: null, sender_user_name: 'Ana', status: 'sent', ...extra });
    const mensagens = [...Array.from({ length: 120 }, (_, i) => m(i + 1, {})), m(121, { status: 'failed' }), m(122, { is_internal_note: true, body: 'cliente bravo' }), m(123, { body: '<b>oi</b>' })] as never;
    render(<Imprimir open onOpenChange={vi.fn()} thread={{ id: 77, contact_name: 'Fulano', customer_external_id: '123@lid', phone_e164: '+5547999991234', channel_label: 'Suporte' } as never} messages={mensagens} />);
    fireEvent.click(screen.getByTestId('caixa-unif-transcript-print'));

    const folha = document.querySelector<HTMLIFrameElement>('[data-testid="quadro-de-impressao"]')!.srcdoc;
    expect(folha).toContain('mensagem 1<');
    expect(folha).toContain('mensagem 120<');
    expect(folha).toContain('não foi enviada');
    expect(folha).toContain('+5547999991234');
    expect(folha).toContain('&lt;b&gt;oi&lt;/b&gt;'); // o texto do cliente nunca vira código na folha
    expect(folha).not.toContain('cliente bravo');
    expect(folha).not.toContain('@lid');
  });

  it('hora da empresa não muda com o fuso do navegador, e o tempo aparece por extenso', () => {
    expect(horaCurta('2027-01-04 23:30:00')).toBe('04/01 23:30');
    expect([duracao(null), duracao(300), duracao(7500), duracao(200000)]).toEqual(['—', '5 min', '2h05', '2 dias']);
  });
});
