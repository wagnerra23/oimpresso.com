// Cartão do Pátio (OS de mecânica). Forma: protótipo oficina-page.jsx §Cartao, aprovado [W] 2026-12-22.
//
// Ordem de leitura: placa → veículo → serviço → cliente → o que segura a OS → prazo → próxima ação.
// O botão só fica roxo quando a conferência da etapa está completa; antes disso ele abre a OS no
// que falta. A foto e a contagem da vistoria moram na gaveta.
//
// Arraste: useDraggable (@dnd-kit), desligado quando a OS não entrou no fluxo ou quando as colunas
// não são etapas (Box/Mecânico). memo + handlers estáveis: React 19, lição do PR #717.

import { memo, useCallback, useEffect, useRef, type CSSProperties, type KeyboardEvent } from 'react';
import { useDraggable } from '@dnd-kit/core';
import { CSS } from '@dnd-kit/utilities';
import { AlertTriangle, Clock } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import PlacaVeiculo from './PlacaVeiculo';
import { avisoDoCartao, faltaNaConferencia, prazoDoCartao, textoDaFalta, TOM_TEXTO } from './patio';
import { toneForColor } from './boardTone';

/** Última transição FSM auditada. */
export interface LastActivity {
  label: string;
  at: string;
}

export interface ServiceOrderCardData {
  id: number;
  number: string;
  in_pipeline: boolean;
  plate: string | null;
  vehicle_type: string | null;
  /** marca e modelo; sem eles, o tipo em português */
  veiculo: string | null;
  cliente_nome: string | null;
  thumb_url: string | null;
  dvi_done: number;
  dvi_total: number;
  dvi_critico: number;
  valor: number;
  box: string | null;
  mechanic_id: number | null;
  mechanic_name: string | null;
  mechanic_initials: string | null;
  km: number | null;
  progress: number | null;
  entered_at: string | null;
  completed_at: string | null;
  expected_completion: string | null;
  is_overdue: boolean;
  last_activity: LastActivity | null;
  notes: string | null;
  /** conferência da etapa (StageGateEvaluator); null = a etapa não confere nada */
  conferencia: { feitos: number; total: number; falta: string[] } | null;
  /** resposta do cliente; só na etapa de aprovação */
  aprovacao: 'none' | 'pending' | 'approved' | 'declined' | null;
  /** situação no Financeiro; só na OS pronta que já gerou venda */
  cobranca: { situacao: string; aberto: number | null } | null;
  urls: { show: string; edit: string };
}

/** Etapa mostrada no rodapé quando as colunas são boxes ou mecânicos. */
export interface EtapaDoCartao {
  name: string;
  color: string | null;
}

interface Props {
  card: ServiceOrderCardData;
  /** chave da coluna (a etapa FSM, quando as colunas são etapas) */
  stageKey: string;
  etapa?: EtapaDoCartao | null;
  /** anel de foco da navegação por setas */
  focused?: boolean;
  dragDisabled?: boolean;
  /** rótulo da próxima ação; null = sem botão */
  primaryActionLabel?: string | null;
  onPrimaryAction?: (card: ServiceOrderCardData) => void;
  onClick: (card: ServiceOrderCardData) => void;
}

/** Um traço por item da conferência; cheio = feito. */
function Progresso({ conferencia }: { conferencia: NonNullable<ServiceOrderCardData['conferencia']> }) {
  const { feitos, total, falta } = conferencia;
  const texto = textoDaFalta(falta);
  return (
    <span className="inline-flex gap-[3px]" role="img" aria-label={texto} title={texto}>
      {Array.from({ length: total }, (_, i) => (
        <i
          key={i}
          className={'h-[3px] w-[7px] rounded-sm ' + (falta.length === 0 ? 'bg-success' : i < feitos ? 'bg-foreground' : 'bg-muted-foreground/40')}
        />
      ))}
    </span>
  );
}

