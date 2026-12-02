// Mensalidade da associada — badge e formatadores compartilhados (ADR 0470 · canvas AssocAssociadas,
// AssocMensalidades e AssocAssociada). A situação vem do servidor, lida do Financeiro.
import { Badge } from '@/Components/ui/badge';
import { rotuloMensalidade, type Mensalidade } from './mensalidade-formato';

export function MensalidadeBadge({ m }: { m: Mensalidade }) {
  const tom = m.situacao === 'atrasada' ? 'danger' : m.situacao === 'em_dia' ? 'success' : 'neutral';
  return <Badge variant={tom}>{rotuloMensalidade(m)}</Badge>;
}
