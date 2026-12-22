// Jana/ConectarClaude — Sistema › Conectar meu Claude (`/ia/conectar-claude`, US-COPI-155).
//
// Lei: `ConectarClaude.charter.md`. Casos: `ConectarClaude.casos.md`.
// Âncora de forma: `prototipo-ui/cowork/Wagner/conectar-claude-page.jsx` (visto por [W] em 2026-12-22).
//
// A chave NUNCA passa por esta tela como texto: ela vem dentro do arquivo baixado.
import { useId, useState, type FormEvent, type ReactNode } from 'react'
import { Deferred, Head, router } from '@inertiajs/react'
import { Check, Download, Laptop, X } from 'lucide-react'
import { toast } from 'sonner'
import AppShellV2 from '@/Layouts/AppShellV2'
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader'
import EmptyState from '@/Components/shared/EmptyState'
import { Grid, Inline, Stack } from '@/Components/layout'
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent,
  AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Skeleton } from '@/Components/ui/skeleton'

interface Conexao {
  id: number
  nome: string
  /** ISO do último uso; null = ainda não perguntou nada. */
  usado_em: string | null
  /** `YYYY-MM-DD`; null = sem validade. */
  vale_ate: string | null
}

interface Props {
  conexoes?: Conexao[]
  maximo: number
}

const URL_TELA = '/ia/conectar-claude'
const PERGUNTAS = ['Como está a empresa hoje?', 'Quem está me devendo?', 'Quais serviços estão atrasados?']
const PODE = ['Ler os dados da sua empresa', 'Sugerir o que fazer, com o link']
const NAO_PODE = ['Alterar, aprovar ou enviar', 'Ver outra empresa']

function haQuanto(iso: string): string {
  const minutos = Math.round((Date.now() - new Date(iso).getTime()) / 60_000)
  if (minutos < 2) return 'agora há pouco'
  if (minutos < 60) return `há ${minutos} minutos`
  const horas = Math.round(minutos / 60)
  if (horas < 24) return horas === 1 ? 'há 1 hora' : `há ${horas} horas`
  const dias = Math.round(horas / 24)
  return dias === 1 ? 'há 1 dia' : `há ${dias} dias`
}

function situacao(c: Conexao): string {
  const uso = c.usado_em ? `Usado ${haQuanto(c.usado_em)}` : 'Aguardando a primeira pergunta'
  return c.vale_ate ? `${uso}, vale até ${c.vale_ate.split('-').reverse().join('/')}` : uso
}

function pedir(metodo: 'POST' | 'DELETE', url: string, corpo?: Record<string, string>): Promise<Response> {
  return fetch(url, {
    method: metodo,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: corpo ? JSON.stringify(corpo) : undefined,
  })
}

/** A mensagem do servidor quando existe; senão, uma que diz o que fazer. */
async function motivo(res: Response): Promise<string> {
  const dados = (await res.json().catch(() => null)) as { message?: string } | null
  return res.status === 422 && dados?.message ? dados.message : 'Não deu certo. Atualize a página e tente de novo.'
}

