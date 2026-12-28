import React, { useMemo, useState, type ReactNode } from 'react'
import { Deferred, Head, router } from '@inertiajs/react'
import AppShellV2 from '@/Layouts/AppShellV2'
import { PageHeader } from '@/Components/PageHeader'
import EmptyState from '@/Components/shared/EmptyState'
import KpiCard from '@/Components/shared/KpiCard'
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable'
import type { ColumnDef } from '@tanstack/react-table'
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert'
import { Button } from '@/Components/ui/button'
import { Skeleton } from '@/Components/ui/skeleton'
import { Grid, Inline } from '@/Components/layout'
import SuperadminTabs from '../../../../Modules/Superadmin/Resources/js/Pages/superadmin/_components/SuperadminTabs'

/**
 * Backup — /backup (Onda 3 do plano de migração).
 *
 * Lei da tela: `Index.charter.md` ao lado. Casos: `Index.casos.md`. Receita:
 * `memory/requisitos/Backup/RUNBOOK-index.md`.
 *
 * ⚠️ Dois fatos que a tela precisa dizer em voz alta, e que o Blade legado calava:
 *  1. o zip é dump do banco INTEIRO — todos os negócios (UC-BKP-08);
 *  2. enquanto o destino for o disco local, backup e servidor caem juntos (UC-BKP-02), a não ser
 *     que outro servidor tenha levado a última cópia (UC-BKP-16).
 *
 * A geração é ASSÍNCRONA desde a Onda 2 (job na fila `backups`): o retorno diz
 * "pode fechar a tela", nunca "backup pronto".
 */

type Backup = {
  file_name: string
  file_size: number
  file_size_human: string
  last_modified: string
  origem: 'agendado' | 'manual'
}

type Props = {
  backups?: PaginatorShape<Backup>
  destino: { disk: string; remoto: boolean; pasta: string; fora?: { quando: string | null; arquivo: string | null; em_dia: boolean } }
  retencao: { estrategia: string; manter: number }
  cron: string
  agendado_ok: boolean
  falhou_em?: string | null
  pode: { gerar: boolean; baixar: boolean; excluir: boolean; motivo?: string }
}

const fmtData = (iso: string) =>
  new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })

function idade(iso: string): string {
  const h = Math.round((Date.now() - new Date(iso).getTime()) / 36e5)
  if (h < 1) return 'agora'
  if (h < 24) return `há ${h} h`
  const d = Math.round(h / 24)
  return d === 1 ? 'há 1 dia' : `há ${d} dias`
}

