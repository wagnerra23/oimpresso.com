// Tipos e ajudas da tela /forja/motor, divididos entre os componentes.

import type { TrabalhoLongoNaTela } from './ResultadoDoTrabalhoLongo';

export type Mensagem = {
  // pronto = montada agora (proposta); registro = guardada na tarefa decidida; o resto = não deu para montar.
  status: 'pronto' | 'registro' | 'dispensada' | 'erro' | string;
  motivo?: string | null;
  canal?: string;
  destinatario?: { nome: string; celular: string | null };
  texto?: string;
  hash?: string;
  marca_link?: string | null;
  valores?: string[];
  tom?: 'padrao' | 'formal' | 'amigavel' | string;
  na_lista?: boolean;
  limite?: number;
  editada?: boolean;
  // Recado a fornecedor, funcionário ou parceiro (onda B): para quem vai, a chave do tipo e o texto
  // todo do dono (sem valores travados). escolher_destinatario = o dono escolhe a pessoa antes.
  para?: 'fornecedor' | 'funcionario' | 'parceiro' | string | null;
  para_rotulo?: string | null;
  envio_ligado?: boolean;
  livre?: boolean;
  redigido_por?: 'regra' | 'ia' | string;
  candidatos?: Candidato[];
  // Quem está no cartão agora (`tipo:id`), para a escolha "Quem recebe" (UC-JUNICA-46).
  escolhido?: string | null;
  // Onda C: o que o gerente já ajustou ao jeito de escrever do dono (vazio = texto no jeito padrão).
  jeito?: string[];
};

export type Candidato = { tipo: string; id: number; nome: string; rotulo: string };

// As chaves do envio de recados por tipo de pessoa (separadas da do cliente).
export type EnvioPessoas = {
  sistema: boolean;
  tipos: { tipo: string; rotulo: string; ligado: boolean }[];
};

export type EstadoDoCartao = {
  chave: 'para_decidir' | 'parqueada' | 'recusada' | 'na_fila' | 'feito' | 'esperando' | 'resolvido' | 'parado' | string;
  rotulo: string;
  detalhe: string | null;
  // O próximo passo em palavras simples (sempre preenchido nas telas novas).
  proximo: string | null;
  valor: number | null;
  // true quando o próximo passo é do dono; false quando o motor acompanha sozinho.
  precisa_de_voce?: boolean;
};

// Pergunta pronta (SugestoesDoDono): o botão mostra o rótulo e manda a pergunta para a conversa.
export type Sugestao = { chave: string; rotulo: string; pergunta: string; detalhe: string };

// Botão de uma resposta da conversa. Nenhum decide nada: ver_cartao rola até o cartão (aprovar é
// lá), perguntar manda outra pergunta para a conversa, abrir vai para uma tela do motor.
export type AcaoDaConversa =
  | { tipo: 'ver_cartao'; rotulo: string; tarefa: number }
  | { tipo: 'perguntar'; rotulo: string; pergunta: string }
  | { tipo: 'abrir'; rotulo: string; href: string };

// `destaque` é a chave do campo da ficha que o motor usou, quando houve um.
export type RegistroLigado = { tipo: string; id: number; rotulo: string; valor: number | null; destaque: string | null };

export type Cartao = {
  id: number;
  /** Com quem está, quando o dono passou a área para alguém (UC-JUNICA-86). `voltou`: um dia sem resposta. */
  // `pegou`: o dono tinha tirado da pessoa e decide ele (o "Decidir eu mesmo" saiu na ADR 0516).
  comQuem?: { nome: string; voltou: boolean; pegou?: boolean } | null;
  titulo: string;
  objetivo: string;
  acao: string;
  cliente: string | null;
  cliente_id: number | null;
  rs_em_jogo: number;
  chance: number;
  urgencia: number;
  minutos: number;
  pontuacao: number;
  aviso: 'imediato' | 'resumo' | 'lista' | null;
  status: string;
  motivo: string | null;
  ciclo_data: string | null;
  /** Quando o cartão chegou (ISO 8601): a ordem da lista de assuntos da Jana (UC-JUNICA-95). */
  chegou_em?: string | null;
  decidida_em: string | null;
  // Onda B: até quando o dono pode desfazer a aprovação (null = fora da janela ou sem janela).
  desfazer_ate?: string | null;
  lote_id?: string | null;
  conta: string | null;
  mensagem: Mensagem | null;
  estado: EstadoDoCartao | null;
  // Envio aprovado que não saiu (UC-JUNICA-79): o motivo, o que fazer e se dá para usar outro contato.
  falha_envio?: FalhaDoEnvio | null;
  // Recado que voltou à fila com outro contato: o id da tarefa que não saiu.
  reabre?: number | null;
  // Onda E: a tela do módulo dono onde o dono faz o que o cartão propõe (TelaDoCartao.php).
  tela?: { rotulo: string; href: string } | null;
  // Registros que pesaram na decisão, para abrir ao lado da conversa da Jana.
  ligadas?: RegistroLigado[];
  // Código curto do cartão para o WhatsApp do dono (CodigoDoCartao.php). null = avisos desligados.
  codigo?: { codigo: string; so_link: boolean; expira_em: string } | null;
  detalhe: {
    quantidade: number | null;
    maior_atraso_dias: number | null;
    faixa: string | null;
    fonte_chance: string | null;
    historico: { sucessos: number; tentativas: number } | null;
  };
};

