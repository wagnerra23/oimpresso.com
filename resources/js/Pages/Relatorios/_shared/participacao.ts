// Participação no total (onda F-backend, 2026-12-14): o percentual chega pronto do ReportController
// (`participacao()`, uma casa); aqui só se escreve "12,5%". Sem total positivo o servidor manda null: "—".
import { formatDecimalPtBR } from '@/Lib/numberPtBR';

export function textoDaParticipacao(p: number | null | undefined): string {
  return p === null || p === undefined ? '—' : `${formatDecimalPtBR(p, 1)}%`;
}