export default function ConectarClaude({ conexoes, maximo }: Props) {
  const idNome = useId()
  const [aberto, setAberto] = useState(false)
  const [nome, setNome] = useState('')
  const [erro, setErro] = useState<string | null>(null)
  const [baixando, setBaixando] = useState(false)
  const [pronto, setPronto] = useState(false)
  const [desligar, setDesligar] = useState<Conexao | null>(null)

  const abrir = () => { setAberto(true); setPronto(false); setErro(null) }

  async function baixar(e: FormEvent) {
    e.preventDefault()
    if (baixando) return
    if (!nome.trim()) { setErro('Dê um nome para reconhecer depois.'); return }
    setBaixando(true)
    setErro(null)
    setPronto(false)
    try {
      const res = await pedir('POST', URL_TELA, { nome: nome.trim() })
      if (!res.ok) { setErro(await motivo(res)); return }
      const url = URL.createObjectURL(await res.blob())
      const a = document.createElement('a')
      a.href = url
      a.download = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? 'oimpresso.dxt'
      document.body.appendChild(a)
      a.click()
      a.remove()
      URL.revokeObjectURL(url)
      setNome('')
      setPronto(true)
      router.reload({ only: ['conexoes'] })
    } catch {
      setErro('Sem conexão com o servidor. Tente de novo.')
    } finally {
      setBaixando(false)
    }
  }

  async function confirmarDesligar(c: Conexao) {
    try {
      const res = await pedir('DELETE', `${URL_TELA}/${c.id}`)
      if (res.ok) toast.success(`${c.nome} foi desligado`)
      else toast.error(await motivo(res))
    } catch {
      toast.error('Sem conexão com o servidor. Tente de novo.')
    }
    router.reload({ only: ['conexoes'] })
  }

  return (
    <>
      <Head title="Conectar meu Claude" />
      <PageHeader
        title="Conectar meu Claude"
        subtitle="Pergunte sobre a sua empresa direto no Claude."
        actions={<PageHeaderPrimary label="Conectar computador" onClick={abrir} />}
      />

      <Stack gap={4} className="p-6">
        {aberto && (
          <Cartao data-contract="claude-nova" titulo="Nova conexão">
            <form onSubmit={(e) => { void baixar(e) }} noValidate>
              <Stack gap={2}>
                <Label htmlFor={idNome}>Nome deste computador</Label>
                <Input
                  id={idNome}
                  value={nome}
                  maxLength={60}
                  autoFocus
                  placeholder="Computador do escritório"
                  aria-invalid={erro !== null}
                  aria-describedby={erro ? `${idNome}-erro` : undefined}
                  onChange={(e) => { setNome(e.target.value); setErro(null) }}
                />
                {erro && <p id={`${idNome}-erro`} role="alert" className="text-sm text-destructive">{erro}</p>}
                <Inline gap={2}>
                  <Button type="submit" size="sm" disabled={baixando}>
                    <Download aria-hidden /> {baixando ? 'Preparando…' : 'Baixar conexão'}
                  </Button>
                  <Button type="button" size="sm" variant="ghost" onClick={() => setAberto(false)}>
                    {pronto ? 'Fechar' : 'Cancelar'}
                  </Button>
                </Inline>
                <p role="status" className="text-sm text-muted-foreground">
                  {pronto && 'Arquivo baixado. Abra no Claude Desktop e confirme a instalação. Não envie o arquivo a ninguém: quem tiver ele lê os dados da sua empresa.'}
                </p>
              </Stack>
            </form>
          </Cartao>
        )}

        <Cartao data-contract="claude-conexoes" titulo="Conexões">
          <Deferred data="conexoes" fallback={<Skeleton className="h-14 w-full" />}>
            <ListaConexoes conexoes={conexoes ?? []} maximo={maximo} onDesligar={setDesligar} />
          </Deferred>
        </Cartao>

        <Grid cols={1} gap={4} className="md:grid-cols-2">
          <Cartao data-contract="claude-exemplos" titulo="Experimente perguntar">
            <ul className="space-y-2 text-sm">
              {PERGUNTAS.map((p) => <li key={p} className="rounded-md bg-muted px-3 py-2">{p}</li>)}
            </ul>
          </Cartao>
          <Cartao data-contract="claude-limites" titulo="O que o Claude pode">
            <ul className="space-y-2 text-sm text-muted-foreground">
              {PODE.map((p) => (
                <li key={p} className="flex items-center gap-2">
                  <Check aria-hidden className="size-4 text-success" /><span className="sr-only">Pode: </span>{p}
                </li>
              ))}
              {NAO_PODE.map((p) => (
                <li key={p} className="flex items-center gap-2">
                  <X aria-hidden className="size-4 text-destructive" /><span className="sr-only">Não pode: </span>{p}
                </li>
              ))}
            </ul>
          </Cartao>
        </Grid>
      </Stack>

      <AlertDialog open={desligar !== null} onOpenChange={(o) => { if (!o) setDesligar(null) }}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Desligar {desligar?.nome}?</AlertDialogTitle>
            <AlertDialogDescription>
              O Claude desse computador para de ver os dados da empresa em até um minuto. Para voltar, crie outra conexão.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction variant="destructive" onClick={() => { if (desligar) void confirmarDesligar(desligar) }}>
              Desligar
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}

function Cartao({ titulo, children, ...ancora }: { 'data-contract': string; titulo: string; children: ReactNode }) {
  return (
    <section {...ancora} aria-label={titulo} className="rounded-lg border bg-card p-4">
      <h2 className="mb-3 text-sm font-semibold">{titulo}</h2>
      {children}
    </section>
  )
}

function ListaConexoes({ conexoes, maximo, onDesligar }: {
  conexoes: Conexao[]; maximo: number; onDesligar: (c: Conexao) => void
}) {
  if (conexoes.length === 0) {
    return <EmptyState icon="laptop" title="Nenhum computador conectado" description="Clique em Conectar computador para começar." />
  }
  return (
    <>
      <ul className="divide-y">
        {conexoes.map((c) => (
          <li key={c.id} className="flex flex-wrap items-center gap-3 py-3">
            <Laptop aria-hidden className="size-5 text-muted-foreground" />
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-medium" title={c.nome}>{c.nome}</p>
              <p className="text-xs text-muted-foreground">{situacao(c)}</p>
            </div>
            {c.usado_em && <Badge variant="secondary">Ligado</Badge>}
            <Button size="sm" variant="outline" aria-label={`Desligar ${c.nome}`} onClick={() => onDesligar(c)}>Desligar</Button>
          </li>
        ))}
      </ul>
      {conexoes.length >= maximo && (
        <p className="pt-2 text-xs text-muted-foreground">Limite de {maximo} conexões. Desligue uma para criar outra.</p>
      )}
    </>
  )
}

ConectarClaude.layout = (page: ReactNode) => (
  <AppShellV2 title="Conectar meu Claude" breadcrumbItems={[{ label: 'Sistema' }, { label: 'Conectar meu Claude' }]}>
    {page}
  </AppShellV2>
)
