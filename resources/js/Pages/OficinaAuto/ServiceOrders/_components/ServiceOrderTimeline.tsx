// Histórico da OS (Wave 7-C · .ofd-hist do protótipo), do mais recente ao mais antigo.
//
// As mudanças de etapa vêm de sale_stage_history (append-only, ADR 0143) pelo endpoint
// ServiceOrderFsmActionController::history(). A abertura fecha a lista com a data da OS; sem
// nenhuma mudança registrada, conclusão e entrega saem das datas da própria OS.

import { useEffect, useState } from 'react';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import { quando } from './detalhe/tipos';

interface TimelineStage {
  key: string;
  name: string;
}

interface TimelineItem {
  id: number;
  executed_at: string | null;
  user: { id: number | null; name: string | null };
  action: { key: string; label: string } | null;
  from_stage: TimelineStage | null;
  to_stage: TimelineStage | null;
  payload: Record<string, unknown> | null;
}

interface Props {
  serviceOrderId: number;
  enabled: boolean;
  abertaEm: string | null;
  concluidaEm: string | null;
  entregueEm?: string | null;
  /** Bump: a etapa mudou com o histórico aberto. */
  refreshToken?: number;
  /** Registros das funções ligadas na empresa, misturados pela data. */
  eventos?: Array<{ id: number; em: string; titulo: string; detalhe?: string; quem?: string | null }>;
}

interface Linha {
  /** Data do registro, para ordenar; a abertura fica sempre por último. */
  em?: string | null;
  id: string;
  titulo: string;
  detalhe?: string | null;
  rodape: string;
}

const juntar = (...partes: Array<string | null | undefined>) => partes.filter(Boolean).join(' · ');

function linhaDe(item: TimelineItem): Linha {
  const entrou = item.payload?.pipeline_started === true && !item.action;
  const motivo = typeof item.payload?.motivo === 'string' ? item.payload.motivo : null;
  const troca = item.from_stage && item.to_stage ? `De ${item.from_stage.name} para ${item.to_stage.name}` : null;
  return {
    id: String(item.id),
    em: item.executed_at,
    titulo: entrou ? 'Entrou no fluxo' : (item.action?.label ?? item.to_stage?.name ?? 'Etapa alterada'),
    detalhe: juntar(entrou ? item.to_stage?.name : troca, motivo ? `Motivo: ${motivo}` : null),
    rodape: juntar(quando(item.executed_at), item.user.name),
  };
}

export default function ServiceOrderTimeline({ serviceOrderId, enabled, abertaEm, concluidaEm, entregueEm, refreshToken = 0, eventos }: Props) {
  const [items, setItems] = useState<TimelineItem[] | null>(null);
  const [erro, setErro] = useState<string | null>(null);

  useEffect(() => {
    if (!enabled || !serviceOrderId) return;
    let cancelado = false;
    setErro(null);
    fetch(`/oficina-auto/service-orders/${serviceOrderId}/history`, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })
      .then(async (res) => {
        if (res.status === 403) throw new Error('Você não tem permissão para ver o histórico desta OS.');
        if (!res.ok) throw new Error(`Não foi possível carregar o histórico (HTTP ${res.status}).`);
        const json = (await res.json()) as { items?: TimelineItem[] };
        if (!cancelado) setItems(json.items ?? []);
      })
      .catch((e) => {
        if (!cancelado) setErro(e instanceof Error ? e.message : 'Não foi possível carregar o histórico.');
      });
    return () => {
      cancelado = true;
    };
  }, [serviceOrderId, enabled, refreshToken]);

  if (erro) return <p className="py-5 text-[13px] text-muted-foreground" role="alert">{erro}</p>;
  if (items === null) return <Skeleton className="mt-5 h-40 w-full" />;

  const datas: Array<[string, string | null | undefined]> = items.length > 0 ? [] : [['Veículo entregue', entregueEm], ['Serviço concluído', concluidaEm]];
  const daEtapa = items.map(linhaDe);
  const mudancas = !eventos?.length ? daEtapa : [
    ...daEtapa,
    ...eventos.map((e): Linha => ({ id: `ev-${e.id}`, em: e.em, titulo: e.titulo, detalhe: e.detalhe, rodape: juntar(quando(e.em), e.quem) })),
  ].sort((a, b) => new Date(b.em ?? 0).getTime() - new Date(a.em ?? 0).getTime());
  const linhas: Linha[] = [
    ...mudancas,
    ...[...datas, ['OS aberta', abertaEm] as [string, string | null]]
      .filter(([, d]) => quando(d) !== null)
      .map(([titulo, d]) => ({ id: titulo, titulo, rodape: quando(d) ?? '' })),
  ];
  if (linhas.length === 0) return <p className="py-5 text-[13px] text-muted-foreground">Nada registrado ainda.</p>;

  return (
    <ol className="py-5 pl-1 text-[13px]" aria-label="Histórico da OS">
      {linhas.map((l, i) => {
        const ultima = i === linhas.length - 1;
        return (
          <li key={l.id} className={cn('relative border-l pl-5', ultima ? 'border-transparent' : 'border-border pb-4')}>
            <span aria-hidden className={cn('absolute -left-[5px] top-1.5 size-[9px] rounded-full', i === 0 ? 'bg-primary' : 'bg-border')} />
            <p className="font-semibold text-foreground">{l.titulo}</p>
            {l.detalhe ? <p className="mt-0.5 text-xs text-muted-foreground">{l.detalhe}</p> : null}
            {l.rodape ? <p className="mt-0.5 text-xs text-muted-foreground">{l.rodape}</p> : null}
          </li>
        );
      })}
    </ol>
  );
}
