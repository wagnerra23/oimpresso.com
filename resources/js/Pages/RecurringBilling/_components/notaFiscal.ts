// Contrato e regras do bloco "Nota fiscal" da assinatura (UC-RBSUB-13).
// Espelha Modules/RecurringBilling/Services/NotaDaAssinatura.php: metadata.nota = {tipo, servico, descricao};
// "herdar" vai como tipo null e o servidor tira a chave. Fora do .tsx para o fast refresh do componente.

export type NotaTipo = 'herdar' | 'nfse' | 'nfe' | 'none';

export interface NotaForm {
  tipo: NotaTipo;
  servico: string;
  descricao: string;
}

/** O que a assinatura gravou (metadata.nota). null = herda do plano. */
export interface NotaGravada {
  tipo: 'nfse' | 'nfe' | 'none';
  servico: string | null;
  descricao: string | null;
}

export const NOTA_VAZIA: NotaForm = { tipo: 'herdar', servico: '', descricao: '' };

export const TIPO_LABEL: Record<'nfse' | 'nfe' | 'none', string> = {
  nfse: 'NFS-e (serviço)',
  nfe: 'NF-e (produto)',
  none: 'Sem nota',
};

const MESES = [
  'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
  'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
];

export function notaDeGravada(n: NotaGravada | null | undefined): NotaForm {
  if (!n) return NOTA_VAZIA;
  return { tipo: n.tipo, servico: n.servico ?? '', descricao: n.descricao ?? '' };
}

/** Payload do pedido: `{ tipo: null }` = herdar do plano (o servidor tira a chave). */
export function notaParaPayload(n: NotaForm): { tipo: string | null; servico: string | null; descricao: string | null } {
  if (n.tipo === 'herdar') return { tipo: null, servico: null, descricao: null };
  return {
    tipo: n.tipo,
    servico: n.tipo === 'nfse' ? n.servico.trim() || null : null,
    descricao: n.tipo === 'none' ? null : n.descricao.trim() || null,
  };
}

export function notaValida(n: NotaForm): boolean {
  return n.tipo !== 'nfse' || n.servico.trim() !== '';
}

/** Troca {mes} {ano} {cliente} pelo mês da próxima cobrança e o nome do cliente. */
export function renderDescricao(texto: string, dataIso: string | null, cliente: string | null): string {
  const d = dataIso ? new Date(`${dataIso}T12:00:00`) : new Date();
  const valida = !Number.isNaN(d.getTime());
  const trocas: Array<[string, string]> = [
    ['{mes}', valida ? (MESES[d.getMonth()] ?? '{mes}') : '{mes}'],
    ['{ano}', valida ? String(d.getFullYear()) : '{ano}'],
    ['{cliente}', cliente && cliente.trim() !== '' ? cliente : '{cliente}'],
  ];
  return trocas.reduce((acc, [marcador, valor]) => acc.split(marcador).join(valor), texto);
}
