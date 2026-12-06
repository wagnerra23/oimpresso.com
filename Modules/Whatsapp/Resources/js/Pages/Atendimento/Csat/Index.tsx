// @memcofre
//   tela: /atendimento/csat
//   stories: US-WA-CSAT (PR-6 CYCLE-07) — pesquisa pós-resolução 1-5
//   adrs: 0135 (omnichannel), 0142 (notas internas pattern reusado)
//   spec: memory/requisitos/Whatsapp/COMPARATIVO-MERCADO-2026-05-12.md gap #5 P1
//   permissao: whatsapp.access
//
// Concorrentes referência: Chatwoot CSAT, Take Blip pesquisa pós-atendimento,
// Octadesk NPS. Layout Cockpit V2 (KPI grid 4 cards + tabela últimas 20 + filtro range).

import { useState, type ReactNode } from 'react';
import { router, Deferred } from '@inertiajs/react';
import { Star, Loader2 } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import KpiGrid from '@/Components/shared/KpiGrid';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';

interface RecentResponse {
  id: number;
  score: number;
  comment: string | null;
  asked_at: string | null;
  responded_at: string | null;
  conversation: {
    id: number;
    contact_name: string;
    channel_label: string | null;
    channel_type: string | null;
  } | null;
  resolved_by: {
    id: number;
    name: string;
  } | null;
}

interface Props {
  businessId: number;
  range: number;
  // D-14 perf — props deferred no backend (?: opcional até async fetch resolver)
  kpis?: {
    avg_score: number;
    total_asked: number;
    total_responded: number;
    response_rate: number;
  };
  distribution?: Record<string, number>;
  recent?: RecentResponse[];
}

function StarRow({ score }: { score: number }) {
  return (
    <span className="inline-flex items-center gap-0.5" role="img" aria-label={`${score} de 5 estrelas`}>
      {Array.from({ length: 5 }).map((_, i) => (
        <Star
          key={i}
          size={14}
          aria-hidden
          className={i < score ? 'fill-warning text-warning' : 'text-muted-foreground/40'}
        />
      ))}
    </span>
  );
}

function formatDateTime(iso: string | null): string {
  if (!iso) return '—';
  try {
    return new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
  } catch {
    return iso;
  }
}

function toneForScore(score: number): 'success' | 'info' | 'warning' | 'danger' {
  if (score >= 4.5) return 'success';
  if (score >= 3.5) return 'info';
  if (score >= 2.5) return 'warning';
  return 'danger';
}

