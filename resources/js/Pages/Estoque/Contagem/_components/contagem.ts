// Peças comuns das telas de contagem de estoque (UC-VLOJ-116 a 129). Tipos com paridade ContagemDeEstoqueController.

export interface Opcao {
  id: number;
  nome: string;
}

export interface Contagem {
  id: number;
  loja: string;
  descricao: string | null;
  setor: string;
  status: 'aberta' | 'fechada' | 'ajustada' | 'cancelada';
  aberta_em: string | null;
  fechada_em: string | null;
  ajustada_em: string | null;
  quem_abriu: string;
}

export interface Permissoes {
  contar: boolean;
  aprovar: boolean;
}

export const SITUACAO: Record<Contagem['status'], { rotulo: string; tom: 'warning' | 'info' | 'success' | 'outline' }> = {
  aberta: { rotulo: 'Contando', tom: 'warning' },
  fechada: { rotulo: 'Espera aprovação', tom: 'info' },
  ajustada: { rotulo: 'Estoque ajustado', tom: 'success' },
  cancelada: { rotulo: 'Cancelada', tom: 'outline' },
};

export const BASE = '/estoque/contagens';

export const fmtQtd = (n: number): string => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 4 }).format(n || 0);

/** Diferença com sinal: "+2" sobra, "−3" falta. */
export const fmtDiferenca = (n: number): string => (n > 0 ? `+${fmtQtd(n)}` : fmtQtd(n).replace('-', '−'));