function ServiceOrderKanbanCardImpl({ card, stageKey, etapa = null, focused = false, dragDisabled = false, primaryActionLabel = null, onPrimaryAction, onClick }: Props) {
  const canDrag = card.in_pipeline && !dragDisabled;
  const { attributes, listeners, setNodeRef, transform, isDragging } = useDraggable({
    id: `so-${card.id}`,
    disabled: !canDrag,
    data: { subjectId: card.id, currentColumn: stageKey, subject: card },
  });

  // Mantém o cartão focado à vista dentro da coluna sem roubar o foco da busca.
  const elRef = useRef<HTMLDivElement | null>(null);
  const setRefs = useCallback((node: HTMLDivElement | null) => {
    elRef.current = node;
    setNodeRef(node);
  }, [setNodeRef]);
  useEffect(() => {
    if (focused) elRef.current?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }, [focused]);

  // Enter abre a OS; Espaço pega o cartão para arrastar (ou abre, quando não dá para arrastar).
  // Tecla no botão de dentro é do botão.
  const aoTeclar = (e: KeyboardEvent<HTMLDivElement>) => {
    if (e.target !== e.currentTarget) return;
    if (e.key === 'Enter' || (e.key === ' ' && !canDrag)) { e.preventDefault(); onClick(card); return; }
    if (canDrag) listeners?.onKeyDown?.(e);
  };

  const dragStyle: CSSProperties = transform ? { transform: CSS.Translate.toString(transform) } : {};
  const prazo = prazoDoCartao(card);
  const aviso = avisoDoCartao(card);
  // Em aprovação o botão abre a OS; só ganha destaque quando o cliente já respondeu que sim.
  const pronta = faltaNaConferencia(card).length === 0 && (card.aprovacao === null || card.aprovacao === 'approved');
  const temAcao = primaryActionLabel !== null && card.in_pipeline;
  const temRodape = etapa !== null || card.conferencia !== null || temAcao;

  return (
    <div
      ref={setRefs}
      style={dragStyle}
      {...(canDrag ? attributes : {})}
      {...(canDrag ? listeners : {})}
      className={
        'rounded-lg border bg-card px-3 pb-2 pt-3 text-[13px] leading-snug text-foreground shadow-sm transition-[box-shadow,border-color] '
        + 'focus-visible:outline-2 focus-visible:outline-primary '
        + (focused && !isDragging ? 'border-primary ring-1 ring-primary ' : 'border-border hover:border-muted-foreground/50 hover:shadow-md ')
        + (isDragging ? 'opacity-40' : 'cursor-pointer')
      }
      onClick={(e) => {
        if (isDragging) { e.preventDefault(); return; }
        onClick(card);
      }}
      onKeyDown={aoTeclar}
      role="button"
      tabIndex={0}
      data-testid={`so-card-${card.id}`}
      data-stage={stageKey}
      data-in-pipeline={card.in_pipeline ? '1' : '0'}
      aria-label={[`OS ${card.id}`, card.plate, card.veiculo, card.cliente_nome].filter(Boolean).join(', ')}
      aria-roledescription={card.in_pipeline ? 'Card arrastável entre etapas' : 'OS sem pipeline — clique pra iniciar'}
    >
      <Inline justify="between">
        {card.plate ? <PlacaVeiculo placa={card.plate} /> : <span className="text-xs text-muted-foreground">Sem placa</span>}
        <span className="font-mono text-xs text-muted-foreground">#{card.id}</span>
      </Inline>

      <h4 className="mt-2.5 text-sm font-semibold leading-tight tracking-tight">{card.veiculo ?? 'Veículo'}</h4>
      {card.notes ? <p className="mt-0.5 line-clamp-2 break-words text-muted-foreground" title={card.notes}>{card.notes}</p> : null}

      <Inline justify="between" className="mt-2 min-h-[22px] text-xs">
        <span className="min-w-0 truncate">{card.cliente_nome ?? 'Sem cliente'}</span>
        {card.mechanic_initials ? (
          <span
            className="inline-grid h-[22px] w-[22px] flex-none place-items-center rounded-full border border-border bg-muted text-[9.5px] font-semibold text-muted-foreground"
            title={card.mechanic_name ?? undefined}
            aria-label={`Mecânico: ${card.mechanic_name ?? ''}`}
            role="img"
          >
            {card.mechanic_initials}
          </span>
        ) : null}
      </Inline>

      {aviso ? <p className={'mt-1 text-xs font-medium ' + TOM_TEXTO[aviso.tom]}>{aviso.txt}</p> : null}

      <Inline justify="between" className="mt-1 whitespace-nowrap text-xs">
        <span className={'inline-flex items-center gap-1 ' + TOM_TEXTO[prazo.tom] + (prazo.tom === 'neg' ? ' font-semibold' : '')}>
          {prazo.tom === 'neg' ? <AlertTriangle size={12} aria-hidden /> : <Clock size={12} aria-hidden />}
          {prazo.txt}
        </span>
        {card.box ? <span className="min-w-0 truncate text-muted-foreground" title={card.box}>{card.box}</span> : null}
      </Inline>

      {temRodape ? (
        <Inline justify="between" className="mt-2 min-h-8 border-t border-border pt-1.5 text-xs">
          {etapa ? (
            <span className="inline-flex min-w-0 items-center gap-1.5">
              <i className={'h-[7px] w-[7px] flex-none rounded-full ' + toneForColor(etapa.color).dot} />
              <span className="truncate">{etapa.name}</span>
            </span>
          ) : card.conferencia ? <Progresso conferencia={card.conferencia} /> : <span />}
          {temAcao ? (
            <Button
              type="button"
              size="sm"
              variant={pronta ? 'default' : 'ghost'}
              className={'h-7 flex-none text-xs ' + (pronta ? 'px-2.5' : '-mr-1.5 px-1.5 text-muted-foreground')}
              onClick={(e) => { e.stopPropagation(); onPrimaryAction?.(card); }}
              onPointerDown={(e) => e.stopPropagation()}
              data-testid={`so-card-action-${card.id}`}
            >
              {primaryActionLabel}
            </Button>
          ) : null}
        </Inline>
      ) : null}
    </div>
  );
}

export default memo(ServiceOrderKanbanCardImpl);
