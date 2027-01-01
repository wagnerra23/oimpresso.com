import type { Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';

/** O que o servidor diz quando a nota não pode sair (`RecusaDaNota::de`): a frase e o botão que resolve. */
export interface Recusa {
  message: string;
  acao?: Acao | null;
}

/** A recusa que veio na resposta do Retransmitir, ou nulo se a nota seguiu. */
export function recusaDaVisita(pagina: { props?: Record<string, unknown> } | undefined): Recusa | null {
  const recusa = (pagina?.props?.flash as { recusa_da_nota?: Recusa | null } | undefined)?.recusa_da_nota;
  return recusa?.message ? recusa : null;
}
