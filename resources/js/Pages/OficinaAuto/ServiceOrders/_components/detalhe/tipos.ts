// O detalhe da OS, como `ServiceOrderController::payloadDoDetalhe` o entrega (gaveta e tela cheia).

import type { VendaDerivada } from '@/Components/shared/VendaDerivadaCard';
import type { ApprovalInfo, DviInlineItem } from '../../../ProducaoOficina/_components/DviInlineEditor';
import type { LaudoPhoto } from '../../../ProducaoOficina/_components/LaudoPhotoSection';
import type { CobrancaDaOficina } from '../avisoDaCobranca';
import type { ServiceOrderItemDto } from '../ServiceOrderItemRow';

/** gaveta: por cima da tela · fila: ao lado da lista do Pátio · pagina: tela cheia. */
export type ModoDoDetalhe = 'gaveta' | 'fila' | 'pagina';

export interface EtapaDaOs {
  key: string;
  name: string;
  situacao: 'feita' | 'atual' | 'pendente';
}

export interface DetalheOs {
  /** Só vem na empresa que ligou alguma função (RecursosDaOficina). */
  recursos?: string[];
  id: number;
  number: string | null;
  status: string;
  current_stage?: { key: string; name: string; final?: boolean } | null;
  etapas?: EtapaDaOs[];
  order_type?: string | null;
  expected_completion: string | null;
  is_overdue?: boolean;
  entered_at: string | null;
  completed_at: string | null;
  delivered_at?: string | null;
  notes: string | null;
  fuel_level_at_entry?: number | null;
  entry_damages?: string[] | null;
  mileage_at_service?: number | null;
  box_label?: string | null;
  assigned_user?: { id: number; name: string } | null;
  vehicle: {
    id: number;
    plate: string;
    secondary_plate?: string | null;
    nome?: string | null;
    model_year?: number | null;
    next_service_km?: number | null;
  } | null;
  contact: { id: number; name: string; mobile?: string | null } | null;
  items?: ServiceOrderItemDto[];
  /** null = quem está vendo não pode ver valores (função `equipe`). */
  items_total?: number | string | null;
  dvi_items?: DviInlineItem[];
  laudo_photos?: LaudoPhoto[];
  approval?: ApprovalInfo | null;
  venda_derivada?: VendaDerivada | null;
  cobranca?: CobrancaDaOficina;
  urls?: { edit?: string | null; show?: string | null };
}

/** Já cobrada, entregue ou cancelada: o servidor recusa mudar os itens, e a tela não oferece. */
export const itensFechados = (os: DetalheOs): boolean =>
  Boolean(os.venda_derivada) || os.current_stage?.final === true || ['concluida', 'entregue', 'cancelada'].includes(os.status);

/** Rótulo curto dos passos; o nome inteiro fica no title. */
export const PASSO_CURTO: Record<string, string> = {
  recepcao: 'Recepção',
  em_diagnostico: 'Diagnóstico',
  aguardando_aprovacao: 'Aprovação',
  aguardando_pecas: 'Peças',
  em_execucao: 'Execução',
  pronto_retirada: 'Pronto',
};

export { reais } from '../../../_components/recursos/tipos';

/** "22/12 às 14:30"; null quando não há data. */
export function quando(iso: string | null | undefined): string | null {
  const d = iso ? new Date(iso) : null;
  if (!d || Number.isNaN(d.getTime())) return null;
  const hora = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  return `${d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })} às ${hora}`;
}
