/**
 * Validade do certificado A1 em palavras (Fiscal/Config · UC-FCFG-21).
 *
 * `dias` vem do servidor (ConfigController: hoje até `valido_ate`, negativo = já passou).
 * Até a onda E a tela chamava de "EXPIRADO" tanto o certificado que vence hoje (0, ainda emite)
 * quanto o que o servidor não conseguiu ler (null) — auditoria Fiscal 2026-12-11, M7.
 */
export interface SituacaoValidade {
  /** O texto curto da coluna "Restam". */
  restam: string;
  /** Só abaixo de zero: o certificado já não assina nota. */
  expirado: boolean;
  /** Para o subtítulo: "vence em 12d", "vence hoje", "com validade não lida", "EXPIRADO". */
  resumo: string;
}

export function situacaoValidade(dias: number | null | undefined): SituacaoValidade {
  if (dias == null) {
    return { restam: 'validade não lida', expirado: false, resumo: 'com validade não lida' };
  }
  if (dias > 0) {
    return { restam: `${dias}d`, expirado: false, resumo: `vence em ${dias}d` };
  }
  if (dias === 0) {
    return { restam: 'vence hoje', expirado: false, resumo: 'vence hoje' };
  }
  return { restam: 'EXPIRADO', expirado: true, resumo: 'EXPIRADO' };
}
