// Pátio em modo Fila (protótipo oficina-fila.jsx): do mais urgente ao menos à esquerda, a OS
// escolhida à direita. O detalhe é o MESMO corpo da gaveta (ServiceOrderRichBody).

import { useMemo, useState } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { ServiceOrderRichBody } from '@/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet';
import type { ServiceOrderCardData } from './ServiceOrderKanbanCard';
import PlacaVeiculo from './PlacaVeiculo';
import { ordenarPorUrgencia, prazoDoCartao, TOM_TEXTO } from './patio';
import { toneForColor } from './boardTone';
import type { StageInfoMap } from './BoardLista';

interface Props {
  rows: ServiceOrderCardData[];
  stageByCardId: StageInfoMap;
  onOrderChanged: () => void;
}

export default function BoardFila({ rows, stageByCardId, onOrderChanged }: Props) {
  const fila = useMemo(() => ordenarPorUrgencia(rows), [rows]);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const sel = fila.find((c) => c.id === selectedId) ?? fila[0];

  return (
    <Grid gap={4} className="h-full min-h-0 grid-cols-1 border-t border-border pl-6 md:grid-cols-[minmax(260px,320px)_minmax(0,1fr)]">
      <ul className="min-h-0 overflow-y-auto py-2" aria-label="Fila de atendimento, do mais urgente ao menos">
        {fila.map((c) => {
          const etapa = stageByCardId.get(c.id);
          const prazo = prazoDoCartao(c);
          const atual = sel?.id === c.id;
          return (
            <li key={c.id}>
              <button
                type="button"
                onClick={() => setSelectedId(c.id)}
                aria-current={atual ? 'true' : undefined}
                className={'block w-full space-y-1 rounded-md border-b border-border p-2.5 text-left text-[13px] text-foreground ' + (atual ? 'bg-primary/10' : 'hover:bg-muted')}
              >
                <Inline>
                  {c.plate ? <PlacaVeiculo placa={c.plate} /> : <span className="text-xs text-muted-foreground">Sem placa</span>}
                  <b className="truncate font-semibold">{c.veiculo ?? 'Veículo'}</b>
                </Inline>
                <span className="block truncate text-muted-foreground">{c.notes ?? c.cliente_nome ?? 'Sem cliente'}</span>
                <Inline justify="between" className="text-xs">
                  <span className="inline-flex items-center gap-1.5">
                    <i className={'h-[7px] w-[7px] rounded-full ' + toneForColor(etapa?.color).dot} />
                    {etapa?.name ?? 'Sem etapa'}
                  </span>
                  <span className={TOM_TEXTO[prazo.tom] + (prazo.tom === 'neg' ? ' font-semibold' : '')}>{prazo.txt}</span>
                </Inline>
              </button>
            </li>
          );
        })}
      </ul>
      {sel ? (
        <Stack gap={0} className="min-h-0 overflow-hidden border-l border-border bg-card">
          {/* key: troca de OS recomeça o corpo do zero */}
          <ServiceOrderRichBody key={sel.id} serviceOrderId={sel.id} enabled onOrderChanged={onOrderChanged} />
        </Stack>
      ) : null}
    </Grid>
  );
}
