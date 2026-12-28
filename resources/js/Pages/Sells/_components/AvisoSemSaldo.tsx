import { AlertTriangle } from 'lucide-react';
import { Inline } from '@/Components/layout';
import type { SaldoVisto } from './saldoVisto';

const numero = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });

/**
 * P17: com venda sem estoque permitida, a venda grava e o saldo fica negativo; quem vende precisa saber antes.
 * Só um texto: não trava, não muda valor nem estoque. Quem decide se grava continua sendo o servidor.
 */
export default function AvisoSemSaldo({ saldo, loja, pedida }: { saldo?: SaldoVisto | null; loja: number | null; /** soma das linhas da mesma peça */ pedida: number }) {
  if (!saldo || saldo.loja !== loja || pedida <= saldo.qtd + 1e-9) return null;
  return (
    <Inline gap={1} align="start" role="status" className="mt-1 text-xs font-medium text-warning-fg">
      <AlertTriangle className="mt-px h-3.5 w-3.5 shrink-0" />
      <span>
        {saldo.qtd > 0 ? `Só há ${numero(saldo.qtd)} no estoque desta loja` : 'Sem estoque nesta loja'} e a venda leva {numero(pedida)}. Confira a peça antes de finalizar.
      </span>
    </Inline>
  );
}
