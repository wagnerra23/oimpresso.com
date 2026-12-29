import { AlertTriangle } from 'lucide-react';
import { Inline } from '@/Components/layout';
import type { ReservaDaPeca } from './usePecasReservadas';

/**
 * "7 disponíveis, 3 reservadas" na linha da peça, e o aviso quando a venda passa do disponível (US-SELL-088).
 * Mora aqui, e não em `Pages/Sells/_components`, porque o PDV e a Venda V3 não dividem componente (UC-V303).
 * Só texto: não trava nem muda valor. Quem recusa, na empresa que não vende peça reservada, é o servidor.
 */
export default function AvisoPecaReservada({ reserva, pedida }: { reserva?: ReservaDaPeca | null; /** soma das linhas da mesma peça */ pedida: number }) {
  if (!reserva) return null;
  return (
    <>
      <div className="mt-1 text-xs text-muted-foreground">{reserva.texto}</div>
      {pedida > reserva.limite + 1e-9 && (
        <Inline gap={1} align="start" role="status" className="mt-1 text-xs font-medium text-warning-fg">
          <AlertTriangle className="mt-px h-3.5 w-3.5 shrink-0" />
          <span>{reserva.aviso}</span>
        </Inline>
      )}
    </>
  );
}
