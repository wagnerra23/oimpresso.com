// @auditoria
//   tela: /auditoria
//   adrs: 0079 Art. 9 (Auditoria activity_log), 0127 (Modules/Auditoria UI + undo)
//   runbook: memory/requisitos/Auditoria/SPEC.md US-AUDIT-007/010
//   charter: ./Index.charter.md

import React, { useEffect, useState, type ReactNode } from 'react'
import { Deferred, Link, router } from '@inertiajs/react'
import AppShellV2 from '@/Layouts/AppShellV2'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Badge } from '@/Components/ui/badge'
import { Input } from '@/Components/ui/input'
import { Skeleton } from '@/Components/ui/skeleton'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select'
import { PageHeader } from '@/Components/PageHeader'
import { Icon } from '@/Components/Icon'
import EmptyState from '@/Components/shared/EmptyState'
import { Stack } from '@/Components/layout'
import ExportarTrilha from './_components/ExportarTrilha'

interface Activity {
  id: number
  log_name: string | null
  description: string
  subject_type: string | null
  subject_id: number | null
  causer_type: string | null
  causer_id: number | null
  causer_label: string
  properties: Record<string, unknown> | null
  business_id: number | null
  created_at: string
}

interface Filters {
  causer_kind?: string | null
  event?: string | null
  subject_type?: string | null
  subject_id?: string | number | null
  causer_id?: string | number | null
  period_start?: string | null
  period_end?: string | null
}

interface Paginator<T> {
  data: T[]
  current_page?: number
  last_page?: number
  total?: number
  links?: Array<{ url: string | null; label: string; active: boolean }>
}

interface Props {
  activities?: Activity[] | Paginator<Activity> | null
  filters?: Filters
  autores?: { id: number; nome: string }[]
}

// Sentinel pro Radix Select (value="" é proibido pelo Radix).
const ALL = '__all__'

// Filtros REAIS aceitos pelo backend (AuditEntryService::ALLOWED_FILTERS +
// FilterAuditEntriesRequest): causer_kind, event, subject_type, subject_id, causer_id, period_start, period_end. NÃO inventar
// chaves — normalizeFilters() faz array_intersect_key e descarta o resto.
const CAUSER_KIND_OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'user', label: 'Usuário' },
  { value: 'ia', label: 'IA' },
  { value: 'system', label: 'Sistema' },
]

const EVENT_OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'created', label: 'Criado' },
  { value: 'updated', label: 'Atualizado' },
  { value: 'deleted', label: 'Excluído' },
  { value: 'restored', label: 'Restaurado' },
  { value: 'reverted', label: 'Revertido' },
]

function normalizeActivities(input: Props['activities']): Activity[] {
  if (!input) return []
  if (Array.isArray(input)) return input
  if (typeof input === 'object' && 'data' in input && Array.isArray(input.data)) {
    return input.data
  }
  return []
}

function paginatorMeta(
  input: Props['activities'],
): { total: number; current_page: number; last_page: number; links: Paginator<Activity>['links'] } | null {
  if (!input || Array.isArray(input)) return null
  return {
    total: input.total ?? input.data.length,
    current_page: input.current_page ?? 1,
    last_page: input.last_page ?? 1,
    links: input.links,
  }
}

type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline'

function logNameVariant(logName: string | null): BadgeVariant {
  if (!logName) return 'outline'
  if (logName.startsWith('sales')) return 'default'
  if (logName.startsWith('financeiro')) return 'default'
  if (logName.startsWith('whatsapp')) return 'secondary'
  if (logName.startsWith('crm')) return 'secondary'
  if (logName.includes('mfg') || logName.startsWith('manufacturing')) return 'secondary'
  return 'outline'
}

function TableSkeleton(): React.ReactElement {
  return (
    <div className="p-4 space-y-3" aria-busy="true" aria-label="Carregando atividades">
      {Array.from({ length: 8 }).map((_, i) => (
        <div key={i} className="flex items-center gap-4">
          <Skeleton className="h-4 w-32" />
          <Skeleton className="h-5 w-20 rounded-full" />
          <Skeleton className="h-4 flex-1" />
          <Skeleton className="h-4 w-24" />
          <Skeleton className="h-4 w-16" />
        </div>
      ))}
    </div>
  )
}

