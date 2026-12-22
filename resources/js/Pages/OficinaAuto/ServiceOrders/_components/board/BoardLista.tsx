// Pátio em modo Lista: tabela sobre os MESMOS cartões do quadro. Fica aqui até a aba Ordens de
// serviço ter a tela própria do protótipo (que também mostra as entregues).

import MercosulPlate from '@/Components/shared/MercosulPlate';
import type { ServiceOrderCardData } from './ServiceOrderKanbanCard';
import { toneForColor } from './boardTone';

/** Etapa FSM de cada OS, pelo id. */
export type StageInfoMap = Map<number, { key: string; name: string; color: string | null; index: number }>;

interface BoardListaProps {
  rows: ServiceOrderCardData[];
  stageByCardId: StageInfoMap;
  onRowClick: (card: ServiceOrderCardData) => void;
}

const fmtData = (iso: string | null): string => {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit' });
};

const fmtBRL = (n: number): string =>
  n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export default function BoardLista({ rows, stageByCardId, onRowClick }: BoardListaProps) {
  return (
    <div className="p-6 h-full overflow-auto">
      <table className="w-full text-sm bg-card border border-border rounded-lg overflow-hidden">
        <thead className="border-b bg-muted/50 text-[11px] uppercase tracking-wide text-muted-foreground">
          <tr>
            <th className="px-3 py-2.5 text-left font-semibold">OS</th>
            <th className="px-3 py-2.5 text-left font-semibold">Placa</th>
            <th className="px-3 py-2.5 text-left font-semibold">Veículo</th>
            <th className="px-3 py-2.5 text-left font-semibold">Cliente</th>
            <th className="px-3 py-2.5 text-left font-semibold">Etapa</th>
            <th className="px-3 py-2.5 text-left font-semibold">Box</th>
            <th className="px-3 py-2.5 text-left font-semibold">Mecânico</th>
            <th className="px-3 py-2.5 text-left font-semibold">Prazo</th>
            <th className="px-3 py-2.5 text-right font-semibold">Valor</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((c) => {
            const stage = stageByCardId.get(c.id);
            const tone = toneForColor(stage?.color);
            return (
              <tr
                key={c.id}
                onClick={() => onRowClick(c)}
                className={
                  'border-b last:border-0 cursor-pointer transition-colors '
                  + (c.is_overdue ? 'bg-destructive/5 hover:bg-destructive/10' : 'hover:bg-muted/30')
                }
              >
                <td className="px-3 py-2.5 font-mono font-semibold whitespace-nowrap">{c.number}</td>
                <td className="px-3 py-2">
                  {c.plate ? <MercosulPlate plate={c.plate} size="sm" /> : <span className="text-xs text-muted-foreground italic">sem placa</span>}
                </td>
                <td className="px-3 py-2.5">
                  <span className="font-medium text-foreground">{c.veiculo ?? '—'}</span>
                  {c.km != null && <span className="ml-1.5 text-[11px] text-muted-foreground tabular-nums">{c.km.toLocaleString('pt-BR')} km</span>}
                </td>
                <td className="px-3 py-2.5">{c.cliente_nome ?? <span className="text-muted-foreground">—</span>}</td>
                <td className="px-3 py-2.5 whitespace-nowrap">
                  {stage ? (
                    <span className="inline-flex items-center gap-1.5 text-xs">
                      <span className={'inline-block h-2 w-2 rounded-full ' + tone.dot} />
                      {stage.name}
                    </span>
                  ) : (
                    <span className="text-xs text-muted-foreground">—</span>
                  )}
                </td>
                <td className="px-3 py-2.5 text-xs">{c.box ?? <span className="text-muted-foreground">—</span>}</td>
                <td className="px-3 py-2.5 text-xs">{c.mechanic_name ?? <span className="text-muted-foreground">—</span>}</td>
                <td className={'px-3 py-2.5 text-xs tabular-nums whitespace-nowrap ' + (c.is_overdue ? 'text-destructive font-medium' : 'text-muted-foreground')}>
                  {fmtData(c.expected_completion)}{c.is_overdue && ' ⚠'}
                </td>
                <td className={'px-3 py-2.5 text-right tabular-nums whitespace-nowrap ' + (c.valor > 0 ? 'text-foreground font-medium' : 'text-muted-foreground')}>
                  {c.valor > 0 ? fmtBRL(c.valor) : '—'}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
      {rows.length === 0 && (
        <p className="text-center text-sm text-muted-foreground py-8">Nenhuma OS no filtro atual.</p>
      )}
    </div>
  );
}
