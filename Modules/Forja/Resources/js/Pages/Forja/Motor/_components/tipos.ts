// Tipos e ajudas da tela /forja/motor, divididos entre os componentes.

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
};

export type EstadoDoCartao = {
  chave: 'parqueada' | 'recusada' | 'na_fila' | 'feito' | 'esperando' | 'resolvido' | 'parado' | string;
  rotulo: string;
  detalhe: string | null;
  proximo: string | null;
  valor: number | null;
};

export type Cartao = {
  id: number;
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
  decidida_em: string | null;
  conta: string | null;
  mensagem: Mensagem | null;
  estado: EstadoDoCartao | null;
  detalhe: {
    quantidade: number | null;
    maior_atraso_dias: number | null;
    faixa: string | null;
    fonte_chance: string | null;
    historico: { sucessos: number; tentativas: number } | null;
  };
};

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

// Ações que cobram: só nelas cabe "não cobrar este cliente".
export const ACOES_DE_COBRANCA = ['cobrar_cliente', 'lembrar_titulo_grande', 'lembrar_antes_vencimento'];

export const VARIANTE_ESTADO: Record<string, 'success' | 'warning' | 'danger' | 'info' | 'neutral'> = {
  resolvido: 'success',
  esperando: 'info',
  na_fila: 'info',
  feito: 'neutral',
  parqueada: 'neutral',
  recusada: 'neutral',
  parado: 'warning',
};
