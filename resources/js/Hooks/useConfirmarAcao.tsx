// Hook do diálogo de confirmação das telas fiscais — ver `@/Components/shared/ConfirmarAcao`.
import { useCallback, useState } from 'react';
import ConfirmarAcao, { type PedidoConfirmacao } from '@/Components/shared/ConfirmarAcao';

export type { PedidoConfirmacao };

/**
 * Uso:
 *   const { pedir, dialogo } = useConfirmarAcao();
 *   pedir({ titulo, descricao, rotuloConfirmar, onConfirmar: () => post(...) });
 *   return <>{...}{dialogo}</>;
 */
export function useConfirmarAcao() {
  const [pedido, setPedido] = useState<PedidoConfirmacao | null>(null);
  const pedir = useCallback((p: PedidoConfirmacao) => setPedido(p), []);
  const dialogo = <ConfirmarAcao pedido={pedido} onFechar={() => setPedido(null)} />;
  return { pedir, dialogo, aberto: pedido !== null };
}
