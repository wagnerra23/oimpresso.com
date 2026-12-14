/**
 * Filial com que a compra nova abre (UC-PURCRE-21).
 *
 * - Vindo de um pedido ("Receber"), a filial do pedido (UC-PURCRE-20).
 * - Empresa com uma filial só (entre as que o usuário pode usar), essa filial já vem marcada:
 *   escolher a única opção era um clique obrigatório que não decide nada.
 * - Com duas ou mais, abre sem filial e a pessoa escolhe (lançar no estoque errado não dá erro).
 */
export function filialInicial(
  pedidoInicial: { location_id: number } | null | undefined,
  filiais: { [id: number]: string } | { [id: string]: string },
): string {
  if (pedidoInicial) return String(pedidoInicial.location_id);
  const ids = Object.keys(filiais);
  return ids.length === 1 ? (ids[0] ?? '') : '';
}
