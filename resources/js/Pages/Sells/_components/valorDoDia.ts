/** Valor do dia no card e no cabeçalho de /sells: inteiro até 99.999,99, e só acima disso abreviado (UC-VLOJ-724). */
export const valorDoDia = (n: number): string =>
  n >= 100000 ? `R$ ${(n / 1000).toFixed(1).replace('.', ',')}k` : n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
