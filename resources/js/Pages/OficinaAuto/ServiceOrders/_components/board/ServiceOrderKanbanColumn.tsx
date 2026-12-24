// Coluna do Pátio: uma etapa real do FSM oficina_mecanica_os, ou um box/mecânico.
// Forma: protótipo oficina-page.jsx §ofm-col (aprovado [W] 2026-12-22): fundo neutro, só o ponto
// leva a cor da etapa. A cor vem do `color` do SaleProcessStage, então o quadro segue o seeder.

import { memo } from 'react';
import { useDroppable } from '@dnd-kit/core';
import { Inline } from '@/Components/layout';
import { useKanbanDragState } from '@/Components/shared/kanbanDrag';
import ServiceOrderKanbanCard, { type EtapaDoCartao, type ServiceOrderCardData } from './ServiceOrderKanbanCard';
import { toneForColor } from './boardTone';

interface Props {
  stageKey: string;
  name: string;
  color: string | null;
  cards: ServiceOrderCardData[];
  /** ocupação "3/4 boxes" no título de Em execução */
  capacity?: string | null;
  focusedId?: number | null;
  /** a coluna é um box ou um mecânico: sem arraste e com a etapa escrita no cartão */
  etapaDe?: ((card: ServiceOrderCardData) => EtapaDoCartao | null) | null;
  actionLabelFor: (card: ServiceOrderCardData) => string | null;
  onCardAction: (card: ServiceOrderCardData) => void;
  onCardClick: (card: ServiceOrderCardData) => void;
}

function ServiceOrderKanbanColumnImpl({ stageKey, name, color, cards, capacity, focusedId, etapaDe = null, actionLabelFor, onCardAction, onCardClick }: Props) {
  const { setNodeRef, isOver } = useDroppable({ id: `column-${stageKey}`, data: { columnStatus: stageKey } });
  const veredito = useKanbanDragState().verdictFor(stageKey);
  const recebe = veredito !== null && veredito !== 'blocked';

  return (
    <section
      ref={setNodeRef}
      className={
        'flex min-h-0 min-w-0 flex-col rounded-lg transition-colors '
        + (recebe && isOver ? 'bg-primary/10 ' : 'bg-muted ')
        + (recebe ? 'ring-[1.5px] ring-inset ring-primary' : '')
      }
      aria-label={`Coluna ${name}`}
      data-testid={`board-column-${stageKey}`}
    >
      <Inline className="px-3 pb-2 pt-3 text-[13px]">
        {etapaDe === null ? <i className={'h-[7px] w-[7px] flex-none rounded-full ' + toneForColor(color).dot} /> : null}
        <h3 className="min-w-0 flex-1 truncate font-semibold text-foreground" title={name}>{name}</h3>
        {capacity ? (
          <span className="whitespace-nowrap text-[11px] tabular-nums text-muted-foreground" title="Boxes ocupados / boxes da oficina" data-testid={`board-capacity-${stageKey}`}>
            {capacity}
          </span>
        ) : null}
        <span className="tabular-nums text-muted-foreground" data-testid={`board-count-${stageKey}`}>{cards.length}</span>
      </Inline>

      {recebe ? <p className="mx-3 mb-1.5 text-xs font-medium text-primary">{veredito === 'confirm' ? 'Falta conferir, solte para ver' : 'Solte para avançar'}</p> : null}

      <div className="min-h-[60px] flex-1 space-y-1.5 overflow-y-auto px-1.5 pb-2" style={{ scrollbarWidth: 'thin' }}>
        {cards.map((c) => (
          <ServiceOrderKanbanCard
            key={c.id}
            card={c}
            stageKey={stageKey}
            etapa={etapaDe?.(c) ?? null}
            focused={focusedId === c.id}
            dragDisabled={etapaDe !== null}
            primaryActionLabel={actionLabelFor(c)}
            onPrimaryAction={onCardAction}
            onClick={onCardClick}
          />
        ))}
        {cards.length === 0 && !recebe ? <p className="py-3.5 text-center text-xs text-muted-foreground">Nenhuma OS</p> : null}
      </div>
    </section>
  );
}

export default memo(ServiceOrderKanbanColumnImpl);
