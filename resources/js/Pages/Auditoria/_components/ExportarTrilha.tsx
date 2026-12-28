// Baixar a trilha de auditoria com o filtro da tela. O motivo fica gravado na própria trilha.
import { useState, type FormEvent } from 'react'
import { Button } from '@/Components/ui/button'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/Components/ui/dialog'
import { Grid } from '@/Components/layout'

const MINIMO = 10

export default function ExportarTrilha({ filtros }: { filtros: Record<string, string> }) {
  const [aberto, setAberto] = useState(false)
  const [motivo, setMotivo] = useState('')
  const [erro, setErro] = useState<string | null>(null)
  const [baixando, setBaixando] = useState(false)

  const baixar = async (e: FormEvent) => {
    e.preventDefault()
    setErro(null)
    setBaixando(true)
    try {
      const r = await fetch('/auditoria/exportar', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? ''),
        },
        body: JSON.stringify({ ...filtros, format: 'csv', motivo: motivo.trim() }),
      })
      if (!r.ok) {
        const corpo = (await r.json().catch(() => null)) as { message?: string } | null
        setErro(corpo?.message ?? 'Não foi possível baixar. Tente de novo.')
        return
      }
      const url = URL.createObjectURL(await r.blob())
      const a = document.createElement('a')
      a.href = url
      a.download = 'auditoria.csv'
      a.click()
      URL.revokeObjectURL(url)
      setAberto(false)
      setMotivo('')
    } catch {
      setErro('Sem conexão. Tente de novo.')
    } finally {
      setBaixando(false)
    }
  }

  return (
    <Dialog open={aberto} onOpenChange={setAberto}>
      <DialogTrigger asChild><Button variant="outline">Baixar planilha</Button></DialogTrigger>
      <DialogContent data-contract="auditoria-exportar">
        <Grid asChild gap={4}><form onSubmit={baixar}>
          <DialogHeader>
            <DialogTitle>Baixar a trilha</DialogTitle>
            <DialogDescription>Leva o que está filtrado na tela, até 10.000 linhas. O motivo e o seu nome ficam na trilha.</DialogDescription>
          </DialogHeader>
          <Grid className="gap-1.5">
            <Label htmlFor="motivo-export">Motivo *</Label>
            <Input id="motivo-export" autoFocus value={motivo} maxLength={500} onChange={(e) => setMotivo(e.target.value)} placeholder="Conferência do mês com o contador" aria-describedby="motivo-ajuda" />
            <p id="motivo-ajuda" className="text-xs text-muted-foreground">Pelo menos {MINIMO} letras.</p>
          </Grid>
          {erro ? <p role="alert" className="text-sm text-destructive">{erro}</p> : null}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setAberto(false)}>Cancelar</Button>
            <Button type="submit" disabled={baixando || motivo.trim().length < MINIMO}>{baixando ? 'Baixando…' : 'Baixar'}</Button>
          </DialogFooter>
        </form></Grid>
      </DialogContent>
    </Dialog>
  )
}