export type FalhaDoEnvio = { motivo: string; fazer: string; outro_contato: boolean; reaberta: boolean };

export type MotivoRecusa = { chave: string; rotulo: string };

export type Envio = {
  ligado: boolean;
  sistema: boolean;
  empresa: boolean;
  acoes: { acao: string; rotulo: string }[];
  horario: string;
  intervalo_horas: number;
  controle_percent: number;
  por_regra: boolean;
  min_titulos: number;
};

export type RegraCliente = {
  id: number;
  contato_id: number;
  cliente: string;
  tipo: 'nao_cobrar' | 'tom' | string;
  valor: string | null;
  criada_em: string | null;
};

export type RegraEnvio = {
  id: number;
  acao: string;
  limite_valor: number;
  min_titulos_pagos: number;
  ativo: boolean;
  atualizada_em: string | null;
};

// O que vai no lote: o hash do que o dono viu e, se editou, o texto dele.
export type ItemDoLote = { tarefa: number; preparado_hash: string; mensagem: string | null };

export const brl = (v: number | null | undefined) =>
  v == null ? '-' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export const pct = (v: number) => `${Math.round(v * 100)}%`;

export const ROTULO_OBJETIVO: Record<string, string> = {
  caixa: 'Caixa',
  vendas: 'Vendas',
  entrega: 'Entrega',
  margem: 'Margem',
  fiscal: 'Fiscal',
};

export const ROTULO_TOM: Record<string, string> = {
  padrao: 'Padrão',
  formal: 'Formal',
  amigavel: 'Amigável',
};

// Recado a fornecedor, funcionário ou parceiro: não tem R$ em jogo nem cliente.
export const ACAO_RECADO = 'mensagem_a_pessoa';

// Ações que cobram: só nelas cabe "não cobrar este cliente".
export const ACOES_DE_COBRANCA = ['cobrar_cliente', 'lembrar_titulo_grande', 'lembrar_antes_vencimento'];

export const VARIANTE_ESTADO: Record<string, 'success' | 'warning' | 'danger' | 'info' | 'neutral'> = {
  resolvido: 'success',
  esperando: 'info',
  na_fila: 'info',
  na_janela: 'info',
  feito: 'neutral',
  parqueada: 'neutral',
  recusada: 'neutral',
  parado: 'warning',
};

// ── Onda B do gerente de gabinete ────────────────────────────────────────────

/** Aprovação que ainda dá para desfazer: um cartão sozinho ou um lote inteiro. */
export type JanelaDeDesfazer = {
  lote: string | null;
  ate: string; // ISO 8601
  tarefas: { id: number; titulo: string; cliente: string | null }[];
};

export type ChaveDoDegrau = 'cada_um' | 'lote' | 'avisa';

export type SugestaoDeDegrau = {
  acao: string;
  de: ChaveDoDegrau;
  para: ChaveDoDegrau;
  rotulo: string;
  aprovacoes: number;
  texto: string;
};

/** Quanto o motor faz sozinho em um tipo de tarefa (degrau de confiança). */
export type DegrauDoTipo = {
  acao: string;
  rotulo: string;
  degrau: ChaveDoDegrau;
  rotulo_degrau: string;
  permitidos: ChaveDoDegrau[];
  precisa_limites: boolean;
  limite_valor: number | null;
  min_titulos_pagos: number | null;
  propostas: number;
  sugestao: SugestaoDeDegrau | null;
};