export default function BackupIndex({
  backups,
  destino,
  retencao,
  cron,
  agendado_ok,
  falhou_em,
  pode,
}: Props) {
  const [copiado, setCopiado] = useState(false)
  const [pedindo, setPedindo] = useState(false)

  // memoizado: `backups ?? []` cru cria identidade nova a cada render e faz os useMemo
  // abaixo recalcularem sempre (react-hooks/exhaustive-deps).
  const lista = useMemo(() => backups?.data ?? [], [backups])
  // `backups` chega depois do primeiro desenho: até lá a tela não afirma nada sobre eles.
  const lendo = backups === undefined
  const ultimo = lista[0]
  const falhou = !lendo && falhou_em && (!ultimo || new Date(ultimo.last_modified) < new Date(falhou_em)) ? falhou_em : null
  const total = useMemo(() => lista.reduce((a, b) => a + b.file_size, 0), [lista])
  const totalHumano = useMemo(
    () => {
      if (total >= 1073741824) return `${(total / 1073741824).toFixed(2).replace('.', ',')} GB`
      if (total > 0 && total < 1048576) return `${Math.max(1, Math.round(total / 1024))} KB`
      return `${Math.round(total / 1048576)} MB`
    },
    [total],
  )

  const gerar = () => {
    if (!window.confirm('Gerar backup agora?\n\nO dump segura conexões do banco enquanto roda. O agendado diário já cobre o dia.')) return
    setPedindo(true)
    router.post('/backup', {}, { preserveScroll: true, onFinish: () => setPedindo(false) })
  }

  const excluir = (b: Backup) => {
    if (lista.length <= 1) return
    if (!window.confirm(`Excluir este backup?\n\n${b.file_name} (${b.file_size_human}) sai do disco na hora. Não tem lixeira e não tem volta.`)) return
    router.delete(`/backup/${encodeURIComponent(b.file_name)}`, { preserveScroll: true })
  }

  const colunas: ColumnDef<Backup, unknown>[] = [
    {
      id: 'arquivo',
      header: 'Arquivo',
      cell: ({ row }) => (
        <>
          <span className="font-mono text-sm">{row.original.file_name}</span>
          <span className="block text-xs text-muted-foreground">banco + storage/app</span>
        </>
      ),
    },
    {
      id: 'origem',
      header: 'Origem',
      cell: ({ row }) => <>{row.original.origem === 'manual' ? 'Manual' : 'Agendado'}</>,
    },
    {
      id: 'tamanho',
      header: 'Tamanho',
      cell: ({ row }) => <span className="font-mono text-xs">{row.original.file_size_human}</span>,
    },
    {
      id: 'data',
      header: 'Data',
      cell: ({ row }) => <span className="whitespace-nowrap font-mono text-xs">{fmtData(row.original.last_modified)}</span>,
    },
    {
      id: 'idade',
      header: 'Idade',
      cell: ({ row }) => <span className="text-xs text-muted-foreground">{idade(row.original.last_modified)}</span>,
    },
    {
      id: 'acoes',
      header: 'Ações',
      cell: ({ row }) => {
        const b = row.original
        const unico = lista.length <= 1
        return (
          <Inline gap={2} justify="end">
            <Button
              variant="outline"
              size="sm"
              disabled={!pode.baixar}
              title={pode.baixar ? undefined : pode.motivo}
              onClick={() => { window.location.href = `/backup/download/${encodeURIComponent(b.file_name)}` }}
            >
              Baixar
            </Button>
            <Button
              variant="ghost"
              size="sm"
              disabled={unico || !pode.excluir}
              title={unico ? 'É o único backup no disco — gere um novo antes de excluir.' : pode.motivo}
              onClick={() => excluir(b)}
            >
              Excluir
            </Button>
          </Inline>
        )
      },
    },
  ]

  const sub = lendo
    ? 'Lendo os backups do disco…'
    : ultimo
    ? `${lista.length} ${lista.length === 1 ? 'arquivo guardado' : 'arquivos guardados'} · último ${idade(ultimo.last_modified)} · ${totalHumano} no disco`
    : 'Nenhum backup no disco — nada para restaurar'

  return (
    <>
      <Head title="Backup" />

      <div data-contract="cabecalho">
        <PageHeader
          title="Backup"
          subtitle={sub}
          below={<SuperadminTabs />}
          actions={
            <Button
              disabled={!pode.gerar || pedindo}
              title={pode.gerar ? undefined : pode.motivo}
              onClick={gerar}
            >
              Gerar backup agora
            </Button>
          }
        />
      </div>

      <Grid data-contract="kpis" min="sm" gap={4} className="mt-4">
        <KpiCard
          label="Último backup"
          value={ultimo ? fmtData(ultimo.last_modified).slice(-5) : '—'}
          description={lendo ? 'lendo…' : ultimo ? idade(ultimo.last_modified) : 'nunca — nada para restaurar'}
          tone={lendo || ultimo ? 'default' : 'danger'}
        />
        <KpiCard
          label="Backups guardados"
          value={lendo ? '—' : lista.length}
          description={`a limpeza diária mantém os ${retencao.manter} mais novos`}
        />
        <KpiCard label="Espaço ocupado" value={lendo ? '—' : totalHumano} description={destino.pasta} />
        <KpiCard
          label="Agendamento diário"
          value={agendado_ok ? 'em dia' : 'parado'}
          description={agendado_ok ? 'o agendado rodou na janela' : 'nenhum automático nas últimas 27 h'}
          tone={agendado_ok ? 'success' : 'danger'}
        />
      </Grid>

      <div data-contract="alerta-destino" className="mt-4 space-y-3">
        {/* UC-BKP-08 — a tela declara o escopo do arquivo, em vez de deixá-lo implícito. */}
        <Alert>
          <AlertTitle className="line-clamp-none">O arquivo contém os dados de todos os negócios</AlertTitle>
          <AlertDescription>
            O backup é um dump do banco inteiro, não apenas do negócio atual. Quem baixa leva os dados
            de todos os clientes junto — trate o arquivo como tal.
          </AlertDescription>
        </Alert>

        {/* UC-BKP-02 */}
        {!destino.remoto && destino.fora?.em_dia && destino.fora.quando && (
          <Alert>
            <AlertTitle className="line-clamp-none">A última cópia já está fora deste servidor</AlertTitle>
            <AlertDescription>
              Outro servidor levou o arquivo <code>{destino.fora.arquivo}</code> em {fmtData(destino.fora.quando)}. Se um dia ele não
              vier, a equipe recebe um aviso.
            </AlertDescription>
          </Alert>
        )}
        {!destino.remoto && !destino.fora?.em_dia && (
          <Alert variant="destructive">
            <AlertTitle className="line-clamp-none">Backup no mesmo servidor não é backup</AlertTitle>
            <AlertDescription>
              <p>
                O destino é o disco <code>{destino.disk}</code> (<code>{destino.pasta}</code>). Se o
                servidor cair, o backup cai junto — baixe o arquivo do dia ou aponte o destino para um
                disco remoto.
              </p>
              {destino.fora?.quando && <p>A última cópia levada para fora é de {fmtData(destino.fora.quando)}.</p>}
            </AlertDescription>
          </Alert>
        )}

        {falhou && (
          <Alert variant="destructive">
            <AlertTitle className="line-clamp-none">O último backup pedido falhou</AlertTitle>
            <AlertDescription>
              Falhou em {fmtData(falhou)} e nenhum backup foi feito depois. O motivo está no registro
              do servidor.
            </AlertDescription>
          </Alert>
        )}

        {!agendado_ok && (
          <Alert variant="destructive">
            <AlertTitle className="line-clamp-none">O agendado não rodou na janela recente</AlertTitle>
            <AlertDescription>
              Nenhum backup automático nas últimas 27 horas. Confira se a linha de cron abaixo está no crontab e se a
              fila está de pé — enquanto isso, o backup depende de alguém clicar.
            </AlertDescription>
          </Alert>
        )}
      </div>

      <div data-contract="lista" className="mt-6">
        <Deferred data="backups" fallback={<Skeleton className="h-64 w-full" />}>
          {lista.length === 0 ? (
            <EmptyState
              title="Nenhum backup no disco."
              description={
                pode.gerar
                  ? 'Gere o primeiro agora ou espere o agendamento diário — sem arquivo, uma falha de servidor não tem volta.'
                  : 'Ninguém gerou backup ainda, e seu acesso não permite gerar.'
              }
            />
          ) : (
            <DataTable
              columns={colunas}
              data={lista}
              pagination={backups as PaginatorShape<Backup>}
              endpoint="/backup"
              // Copy do empty-state da própria tela ("Nenhum backup no disco.").
              caption="Backups no disco"
              rowKey={(b) => b.file_name}
            />
          )}
        </Deferred>
      </div>

      {cron !== '' && (
        <div data-contract="cron" className="mt-6 rounded-lg border p-4">
          <h2 className="text-sm font-semibold">Backup automático</h2>
          <p className="mt-1 text-sm text-muted-foreground">
            O agendado só roda se esta linha existir no crontab do servidor. Sem ela, backup é só o que
            você clicar.
          </p>
          <Inline gap={2} align="center" className="mt-3">
            <code className="flex-1 overflow-x-auto rounded bg-muted px-3 py-2 text-xs">{cron}</code>
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                navigator.clipboard?.writeText(cron)
                setCopiado(true)
                setTimeout(() => setCopiado(false), 1600)
              }}
            >
              {copiado ? 'Copiado' : 'Copiar'}
            </Button>
          </Inline>
          <ul className="mt-3 space-y-1 text-xs text-muted-foreground">
            <li>Pasta: <code>{destino.pasta}</code></li>
            <li>Retenção: <code>{retencao.estrategia}</code> — guarda {retencao.manter}, apaga o resto</li>
            <li>Permissão: <code>backup</code> — sem ela a rota devolve 403</li>
          </ul>
        </div>
      )}
    </>
  )
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
BackupIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Backup" breadcrumbItems={[{ label: 'Plataforma' }, { label: 'Backup' }]}>{page}</AppShellV2>
);
