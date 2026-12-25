import { usePage } from '@inertiajs/react';

/** O servidor manda este marcador no lugar do valor que a empresa escondeu da função de quem está na tela. */
export const estaEscondido = (valor: unknown): boolean => typeof valor === 'string' && valor.includes('•••');

/** Campo de número chega vazio: aqui a tela sabe se é vazio mesmo ou se está escondido. */
export function useCampoEscondido(grupo: 'documento' | 'limite' | 'salario'): boolean {
  const auth = (usePage()?.props as { auth?: { campos_escondidos?: string[] } } | undefined)?.auth;
  return auth?.campos_escondidos?.includes(grupo) ?? false;
}
