/** Tela única da Jana: contrato em Pages/Jana/TelaUnica.casos.md (UC-JUNICA-06 a 08 e 10 a 27). */
import { useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { reload: vi.fn(), get: vi.fn(), post: vi.fn(), delete: vi.fn(), on: vi.fn(() => () => undefined) },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Jana/_components/AssistantUiChat', () => ({
  JanaAssistantUiChat: ({ fimDaConversa, semResposta, registrosDaResposta, abrirSozinho, pedidoDeFora, mais, voz, comandos, dica, aoTerminarResposta }: {
    aoTerminarResposta?: (fim: { artefato: number | null }) => void;
    dica?: string | null;
    pedidoDeFora?: { vez: number; texto: string } | null;
    mais?: { rotulo: string; fazer?: () => void }[];
    voz?: boolean;
    comandos?: (texto: string) => string | null;
    fimDaConversa?: (n: number, p: { vez: number; ids: number[] }) => React.ReactNode;
    semResposta?: boolean;
    registrosDaResposta?: (l: { tipo: string; id: number; rotulo: string; valor: null; destaque: null }[]) => React.ReactNode;
    abrirSozinho?: (r: { tipo: string; id: number; rotulo: string; valor: null; destaque: null; abrir: true }) => void;
  }) => {
    const [enviadas, setEnviadas] = useState(0);
    const [pedidos, setPedidos] = useState({ vez: 0, ids: [] as number[] });
    // O `ligadas` do fim do stream, já filtrado pelo chat (o filtro é testado à parte, em registrosDoFim).
    const [doCampo, setDoCampo] = useState<string | null | undefined>(undefined);
    const [citados, setCitados] = useState<{ tipo: string; id: number; rotulo: string; valor: null; destaque: null }[]>([]);
    const responder = (regs: [string, number, string][]) =>
      setCitados(regs.map(([tipo, id, rotulo]) => ({ tipo, id, rotulo, valor: null, destaque: null })));
    return (
      <div data-testid="chat-da-jana">
        <textarea aria-label="Mensagem para a Jana" disabled={semResposta} />
        <button type="button" onClick={() => setEnviadas((n) => n + 1)}>Mandar pergunta</button>
        <button type="button" onClick={() => { setEnviadas(enviadas + 1); setPedidos({ vez: enviadas + 1, ids: [2] }); }}>Pedir cobrança</button>
        <button type="button" onClick={() => responder([['orcamento_grafica', 12, 'Orçamento 12'], ['os_grafica', 4, 'OS 4'], ['cliente', 5, 'Fictício'], ['titulo', 7, 'Título 7']])}>
          Resposta com registros
        </button>
        <button type="button" onClick={() => aoTerminarResposta?.({ artefato: 9 })}>Resposta que montou o arquivo</button>
        <button type="button" onClick={() => abrirSozinho?.({ tipo: 'os_grafica', id: 4, rotulo: 'OS 4', valor: null, destaque: null, abrir: true })}>
          Resposta que abre a OS
        </button>
        <p data-testid="mais-do-campo">{(mais ?? []).map((a) => a.rotulo).join(' | ') || 'sem mais'}</p>
        {(mais ?? []).filter((a) => a.fazer).map((a) => (
          <button key={a.rotulo} type="button" onClick={a.fazer}>Mais: {a.rotulo}</button>
        ))}
        {voz && <p>com voz</p>}
        <p data-testid="dica-do-campo">{dica === undefined ? 'a de Tudo' : (dica ?? 'sem dica')}</p>
        {(['pare', 'volte', 'aprova', 'quem está devendo?'] as const).map((t) => (
          <button key={t} type="button" onClick={() => setDoCampo(comandos ? comandos(t) : undefined)}>Escrever {t}</button>
        ))}
        <p data-testid="resposta-do-campo">{doCampo === undefined ? 'sem comandos' : doCampo === null ? 'vai para a Jana' : doCampo}</p>
        {citados.length > 0 && registrosDaResposta?.(citados)}
        {fimDaConversa?.(enviadas, pedidos)}
        {pedidoDeFora && <p data-testid="pedido-de-fora">{`${pedidoDeFora.vez}: ${pedidoDeFora.texto}`}</p>}
      </div>
    );
  },
}));

import { router } from '@inertiajs/react';
import TelaUnica from '@/Pages/Jana/TelaUnica';
import { montarPlanilha } from '@/Pages/Jana/_components/unica/planilha';
import { abrirAba, chaveDe, esconder, fecharAba, reabrir, SEM_ABAS } from '@/Pages/Jana/_components/unica/abas';
import { registrosDoFim } from '@/Pages/Jana/_components/registrosDaResposta';
import { quandoParou } from '@/Pages/Jana/_components/unica/quandoParou';

const base = {
  businessNome: 'Empresa', businesses: [], usuarioNome: 'Teste', usuarioNomeCurto: 'T', usuarioEmail: '',
  usuarioCargo: '', usuarioIniciais: 'T', conversas: { fixadas: [], rotinas: [], recentes: [] },
  conversa: { id: 1, titulo: 'Conversa', status: 'ativa' }, mensagens: [], metas: [], podeGerenciarMetas: false,
};
const dono = {
  ehDono: true, resumo: null, semana: null, relatorio: null, propostas: [], decididas: [], motivosRecusa: [],
  objetivos: [{ chave: 'caixa', rotulo: 'Caixa', total: 3, hoje: 3, rs_em_jogo: 0 }], envioLigado: false,
  emPausa: false, trabalhos: [], rotinas: [], desfazer: [], valoresParaConfirmar: [],
};

