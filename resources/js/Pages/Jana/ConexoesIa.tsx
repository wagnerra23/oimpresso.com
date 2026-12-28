// Jana/ConexoesIa — Plataforma › Manutenção › Conexões de IA (`/superadmin/conexoes-ia`, US-COPI-156).
//
// Lei: `ConexoesIa.charter.md`. Casos: `ConexoesIa.casos.md`.
// Âncora de forma: `prototipo-ui/cowork/Wagner/conexoes-ia-page.jsx`.
import { useState, type ReactNode } from 'react'
import { Deferred, Head, router } from '@inertiajs/react'
import { toast } from 'sonner'
import AppShellV2 from '@/Layouts/AppShellV2'
import { PageHeader } from '@/Components/PageHeader'
import EmptyState from '@/Components/shared/EmptyState'
import SuperadminTabs from '@/Components/shared/SuperadminTabs'
import { Inline, Stack } from '@/Components/layout'
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent,
  AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { Skeleton } from '@/Components/ui/skeleton'
import { fmtDataBr } from '@/Lib/datetime-br'
import { haQuanto, motivo, pedir } from './_shared/conexaoClaude'

interface Conexao {
  id: number
  nome: string
  pessoa: string
  usado_em: string | null
  vale_ate: string | null
  consultas: number
}

interface Empresa {
  id: number
  nome: string
  equipe: boolean
  conexoes: Conexao[]
}

interface Corte { titulo: string; url: string; equipe: boolean }

const URL_TELA = '/superadmin/conexoes-ia'

const plural = (n: number, um: string, varios: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? um : varios}`
const consultas = (n: number) => plural(n, 'consulta', 'consultas')

function resumo(empresas?: Empresa[]): string {
  if (!empresas) return 'Quem ligou o Claude, em cada empresa.'
  const total = empresas.reduce((t, e) => t + e.conexoes.length, 0)
  return `${plural(total, 'conexão ligada', 'conexões ligadas')} em ${plural(empresas.length, 'empresa', 'empresas')}`
}

export default function ConexoesIa({ empresas }: { empresas?: Empresa[] }) {
  const [corte, setCorte] = useState<Corte | null>(null)

  async function confirmar(c: Corte) {
    try {
      const res = await pedir('DELETE', c.url)
      if (res.ok) toast.success('Acesso cortado')
      else toast.error(await motivo(res))
    } catch {
      toast.error('Sem conexão com o servidor. Tente de novo.')
    }
    router.reload({ only: ['empresas'] })
  }

  return (
    <>
      <Head title="Conexões de IA" />
      <PageHeader title="Conexões de IA" subtitle={resumo(empresas)} below={<SuperadminTabs />} />

      <div data-contract="conexoes-ia-lista" className="p-6">
        <Deferred data="empresas" fallback={<Skeleton className="h-40 w-full" />}>
          <Stack gap={4}>
            {empresas?.length === 0 && (
              <EmptyState
                icon="plug"
                title="Ninguém conectou o Claude ainda"
                description="O dono da empresa conecta em Sistema, Conectar meu Claude."
              />
            )}
            {empresas?.map((e) => <CartaoDaEmpresa key={e.id} empresa={e} onCortar={setCorte} />)}
          </Stack>
        </Deferred>
      </div>

      <AlertDialog open={corte !== null} onOpenChange={(o) => { if (!o) setCorte(null) }}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{corte?.titulo}</AlertDialogTitle>
            <AlertDialogDescription>
              O Claude para de ver os dados em até um minuto.{' '}
              {corte?.equipe
                ? 'Esta conexão é da equipe: quem a usa precisa de uma chave nova.'
                : 'O dono ainda pode conectar de novo; para impedir, tire a Jana do pacote da empresa.'}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction variant="destructive" onClick={() => { if (corte) void confirmar(corte) }}>
              Cortar acesso
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}

function CartaoDaEmpresa({ empresa: e, onCortar }: { empresa: Empresa; onCortar: (c: Corte) => void }) {
  const total = e.conexoes.reduce((t, c) => t + c.consultas, 0)
  return (
    <section aria-label={e.nome} className="rounded-lg border bg-card p-4">
      <Inline gap={3} wrap justify="between">
        <div className="min-w-0">
          <h2 className="wrap-anywhere text-sm font-semibold">{e.nome}</h2>
          <p className="text-xs text-muted-foreground tabular-nums">
            {plural(e.conexoes.length, 'conexão', 'conexões')}, {consultas(total)} em 30 dias
          </p>
        </div>
        {e.equipe
          ? <Badge variant="secondary">Equipe</Badge>
          // id 0 = quem não tem empresa: não há empresa para cortar inteira.
          : e.id > 0 && (
            <Button
              size="sm"
              variant="outline"
              aria-label={`Cortar todas de ${e.nome}`}
              onClick={() => onCortar({ titulo: `Cortar todas as conexões de ${e.nome}?`, url: `${URL_TELA}/empresa/${e.id}`, equipe: false })}
            >
              Cortar todas
            </Button>
          )}
      </Inline>
      <ul className="mt-3 divide-y border-t">
        {e.conexoes.map((c) => (
          <Inline key={c.id} gap={3} wrap asChild className="py-3">
            <li>
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium" title={c.nome}>{c.nome}</p>
                <p className="wrap-anywhere text-xs text-muted-foreground">
                  {`${c.pessoa}. ${c.usado_em ? `Usado ${haQuanto(c.usado_em)}` : 'Nunca usado'}${c.vale_ate ? `, vale até ${fmtDataBr(c.vale_ate)}` : ''}`}
                </p>
              </div>
              <span className="text-xs text-muted-foreground tabular-nums">{consultas(c.consultas)}</span>
              <Button
                size="sm"
                variant="ghost"
                aria-label={`Cortar ${c.nome} de ${c.pessoa}`}
                onClick={() => onCortar({ titulo: `Cortar ${c.nome}?`, url: `${URL_TELA}/${c.id}`, equipe: e.equipe })}
              >
                Cortar
              </Button>
            </li>
          </Inline>
        ))}
      </ul>
    </section>
  )
}

ConexoesIa.layout = (page: ReactNode) => (
  <AppShellV2 title="Conexões de IA" breadcrumbItems={[{ label: 'Plataforma' }, { label: 'Manutenção' }, { label: 'Conexões de IA' }]}>
    {page}
  </AppShellV2>
)
