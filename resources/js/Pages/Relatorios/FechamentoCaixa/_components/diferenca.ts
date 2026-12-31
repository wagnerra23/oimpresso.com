/** Zero = bateu; positivo = sobra; negativo = falta: as palavras da tela Caixa do dia. */
export function textoDaDiferenca(valor: number, dinheiro: (v: number) => string): string {
  const centavos = Math.round(valor * 100);
  if (centavos === 0) return 'bateu certinho';
  return `${centavos > 0 ? 'sobra' : 'falta'} ${dinheiro(Math.abs(centavos) / 100)}`;
}