// Largura que a tela "mede": o jsdom não tem layout.
let largura = 1200;
beforeEach(() => {
  largura = 1200;
  vi.clearAllMocks();
  window.localStorage.clear();
  window.sessionStorage.clear();
  window.innerWidth = 1440;
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockImplementation(() => largura);
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

const montar = (p: object) => render(<TelaUnica {...(base as never)} {...(p as never)} />);

describe('tela única da Jana', () => {
  it('UC-JUNICA-87: o número conta as tarefas em aberto, e a bolinha aparece quando alguma é para hoje', () => {
    const fila = (hoje: number | undefined) => ({ ...dono, objetivos: [{ chave: 'caixa', rotulo: 'Caixa', total: 142, hoje, rs_em_jogo: 0 }] });
    const bolinha = () => document.querySelector('[data-contract="unica-para-hoje"]');
    montar(fila(4));
    expect(screen.getByRole('button', { name: 'Tarefas, 142 em aberto, 4 para hoje' }).textContent).toContain('142');
    expect(bolinha()).toBeTruthy();
    cleanup();
    // Nada para hoje: o número fica e a bolinha some. Servidor antigo, sem `hoje`, também não acende.
    montar(fila(0));
    expect(screen.getByRole('button', { name: 'Tarefas, 142 em aberto' }).textContent).toContain('142');
    expect(bolinha()).toBeNull();
    cleanup();
    montar(fila(undefined));
    expect(screen.getByRole('button', { name: 'Tarefas, 142 em aberto' })).toBeTruthy();
    expect(bolinha()).toBeNull();
    cleanup();
    // Quem não é dono não vê número nem bolinha.
    montar({ ehDono: false });
    expect(bolinha()).toBeNull();
  });

  it('UC-JUNICA-06: começa só com a conversa; Tarefas diz quantas esperam e Metas abre por Ajustes', () => {
    montar(dono);
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(screen.getByRole('button', { name: 'Tarefas, 3 em aberto, 3 para hoje' }).getAttribute('aria-expanded')).toBe('false');
    expect(screen.queryByRole('button', { name: 'Metas' })).toBeNull();
    cleanup();
    montar({ ehDono: false });
    fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
    fireEvent.click(screen.getByRole('button', { name: 'Metas' }));
    expect(screen.getByRole('complementary', { name: 'Metas' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Voltar para Ajustes' }));
    expect(screen.getByRole('complementary', { name: 'Ajustes' })).toBeTruthy();
  });

  it('UC-JUNICA-06: abrir, fechar e reabrir a tela guarda a escolha; a conversa nunca sai', () => {
    montar(dono);
    fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
    cleanup();
    montar(dono);
    expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
    const conversa = screen.getByTestId('chat-da-jana');
    fireEvent.click(screen.getByRole('button', { name: 'Fechar Tarefas' }));
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(screen.getByTestId('chat-da-jana')).toBe(conversa);
  });

  it('UC-JUNICA-07: usuário comum não vê Tarefas nem estado do motor, nem com a escolha guardada', () => {
    window.localStorage.setItem('oimpresso.jana.lado', 'tarefas');
    montar({ ehDono: false });
    expect(screen.queryByRole('button', { name: /^Tarefas/ })).toBeNull();
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(document.querySelector('[data-contract="unica-estado"]')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
    expect(screen.queryByRole('button', { name: /Pausar/ })).toBeNull();
    expect(screen.getByRole('link', { name: 'O que a Jana lembra' })).toBeTruthy();
  });

  it('UC-JUNICA-98: a frase do estado não contradiz o número de Tarefas', () => {
    const frase = () => document.querySelector('[data-contract="unica-estado"]')?.textContent;
    montar(dono);
    expect(frase()).toBe('Esperando você');
    cleanup();
    montar({ ...dono, objetivos: [{ ...dono.objetivos[0], total: 0, hoje: 0 }] });
    expect(frase()).toBe('Nada esperando você');
    cleanup();
    montar({ ...dono, emPausa: true });
    expect(frase()).toBe('Em pausa');
  });

  it('UC-JUNICA-08: estreito, a frase do estado sai da barra, mas a pausa continua à vista', () => {
    largura = 375;
    window.innerWidth = 375;
    montar(dono);
    expect(document.querySelector('[data-contract="unica-estado"]')).toBeNull();
    expect(screen.queryByRole('separator')).toBeNull();
    // Um ícone só, com a contagem: Conversas, Tarefas e Ajustes ficam dentro dele.
    expect(screen.getByRole('button', { name: 'Abrir, 3 em aberto, 3 para hoje' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Conversas' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Ajustes' })).toBeNull();
    cleanup();
    montar({ ...dono, emPausa: true });
    expect(screen.getByText('Em pausa')).toBeTruthy();
  });

  it('UC-JUNICA-53: em pausa, a conversa diz que ela só responde, e "Voltar a trabalhar" tira a pausa', () => {
    vi.mocked(router.post).mockClear();
    montar({ ...dono, emPausa: true });
    const linha = document.querySelector('[data-contract="jana-pausa-na-conversa"]') as HTMLElement;
    expect(linha.textContent).toContain('Estou em pausa: respondo, mas não faço nada sozinha.');
    fireEvent.click(within(linha).getByRole('button', { name: 'Voltar a trabalhar' }));
    expect(router.post).toHaveBeenCalledWith('/forja/motor/pausa', { pausado: false }, expect.objectContaining({ preserveScroll: true }));
    cleanup();
    montar(dono);
    expect(document.querySelector('[data-contract="jana-pausa-na-conversa"]')).toBeNull();
  });

  describe('UC-JUNICA-11 e 12: a decisão na conversa', () => {
    const cartao = (id: number, p: object = {}) => ({
      id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
      rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
      detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
      mensagem: { status: 'pronto', texto: 'Olá', hash: `h${id}`, canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
      ...p,
    });
    const com = (propostas: object[], p: object = {}) => montar({ ...dono, envioLigado: true, propostas, ...p });
    const clicar = (name: string) => fireEvent.click(screen.getByRole('button', { name }));
    const corpo = () => vi.mocked(router.post).mock.calls[0]![1];

    it('UC-JUNICA-11: uma por vez, e o sim manda o hash do texto que o dono viu', () => {
      com([cartao(1), cartao(2)]);
      expect(screen.getByText(/2 coisas precisam de você hoje/)).toBeTruthy();
      expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
      expect(screen.queryByText('Cobrar cliente 2')).toBeNull();
      clicar('Sim, mandar');
      expect(router.post).toHaveBeenCalledWith('/forja/motor/1/decidir', expect.anything(), expect.anything());
      expect(corpo()).toMatchObject({ decisao: 'aprovar', preparado_hash: 'h1', mensagem: null });
    });

    it('UC-JUNICA-11: texto editado vai junto com o hash do texto do sistema', () => {
      com([cartao(1)]);
      clicar('Editar');
      fireEvent.change(screen.getByRole('textbox', { name: 'Texto da mensagem' }), { target: { value: 'Oi, Ana' } });
      clicar('Sim, mandar');
      expect(corpo()).toMatchObject({ decisao: 'aprovar', preparado_hash: 'h1', mensagem: 'Oi, Ana' });
    });

    it('UC-JUNICA-42: Ctrl+Enter aprova a decisão à vista, mas não de dentro de um campo', () => {
      com([cartao(1)]);
      expect(screen.getByRole('button', { name: 'Sim, mandar' }).getAttribute('aria-keyshortcuts')).toBe('Control+Enter');
      // De dentro de um campo o Enter é de quem escreve: nada é decidido.
      const campo = document.createElement('textarea');
      document.body.appendChild(campo);
      fireEvent.keyDown(campo, { key: 'Enter', ctrlKey: true });
      campo.remove();
      // Sem o Ctrl, também nada.
      fireEvent.keyDown(document.body, { key: 'Enter' });
      expect(router.post).not.toHaveBeenCalled();
      fireEvent.keyDown(document.body, { key: 'Enter', ctrlKey: true });
      expect(router.post).toHaveBeenCalledWith('/forja/motor/1/decidir', expect.anything(), expect.anything());
      expect(corpo()).toMatchObject({ decisao: 'aprovar', preparado_hash: 'h1' });
    });

    it('UC-JUNICA-42: editando o texto, Ctrl+Enter não aprova', () => {
      com([cartao(1)]);
      clicar('Editar');
      fireEvent.keyDown(document.body, { key: 'Enter', ctrlKey: true });
      expect(router.post).not.toHaveBeenCalled();
    });

    describe('UC-JUNICA-46: usar outro contato no recado', () => {
      const candidatos = [
        { tipo: 'funcionario', id: 50, nome: 'João Lima', rotulo: 'Funcionário' },
        { tipo: 'parceiro', id: 32, nome: 'João Souza', rotulo: 'Parceiro' },
      ];
      const recado = (p: object = {}) => cartao(1, {
        acao: 'mensagem_a_pessoa',
        mensagem: { status: 'pronto', texto: 'Oi, João', hash: 'h1', canal: 'WhatsApp', destinatario: { nome: 'João Souza', celular: null }, na_lista: true, envio_ligado: true, para: 'parceiro', candidatos, ...p },
      });

      it('troca em "Quem recebe", como no protótipo, pela rota da escolha, sem aprovar nem mandar nada', () => {
        com([recado({ escolhido: 'parceiro:32' })]);
        const quem = screen.getByRole('combobox', { name: 'Quem recebe' });
        expect(quem.textContent).toContain('João Souza, parceiro');
        fireEvent.keyDown(quem, { key: 'ArrowDown' });
        fireEvent.click(screen.getByRole('option', { name: 'João Lima, funcionário' }));
        expect(router.post).toHaveBeenCalledTimes(1);
        expect(router.post).toHaveBeenCalledWith('/forja/motor/1/destinatario', { tipo: 'funcionario', pessoa_id: 50 }, expect.anything());
        // Enquanto o motor remonta o texto, o sim espera: a mensagem não sai para quem ainda está no cartão.
        expect((screen.getByRole('button', { name: 'Sim, mandar' }) as HTMLButtonElement).disabled).toBe(true);
        act(() => { vi.mocked(router.post).mock.calls[0]![2]!.onFinish!({} as never); });
        expect((screen.getByRole('button', { name: 'Sim, mandar' }) as HTMLButtonElement).disabled).toBe(false);
      });

      it('escolher a mesma pessoa não pede nada ao motor', () => {
        com([recado({ escolhido: 'parceiro:32' })]);
        fireEvent.keyDown(screen.getByRole('combobox', { name: 'Quem recebe' }), { key: 'ArrowDown' });
        fireEvent.click(screen.getByRole('option', { name: 'João Souza, parceiro' }));
        expect(router.post).not.toHaveBeenCalled();
      });

      it('com uma pessoa só, ou na cobrança do cliente, não oferece troca', () => {
        com([recado({ candidatos: [candidatos[0]] })]);
        expect(screen.queryByRole('combobox', { name: 'Quem recebe' })).toBeNull();
        cleanup();
        com([cartao(1)]);
        expect(screen.queryByRole('combobox', { name: 'Quem recebe' })).toBeNull();
      });
    });

    describe('UC-JUNICA-79: o envio que não saiu volta à conversa', () => {
      const agora = new Date().toISOString();
      const decidida = (p: object = {}) => cartao(7, {
        titulo: 'Mensagem ao parceiro João Souza', acao: 'mensagem_a_pessoa', status: 'aprovada', decidida_em: agora,
        falha_envio: { motivo: 'a pessoa não tem celular no cadastro', fazer: 'Escolha outro contato.', outro_contato: true, reaberta: false },
        ...p,
      });

      it('diz o que aconteceu e "Usar outro contato" devolve à fila pela rota do motor, sem mandar nada', () => {
        com([], { decididas: [decidida()] });
        const alerta = screen.getByRole('alert');
        expect(alerta.textContent).toContain('Mensagem ao parceiro João Souza: não saiu, a pessoa não tem celular no cadastro.');
        clicar('Usar outro contato');
        expect(router.post).toHaveBeenCalledTimes(1);
        expect(router.post).toHaveBeenCalledWith('/forja/motor/7/outro-contato', {}, expect.anything());
      });

      it('o recado que voltou à fila abre na hora, com a pessoa nova', () => {
        const { rerender } = com([], { decididas: [decidida()] });
        clicar('Usar outro contato');
        act(() => { vi.mocked(router.post).mock.calls[0]![2]!.onSuccess!({} as never); });
        const nova = cartao(8, {
          titulo: 'Mensagem ao funcionário João Lima', acao: 'mensagem_a_pessoa', aviso: 'lista', reabre: 7,
          mensagem: { status: 'pronto', texto: 'Oi, João', hash: 'h2', canal: 'WhatsApp', destinatario: { nome: 'João Lima', celular: null }, na_lista: true, envio_ligado: true, para: 'funcionario' },
        });
        rerender(<TelaUnica {...(base as never)} {...({ ...dono, envioLigado: true, propostas: [nova], decididas: [decidida({ falha_envio: { motivo: 'a pessoa não tem celular no cadastro', fazer: 'Voltou para a sua fila com outro contato.', outro_contato: false, reaberta: true } })] } as never)} />);
        expect(screen.getByTestId('jana-decisao-8')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Usar outro contato' })).toBeNull();
        expect(screen.getByText('Voltou para a sua fila com outro contato.')).toBeTruthy();
      });

      it('sem outro contato, diz o que fazer; falha de ontem e envio que saiu não aparecem', () => {
        const ontem = new Date(Date.now() - 25 * 60 * 60 * 1000).toISOString();
        com([], { decididas: [
          decidida({ falha_envio: { motivo: 'a empresa não tem número de WhatsApp de saída ligado', fazer: 'Faça o contato como sempre.', outro_contato: false, reaberta: false } }),
          decidida({ id: 9, titulo: 'Cobrar de ontem', decidida_em: ontem }),
          decidida({ id: 10, titulo: 'Saiu', falha_envio: null }),
        ] });
        expect(screen.getByText('Faça o contato como sempre.')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Usar outro contato' })).toBeNull();
        expect(screen.queryByText(/Cobrar de ontem/)).toBeNull();
        expect(screen.queryByText(/^Saiu/)).toBeNull();
      });
    });

    describe('UC-JUNICA-47: o que a Jana aprendeu depois do sim', () => {
      const sugestao = { acao: 'cobrar_cliente', de: 'cada_um', para: 'lote', rotulo: 'Aprovo em lote', aprovacoes: 10, texto: 'Você aprovou 10 cobranças sem mudar nada. Posso juntar as próximas para você aprovar de uma vez?' };
      const degrau = (s: object | null) => ({ acao: 'cobrar_cliente', rotulo: 'Cobrar cliente', degrau: 'cada_um', rotulo_degrau: 'Eu aprovo cada um', permitidos: ['cada_um', 'lote'], precisa_limites: false, limite_valor: null, min_titulos_pagos: null, propostas: 10, sugestao: s });
      // O sim passa no servidor: o Inertia chama onSuccess.
      const aprovarNoServidor = () => act(() => { vi.mocked(router.post).mock.calls.at(-1)![2]!.onSuccess!({} as never); });

      it('com sugestão de degrau, pergunta e responde pelas rotas de Ajustes', () => {
        com([cartao(1)], { degraus: [degrau(sugestao)] });
        expect(screen.queryByText(sugestao.texto)).toBeNull();
        clicar('Sim, mandar');
        aprovarNoServidor();
        expect(screen.getByText(sugestao.texto)).toBeTruthy();
        clicar('Pode');
        expect(router.post).toHaveBeenLastCalledWith('/forja/motor/degraus', { acao: 'cobrar_cliente', degrau: 'lote' }, expect.anything());
        aprovarNoServidor();
        expect(screen.getByText('Combinado. Cobrar cliente: Aprovo em lote.')).toBeTruthy();
      });

      it('"Continue perguntando" dispensa a sugestão', () => {
        com([cartao(1)], { degraus: [degrau(sugestao)] });
        clicar('Sim, mandar');
        aprovarNoServidor();
        clicar('Continue perguntando');
        expect(router.post).toHaveBeenLastCalledWith('/forja/motor/degraus/sugestao', { acao: 'cobrar_cliente' }, expect.anything());
      });

      it('texto mudado ensina o jeito; sem edição e sem sugestão, nada aparece; recusa do servidor não conta', () => {
        com([cartao(1)], { degraus: [degrau(null)] });
        clicar('Editar');
        fireEvent.change(screen.getByRole('textbox', { name: 'Texto da mensagem' }), { target: { value: 'Oi, Ana' } });
        clicar('Sim, mandar');
        aprovarNoServidor();
        expect(screen.getByText(/Você mudou o texto/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Pode' })).toBeNull();
        cleanup();
        vi.clearAllMocks();
        com([cartao(1)], { degraus: [degrau(sugestao)] });
        clicar('Sim, mandar');
        // Sem onSuccess (o servidor recusou): nada de aprendizado.
        expect(document.querySelector('[data-contract="aprendizado-do-sim"]')).toBeNull();
        cleanup();
        com([cartao(1)], { degraus: [degrau(null)] });
        clicar('Sim, mandar');
        aprovarNoServidor();
        expect(document.querySelector('[data-contract="aprendizado-do-sim"]')).toBeNull();
      });
    });

    it('UC-JUNICA-26: o registro em que a decisão se apoia fica à vista, fora do Ver detalhes', () => {
      com([cartao(1, { ligadas: [{ tipo: 'titulo', id: 7, rotulo: 'Título', valor: 107, destaque: 'vencimento' }] })]);
      const registro = screen.getByRole('button', { name: /^Título de .*107,00/ });
      expect(registro.closest('details')).toBeNull();
      expect(registro.closest('[data-contract="telas-ligadas"]')).toBeTruthy();
    });

    describe('UC-JUNICA-16: o título ao lado da conversa', () => {
      const titulo = (id: number) => ({ tipo: 'titulo', id, rotulo: 'Título', valor: 100 + id, destaque: 'vencimento' });
      const ficha = {
        caminho: 'Finanças › Contas a receber', titulo: 'Título 2231', href: '/financeiro/unificado?lente=receber&busca=2231',
        rotuloDoLink: 'Abrir em Contas a receber',
        campos: [{ chave: 'contraparte', rotulo: 'Cliente', valor: 'Fictício' }, { chave: 'vencimento', rotulo: 'Venceu em', valor: '02/12/2026' }],
      };
      const responde = (r: object) => {
        const f = vi.fn().mockResolvedValue(r);
        vi.stubGlobal('fetch', f);
        return f;
      };
      const tocar = (id: number) => fireEvent.click(screen.getByRole('button', { name: new RegExp(`Título de .*${100 + id},00`) }));

      it('abre com o dado que pesou em destaque, sem tirar a conversa, e volta ao painel de antes', async () => {
        const f = responde({ ok: true, status: 200, json: async () => ficha });
        com([cartao(1, { ligadas: [titulo(7)] })]);
        clicar('Tarefas, 3 em aberto, 3 para hoje');
        const conversa = screen.getByTestId('chat-da-jana');
        tocar(7);
        expect(f).toHaveBeenCalledWith('/ia/unica/ficha/titulo/7', expect.anything());
        expect(await screen.findByRole('complementary', { name: 'Título 2231' })).toBeTruthy();
        expect(document.querySelector('[data-destaque="true"]')?.textContent).toContain('02/12/2026');
        expect(screen.getByRole('link', { name: 'Abrir em Contas a receber' }).getAttribute('href')).toBe(ficha.href);
        expect(screen.getByTestId('chat-da-jana')).toBe(conversa);
        // as abas estão na barra de cima: "Esconder o painel" volta ao painel de antes ([W] 2026-12-18)
        fireEvent.click(screen.getByRole('button', { name: 'Esconder o painel' }));
        expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
      });

      it('sem permissão avisa; com falha deixa tentar de novo', async () => {
        responde({ ok: false, status: 404 });
        com([cartao(1, { ligadas: [titulo(7)] })]);
        tocar(7);
        expect(await screen.findByText(/Não encontrei este registro/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Voltar' })).toBeNull();
        cleanup();
        responde({ ok: false, status: 500 });
        com([cartao(1, { ligadas: [titulo(7)] })]);
        tocar(7);
        await screen.findByText('Não consegui abrir agora.');
        responde({ ok: true, status: 200, json: async () => ficha });
        clicar('Tentar de novo');
        expect(await screen.findByText('Título 2231')).toBeTruthy();
      });

      // Vários títulos viram um botão só (UC-JUNICA-97, jana-tela-unica-titulos.test.tsx).
      it('muitos registros: mostra cinco e o resto a pedido', () => {
        com([cartao(1, { ligadas: [1, 2, 3, 4, 5, 6, 7].map((id) => ({ tipo: 'produto', id, rotulo: `Lona ${id}`, valor: null, destaque: 'estoque' })) })]);
        expect(screen.getAllByRole('button', { name: /^Lona/ })).toHaveLength(5);
        clicar('Mais 2');
        expect(screen.getAllByRole('button', { name: /^Lona/ })).toHaveLength(7);
      });
    });

    describe('UC-JUNICA-23: os registros abertos ao lado ficam em abas, por conversa', () => {
      const reg = (id: number) => ({ tipo: 'titulo', id, rotulo: `Título ${id}`, valor: 100 + id, destaque: null });
      const fichas = () => {
        const f = vi.fn((url: string) => Promise.resolve({
          ok: true, status: 200,
          json: async () => ({ caminho: 'Finanças', titulo: `Ficha ${url.split('/').pop()}`, href: '/x', rotuloDoLink: 'Abrir', campos: [] }),
        }));
        vi.stubGlobal('fetch', f);
      };
      const tocar = (id: number) => fireEvent.click(screen.getByRole('button', { name: new RegExp(`^Título ${id} de`) }));
      const abas = () => screen.queryAllByRole('tab').map((t) => t.textContent + (t.getAttribute('aria-selected') === 'true' ? '*' : ''));
      const props = (conversa: number) => ({ ...dono, envioLigado: true, propostas: [cartao(1, { ligadas: [1, 2, 3, 4].map(reg) })], conversa: { id: conversa, titulo: 'C', status: 'ativa' } });
      const tela = (conversa: number) => <TelaUnica {...(base as never)} {...(props(conversa) as never)} />;

      it('até três, no fim da barra de cima: a quarta tira a mais antiga e o mesmo registro volta à aba que já existe', async () => {
        fichas();
        render(tela(1));
        tocar(1);
        expect(abas()).toEqual(['Título 1*']);
        expect(screen.getByRole('banner').contains(screen.getByRole('tab'))).toBe(true);
        expect(screen.queryByRole('button', { name: /^Fechar Ficha/ })).toBeNull();
        [2, 3, 4].forEach(tocar);
        expect(abas()).toEqual(['Título 2', 'Título 3', 'Título 4*']);
        expect(screen.getByRole('tablist', { name: 'Abertos ao lado' })).toBeTruthy();
        tocar(3);
        expect(abas()).toEqual(['Título 2', 'Título 3*', 'Título 4']);
        expect(await screen.findByRole('complementary', { name: 'Ficha 3' })).toBeTruthy();
      });

      it('fechar a aba à vista mostra a vizinha; tocar nela leva ao painel e "Esconder o painel" esconde', async () => {
        fichas();
        render(tela(1));
        tocar(1);
        tocar(2);
        fireEvent.click(document.querySelector('[data-fechar-aba="titulo-2"]')!);
        expect(abas()).toEqual(['Título 1*']);
        expect(await screen.findByRole('complementary', { name: 'Ficha 1' })).toBeTruthy();
        // [W] 2026-12-18: a aba à vista não esconde mais; o foco vai ao conteúdo do painel.
        fireEvent.click(screen.getByRole('tab', { name: /Título 1/ }));
        expect(screen.getByRole('complementary', { name: 'Ficha 1' })).toBeTruthy();
        expect(document.activeElement?.id).toBe('jana-lado-conteudo');
        fireEvent.click(screen.getByRole('button', { name: 'Esconder o painel' }));
        expect(screen.queryByRole('complementary')).toBeNull();
        expect(abas()).toEqual(['Título 1']);
        expect(screen.queryByRole('button', { name: 'Esconder o painel' })).toBeNull();
      });

      it('largo, abrir leva o foco à aba à vista (o título é só do leitor de tela) e Esc nela fecha o painel', async () => {
        fichas();
        render(tela(1));
        tocar(1);
        const aba = screen.getByRole('tab', { selected: true });
        await waitFor(() => expect(document.activeElement).toBe(aba));
        fireEvent.keyDown(aba, { key: 'Escape' });
        expect(screen.queryByRole('complementary')).toBeNull();
      });

      it('os botões de cima mostram o nome sem abas e ficam só com o ícone quando há abas', () => {
        fichas();
        render(tela(1));
        const tarefas = () => screen.getByRole('button', { name: /^Tarefas/ });
        expect(tarefas().textContent).toContain('Tarefas');
        tocar(1);
        expect(tarefas().textContent).not.toContain('Tarefas');
        expect(tarefas().getAttribute('title')).toMatch(/^Tarefas/);
      });

      it('pelo teclado: só a aba à vista entra no Tab, as setas trocam e Delete fecha', () => {
        fichas();
        render(tela(1));
        [1, 2, 3].forEach(tocar);
        expect(screen.getAllByRole('tab').map((t) => t.getAttribute('tabindex'))).toEqual(['-1', '-1', '0']);
        fireEvent.keyDown(screen.getByRole('tab', { selected: true }), { key: 'ArrowRight' });
        expect(abas()).toEqual(['Título 1*', 'Título 2', 'Título 3']);
        fireEvent.keyDown(screen.getByRole('tab', { selected: true }), { key: 'ArrowLeft' });
        expect(abas()).toEqual(['Título 1', 'Título 2', 'Título 3*']);
        fireEvent.keyDown(screen.getByRole('tab', { selected: true }), { key: 'Delete' });
        expect(abas()).toEqual(['Título 1', 'Título 2*']);
        expect(screen.getByRole('tabpanel').id).toBe('jana-lado-conteudo');
      });

      it('cada conversa guarda as suas abas, como cada sessão no Claude Code', () => {
        fichas();
        const { rerender } = render(tela(1));
        tocar(1);
        tocar(2);
        rerender(tela(2));
        expect(abas()).toEqual([]);
        expect(screen.queryByRole('complementary')).toBeNull();
        tocar(3);
        tocar(4);
        expect(abas()).toEqual(['Título 3', 'Título 4*']);
        rerender(tela(1));
        expect(abas()).toEqual(['Título 1', 'Título 2*']);
      });

      describe('UC-JUNICA-67: as abas de cada conversa voltam depois que a página é montada de novo', () => {
        // Visita inteira (Nova conversa, recarregar, chegar de outra tela): a página desmonta de verdade.
        const remontar = (atual: { unmount: () => void }, conversa: number) => {
          atual.unmount();
          return render(tela(conversa));
        };

        it('UC-JUNICA-67: trocar de conversa por visita inteira e voltar traz as abas dela, escondidas, e a aba abre a ficha', async () => {
          fichas();
          let pagina = render(tela(1));
          tocar(1);
          tocar(2);
          pagina = remontar(pagina, 2);
          expect(abas()).toEqual([]);
          tocar(3);
          pagina = remontar(pagina, 1);
          expect(abas()).toEqual(['Título 1', 'Título 2']);
          expect(screen.queryByRole('complementary')).toBeNull();
          fireEvent.click(screen.getByRole('tab', { name: /Título 2/ }));
          expect(abas()).toEqual(['Título 1', 'Título 2*']);
          expect(await screen.findByRole('complementary', { name: 'Ficha 2' })).toBeTruthy();
          remontar(pagina, 2);
          expect(abas()).toEqual(['Título 3']);
        });

        it('UC-JUNICA-67: no celular, depois de montar de novo, "Tela" volta à última vista', async () => {
          fichas();
          const pagina = render(tela(1));
          tocar(1);
          tocar(2);
          tocar(1);
          pagina.unmount();
          largura = 375;
          window.innerWidth = 375;
          render(tela(1));
          expect(screen.queryByRole('complementary')).toBeNull();
          fireEvent.click(screen.getByRole('button', { name: 'Voltar à tela. Abertas: 2' }));
          expect(await screen.findByRole('complementary', { name: 'Ficha 1' })).toBeTruthy();
        });

        it('UC-JUNICA-67: guarda só o que a aba mostra, na aba do navegador; guardado estragado é ignorado', () => {
          fichas();
          render(tela(1));
          tocar(1);
          const guardado = window.sessionStorage.getItem('oimpresso.jana.abas') ?? '';
          expect(JSON.parse(guardado)).toEqual({ 1: { abas: [{ tipo: 'titulo', id: 1, rotulo: 'Título 1' }], ultima: 'titulo-1' } });
          expect(window.localStorage.getItem('oimpresso.jana.abas')).toBeNull();
          fireEvent.click(document.querySelector('[data-fechar-aba="titulo-1"]')!);
          expect(window.sessionStorage.getItem('oimpresso.jana.abas')).toBeNull();
          cleanup();
          window.sessionStorage.setItem('oimpresso.jana.abas', '{"1":{"abas":[{"tipo":"titulo","id":"x"}]}');
          render(tela(1));
          expect(abas()).toEqual([]);
          cleanup();
          window.sessionStorage.setItem('oimpresso.jana.abas', 'não é json');
          render(tela(1));
          expect(abas()).toEqual([]);
        });
      });
    });

    it('UC-JUNICA-17: o cliente abre ao lado pela lista de Tarefas, sem destaque quando nenhum dado dele pesou', async () => {
      const f = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({
        caminho: 'Cadastro › Clientes', titulo: 'Fictício', href: '/cliente/5', rotuloDoLink: 'Abrir em Clientes',
        campos: [{ chave: 'ultima_compra', rotulo: 'Última compra', valor: '02/12/2026' }],
      }) });
      vi.stubGlobal('fetch', f);
      const cliente = { tipo: 'cliente', id: 5, rotulo: 'Cliente: Fictício', valor: null, destaque: null };
      com([cartao(1, { aviso: null, ligadas: [cliente] })]);
      clicar('Tarefas, 3 em aberto, 3 para hoje');
      fireEvent.click(screen.getByRole('button', { name: /^Cobrar cliente 1/ }));
      clicar('Cliente: Fictício');
      expect(f).toHaveBeenCalledWith('/ia/unica/ficha/cliente/5', expect.anything());
      expect((await screen.findByRole('link', { name: 'Abrir em Clientes' })).getAttribute('href')).toBe('/cliente/5');
      expect(document.querySelector('[data-destaque]')).toBeNull();
      expect(screen.queryByText(/O destaque é o dado/)).toBeNull();
      clicar('Tarefas, 3 em aberto, 3 para hoje');
      expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
    });

    it('UC-JUNICA-18: a OS atrasada abre ao lado pela conversa, com o prazo em destaque', async () => {
      const f = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({
        caminho: 'Produção › Quadro', titulo: 'OP 4', href: '/producao/ordens/4', rotuloDoLink: 'Abrir na Produção',
        campos: [{ chave: 'prazo', rotulo: 'Prazo', valor: '14/12/2026' }, { chave: 'etapa', rotulo: 'Etapa', valor: 'Impressão' }],
      }) });
      vi.stubGlobal('fetch', f);
      com([cartao(1, { ligadas: [{ tipo: 'op', id: 4, rotulo: 'OP 4', valor: null, destaque: 'prazo' }] })]);
      clicar('OP 4');
      expect(f).toHaveBeenCalledWith('/ia/unica/ficha/op/4', expect.anything());
      expect(await screen.findByRole('link', { name: 'Abrir na Produção' })).toBeTruthy();
      expect(document.querySelector('[data-destaque]')?.textContent).toContain('14/12/2026');
    });

    it('UC-JUNICA-20: a decisão de caixa abre a projeção com o gráfico e o pior dia em destaque', async () => {
      const f = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({
        caminho: 'Finanças › Fluxo de caixa', titulo: 'Caixa dos próximos 30 dias', href: '/financeiro/fluxo', rotuloDoLink: 'Abrir em Fluxo de caixa',
        campos: [{ chave: 'pior_dia', rotulo: 'Dia mais apertado', valor: '17/12, com 10' }],
        serie: [{ rotulo: '14/12', valor: 20 }, { rotulo: '15/12', valor: 10 }],
      }) });
      vi.stubGlobal('fetch', f);
      com([cartao(1, { ligadas: [{ tipo: 'caixa', id: 30, rotulo: 'Caixa previsto', valor: null, destaque: 'pior_dia' }] })]);
      clicar('Caixa previsto');
      expect(f).toHaveBeenCalledWith('/ia/unica/ficha/caixa/30', expect.anything());
      expect(await screen.findByRole('group', { name: 'Saldo previsto, dia a dia' })).toBeTruthy();
      expect(document.querySelector('[data-destaque]')?.textContent).toContain('17/12');
    });

    it('UC-JUNICA-20: em Metas, o botão do caixa só aparece para quem pode ver o fluxo de caixa', async () => {
      const f = vi.fn().mockResolvedValue({ ok: false, status: 404 });
      vi.stubGlobal('fetch', f);
      const { unmount } = montar({ ehDono: false });
      fireEvent.click(screen.getByRole('button', { name: /^Ajustes/ }));
      clicar('Metas');
      expect(screen.queryByRole('button', { name: 'Caixa da semana' })).toBeNull();
      unmount();
      montar({ ehDono: false, podeVerCaixa: true }); // volta em Metas: o painel fica guardado
      clicar('Caixa da semana');
      expect(f).toHaveBeenCalledWith('/ia/unica/ficha/caixa/7', expect.anything());
    });

    it('UC-JUNICA-11: Depois não decide sozinho; adiar e não fazer ficam dentro dele', () => {
      com([cartao(1)]);
      clicar('Depois');
      expect(router.post).not.toHaveBeenCalled();
      expect(screen.getByRole('button', { name: 'Não fazer' })).toBeTruthy();
      clicar('Daqui a uma semana');
      expect(corpo()).toMatchObject({ decisao: 'parquear', preparado_hash: null });
    });

    it('UC-JUNICA-11: com o envio desligado ou em pausa, o botão não promete mandar', () => {
      com([cartao(1)], { envioLigado: false });
      expect(screen.queryByRole('button', { name: 'Sim, mandar' })).toBeNull();
      expect(screen.getByText('O envio está desligado: nada sai.')).toBeTruthy();
      cleanup();
      com([cartao(1)], { emPausa: true });
      expect(screen.getByRole('button', { name: 'Sim, aprovar' })).toBeTruthy();
    });

    it('UC-JUNICA-12: o que não é de hoje espera "Ver agora"', () => {
      com([cartao(1, { aviso: 'lista' })]);
      expect(screen.queryByText('Cobrar cliente 1')).toBeNull();
      clicar('Ver agora');
      expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
    });

    it('UC-JUNICA-15: o cartão que a pessoa pediu abre na conversa, na frente da fila, e espera o sim', () => {
      com([cartao(1), cartao(2, { aviso: 'nenhum' })]);
      clicar('Pedir cobrança');
      expect(screen.getByRole('heading', { name: 'Cobrar cliente 2' })).toBeTruthy();
      expect(screen.queryByText(/Cobrar cliente 1/)).toBeNull();
      expect(router.post).not.toHaveBeenCalled();
      clicar('Sim, mandar');
      expect(router.post).toHaveBeenCalledWith('/forja/motor/2/decidir', expect.anything(), expect.anything());
      // A próxima pergunta recolhe também o cartão pedido, sem perdê-lo.
      clicar('Mandar pergunta');
      expect(screen.getByText('Espera você: Cobrar cliente 2')).toBeTruthy();
    });

    it('UC-JUNICA-12: perguntar recolhe a decisão, e "Voltar à decisão" traz de volta', () => {
      com([cartao(1)]);
      clicar('Mandar pergunta');
      expect(screen.queryByRole('button', { name: 'Sim, mandar' })).toBeNull();
      clicar('Voltar à decisão');
      expect(screen.getByRole('button', { name: 'Sim, mandar' })).toBeTruthy();
    });
  });

  describe('UC-JUNICA-13 e 14: as duas listas e o aviso de término', () => {
    const trabalho = (id: number, estado: string, p: object = {}) => ({
      id, tipo: 'trabalho_longo', origem: 'conversa', titulo: `Tarefa ${id}`, pedido: null, estado, motivo: null, resultado: null,
      proxima_acao: 'Ler as vendas', passos: [], pode_marcar_feito: false, pode_parar: estado === 'trabalhando', pode_retomar: false,
      trabalho_longo: null, criado_em: null, atualizado_em: new Date().toISOString(), ...p,
    });
    const relatorio = { frase: 'Três clientes pararam.', tabelas: [{ titulo: 'Clientes', colunas: ['Nome'], linhas: [['Ana']] }], origens: [], numeros: [], redigido_por: 'regra', barrado: false, parcial: false, propostas: null };
    const feita = (p: object = {}) => trabalho(9, 'feito', { trabalho_longo: { relatorio, cancelado: false, pode_cancelar: false }, ...p });
    const aviso = () => screen.getByRole('status', { name: 'O que a Jana terminou' });

    it('UC-JUNICA-13: o que espera a pessoa fica em "Com você"; o resto, em "Com a Jana" ou recolhido', () => {
      montar({ ...dono, trabalhos: [trabalho(1, 'precisa_de_voce', { pode_marcar_feito: true }), trabalho(2, 'trabalhando'), feita()] });
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
      const voce = screen.getByRole('region', { name: 'Com você' });
      const jana = screen.getByRole('region', { name: 'Com a Jana' });
      expect(voce.textContent).toContain('Tarefa 1');
      expect(voce.textContent).not.toContain('Tarefa 2');
      expect(jana.textContent).toContain('Tarefa 2');
      expect(jana.textContent).not.toContain('Tarefa 9');
      expect(screen.getByText('Terminadas (1)').closest('details')!.open).toBe(false);
      fireEvent.click(screen.getByRole('button', { name: /^Tarefa 2/ }));
      fireEvent.click(screen.getByRole('button', { name: 'Parar' }));
      expect(router.post).toHaveBeenCalledWith('/forja/motor/gerente/trabalhos/2/parar', {}, expect.anything());
    });

    it('UC-JUNICA-43: o que a pessoa deixou para depois fica à parte, e um toque traz de volta', () => {
      const decidida = (id: number, status: string) => ({
        id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5, rs_em_jogo: 100,
        chance: 0.5, aviso: 'imediato', status, conta: null, estado: { chave: status, rotulo: status, detalhe: null, proximo: null, precisa_de_voce: false },
        codigo: null, tela: null, mensagem: null,
      });
      montar({ ...dono, decididas: [decidida(1, 'parqueada'), decidida(2, 'aprovada')] });
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
      const depois = screen.getByText('Você deixou para depois (1)').closest('details')!;
      expect(depois.open).toBe(false);
      expect(depois.textContent).toContain('Cobrar cliente 1');
      expect(depois.textContent).not.toContain('Cobrar cliente 2');
      // A adiada não aparece também em "Você já decidiu".
      const ja = screen.getByText('Você já decidiu (1)').closest('details')!;
      expect(ja.textContent).toContain('Cobrar cliente 2');
      expect(ja.textContent).not.toContain('Cobrar cliente 1');
      fireEvent.click(screen.getByRole('button', { name: /Cobrar cliente 1.*toque para trazer agora/ }));
      expect(router.post).toHaveBeenCalledWith('/forja/motor/1/trazer', {}, expect.anything());
    });

    it('UC-JUNICA-44: "Peça uma tarefa" em Tarefas entrega o texto à conversa; com a IA fora, o campo some', () => {
      montar(dono);
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
      const pedir = (t: string) => {
        fireEvent.change(screen.getByRole('textbox', { name: 'Pedir uma tarefa' }), { target: { value: t } });
        fireEvent.click(screen.getByRole('button', { name: 'Pedir uma tarefa' }));
      };
      pedir('Liste quem parou de comprar');
      expect(screen.getByTestId('pedido-de-fora').textContent).toBe('1: Liste quem parou de comprar');
      pedir('Liste quem parou de comprar');
      expect(screen.getByTestId('pedido-de-fora').textContent).toBe('2: Liste quem parou de comprar');
      cleanup();
      montar({ ...dono, iaFora: { motivo: 'sem_credito', desde: new Date().toISOString() } });
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
      expect(screen.queryByRole('textbox', { name: 'Pedir uma tarefa' })).toBeNull();
    });

    it('UC-JUNICA-14: avisa na conversa o que terminou, e "Já vi" vale para a próxima visita', () => {
      montar({ ...dono, trabalhos: [feita(), trabalho(3, 'feito', { tipo: 'aviso' }), trabalho(4, 'parado', { pode_retomar: true })] });
      expect(aviso().textContent).toContain('Terminei: Tarefa 9');
      expect(aviso().textContent).toContain('Três clientes pararam.');
      // Lembrete e tarefa que a própria pessoa parou não são notícia.
      expect(aviso().textContent).not.toMatch(/Tarefa [34]/);
      fireEvent.click(screen.getByRole('button', { name: 'Já vi' }));
      cleanup();
      montar({ ...dono, trabalhos: [feita()] });
      expect(aviso().textContent).toBe('');
    });

    it('UC-JUNICA-14: pergunta só pelas tarefas, sem recarregar a tela', async () => {
      vi.useFakeTimers();
      try {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ trabalhos: [feita()] }) });
        vi.stubGlobal('fetch', fetch);
        montar({ ...dono, trabalhos: [trabalho(9, 'trabalhando')] });
        expect(aviso().textContent).toBe('');
        await act(() => vi.advanceTimersByTimeAsync(30_000));
        expect(fetch).toHaveBeenCalledWith('/ia/unica/trabalhos', expect.anything());
        expect(aviso().textContent).toContain('Terminei: Tarefa 9');
        expect(router.reload).not.toHaveBeenCalled();
        cleanup();
        fetch.mockClear();
        montar({ ehDono: false });
        await act(() => vi.advanceTimersByTimeAsync(300_000));
        expect(fetch).not.toHaveBeenCalled();
      } finally {
        vi.useRealTimers();
      }
    });

    it('UC-JUNICA-14: a planilha não deixa texto virar fórmula', () => {
      const csv = montarPlanilha([{ titulo: 'T', colunas: ['Nome', 'Saldo'], linhas: [['=1+1', '-10,50'], ['A; "B"', '3']] }]);
      expect(csv).toBe('T\r\nNome;Saldo\r\n\'=1+1;-10,50\r\n"A; ""B""";3');
    });
  });

  describe('UC-JUNICA-51: voz e o "+" do campo', () => {
    const mais = () => screen.getByTestId('mais-do-campo').textContent;

    it('UC-JUNICA-51: o "+" tem só o que a Jana atende para esta pessoa, e a voz vai ao campo', () => {
      montar({ ...dono, orcamentoPelaConversa: true });
      expect(mais()).toBe('Fazer um orçamento | Criar um lembrete | Pedir uma tarefa');
      expect(screen.getByText('com voz')).toBeTruthy();
      cleanup();
      montar(dono);
      expect(mais()).toBe('Criar um lembrete | Pedir uma tarefa');
      cleanup();
      montar({ ehDono: false });
      expect(mais()).toBe('sem mais');
    });
  });

  describe('UC-JUNICA-50: comandos no campo', () => {
    const resposta = () => screen.getByTestId('resposta-do-campo').textContent;
    const escrever = (t: string) => fireEvent.click(screen.getByRole('button', { name: `Escrever ${t}` }));

    it('UC-JUNICA-50: "pare" põe em pausa pela rota do botão Pausar, e "volte" só tira quando está em pausa', () => {
      montar(dono);
      escrever('pare');
      expect(router.post).toHaveBeenCalledWith('/forja/motor/pausa', { pausado: true }, expect.anything());
      expect(resposta()).toBe('Parei. Respondo, mas não faço nada sozinha até você mandar voltar.');
      escrever('volte');
      expect(resposta()).toBe('Já estou trabalhando.');
      expect(router.post).toHaveBeenCalledTimes(1);
      cleanup();
      montar({ ...dono, emPausa: true });
      escrever('volte');
      expect(router.post).toHaveBeenLastCalledWith('/forja/motor/pausa', { pausado: false }, expect.anything());
      expect(resposta()).toBe('Voltei a trabalhar.');
    });

    it('UC-JUNICA-50: "aprova" escrito não aprova nada, e o resto vai para a Jana', () => {
      montar(dono);
      escrever('aprova');
      expect(resposta()).toBe('Para aprovar, toque em Sim na mensagem. Assim nada sai por engano.');
      escrever('quem está devendo?');
      expect(resposta()).toBe('vai para a Jana');
      expect(router.post).not.toHaveBeenCalled();
    });

    it('UC-JUNICA-50: quem não é dono não tem comandos no campo', () => {
      montar({ ehDono: false });
      escrever('pare');
      expect(resposta()).toBe('sem comandos');
      expect(router.post).not.toHaveBeenCalled();
    });
  });

  describe('UC-JUNICA-52: "Pedir uma tarefa" no "+" do campo', () => {
    const campoDeTarefa = () => screen.getByRole('textbox', { name: 'Pedir uma tarefa' });

    it('UC-JUNICA-52: abre Tarefas com o foco no campo de pedir, também na segunda vez', async () => {
      montar(dono);
      fireEvent.click(screen.getByRole('button', { name: 'Mais: Pedir uma tarefa' }));
      await waitFor(() => expect(document.activeElement).toBe(campoDeTarefa()));
      (document.activeElement as HTMLElement).blur();
      fireEvent.click(screen.getByRole('button', { name: 'Mais: Pedir uma tarefa' }));
      await waitFor(() => expect(document.activeElement).toBe(campoDeTarefa()));
    });

    it('UC-JUNICA-52: abrir Tarefas pela barra não puxa o foco para o campo de pedir', async () => {
      montar(dono);
      fireEvent.click(screen.getByRole('button', { name: 'Mais: Pedir uma tarefa' }));
      await waitFor(() => expect(document.activeElement).toBe(campoDeTarefa()));
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
      expect(campoDeTarefa()).toBeTruthy();
      await new Promise((ok) => requestAnimationFrame(() => ok(null)));
      expect(document.activeElement).not.toBe(campoDeTarefa());
    });

    it('UC-JUNICA-52: com a IA fora ou para quem não é dono, o "+" não tem "Pedir uma tarefa"', () => {
      montar({ ...dono, iaFora: { motivo: 'sem_credito', desde: new Date().toISOString() } });
      expect(screen.getByTestId('mais-do-campo').textContent).toBe('Criar um lembrete');
      cleanup();
      montar({ ehDono: false });
      expect(screen.queryByRole('button', { name: 'Mais: Pedir uma tarefa' })).toBeNull();
    });
  });

  describe('UC-JUNICA-10: ajustes dos módulos', () => {
    const ajuste = (p: object) => ({ chave: 'x', tipo: 'liga', rotulo: 'Ajuste X', valor: false, ajuda: 'Muda o preço.', pedeConfirmacao: false, min: 0, max: 0, opcoes: {}, ...p });
    const abrir = (...ajustes: object[]) => {
      montar({ ehDono: false, modulos: [{ modulo: 'Manufacturing', nome: 'Fabricação', telaCompleta: '/manufacturing/settings', ajustes }] });
      fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
    };

    it('o ajuste simples salva no toque, e só recarrega os módulos', () => {
      abrir(ajuste({}));
      fireEvent.click(screen.getByRole('switch', { name: 'Ajuste X' }));
      expect(router.post).toHaveBeenCalledTimes(1);
      expect(router.post).toHaveBeenCalledWith('/ia/modulos/Manufacturing/ajustes/x', { valor: true, confirmado: false }, expect.objectContaining({ only: ['modulos'], preserveState: true }));
    });

    it('o que mexe em preço não salva antes do sim, e cancelar não salva nada', () => {
      abrir(ajuste({ pedeConfirmacao: true }));
      fireEvent.click(screen.getByRole('switch', { name: 'Ajuste X' }));
      fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
      expect(router.post).not.toHaveBeenCalled();
      fireEvent.click(screen.getByRole('switch', { name: 'Ajuste X' }));
      fireEvent.click(screen.getByRole('button', { name: 'Sim, mudar' }));
      expect(router.post).toHaveBeenCalledWith('/ia/modulos/Manufacturing/ajustes/x', { valor: true, confirmado: true }, expect.anything());
    });

    it('texto só salva quando mudou', () => {
      abrir(ajuste({ tipo: 'texto', valor: 'OP', max: 50 }));
      const salvar = screen.getByRole('button', { name: 'Salvar Ajuste X' }) as HTMLButtonElement;
      expect(salvar.disabled).toBe(true);
      fireEvent.change(screen.getByRole('textbox', { name: 'Ajuste X' }), { target: { value: 'PROD' } });
      fireEvent.click(salvar);
      expect(router.post).toHaveBeenCalledWith('/ia/modulos/Manufacturing/ajustes/x', { valor: 'PROD', confirmado: false }, expect.anything());
    });

    it('sem módulo para configurar, a seção não aparece', () => {
      montar({ ehDono: false, modulos: [] });
      fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
      expect(screen.queryByText('Módulos')).toBeNull();
    });
  });

  it('UC-JUNICA-69: "Nova conversa" fica dentro do histórico, não na barra', () => {
    montar();
    const barra = document.querySelector('[data-contract="unica-topo"]')!;
    expect(barra.querySelector('[aria-label="Nova conversa"]')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
    const historico = document.querySelector('[data-contract="unica-historico"]')!;
    fireEvent.keyDown(within(historico as HTMLElement).getByRole('button', { name: 'Novo' }), { key: 'Enter' });
    expect(screen.getByRole('menuitem', { name: 'Nova conversa' }).getAttribute('href')).toBe('/ia/conversas/nova?volta=unica');
  });

  describe('UC-JUNICA-21: procurar conversas', () => {
    const conv = (id: string, titulo: string, preview: string | null = null) => ({ id, titulo, unread: 0, origem: 'COPI', status: 'ativa', ativa: false, preview, ultima_em: null });
    const conversas = { fixadas: [], rotinas: [], recentes: [conv('1', 'Conversa de hoje', 'Faltam dois títulos.'), conv('2', 'Cobrança da Escola'), conv('3', 'Pedido de lona')] };
    const abrir = () => {
      montar({ conversas });
      fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
      return screen.getByRole('searchbox', { name: 'Buscar conversas' });
    };

    it('acha pelo que foi dito, no servidor, e mostra o trecho', async () => {
      vi.useFakeTimers();
      const f = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ conversas: [{ id: '1', titulo: 'Conversa de hoje', trecho: '…receber da Escola este mês?' }, { id: '2', titulo: 'Cobrança da Escola', trecho: null }] }) });
      vi.stubGlobal('fetch', f);
      const campo = abrir();
      fireEvent.change(campo, { target: { value: 'escola' } });
      // Antes da resposta, só o título casa.
      expect(screen.queryByText('Conversa de hoje')).toBeNull();
      await act(async () => { await vi.advanceTimersByTimeAsync(300); });
      vi.useRealTimers();
      expect(f).toHaveBeenCalledWith('/ia/unica/conversas/busca?q=escola', expect.anything());
      expect(screen.getByText('Conversa de hoje')).toBeTruthy();
      expect(screen.getByText('…receber da Escola este mês?')).toBeTruthy();
      expect(screen.getByText('Cobrança da Escola')).toBeTruthy();
      expect(screen.queryByText('Pedido de lona')).toBeNull();
    });

    it('uma letra só procura pelo título, sem ir ao servidor; sem resposta, fica o título', async () => {
      vi.useFakeTimers();
      const f = vi.fn().mockRejectedValue(new Error('fora do ar'));
      vi.stubGlobal('fetch', f);
      const campo = abrir();
      fireEvent.change(campo, { target: { value: 'p' } });
      await act(async () => { await vi.advanceTimersByTimeAsync(400); });
      expect(f).not.toHaveBeenCalled();
      fireEvent.change(campo, { target: { value: 'lona' } });
      await act(async () => { await vi.advanceTimersByTimeAsync(400); });
      vi.useRealTimers();
      expect(f).toHaveBeenCalledTimes(1);
      expect(screen.getByText('Pedido de lona')).toBeTruthy();
      expect(screen.queryByText('Conversa de hoje')).toBeNull();
    });
  });

  describe('UC-JUNICA-24: o painel pelo teclado', () => {
    it('abrir leva o foco ao painel; Esc fecha e devolve o foco a quem abriu', () => {
      montar(dono);
      const botao = screen.getByRole('button', { name: 'Tarefas, 3 em aberto, 3 para hoje' });
      botao.focus();
      fireEvent.click(botao);
      expect(document.activeElement).toBe(screen.getByRole('heading', { name: 'Tarefas' }));
      fireEvent.keyDown(document.activeElement!, { key: 'Escape' });
      expect(screen.queryByRole('complementary')).toBeNull();
      expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Tarefas, 3 em aberto, 3 para hoje' }));
    });

    it('Conversas: abrir leva o foco à busca; só o botão fecha, e o foco volta a ele', async () => {
      montar(dono);
      const botao = screen.getByRole('button', { name: 'Conversas' });
      botao.focus();
      fireEvent.click(botao);
      const busca = screen.getByRole('searchbox', { name: 'Buscar conversas' });
      await waitFor(() => expect(document.activeElement).toBe(busca));
      fireEvent.keyDown(busca, { key: 'Escape' });
      expect(document.querySelector('[data-contract="unica-historico"]')).toBeTruthy();
      fireEvent.click(botao);
      expect(document.querySelector('[data-contract="unica-historico"]')).toBeNull();
      expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Conversas' }));
    });

    it('largo, a conversa segue em uso ao lado da lista; estreito, a lista cobre a conversa e Esc fecha', async () => {
      montar(dono);
      fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
      expect(screen.getByTestId('chat-da-jana').closest('[inert]')).toBeNull();
      cleanup();
      largura = 375;
      window.innerWidth = 375;
      montar(dono);
      fireEvent.keyDown(document.body, { code: 'KeyC', altKey: true, shiftKey: true });
      expect(screen.getByTestId('chat-da-jana').closest('[inert]')).not.toBeNull();
      fireEvent.keyDown(await screen.findByRole('searchbox', { name: 'Buscar conversas' }), { key: 'Escape' });
      expect(screen.getByTestId('chat-da-jana').closest('[inert]')).toBeNull();
    });

    it('estreito, com o painel por cima, a conversa sai do Tab e do leitor de tela', () => {
      largura = 375;
      window.innerWidth = 375;
      montar(dono);
      expect(screen.getByTestId('chat-da-jana').closest('[inert]')).toBeNull();
      fireEvent.keyDown(document.body, { code: 'KeyT', altKey: true, shiftKey: true });
      expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
      expect(screen.getByTestId('chat-da-jana').closest('[inert]')).toBeTruthy();
    });

    it('abrir a página com o painel guardado não tira o foco de onde está', () => {
      montar(dono);
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
      cleanup();
      montar(dono);
      expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
      expect(document.activeElement).toBe(document.body);
    });
  });

  describe('UC-JUNICA-27: atalhos de teclado', () => {
    const atalho = (code: string, extra: object = {}) => fireEvent.keyDown(document.body, { code, altKey: true, shiftKey: true, ...extra });

    it('Alt+Shift+T abre e fecha Tarefas, Alt+Shift+A abre Ajustes, Alt+Shift+C abre as conversas', () => {
      montar(dono);
      expect(screen.getByRole('button', { name: 'Tarefas, 3 em aberto, 3 para hoje' }).getAttribute('aria-keyshortcuts')).toBe('Alt+Shift+T');
      atalho('KeyT');
      expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
      atalho('KeyT');
      expect(screen.queryByRole('complementary')).toBeNull();
      cleanup();
      montar({ ehDono: false });
      atalho('KeyA');
      expect(screen.getByRole('complementary', { name: 'Ajustes' })).toBeTruthy();
      atalho('KeyC');
      expect(document.querySelector('[data-contract="unica-historico"]')).toBeTruthy();
    });

    it('sem o Alt+Shift a letra é só letra, e quem não é dono não abre Tarefas', () => {
      montar(dono);
      fireEvent.keyDown(document.body, { code: 'KeyT', key: 't' });
      expect(screen.queryByRole('complementary')).toBeNull();
      atalho('KeyT', { shiftKey: false });
      expect(screen.queryByRole('complementary')).toBeNull();
      cleanup();
      montar({ ehDono: false });
      atalho('KeyT');
      expect(screen.queryByRole('complementary')).toBeNull();
    });
  });

  describe('UC-JUNICA-22: a agenda de hoje em Tarefas', () => {
    const abrirTarefas = (p: object) => {
      montar({ ...dono, ...p });
      fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
    };

    it('com agenda conectada, mostra hora, compromisso e o choque, já aberta', () => {
      abrirTarefas({
        agenda: {
          compromissos: [
            { hora: '09:00', ate: '10:00', titulo: 'Reunião fictícia', choque: false },
            { hora: '14:00', ate: null, titulo: 'Instalação fictícia', choque: true },
            { hora: null, ate: null, titulo: 'Feriado fictício', choque: false },
          ],
        },
      });
      const secao = screen.getByText('Agenda e rotinas (3)').closest('details')!;
      expect(secao.open).toBe(true);
      const agenda = screen.getByRole('list', { name: 'Agenda de hoje' });
      expect(agenda.textContent).toContain('09:00 · Reunião fictícia');
      expect(agenda.textContent).toContain('Até 10:00');
      expect(agenda.textContent).toContain('Cruza com outro compromisso');
      expect(agenda.textContent).toContain('O dia todo');
    });

    it('sem agenda conectada não mostra agenda; sem choque fica fechada', () => {
      abrirTarefas({ agenda: null });
      expect(screen.queryByText(/Agenda e rotinas/)).toBeNull();
      expect(screen.getByText('Lembretes e rotinas (0)')).toBeTruthy();
      cleanup();
      window.localStorage.clear();
      abrirTarefas({ agenda: { compromissos: [] } });
      expect(screen.getByText('Agenda e rotinas (0)').closest('details')!.open).toBe(false);
      expect(screen.getByText('Nada marcado hoje.')).toBeTruthy();
    });
  });

  describe('UC-JUNICA-29 e 30: o registro de que a Jana fala abre ao lado', () => {
    const ficha = (titulo: string) => ({ caminho: 'Algum lugar', titulo, href: '/x', rotuloDoLink: 'Abrir', campos: [] });
    const responde = () => {
      const f = vi.fn().mockImplementation(async (url: string) => ({ ok: true, status: 200, json: async () => ficha(`Ficha de ${url.split('/').slice(-2).join(' ')}`) }));
      vi.stubGlobal('fetch', f);
      return f;
    };
    const tocar = (name: string) => fireEvent.click(screen.getByRole('button', { name }));

    it('chave ligada: a resposta mostra os registros e o clique abre a ficha pela rota que confere a permissão', async () => {
      const f = responde();
      montar({ ehDono: false, telasAoLadoNaConversa: true });
      expect(screen.queryByRole('group', { name: 'Telas ligadas' })).toBeNull();
      tocar('Resposta com registros');
      expect(screen.getByText('Abrir ao lado')).toBeTruthy();
      const conversa = screen.getByTestId('chat-da-jana');
      tocar('Orçamento 12');
      expect(f).toHaveBeenCalledWith('/ia/unica/ficha/orcamento_grafica/12', expect.anything());
      expect(await screen.findByRole('complementary', { name: 'Ficha de orcamento_grafica 12' })).toBeTruthy();
      expect(screen.getByTestId('chat-da-jana')).toBe(conversa);
      // Entra como aba, como qualquer registro aberto ao lado (UC-JUNICA-23).
      expect(screen.getByRole('tab', { name: /Orçamento 12/ })).toBeTruthy();
    });

    it('UC-JUNICA-31: "mostra a OS 4" com uma só: a tela abre sozinha, em aba, pela rota que confere', async () => {
      const f = responde();
      montar({ ehDono: false, telasAoLadoNaConversa: true });
      const conversa = screen.getByTestId('chat-da-jana');
      tocar('Resposta que abre a OS');
      expect(f).toHaveBeenCalledWith('/ia/unica/ficha/os_grafica/4', expect.anything());
      expect(await screen.findByRole('complementary', { name: 'Ficha de os_grafica 4' })).toBeTruthy();
      expect(screen.getByRole('tab', { name: /OS 4/ })).toBeTruthy();
      expect(screen.getByTestId('chat-da-jana')).toBe(conversa);
      // Abre direto na tela do módulo, não no resumo.
      expect((screen.getByTitle('Tela de Ficha de os_grafica 4') as HTMLIFrameElement).getAttribute('src')).toBe('/x?lado=1');
      expect(screen.getByRole('button', { name: 'Tela' }).getAttribute('aria-pressed')).toBe('true');
    });

    it('UC-JUNICA-31: o registro aberto por botão continua no resumo; pedido depois na conversa, a mesma aba passa à tela', async () => {
      responde();
      montar({ ehDono: false, telasAoLadoNaConversa: true });
      tocar('Resposta com registros');
      tocar('OS 4');
      expect(await screen.findByRole('complementary', { name: 'Ficha de os_grafica 4' })).toBeTruthy();
      expect(screen.queryByTitle('Tela de Ficha de os_grafica 4')).toBeNull();

      tocar('Resposta que abre a OS');
      expect(await screen.findByTitle('Tela de Ficha de os_grafica 4')).toBeTruthy();
      expect(screen.getAllByRole('tab', { name: /OS 4/ })).toHaveLength(1);
    });

    it('UC-JUNICA-31: telas ao lado desligadas no servidor, a tela não abre sozinha', () => {
      const f = responde();
      montar({ ehDono: false });
      tocar('Resposta que abre a OS');
      expect(f).not.toHaveBeenCalled();
      expect(screen.queryByRole('complementary')).toBeNull();
    });

    it('chave desligada: nenhum botão a partir da resposta', () => {
      montar({ ehDono: false });
      tocar('Resposta com registros');
      expect(screen.queryByText('Abrir ao lado')).toBeNull();
      expect(screen.queryByRole('button', { name: 'Orçamento 12' })).toBeNull();
    });

    it('o chat só aceita registro com tipo, id inteiro positivo e rótulo; valor e destaque nunca vêm do stream', () => {
      expect(registrosDoFim(undefined)).toEqual([]);
      expect(registrosDoFim([
        { tipo: 'orcamento_grafica', id: 12, rotulo: 'Orçamento 12', valor: 999, destaque: 'valor' },
        { tipo: 'cliente', id: '5', rotulo: 'X' },
        { tipo: 'cliente', id: 0, rotulo: 'X' },
        { tipo: 'cliente', id: 1.5, rotulo: 'X' },
        { id: 3, rotulo: 'X' },
        null,
      ])).toEqual([{ tipo: 'orcamento_grafica', id: 12, rotulo: 'Orçamento 12', valor: null, destaque: null }]);
    });

    describe('UC-JUNICA-40: no celular a tela cobre a conversa', () => {
      const celular = () => {
        largura = 375;
        window.innerWidth = 375;
      };

      it('estreito, a tela abre por cima, a conversa fica viva por baixo e "Voltar à conversa" guarda o que foi digitado', async () => {
        responde();
        celular();
        montar({ ehDono: false, telasAoLadoNaConversa: true });
        const conversa = screen.getByTestId('chat-da-jana');
        const caixa = screen.getByRole('textbox', { name: 'Mensagem para a Jana' }) as HTMLTextAreaElement;
        fireEvent.change(caixa, { target: { value: 'e o prazo da OS 4?' } });
        tocar('Resposta com registros');
        tocar('OS 4');
        const lado = await screen.findByRole('complementary', { name: 'Ficha de os_grafica 4' });
        // Por cima: fora do painel redimensionável, e a conversa sai do Tab e do leitor de tela sem desmontar.
        expect(lado.closest('.absolute.inset-0')).not.toBeNull();
        expect(conversa.closest('[inert]')).not.toBeNull();
        expect(screen.queryByRole('button', { name: 'Fechar Ficha de os_grafica 4' })).toBeNull();
        tocar('Voltar à conversa');
        expect(screen.queryByRole('complementary')).toBeNull();
        expect(screen.getByTestId('chat-da-jana')).toBe(conversa);
        expect(conversa.closest('[inert]')).toBeNull();
        expect((screen.getByRole('textbox', { name: 'Mensagem para a Jana' }) as HTMLTextAreaElement).value).toBe('e o prazo da OS 4?');
      });

      it('a tela escondida continua aberta: "Tela" volta à última vista, sem buscar de novo à toa', async () => {
        const f = responde();
        celular();
        montar({ ehDono: false, telasAoLadoNaConversa: true });
        expect(screen.queryByRole('button', { name: /^Voltar à tela/ })).toBeNull();
        tocar('Resposta com registros');
        tocar('OS 4');
        await screen.findByRole('complementary', { name: 'Ficha de os_grafica 4' });
        tocar('Voltar à conversa');
        tocar('Fictício');
        await screen.findByRole('complementary', { name: 'Ficha de cliente 5' });
        tocar('Voltar à conversa');
        // Duas abertas; a última vista era o cliente.
        tocar('Voltar à tela. Abertas: 2');
        expect(await screen.findByRole('complementary', { name: 'Ficha de cliente 5' })).toBeTruthy();
        // Três fichas; a pergunta dos rascunhos abertos (UC-JUNICA-34) é outra rota.
        expect(f.mock.calls.filter(([u]) => String(u).startsWith('/ia/unica/ficha/'))).toHaveLength(3);
        // Com a tela à vista, o botão some (ela já está aberta).
        expect(screen.queryByRole('button', { name: /^Voltar à tela/ })).toBeNull();
      });

      it('"Tela" volta à que estava à vista, não à mais recente; se ela foi fechada, à mais recente', () => {
        const reg = (tipo: string, id: number) => ({ tipo, id, rotulo: `${tipo} ${id}`, valor: null, destaque: null });
        const os = reg('os_grafica', 4);
        const cli = reg('cliente', 5);
        // Abertas a OS e o cliente; a pessoa volta para a OS e então para a conversa.
        let e = abrirAba(abrirAba(SEM_ABAS, os), cli);
        e = esconder({ ...e, ativa: chaveDe(os) });
        expect(e.ativa).toBeNull();
        expect(reabrir(e).ativa).toBe(chaveDe(os));
        // Esconder de novo, já escondida, não esquece qual era.
        expect(reabrir(esconder(e)).ativa).toBe(chaveDe(os));
        // A OS foi fechada: volta à mais recente que sobrou.
        expect(reabrir(fecharAba(e, chaveDe(os))).ativa).toBe(chaveDe(cli));
        expect(reabrir(SEM_ABAS)).toBe(SEM_ABAS);
      });

      it('largo, nada muda: o painel fica ao lado e fecha pelo X', async () => {
        responde();
        montar({ ehDono: false, telasAoLadoNaConversa: true });
        tocar('Resposta com registros');
        tocar('OS 4');
        const lado = await screen.findByRole('complementary', { name: 'Ficha de os_grafica 4' });
        expect(lado.closest('.absolute.inset-0')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Voltar à conversa' })).toBeNull();
        expect(screen.queryByRole('button', { name: /^Voltar à tela/ })).toBeNull();
      });
    });
  });

  describe('UC-JUNICA-25: a faixa da IA fora', () => {
    it('com a IA fora diz que a Jana não responde, desde quando e por quê, para dono e não dono', () => {
      const desde = new Date();
      desde.setHours(14, 5, 0, 0);
      for (const quem of [dono, { ehDono: false }]) {
        montar({ ...quem, iaFora: { motivo: 'sem_credito', desde: desde.toISOString() } });
        const faixa = document.querySelector('[data-contract="unica-ia-fora"]') as HTMLElement;
        expect(faixa.getAttribute('role')).toBe('alert');
        expect(faixa.textContent).toContain('A Jana não consegue responder agora');
        expect(faixa.textContent).toContain('hoje às 14:05');
        expect(faixa.textContent).toContain('por falta de crédito na conta da IA');
        cleanup();
      }
    });

    it('com a IA fora o campo de mensagem fica travado; com ela respondendo, livre', () => {
      montar({ ...dono, iaFora: { motivo: 'sem_credito', desde: new Date().toISOString() } });
      expect((screen.getByRole('textbox', { name: 'Mensagem para a Jana' }) as HTMLTextAreaElement).disabled).toBe(true);
      cleanup();
      montar({ ...dono, iaFora: null });
      expect((screen.getByRole('textbox', { name: 'Mensagem para a Jana' }) as HTMLTextAreaElement).disabled).toBe(false);
    });

    it('com a IA respondendo não há faixa', () => {
      montar({ ...dono, iaFora: null });
      expect(document.querySelector('[data-contract="unica-ia-fora"]')).toBeNull();
    });

    it('diz hoje, ontem ou a data', () => {
      const agora = new Date(2026, 11, 15, 10, 0);
      expect(quandoParou(new Date(2026, 11, 15, 8, 30).toISOString(), agora)).toBe('hoje às 08:30');
      expect(quandoParou(new Date(2026, 11, 14, 22, 0).toISOString(), agora)).toBe('ontem às 22:00');
      expect(quandoParou(new Date(2026, 11, 10, 14, 5).toISOString(), agora)).toBe('em 10/12 às 14:05');
      expect(quandoParou('lixo', agora)).toBe('');
    });
  });
});

describe('UC-JUNICA-55: Assuntos', () => {
  const assuntos = [
    { id: 1, nome: 'Cobrança', conversa_id: 21, meu: false },
    { id: 2, nome: 'Vendas', conversa_id: 22, meu: false },
    { id: 3, nome: 'Instalações', conversa_id: 23, meu: true },
  ];
  const cartao = {
    id: 1, titulo: 'Cobrar cliente 1', objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
    rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
    detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
    mensagem: { status: 'pronto', texto: 'Olá', hash: 'h1', canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
  };

  it('UC-JUNICA-55: cada assunto com conversa é uma linha da lista; escolher um abre a conversa dele', () => {
    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: null });
    fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
    // Os de partida sem conversa nenhuma só aparecem para quem procura; o criado pela pessoa, sempre.
    const nomes = () => Array.from(document.querySelectorAll('[data-linha^="s:"]')).map((b) => b.getAttribute('data-linha'));
    expect(nomes()).toEqual(['s:3']);
    fireEvent.change(screen.getByRole('searchbox', { name: 'Buscar conversas' }), { target: { value: 'cobranca' } });
    expect(nomes()).toEqual(['s:1']);
    fireEvent.click(document.querySelector('[data-linha="s:1"]')!);
    expect(router.get).toHaveBeenCalledWith('/ia/unica', { conversa: '21' }, expect.objectContaining({ only: expect.arrayContaining(['assunto']) }));
  });

  it('UC-JUNICA-55: sem Assuntos vindos do servidor, as conversas não mostram Assuntos', () => {
    montar({ ehDono: false, assuntosLigados: false, assuntos, assunto: null });
    fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
    expect(document.querySelector('[data-linha^="s:"]')).toBeNull();
    fireEvent.keyDown(screen.getByRole('button', { name: 'Novo' }), { key: 'Enter' });
    expect(screen.queryByRole('menuitem', { name: 'Novo assunto' })).toBeNull();
  });

  it('UC-JUNICA-55: o + abre o nome do assunto (até 24 letras) e cria pelo servidor', () => {
    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: null });
    fireEvent.click(screen.getByRole('button', { name: 'Conversas' }));
    fireEvent.keyDown(screen.getByRole('button', { name: 'Novo' }), { key: 'Enter' });
    fireEvent.click(screen.getByRole('menuitem', { name: 'Novo assunto' }));
    const campo = screen.getByRole('textbox', { name: 'Nome do assunto' }) as HTMLInputElement;
    expect(campo.maxLength).toBe(24);
    fireEvent.change(campo, { target: { value: '  Brindes  ' } });
    fireEvent.submit(campo.closest('form')!);
    expect(router.post).toHaveBeenCalledWith('/ia/unica/assuntos', { nome: 'Brindes' }, expect.anything());
  });

  it('UC-JUNICA-55: dentro do assunto, o nome no topo; só o criado pela pessoa tem Apagar assunto, com confirmação; decisões ficam em Tudo', () => {
    montar({ ...dono, envioLigado: true, propostas: [cartao], assuntosLigados: true, assuntos, assunto: { id: 2, nome: 'Vendas', meu: false } });
    const topo = document.querySelector('[data-contract="jana-topo-do-assunto"]') as HTMLElement;
    expect(topo.textContent).toContain('Vendas');
    expect(screen.queryByRole('button', { name: 'Apagar assunto' })).toBeNull();
    expect(screen.queryByText('Cobrar cliente 1')).toBeNull();
    cleanup();

    montar({ ...dono, envioLigado: true, propostas: [cartao], assuntosLigados: true, assuntos, assunto: { id: 3, nome: 'Instalações', meu: true } });
    fireEvent.click(screen.getByRole('button', { name: 'Apagar assunto' }));
    expect(router.delete).not.toHaveBeenCalled();
    const dialogo = screen.getByRole('alertdialog');
    expect(dialogo.textContent).toContain('As mensagens dele voltam para Tudo.');
    fireEvent.click(within(dialogo).getByRole('button', { name: 'Apagar assunto' }));
    expect(router.delete).toHaveBeenCalledWith('/ia/unica/assuntos/3');
    cleanup();

    montar({ ...dono, envioLigado: true, propostas: [cartao], assuntosLigados: true, assuntos, assunto: null });
    expect(document.querySelector('[data-contract="jana-topo-do-assunto"]')).toBeNull();
    expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
  });

  it('UC-JUNICA-56: o topo do assunto mostra o que combinamos aqui, com Esquecer, e ensina o "lembre que…"', () => {
    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: { id: 3, nome: 'Instalações', meu: true, combinados: [] } });
    const topo = () => document.querySelector('[data-contract="jana-topo-do-assunto"]') as HTMLElement;
    expect(topo().textContent).toContain('Assunto novo. O que você disser aqui fica guardado só aqui.');
    expect(topo().textContent).toContain('diga “lembre que…”');
    expect(screen.queryByRole('list', { name: 'O que combinamos aqui' })).toBeNull();
    cleanup();

    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: { id: 1, nome: 'Cobrança', meu: false, combinados: ['O João só paga no dia 10', 'Boleto só por e-mail'] } });
    const lista = screen.getByRole('list', { name: 'O que combinamos aqui' });
    expect(Array.from(lista.querySelectorAll('li span')).map((s) => s.textContent)).toEqual(['O João só paga no dia 10', 'Boleto só por e-mail']);
    fireEvent.click(screen.getByRole('button', { name: 'Esquecer: Boleto só por e-mail' }));
    expect(router.delete).toHaveBeenCalledWith('/ia/unica/assuntos/1/combinados/1', expect.objectContaining({ only: ['assunto'] }));
  });

  it('UC-JUNICA-75: o topo do assunto mostra a última conversa, com quando, o trecho e o link que rola até ela', () => {
    const cobranca = { id: 1, nome: 'Cobrança', meu: false, combinados: [] };
    const ultima = { mensagem_id: 41, quando: 'ontem', pergunta: 'O cliente 7 pagou?', resposta: 'Ainda não.' };
    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: cobranca, ultimaDoAssunto: ultima });
    const linha = document.querySelector('[data-contract="jana-ultima-do-assunto"]') as HTMLElement;
    expect(linha.textContent).toContain('Última conversa, ontem: “O cliente 7 pagou?” Ainda não.');
    // "Abrir conversa" rola até a pergunta, que está na própria conversa do assunto.
    const alvo = document.createElement('div');
    alvo.setAttribute('data-mensagem-id', '41');
    alvo.scrollIntoView = vi.fn();
    document.body.appendChild(alvo);
    fireEvent.click(within(linha).getByRole('button', { name: 'Abrir conversa' }));
    expect(alvo.scrollIntoView).toHaveBeenCalled();
    alvo.remove();
    cleanup();

    // Sem conversa de um dia anterior (ou antes de a parte chegar), a linha não aparece.
    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: cobranca, ultimaDoAssunto: null });
    expect(document.querySelector('[data-contract="jana-ultima-do-assunto"]')).toBeNull();
  });

  it('UC-JUNICA-57: no assunto, o campo recebe a dica dele, ou nenhuma; em Tudo, a de sempre', () => {
    const dica = () => screen.getByTestId('dica-do-campo').textContent;
    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: { id: 1, nome: 'Vendas', meu: false, combinados: [], dica: 'Faça um relatório das vendas do mês' } });
    expect(dica()).toBe('Faça um relatório das vendas do mês');
    cleanup();

    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: { id: 1, nome: 'Cobrança', meu: false, combinados: [], dica: null } });
    expect(dica()).toBe('sem dica');
    cleanup();

    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: null });
    expect(dica()).toBe('a de Tudo');
  });

  it('UC-JUNICA-59: no assunto, só as decisões dos tipos dele, com a contagem no topo e sem a abertura do dia', () => {
    const aprovar = { ...cartao, id: 2, titulo: 'Aprovar pagamento 2', acao: 'aprovar_pagamento', mensagem: { ...cartao.mensagem, hash: 'h2' } };
    const topo = () => (document.querySelector('[data-contract="jana-topo-do-assunto"]') as HTMLElement).textContent;
    const cobranca = { id: 1, nome: 'Cobrança', meu: false, combinados: [], decisoes: ['cobrar_cliente', 'lembrar_antes_vencimento'] };
    montar({ ...dono, envioLigado: true, propostas: [aprovar, cartao], assuntosLigados: true, assuntos, assunto: cobranca });
    expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
    expect(screen.queryByText('Aprovar pagamento 2')).toBeNull();
    expect(topo()).toContain('1 decisão espera você neste assunto.');
    expect(screen.queryByText('Como estão as metas')).toBeNull();
    cleanup();

    // Nenhum tipo do assunto na fila: o topo diz que nada espera.
    montar({ ...dono, envioLigado: true, propostas: [aprovar], assuntosLigados: true, assuntos, assunto: cobranca });
    expect(screen.queryByText('Aprovar pagamento 2')).toBeNull();
    expect(topo()).toContain('Nada esperando você neste assunto.');
    cleanup();

    // Em Tudo, todas, com a abertura.
    montar({ ...dono, envioLigado: true, propostas: [aprovar, cartao], assuntosLigados: true, assuntos, assunto: null });
    expect(screen.getByText('Aprovar pagamento 2')).toBeTruthy();
    expect(screen.getByText('Como estão as metas')).toBeTruthy();
    cleanup();

    // Quem não decide não vê contagem.
    montar({ ehDono: false, assuntosLigados: true, assuntos, assunto: cobranca });
    expect(topo()).toContain('Só as mensagens deste assunto ficam aqui.');
  });
});

