// Foco no primeiro campo com erro das gavetas de título (QA de tela 2026-12-10).
// Separado do `FinCampo.tsx` porque arquivo de componente só exporta componente (fast refresh).

/** Põe o foco no primeiro campo com erro, na ordem em que aparecem na gaveta. */
export function focarPrimeiroErro(errors: Record<string, string | undefined>, ordem: Array<[campo: string, id: string]>) {
  const alvo = ordem.find(([campo]) => errors[campo]);
  if (!alvo) return;
  // Depois do re-render que pinta o erro.
  window.setTimeout(() => document.getElementById(alvo[1])?.focus(), 0);
}
