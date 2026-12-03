// Tipos compartilhados do Direitos (US-DIREITOS-001..007 · ADR 0461). Os códigos são os do servidor; os
// rótulos de tipo e situação do pedido vêm nas props.

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface SecaoGuia {
  chave: string;
  titulo: string;
  resumo: string;
  pontos: string[];
  base_legal: string[];
  cuidado: string | null;
}

export interface Pergunta {
  chave: string;
  texto: string;
  ajuda: string | null;
}

export interface DireitoChecklist {
  chave: string;
  titulo: string;
  sim: string[];
  nao: string[];
  por_que: string;
  proximo_passo: string;
  documentos: string[];
  guia: string;
  modelo: string | null;
}

export interface PacienteDireitos {
  plano_id: number;
  paciente: string;
  linha: string;
  situacao: string;
  pedidos: number;
  abertos: number;
}

export interface Prazo {
  pedido_id: number;
  plano_id: number;
  paciente: string;
  tipo: string;
  o_que: string;
  quando: string;
}

export interface PlanoDossie {
  id: number;
  titulo: string;
  linha: string;
  paciente: string;
  situacao: string;
}

export interface LaudoDossie {
  id: number;
  situacao: string;
  situacao_rotulo: string;
  concluido_em: string | null;
  href: string;
}

export interface EventoPedido {
  id: number;
  tipo: 'situacao' | 'aviso';
  situacao: string | null;
  enviado: boolean | null;
  motivo: string | null;
  em: string | null;
}

export interface PedidoDossie {
  id: number;
  tipo: string;
  tipo_rotulo: string;
  orgao: string | null;
  situacao: string;
  situacao_rotulo: string;
  resultado: 'deferido' | 'indeferido' | null;
  protocolo: string | null;
  protocolado_em: string | null;
  pericia_em: string | null;
  pericia_local: string | null;
  decidido_em: string | null;
  prazo_recurso_ate: string | null;
  avisar_whatsapp: boolean;
  seguintes: { situacao: string; rotulo: string }[];
  eventos: EventoPedido[];
}

export interface DocumentoDossie {
  id: number;
  modelo: string;
  titulo: string;
  autor: string;
  em: string | null;
}

export interface CampoModelo {
  chave: string;
  rotulo: string;
  tipo: 'texto' | 'textarea' | 'data';
  obrigatorio: boolean;
  prefill: string | null;
  como_preencher: string;
  certo: string;
  errado: string;
}

export interface ModeloDocumento {
  chave: string;
  titulo: string;
  para_que: string;
  quem_assina: string;
  onde_entregar: string;
  campos: CampoModelo[];
  anexos: string[];
}

export const VARIANTE_SITUACAO: Record<string, Variante> = {
  preparando: 'neutral',
  protocolado: 'info',
  pericia_marcada: 'warning',
  decidido: 'success',
  recurso: 'danger',
};

export const MOTIVO_AVISO: Record<string, string> = {
  whatsapp_indisponivel: 'WhatsApp não ligado nesta empresa',
  sem_contato: 'paciente sem contato no cadastro',
  sem_canal: 'sem canal de WhatsApp',
  sem_consentimento: 'paciente sem consentimento para WhatsApp',
  sem_celular: 'paciente sem celular',
  contato_de_outra_empresa: 'contato de outra empresa',
};

// Datas: reusa os formatadores do LinhaCuidado (módulo de que o dossiê depende).
export { dataBR, quandoBR } from '@/Pages/LinhaCuidado/_components/tipos';

/** "2026-12-10 09:30" → "10/12/2026 às 09:30". Nulo → "—". */
export function dataHoraBR(v: string | null | undefined): string {
  if (!v) return '—';
  const [d = '', h] = v.split(' ');
  const [a, m, dia] = d.split('-');
  return h ? `${dia}/${m}/${a} às ${h}` : `${dia}/${m}/${a}`;
}