export default function CsatIndex({ range, kpis, distribution, recent }: Props) {
  const [rangeFilter, setRangeFilter] = useState<string>(String(range));

  function onRangeChange(value: string) {
    setRangeFilter(value);
    // D-14: partial reload — só re-busca o que muda com o range
    // (businessId é estático por business; kpis/distribution/recent são defer no controller).
    router.get(route('atendimento.csat.index'), { range: value }, {
      preserveState: true,
      preserveScroll: true,
      only: ['range', 'kpis', 'distribution', 'recent'],
    });
  }

  const maxBar = Math.max(1, ...Object.values(distribution ?? {}));

  return (
    <div className="mx-auto max-w-7xl p-6 space-y-4">
      <PageHeader
        leading={<Star className="h-5 w-5 text-primary" aria-hidden="true" />}
        title="CSAT — Satisfação pós-atendimento"
        subtitle="Pesquisa de 1 a 5 enviada quando o atendente marca a conversa como resolvida. A nota vem da próxima mensagem do cliente."
        // Antes (header antigo `shared/PageHeader`) o seletor ia em `actions`, prop que aquele
        // header não lia — o filtro 7/30/90 dias nunca aparecia. No canon a prop é `actions`.
        actions={
          <Select value={rangeFilter} onValueChange={onRangeChange}>
            <SelectTrigger className="w-[160px]" aria-label="Período">
              <SelectValue placeholder="Período" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="7">Últimos 7 dias</SelectItem>
              <SelectItem value="30">Últimos 30 dias</SelectItem>
              <SelectItem value="90">Últimos 90 dias</SelectItem>
            </SelectContent>
          </Select>
        }
      />

      {/* D-14 perf — KPIs deferred, skeleton 4 cards enquanto async fetch */}
      <Deferred
        data="kpis"
        fallback={(
          <KpiGrid cols={4}>
            {Array.from({ length: 4 }).map((_, i) => (
              <Card key={i}>
                <CardContent className="p-4 space-y-2">
                  <div className="h-3 w-20 bg-muted/40 rounded animate-pulse" />
                  <div className="h-8 w-16 bg-muted/40 rounded animate-pulse" />
                  <div className="h-3 w-32 bg-muted/30 rounded animate-pulse" />
                </CardContent>
              </Card>
            ))}
          </KpiGrid>
        )}
      >
        {kpis && (
          <KpiGrid cols={4}>
            <KpiCard
              icon="star"
              tone={kpis.total_responded > 0 ? toneForScore(kpis.avg_score) : 'default'}
              label="Score médio"
              value={kpis.total_responded > 0 ? kpis.avg_score.toFixed(2) : '—'}
              description={`Escala 1-5 (${kpis.total_responded} respostas)`}
            />
            <KpiCard
              icon="send"
              tone="default"
              label="Pesquisas enviadas"
              value={kpis.total_asked.toLocaleString('pt-BR')}
              description="No período selecionado"
            />
            <KpiCard
              icon="message-circle"
              tone={kpis.total_responded > 0 ? 'info' : 'default'}
              label="Respondidas"
              value={kpis.total_responded.toLocaleString('pt-BR')}
              description="Score 1-5 detectado"
            />
            <KpiCard
              icon="percent"
              tone={kpis.response_rate >= 30 ? 'success' : kpis.response_rate >= 15 ? 'warning' : 'danger'}
              label="Taxa de resposta"
              value={`${kpis.response_rate.toFixed(1)}%`}
              description="Respondidas / Enviadas"
            />
          </KpiGrid>
        )}
      </Deferred>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Distribuição de notas</CardTitle>
        </CardHeader>
        <CardContent>
          {/* D-14 perf — distribution deferred (5 counts) */}
          <Deferred
            data="distribution"
            fallback={(
              <div className="space-y-2">
                {[5, 4, 3, 2, 1].map(score => (
                  <div key={score} className="flex items-center gap-3 text-sm">
                    <div className="w-16 h-4 bg-muted/40 rounded animate-pulse" />
                    <div className="flex-1 h-3 bg-muted/40 rounded-full animate-pulse" />
                    <div className="w-12 h-3 bg-muted/40 rounded animate-pulse" />
                  </div>
                ))}
              </div>
            )}
          >
          <div className="space-y-2">
            {[5, 4, 3, 2, 1].map(score => {
              const count = distribution?.[String(score)] ?? 0;
              const widthPct = (count / maxBar) * 100;
              return (
                <div key={score} className="flex items-center gap-3 text-sm">
                  <div className="w-16">
                    <StarRow score={score} />
                  </div>
                  <div className="flex-1 bg-muted rounded-full h-3 overflow-hidden">
                    <div
                      className={`h-full rounded-full transition-all ${
                        score >= 4 ? 'bg-success'
                          : score === 3 ? 'bg-warning'
                            : 'bg-destructive'
                      }`}
                      style={{ width: `${widthPct}%` }}
                    />
                  </div>
                  <div className="w-12 text-right tabular-nums text-muted-foreground">
                    {count}
                  </div>
                </div>
              );
            })}
          </div>
          </Deferred>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Últimas respostas</CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {/* D-14 perf — recent deferred (query+eager+map 20 rows) */}
          <Deferred
            data="recent"
            fallback={(
              <div className="overflow-x-auto p-4 space-y-2">
                {Array.from({ length: 5 }).map((_, i) => (
                  <div key={i} className="flex gap-3 items-center py-2">
                    <div className="h-4 w-16 bg-muted/40 rounded animate-pulse" />
                    <div className="h-4 w-32 bg-muted/40 rounded animate-pulse" />
                    <div className="h-4 w-24 bg-muted/40 rounded animate-pulse" />
                    <div className="h-4 w-20 bg-muted/30 rounded animate-pulse" />
                    <div className="h-4 flex-1 bg-muted/30 rounded animate-pulse" />
                  </div>
                ))}
                <div className="flex items-center justify-center text-muted-foreground text-xs pt-2">
                  <Loader2 size={14} className="animate-spin mr-2" aria-hidden /> Carregando respostas…
                </div>
              </div>
            )}
          >
          {!recent || recent.length === 0 ? (
            <EmptyState
              icon="star"
              title="Sem respostas ainda"
              description="Quando clientes responderem 1-5 às pesquisas CSAT enviadas após você marcar a conversa como resolvida, elas aparecem aqui."
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-muted/50 text-xs uppercase text-muted-foreground">
                  <tr>
                    <th className="px-4 py-3 text-left">Nota</th>
                    <th className="px-4 py-3 text-left">Cliente</th>
                    <th className="px-4 py-3 text-left">Canal</th>
                    <th className="px-4 py-3 text-left">Atendente</th>
                    <th className="px-4 py-3 text-left">Comentário</th>
                    <th className="px-4 py-3 text-left">Respondido em</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {recent.map(r => (
                    <tr key={r.id} className="hover:bg-muted/30">
                      <td className="px-4 py-3">
                        <StarRow score={r.score} />
                      </td>
                      <td className="px-4 py-3">
                        {r.conversation ? (
                          <a
                            href={`/atendimento/inbox?thread=${r.conversation.id}`}
                            className="text-foreground hover:underline"
                          >
                            {r.conversation.contact_name}
                          </a>
                        ) : (
                          <span className="text-muted-foreground">—</span>
                        )}
                      </td>
                      <td className="px-4 py-3 text-muted-foreground">
                        {r.conversation?.channel_label ?? '—'}
                      </td>
                      <td className="px-4 py-3 text-muted-foreground">
                        {r.resolved_by?.name ?? '—'}
                      </td>
                      <td className="px-4 py-3 text-muted-foreground max-w-xs truncate" title={r.comment ?? ''}>
                        {r.comment ?? <span className="italic text-xs">sem comentário</span>}
                      </td>
                      <td className="px-4 py-3 text-muted-foreground tabular-nums text-xs">
                        {formatDateTime(r.responded_at)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          </Deferred>
        </CardContent>
      </Card>
    </div>
  );
}

CsatIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