/** O resultado da semana passada em uma linha (contra o grupo de controle). */
export type ResultadoDaSemana = {
  inicio: string; // AAAA-MM-DD
  fim: string;
  texto: string;
  suficiente: boolean;
  a_mais: number | null; // só dinheiro recebido
  a_mais_estimado: number | null;
  cartoes: number;
  cartoes_estimados: number;
  sem_base: number;
};

// Gerente (onda B): tarefas do próprio gerente, com passos.
export type EstadoDoTrabalho = 'trabalhando' | 'precisa_de_voce' | 'parado' | 'feito';

export type PassoDoTrabalho = {
  texto: string;
  quem: 'gerente' | 'dono';
  estado: 'a_fazer' | 'feito' | 'parado';
  detalhe: string | null;
  resultado: string | null;
  motivo: string | null;
  cartoes: number[];
};

export type TrabalhoDoGerente = {
  id: number;
  tipo: string;
  origem: string;
  titulo: string;
  pedido: string | null;
  estado: EstadoDoTrabalho;
  motivo: string | null;
  resultado: string | null;
  proxima_acao: string;
  passos: PassoDoTrabalho[];
  pode_marcar_feito: boolean;
  pode_parar: boolean;
  pode_retomar: boolean;
  // Tela única da Jana: orientar (o texto entra nos passos), assumir e devolver à Jana.
  pode_orientar?: boolean;
  pode_assumir?: boolean;
  pode_devolver?: boolean;
  trabalho_longo?: TrabalhoLongoNaTela | null;
  /** O arquivo de Artefatos que a tarefa deixou ao terminar (UC-JUNICA-68); `null` sem arquivo. */
  artefato_id?: number | null;
  criado_em: string | null;
  atualizado_em: string | null;
};

export const ESTADOS_DO_TRABALHO: { chave: EstadoDoTrabalho; rotulo: string; variante: 'success' | 'warning' | 'danger' | 'info' | 'neutral' }[] = [
  { chave: 'precisa_de_voce', rotulo: 'Precisa de você', variante: 'warning' },
  { chave: 'trabalhando', rotulo: 'Trabalhando', variante: 'info' },
  { chave: 'parado', rotulo: 'Parado', variante: 'danger' },
  { chave: 'feito', rotulo: 'Feito', variante: 'success' },
];

// Página "Tarefas" (/forja/motor/tarefas): a tarefa com o que o detalhe mostra.
export type PassoNaPagina = PassoDoTrabalho & {
  // ✓ feito · ✱ em andamento · ○ por fazer
  marca: '✓' | '✱' | '○';
  atual: boolean;
  feito_em: string | null;
};

export type TarefaNaPagina = Omit<TrabalhoDoGerente, 'passos'> & {
  rotulo_estado: string;
  // A segunda linha da lista: a pergunta que espera o dono, o próximo passo, o motivo ou o resultado.
  linha: string;
  resumo: string;
  projeto: { chave: string; rotulo: string } | null;
  passos: PassoNaPagina[];
  passos_feitos: number;
  // Só quando a tarefa espera o dono: a pergunta, os cartões ainda a decidir e se dá para marcar "Já fiz".
  espera_o_dono: { pergunta: string; cartoes: number[]; pode_marcar_feito: boolean } | null;
  historico: { quando: string; texto: string }[];
  mudou_em: string | null;
};

export type SecaoDeTarefas = {
  chave: EstadoDoTrabalho;
  rotulo: string;
  total: number;
  tarefas: TarefaNaPagina[];
};

// Lembretes, rotinas e vigias que o dono pediu na conversa.
export type RotinaDoDono = {
  id: number;
  tipo: 'lembrete' | 'rotina' | 'vigia';
  estado: 'ativa' | 'pausada' | 'confirmar' | 'concluida';
  descricao: string;
  texto: string;
  pedido: string | null;
  proximo_em: string | null;
  ultimo_em: string | null;
  agora: string | null;
  candidatos: { id: number; nome: string }[];
};

export const ROTULO_TIPO_ROTINA: Record<RotinaDoDono['tipo'], string> = {
  lembrete: 'Lembrete',
  rotina: 'Rotina',
  vigia: 'Vigia',
};

// Contagem de propostas por objetivo (Caixa, Vendas, Entrega...).
/** `hoje`: quantas das `total` o motor marcou para avisar agora ou no resumo do dia. */
export type Objetivo = { chave: string; rotulo: string; total: number; hoje?: number; rs_em_jogo: number };
