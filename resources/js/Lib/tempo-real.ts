// Conexão única de tempo real do layout (Centrifugo). Casos: AppShellV2.casos.md, UC-SHELL-32 a UC-SHELL-34.
//
// O layout abre UMA conexão por aba e repassa cada publicação como evento da janela. Quem precisa
// (a Caixa, o sino, a contagem do menu) escuta o evento; ninguém mais abre conexão própria.
// O servidor inscreve a conexão nos canais que o token lista: a tela não escolhe canal.
import { useEffect } from 'react';
import { router } from '@inertiajs/react';

/** Toda publicação recebida; `detail` é o corpo dela. */
export const TEMPO_REAL_PUBLICACAO = 'tempo-real:publicacao';
/** Manda o sino conferir o número agora. */
export const SINO_ATUALIZAR = 'sino:atualizar';

export interface ConfigDoTempoReal {
  wsUrl: string;
  token: string;
}

type Publicacao = Record<string, unknown>;
interface Cliente {
  on(evento: 'publication', ao: (ctx: { data?: Publicacao }) => void): void;
  connect(): void;
  disconnect(): void;
}

const CONTAGEM_DO_MENU = 'shell.sidebar_counts';
/** A Caixa já recarrega a contagem junto com a lista dela; o layout não repete o pedido. */
const TELA_QUE_JA_RECARREGA = 'Atendimento/CaixaUnificada/Index';
const ESPERA_DA_CONTAGEM_MS = 800;

let conexao: { wsUrl: string; cliente: Cliente | null } | null = null;
let tokenAtual = '';
let telaAtual = '';
let contagemMarcada: ReturnType<typeof setTimeout> | null = null;

/** Pede um token novo ao servidor quando o da conexão vence. */
function renovarToken(): Promise<string> {
  return new Promise((resolve) => {
    let novo = '';
    router.reload({
      only: ['tempo_real'],
      onSuccess: (pagina) => {
        novo = ((pagina.props as { tempo_real?: ConfigDoTempoReal | null }).tempo_real?.token ?? '') as string;
      },
      onFinish: () => {
        if (novo) tokenAtual = novo;
        resolve(novo || tokenAtual);
      },
    });
  });
}

function recarregarContagem(): void {
  if (contagemMarcada !== null) return; // várias mensagens seguidas viram um pedido só
  contagemMarcada = setTimeout(() => {
    contagemMarcada = null;
    if (document.visibilityState !== 'visible' || telaAtual === TELA_QUE_JA_RECARREGA) return;
    router.reload({ only: [CONTAGEM_DO_MENU] });
  }, ESPERA_DA_CONTAGEM_MS);
}

function aoReceber(dados: Publicacao): void {
  window.dispatchEvent(new CustomEvent(TEMPO_REAL_PUBLICACAO, { detail: dados }));
  const tipo = dados.type;
  if (tipo === 'sino') window.dispatchEvent(new Event(SINO_ATUALIZAR));
  if (tipo === 'message.received' || tipo === 'message.sent') recarregarContagem();
}

/** Abre a conexão se ainda não há uma para este endereço. Chamar de novo só atualiza o token guardado. */
export function conectarTempoReal(config: ConfigDoTempoReal | null | undefined): void {
  if (!config?.wsUrl || !config.token) return;
  tokenAtual = config.token;
  if (conexao?.wsUrl === config.wsUrl) return;
  desligarTempoReal();
  const esta: { wsUrl: string; cliente: Cliente | null } = { wsUrl: config.wsUrl, cliente: null };
  conexao = esta;
  void import('centrifuge')
    .then(({ Centrifuge }) => {
      if (conexao !== esta) return; // desligada enquanto o pacote carregava
      const cliente = new Centrifuge(esta.wsUrl, { token: tokenAtual, getToken: renovarToken }) as unknown as Cliente;
      cliente.on('publication', (ctx) => aoReceber(ctx.data ?? {}));
      cliente.connect();
      esta.cliente = cliente;
    })
    .catch(() => {
      if (conexao === esta) conexao = null; // sem o pacote as telas seguem conferindo sozinhas
    });
}

export function desligarTempoReal(): void {
  conexao?.cliente?.disconnect();
  conexao = null;
  if (contagemMarcada !== null) clearTimeout(contagemMarcada);
  contagemMarcada = null;
}

/** Usado pelo layout: mantém a conexão da aba e sabe em que tela a pessoa está. */
export function useTempoRealDoLayout(config: ConfigDoTempoReal | null | undefined, tela: string): void {
  const wsUrl = config?.wsUrl;
  const token = config?.token;
  useEffect(() => {
    telaAtual = tela;
  }, [tela]);
  useEffect(() => {
    if (wsUrl && token) conectarTempoReal({ wsUrl, token });
  }, [wsUrl, token]);
}