describe('UC-JUNICA-58: Registro em Ajustes', () => {
  it('UC-JUNICA-58: quem não é dono não vê o Registro, mesmo se ele vier', () => {
    montar({ ehDono: false, registro: [{ id: 1, quando: '2026-12-16T09:12:00-03:00', tipo: 'Cobrança', oque: '', quem: 'Você', onde: 'na tela', desfeita: false }] });
    fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
    expect(screen.getByRole('complementary', { name: 'Ajustes' })).toBeTruthy();
    expect(document.querySelector('[data-contract="jana-registro"]')).toBeNull();
  });
});

describe('UC-JUNICA-54: Artefatos', () => {
  const tabela = { titulo: 'Ordens de serviço', colunas: ['Ordem', 'Atraso'], linhas: [['OS 1', '2 dias']] };
  const relatorio = (frase: string, tabelas = [tabela]) => ({
    frase, tabelas, origens: [], numeros: [], redigido_por: 'regra', barrado: false, parcial: false, propostas: null,
  });
  const artefatos = [
    { id: 9, titulo: 'OS atrasadas e por quê', terminado_em: '2026-12-15T16:40:00-03:00', novo: true, relatorio: relatorio('4 OS atrasadas.') },
    { id: 8, titulo: 'Clientes parados', terminado_em: '2026-12-10T09:00:00-03:00', novo: true, relatorio: relatorio('2 clientes parados.', []) },
    { id: 5, titulo: 'Compras por fornecedor', terminado_em: '2026-12-01T09:00:00-03:00', novo: false, relatorio: relatorio('3 fornecedores.') },
  ];

  it('UC-JUNICA-54: na barra entre Tarefas e Ajustes, com quantos são novos; quem não é dono não vê', () => {
    montar({ ...dono, artefatosLigados: true, artefatos });
    const grupo = screen.getByRole('group', { name: 'Abrir ao lado' });
    const nomes = Array.from(grupo.querySelectorAll('button')).map((b) => b.getAttribute('aria-label'));
    expect(nomes).toEqual(['Tarefas, 3 em aberto, 3 para hoje', 'Artefatos, 2 novos', 'Ajustes']);
    cleanup();
    window.localStorage.setItem('oimpresso.jana.lado', 'artefatos');
    montar({ ehDono: false, artefatosLigados: true, artefatos });
    expect(screen.queryByRole('button', { name: /^Artefatos/ })).toBeNull();
    expect(screen.queryByRole('complementary')).toBeNull();
  });

  it('UC-JUNICA-54: lista o mais novo primeiro com "Novo"; abrir mostra o resultado e tira o "Novo" no servidor', () => {
    montar({ ...dono, artefatosLigados: true, artefatos });
    fireEvent.click(screen.getByRole('button', { name: 'Artefatos, 2 novos' }));
    const lista = screen.getByRole('list', { name: 'Artefatos' });
    const itens = Array.from(lista.querySelectorAll('li')).map((li) => li.textContent);
    expect(itens[0]).toContain('OS atrasadas e por quê');
    expect(itens[0]).toContain('Novo');
    expect(itens[2]).not.toContain('Novo');

    fireEvent.click(screen.getByRole('button', { name: /OS atrasadas e por quê/ }));
    expect(router.post).toHaveBeenCalledWith('/forja/motor/artefatos/9/aberto', {}, expect.objectContaining({ preserveScroll: true }));
    expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('4 OS atrasadas.');
    expect(screen.getByRole('button', { name: 'Baixar planilha' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Corrigir|Pedir uma mudança|Cancelar este trabalho/ })).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Artefatos' }));
    vi.mocked(router.post).mockClear();
    fireEvent.click(screen.getByRole('button', { name: /Compras por fornecedor/ }));
    expect(router.post).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-54: sem Artefatos ligado no servidor, o dono não vê Artefatos, nem guardado da visita anterior', () => {
    window.localStorage.setItem('oimpresso.jana.lado', 'artefatos');
    montar({ ...dono, artefatosLigados: false, artefatos });
    expect(screen.queryByRole('button', { name: /^Artefatos/ })).toBeNull();
    expect(screen.queryByRole('complementary')).toBeNull();
  });

  it('UC-JUNICA-54: sem nada pronto, diz onde vai aparecer; sem tabela, sem planilha', () => {
    montar({ ...dono, artefatosLigados: true, artefatos: [] });
    fireEvent.click(screen.getByRole('button', { name: 'Artefatos' }));
    expect(screen.getByText(/Ainda não tem nada pronto/)).toBeTruthy();
    cleanup();
    window.localStorage.clear(); // senão Artefatos já abre, guardado da visita anterior
    montar({ ...dono, artefatosLigados: true, artefatos: [artefatos[1]] });
    fireEvent.click(screen.getByRole('button', { name: 'Artefatos, 1 novo' }));
    fireEvent.click(screen.getByRole('button', { name: /Clientes parados/ }));
    expect(screen.queryByRole('button', { name: 'Baixar planilha' })).toBeNull();
  });

  describe('UC-JUNICA-68: o aviso "Terminei" abre o arquivo em Artefatos', () => {
    const terminou = (id: number, titulo: string, p: object = {}) => ({
      id, tipo: 'trabalho_longo', origem: 'conversa', titulo, pedido: null, estado: 'feito', motivo: null, resultado: null,
      proxima_acao: '', passos: [], pode_marcar_feito: false, pode_parar: false, pode_retomar: false,
      trabalho_longo: { relatorio: relatorio('4 OS atrasadas.'), cancelado: false, pode_cancelar: false },
      artefato_id: id, criado_em: null, atualizado_em: new Date().toISOString(), ...p,
    });
    const aviso = () => screen.getByRole('status', { name: 'O que a Jana terminou' });

    it('UC-JUNICA-68: "Abrir o arquivo" marca aberto no servidor e põe o arquivo numa aba, como na lista', () => {
      montar({ ...dono, artefatosLigados: true, artefatos, trabalhos: [terminou(9, 'OS atrasadas e por quê')] });
      expect(aviso().textContent).toContain('Terminei: OS atrasadas e por quê');
      // O resultado mora no arquivo: o aviso não repete "Ver o resultado".
      expect(within(aviso()).queryByRole('button', { name: 'Ver o resultado' })).toBeNull();
      fireEvent.click(within(aviso()).getByRole('button', { name: 'Abrir OS atrasadas e por quê em Artefatos' }));
      expect(router.post).toHaveBeenCalledWith('/forja/motor/artefatos/9/aberto', {}, expect.objectContaining({ preserveScroll: true }));
      expect(screen.getByRole('tab').textContent).toBe('OS atrasadas e por quê');
      expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('4 OS atrasadas.');
    });

    it('UC-JUNICA-68: arquivo que acabou de nascer espera a lista voltar, sem dizer "não achei"', () => {
      montar({ ...dono, artefatosLigados: true, artefatos, trabalhos: [terminou(12, 'Vendas por vendedor')] });
      fireEvent.click(within(aviso()).getByRole('button', { name: 'Abrir Vendas por vendedor em Artefatos' }));
      expect(screen.getByRole('status', { name: 'Carregando' })).toBeTruthy();
      expect(screen.queryByText('Não achei mais este arquivo.')).toBeNull();
      // Depois de marcar aberto, busca só a lista de Artefatos.
      const opcoes = vi.mocked(router.post).mock.calls.at(-1)![2] as { onFinish: () => void };
      act(() => opcoes.onFinish());
      expect(router.reload).toHaveBeenCalledWith(expect.objectContaining({ only: ['artefatos'] }));
    });

    it('UC-JUNICA-68: sem arquivo, ou sem Artefatos para a pessoa, o aviso segue com o resultado ali mesmo', () => {
      montar({ ...dono, artefatosLigados: false, artefatos, trabalhos: [terminou(9, 'OS atrasadas e por quê')] });
      expect(within(aviso()).queryByRole('button', { name: /em Artefatos/ })).toBeNull();
      expect(within(aviso()).getByRole('button', { name: 'Ver o resultado' })).toBeTruthy();
      cleanup();
      window.localStorage.clear();
      montar({ ...dono, artefatosLigados: true, artefatos, trabalhos: [terminou(9, 'OS atrasadas e por quê', { artefato_id: null })] });
      expect(within(aviso()).queryByRole('button', { name: /em Artefatos/ })).toBeNull();
      expect(within(aviso()).getByRole('button', { name: 'Ver o resultado' })).toBeTruthy();
    });
  });

  describe('UC-JUNICA-61: o pedido de mudança que acaba destrava o arquivo', () => {
    const mudanca = (estado: string) => ({
      id: 31, tipo: 'mudar_artefato', origem: 'conversa', titulo: 'Mudar o arquivo: OS atrasadas e por quê', pedido: 'Ponha o total no topo.',
      estado, motivo: estado === 'parado' ? 'Não consegui fazer essa mudança só com o que está no arquivo. Ficou como estava.' : null,
      resultado: null, proxima_acao: 'Mudar o arquivo', passos: [], pode_marcar_feito: false, pode_parar: estado !== 'feito', pode_retomar: false,
      trabalho_longo: null, artefato_id: estado === 'feito' ? 9 : null, criado_em: null, atualizado_em: new Date().toISOString(),
    });
    const mudando = artefatos.map((a) => (a.id === 9 ? { ...a, pedir_mudanca: true, mudando: 'Ponha o total no topo.' } : a));

    it.each(['parado', 'feito'])('UC-JUNICA-61: a mudança %s relê só Artefatos, para o painel largar o "está mudando"', async (fim) => {
      vi.useFakeTimers();
      try {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ trabalhos: [mudanca(fim)] }) });
        vi.stubGlobal('fetch', fetch);
        montar({ ...dono, artefatosLigados: true, artefatos: mudando, trabalhos: [mudanca('trabalhando')] });
        expect(router.reload).not.toHaveBeenCalled();
        await act(() => vi.advanceTimersByTimeAsync(30_000));
        expect(fetch).toHaveBeenCalledWith('/ia/unica/trabalhos', expect.anything());
        expect(router.reload).toHaveBeenCalledTimes(1);
        expect(router.reload).toHaveBeenCalledWith({ only: ['artefatos'] });
      } finally {
        vi.useRealTimers();
      }
    });

    it('UC-JUNICA-61: enquanto a Jana ainda muda, ou sem Artefatos para a pessoa, não relê nada', async () => {
      vi.useFakeTimers();
      try {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ trabalhos: [mudanca('trabalhando')] }) });
        vi.stubGlobal('fetch', fetch);
        montar({ ...dono, artefatosLigados: true, artefatos: mudando, trabalhos: [mudanca('trabalhando')] });
        await act(() => vi.advanceTimersByTimeAsync(30_000));
        expect(fetch).toHaveBeenCalled();
        expect(router.reload).not.toHaveBeenCalled();
        cleanup();
        fetch.mockResolvedValue({ ok: true, json: async () => ({ trabalhos: [mudanca('parado')] }) });
        montar({ ...dono, artefatosLigados: false, artefatos: mudando, trabalhos: [mudanca('trabalhando')] });
        await act(() => vi.advanceTimersByTimeAsync(30_000));
        expect(router.reload).not.toHaveBeenCalled();
      } finally {
        vi.useRealTimers();
      }
    });
  });

  describe('UC-JUNICA-62: o arquivo aberto vira aba, como no protótipo', () => {
    const abas = () => screen.queryAllByRole('tab').map((t) => t.textContent + (t.getAttribute('aria-selected') === 'true' ? '*' : ''));

    it('UC-JUNICA-62: abrir o arquivo põe uma aba com o nome dele na barra de cima; Artefatos volta à lista e a aba fica', () => {
      const f = vi.fn();
      vi.stubGlobal('fetch', f);
      // Com a tela ao lado ligada, os registros abertos são conferidos no servidor; o arquivo não entra nisso.
      montar({ ...dono, artefatosLigados: true, telasAoLadoNaConversa: true, artefatos });
      fireEvent.click(screen.getByRole('button', { name: 'Artefatos, 2 novos' }));
      fireEvent.click(screen.getByRole('button', { name: /OS atrasadas e por quê/ }));
      expect(abas()).toEqual(['OS atrasadas e por quê*']);
      expect(screen.getByRole('banner').contains(screen.getByRole('tab'))).toBe(true);
      expect(screen.getByRole('complementary', { name: 'OS atrasadas e por quê' })).toBeTruthy();
      expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('4 OS atrasadas.');
      // Não é registro de módulo: não busca ficha nem rascunho no servidor.
      expect(f.mock.calls.map((c) => String(c[0])).filter((u) => /ficha|rascunhos/.test(u))).toEqual([]);

      fireEvent.click(screen.getByRole('button', { name: 'Artefatos' }));
      expect(screen.getByRole('list', { name: 'Artefatos' })).toBeTruthy();
      expect(abas()).toEqual(['OS atrasadas e por quê']);
    });

    it('UC-JUNICA-66: a resposta que montou um arquivo relê Artefatos, diz "Guardei em Artefatos." e abre a aba dele', () => {
      montar({ ...dono, artefatosLigados: true, artefatos });
      expect(screen.queryByText('Guardei em Artefatos.')).toBeNull();
      fireEvent.click(screen.getByRole('button', { name: 'Resposta que montou o arquivo' }));
      expect(router.reload).toHaveBeenCalledWith({ only: ['artefatos'] });
      fireEvent.click(screen.getByRole('button', { name: 'Abrir OS atrasadas e por quê' }));
      expect(abas()).toEqual(['OS atrasadas e por quê*']);
      expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('4 OS atrasadas.');
    });

    it('UC-JUNICA-66: quem não é dono não vê o aviso do arquivo', () => {
      montar({ ...dono, ehDono: false, artefatosLigados: true, artefatos });
      fireEvent.click(screen.getByRole('button', { name: 'Resposta que montou o arquivo' }));
      expect(screen.queryByText('Guardei em Artefatos.')).toBeNull();
      expect(router.reload).not.toHaveBeenCalledWith({ only: ['artefatos'] });
    });

    it('UC-JUNICA-62: dois arquivos, duas abas; a aba troca o arquivo à vista e o X fecha', () => {
      montar({ ...dono, artefatosLigados: true, artefatos });
      fireEvent.click(screen.getByRole('button', { name: 'Artefatos, 2 novos' }));
      fireEvent.click(screen.getByRole('button', { name: /OS atrasadas e por quê/ }));
      fireEvent.click(screen.getByRole('button', { name: 'Artefatos' }));
      fireEvent.click(screen.getByRole('button', { name: /Compras por fornecedor/ }));
      expect(abas()).toEqual(['OS atrasadas e por quê', 'Compras por fornecedor*']);
      expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('3 fornecedores.');

      fireEvent.click(screen.getByRole('tab', { name: /OS atrasadas e por quê/ }));
      expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('4 OS atrasadas.');

      fireEvent.click(document.querySelector('[data-fechar-aba="artefato-9"]')!);
      expect(abas()).toEqual(['Compras por fornecedor*']);
      expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('3 fornecedores.');
    });
  });
});