function ActivitiesTable({ activities }: { activities: Props['activities'] }): React.ReactElement {
  const rows = normalizeActivities(activities)
  const meta = paginatorMeta(activities)

  if (rows.length === 0) {
    return (
      <div className="p-6">
        <EmptyState
          icon="ShieldCheck"
          title="Nenhuma atividade encontrada"
          description="Quando usuários do sistema executarem ações, elas aparecem aqui."
        />
      </div>
    )
  }

  return (
    <>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-muted/50 border-b border-border">
            <tr className="text-left">
              <th className="px-4 py-2 font-semibold text-muted-foreground">Quando</th>
              <th className="px-4 py-2 font-semibold text-muted-foreground">Log</th>
              <th className="px-4 py-2 font-semibold text-muted-foreground">Descrição</th>
              <th className="px-4 py-2 font-semibold text-muted-foreground">Entidade</th>
              <th className="px-4 py-2 font-semibold text-muted-foreground">Por</th>
              <th className="px-4 py-2 font-semibold text-muted-foreground text-right">Ações</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((a) => (
              <tr key={a.id} className="border-b border-border last:border-0 hover:bg-muted/40 transition-colors">
                <td className="px-4 py-2 text-xs text-muted-foreground whitespace-nowrap">
                  {new Date(a.created_at).toLocaleString('pt-BR')}
                </td>
                <td className="px-4 py-2">
                  <Badge variant={logNameVariant(a.log_name)}>{a.log_name ?? '—'}</Badge>
                </td>
                <td className="px-4 py-2 text-foreground">{a.description}</td>
                <td className="px-4 py-2 text-xs text-muted-foreground font-mono">
                  {a.subject_type ? `${a.subject_type.split('\\').pop() || a.subject_type} #${a.subject_id ?? '?'}` : '—'}
                </td>
                <td className="px-4 py-2 text-xs text-muted-foreground">
                  {a.causer_label}
                </td>
                <td className="px-4 py-2 text-right">
                  <Link
                    href={`/auditoria/${a.id}`}
                    className="text-primary hover:underline text-xs font-medium"
                  >
                    Ver →
                  </Link>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {meta && meta.last_page > 1 && (
        <div className="flex items-center justify-between gap-4 border-t border-border px-4 py-3 text-xs text-muted-foreground">
          <span className="tabular-nums">
            Página {meta.current_page} de {meta.last_page} · {meta.total} registros
          </span>
          <div className="flex flex-wrap gap-1">
            {(meta.links ?? []).map((l, i) => (
              <button
                key={i}
                type="button"
                disabled={!l.url}
                onClick={() => l.url && router.visit(l.url, {
                  // D-14: partial reload — só re-busca o que muda ao paginar
                  preserveScroll: true, preserveState: true, only: ['activities', 'filters'],
                })}
                className={
                  'min-w-7 rounded-md border px-2 py-1 text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed ' +
                  (l.active
                    ? 'border-primary bg-primary/10 text-primary'
                    : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground')
                }
                dangerouslySetInnerHTML={{ __html: l.label }}
              />
            ))}
          </div>
        </div>
      )}
    </>
  )
}

function AuditoriaIndex({ activities, filters = {}, autores }: Props): React.ReactElement {
  const [causerKind, setCauserKind] = useState<string>(filters.causer_kind ?? ALL)
  const [event, setEvent] = useState<string>(filters.event ?? ALL)
  const [subjectType, setSubjectType] = useState<string>(filters.subject_type ?? '')

  const [registro, setRegistro] = useState<string>(filters.subject_id ? String(filters.subject_id) : '')
  const [autor, setAutor] = useState<string>(filters.causer_id ? String(filters.causer_id) : ALL)
  const [de, setDe] = useState<string>(filters.period_start ?? '')
  const [ate, setAte] = useState<string>(filters.period_end ?? '')

  type Mudanca = { causer_kind?: string; event?: string; subject_type?: string; subject_id?: string; causer_id?: string; period_start?: string; period_end?: string }
  const parametros = (next: Mudanca = {}): Record<string, string> => {
    const params: Record<string, string> = {}
    const ck = next.causer_kind ?? causerKind
    const ev = next.event ?? event
    const st = next.subject_type ?? subjectType

    if (ck && ck !== ALL) params.causer_kind = ck
    if (ev && ev !== ALL) params.event = ev
    if (st.trim()) params.subject_type = st.trim()
    const numero = next.subject_id ?? registro
    if (numero) params.subject_id = numero
    const quem = next.causer_id ?? autor
    const inicio = next.period_start ?? de
    const fim = next.period_end ?? ate
    if (quem !== ALL) params.causer_id = quem
    if (inicio) params.period_start = inicio
    if (fim) params.period_end = fim
    return params
  }

  const applyFilters = (next: Mudanca) => {
    router.get('/auditoria', parametros(next), {
      preserveScroll: true,
      preserveState: true,
      replace: true,
      only: ['activities', 'filters'],
    })
  }

  // Debounce só pro input livre de subject_type (Selects aplicam no change).
  useEffect(() => {
    const current = filters.subject_type ?? ''
    if (subjectType === current) return
    const t = setTimeout(() => applyFilters({ subject_type: subjectType }), 400)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [subjectType])

  useEffect(() => {
    if (registro === String(filters.subject_id ?? '')) return
    const t = setTimeout(() => applyFilters({ subject_id: registro }), 400)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [registro])

  const hasActiveFilter = causerKind !== ALL || event !== ALL || subjectType.trim() !== '' || registro !== '' || autor !== ALL || de !== '' || ate !== ''

  const clearAll = () => {
    setCauserKind(ALL)
    setEvent(ALL)
    setSubjectType('')
    setRegistro('')
    setAutor(ALL)
    setDe('')
    setAte('')
    router.get('/auditoria', {}, {
      preserveScroll: true,
      preserveState: true,
      replace: true,
      only: ['activities', 'filters'],
    })
  }

  return (
    <>
      <PageHeader
        title="Auditoria"
        leading={<Icon name="ShieldCheck" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        subtitle="Quem mudou o quê, e quando"
        actions={<ExportarTrilha filtros={parametros()} />}
      />

      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-sm">Filtros</CardTitle>
        </CardHeader>
        <CardContent>
          <div className="flex flex-wrap items-end gap-3">
            <div className="flex flex-col gap-1.5">
              <span className="text-xs font-medium text-muted-foreground">Origem</span>
              <Select
                value={causerKind}
                onValueChange={(v) => {
                  setCauserKind(v)
                  applyFilters({ causer_kind: v })
                }}
              >
                <SelectTrigger className="w-44">
                  <SelectValue placeholder="Qualquer origem" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>Qualquer origem</SelectItem>
                  {CAUSER_KIND_OPTIONS.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                      {o.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="flex flex-col gap-1.5">
              <span className="text-xs font-medium text-muted-foreground">Evento</span>
              <Select
                value={event}
                onValueChange={(v) => {
                  setEvent(v)
                  applyFilters({ event: v })
                }}
              >
                <SelectTrigger className="w-44">
                  <SelectValue placeholder="Qualquer evento" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>Qualquer evento</SelectItem>
                  {EVENT_OPTIONS.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                      {o.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="flex flex-col gap-1.5">
              <span className="text-xs font-medium text-muted-foreground">Entidade</span>
              <Input
                type="text"
                value={subjectType}
                onChange={(e) => setSubjectType(e.target.value)}
                placeholder="ex: Transaction"
                className="w-56"
                aria-label="Filtrar por tipo de entidade"
              />
            </div>

            <Stack gap={1}>
              <span className="text-xs font-medium text-muted-foreground">Nº do registro</span>
              <Input inputMode="numeric" value={registro} aria-label="Filtrar por número do registro" className="w-32" placeholder="ex: 1234"
                onChange={(e) => setRegistro(e.target.value.replace(/\D/g, ''))} />
            </Stack>

            <Stack gap={1}>
              <span className="text-xs font-medium text-muted-foreground">Por</span>
              <Select value={autor} onValueChange={(v) => { setAutor(v); applyFilters({ causer_id: v }) }}>
                <SelectTrigger className="w-48" aria-label="Filtrar por pessoa"><SelectValue placeholder="Qualquer pessoa" /></SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>Qualquer pessoa</SelectItem>
                  {(autores ?? []).map((a) => <SelectItem key={a.id} value={String(a.id)}>{a.nome}</SelectItem>)}
                </SelectContent>
              </Select>
            </Stack>

            <Stack gap={1}>
              <span className="text-xs font-medium text-muted-foreground">De</span>
              <Input type="date" value={de} max={ate || undefined} aria-label="De" className="w-40" onChange={(e) => { setDe(e.target.value); applyFilters({ period_start: e.target.value }) }} />
            </Stack>
            <Stack gap={1}>
              <span className="text-xs font-medium text-muted-foreground">Até</span>
              <Input type="date" value={ate} min={de || undefined} aria-label="Até" className="w-40" onChange={(e) => { setAte(e.target.value); applyFilters({ period_end: e.target.value }) }} />
            </Stack>

            {hasActiveFilter && (
              <button
                type="button"
                onClick={clearAll}
                className="h-9 rounded-md px-3 text-xs font-medium text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
              >
                Limpar filtros
              </button>
            )}
          </div>
        </CardContent>
      </Card>

      <Card className="mt-4">
        <CardHeader className="pb-2">
          <CardTitle className="text-sm flex items-center justify-between gap-2">
            <span>Atividades recentes</span>
            {hasActiveFilter && <Badge variant="secondary">Filtros ativos</Badge>}
          </CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          <Deferred data="activities" fallback={<TableSkeleton />}>
            <ActivitiesTable activities={activities} />
          </Deferred>
        </CardContent>
      </Card>

      <p className="text-xs text-muted-foreground mt-4">
        Constituição v2 Art. 9 · activity_log append-only (trigger MySQL ADR 0084) · RevertService US-AUDIT-008 (pendente)
      </p>
    </>
  )
}

AuditoriaIndex.layout = (page: ReactNode): React.ReactElement => (
  <AppShellV2 title="Auditoria" breadcrumbItems={[{ label: 'Administração' }, { label: 'Auditoria' }]}>
    {page}
  </AppShellV2>
)

export default AuditoriaIndex
