/** Soma em centavos inteiros, para a tela não mostrar 0,30000000000000004. Só exibição e conferência. */
export const somar = (...valores: number[]) => valores.reduce((s, v) => s + Math.round(v * 100), 0) / 100;