describe('UC-JUNICA-85 · quem responde por uma área decide na própria conversa', () => {
  afterEach(cleanup);
  const parte = {
    areas: ['Financeiro'], motivosRecusa: [], envioLigado: true, emPausa: false,
    propostas: [{
      id: 41, titulo: 'Cobrar cliente 41', objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
      rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
      detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
      mensagem: { status: 'pronto', texto: 'Olá', hash: 'h41', canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
    }],
  };

  it('UC-JUNICA-85 · o cartão da área dela aparece na conversa; sem a parte, nada de decisão', () => {
    montar({ ehDono: false, responsavel: parte });
    const chat = screen.getByTestId('chat-da-jana');
    expect(within(chat).getByText('Você responde por financeiro. O resto fica com o dono da empresa.')).toBeTruthy();
    expect(within(chat).getByText('Cobrar cliente 41')).toBeTruthy();
    cleanup();
    montar({ ehDono: false, responsavel: null });
    expect(screen.queryByText('Cobrar cliente 41')).toBeNull();
    expect(screen.queryByText(/Você responde por/)).toBeNull();
  });
});

describe('UC-JUNICA-86 · na conversa do dono, o que está com a equipe espera; o que voltou aparece', () => {
  afterEach(cleanup);
  const cartao = (id: number, comQuem: { nome: string; voltou: boolean; pegou?: boolean }) => ({
    id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
    rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
    detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
    mensagem: { status: 'pronto', texto: 'Olá', hash: `h${id}`, canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
    comQuem,
  });

  it('UC-JUNICA-86 · com a Eliana ainda, não vem; voltou do Rafael, vem dizendo por quê', () => {
    montar({ ...dono, propostas: [cartao(51, { nome: 'Eliana', voltou: false })] });
    expect(screen.queryByText('Cobrar cliente 51')).toBeNull();
    cleanup();
    montar({ ...dono, propostas: [cartao(52, { nome: 'Rafael', voltou: true })] });
    expect(within(screen.getByTestId('chat-da-jana')).getByText('Cobrar cliente 52')).toBeTruthy();
    expect(screen.getByText('Estava com Rafael, que não respondeu desde ontem. Voltou para você.')).toBeTruthy();
  });

  it('UC-JUNICA-86 · pegada no servidor, vem para a conversa do dono mesmo depois de recarregar', () => {
    montar({ ...dono, propostas: [cartao(53, { nome: 'Eliana', voltou: false, pegou: true })] });
    expect(within(screen.getByTestId('chat-da-jana')).getByText('Cobrar cliente 53')).toBeTruthy();
    expect(screen.getByText('Estava com Eliana. Você pegou para decidir.')).toBeTruthy();
  });

  it('UC-JUNICA-86 · "Decidir eu mesmo" grava no servidor e traz a tarefa para a conversa na hora', () => {
    vi.mocked(router.post).mockClear();
    montar({ ...dono, propostas: [cartao(54, { nome: 'Eliana', voltou: false })] });
    expect(screen.queryByText('Cobrar cliente 54')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
    fireEvent.click(within(screen.getByRole('region', { name: 'Com a equipe' })).getByText('Cobrar cliente 54'));
    fireEvent.click(screen.getByRole('button', { name: 'Decidir eu mesmo' }));
    expect(router.post).toHaveBeenCalledWith('/forja/motor/54/pegar', {}, expect.objectContaining({ preserveScroll: true }));
    expect(within(screen.getByTestId('chat-da-jana')).getByText('Cobrar cliente 54')).toBeTruthy();
  });

  it('UC-JUNICA-86 · se o servidor recusar, a tarefa volta para a equipe', () => {
    vi.mocked(router.post).mockClear();
    montar({ ...dono, propostas: [cartao(55, { nome: 'Eliana', voltou: false })] });
    fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
    fireEvent.click(within(screen.getByRole('region', { name: 'Com a equipe' })).getByText('Cobrar cliente 55'));
    fireEvent.click(screen.getByRole('button', { name: 'Decidir eu mesmo' }));
    const opcoes = vi.mocked(router.post).mock.calls.at(-1)![2] as { onError: () => void };
    act(() => opcoes.onError());
    expect(within(screen.getByTestId('chat-da-jana')).queryByText('Cobrar cliente 55')).toBeNull();
  });
});
