// Espaço da empresa (ADR 0475 · PR U1): `associacao` na empresa de associação, null nas outras.
// Vem do shell (HandleInertiaRequests → `shell.espaco`), calculado no servidor a partir do pacote.
import { usePage } from '@inertiajs/react';

export function useEspaco(): string | null {
  const props = usePage().props as { shell?: { espaco?: string | null } };
  return props.shell?.espaco ?? null;
}

/** Endereço que acha o associado pelo paciente da Saúde e abre a ficha única. */
export const fichaDoPaciente = (pacienteId: number): string => `/associacoes/associados/do-paciente/${pacienteId}`;