// Preço sugerido: custo mais o markup da loja, subindo até o próximo valor que termina em ,90.
// A mesma conta de App\Services\Loja\MarkupNaCompra::preco, em centavos.
export function precoPeloMarkup(custo: number, markup: number, terminaEm90 = true): number {
  const centavos = Math.round(Number((custo * (100 + markup)).toFixed(6)));
  if (centavos <= 0) return 0;
  return (terminaEm90 ? Math.ceil(Math.max(0, centavos - 90) / 100) * 100 + 90 : centavos) / 100;
}
