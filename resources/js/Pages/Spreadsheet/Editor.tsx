import { useEffect, useRef, useState, type ChangeEvent, type ReactNode } from 'react'
import { Head, router } from '@inertiajs/react'
import { ArrowLeft, Download, FileUp, Save } from 'lucide-react'
import AppShellV2 from '@/Layouts/AppShellV2'
import { dadosDaTela } from '@/Lib/dados-da-tela'
import { Button } from '@/Components/ui/button'
import { Input } from '@/Components/ui/input'
import { Inline } from '@/Components/layout'
import { carregarEditor, type Janela } from './_components/luckysheetCdn'

/**
 * Editor de planilha — /spreadsheet/sheets/create e /spreadsheet/sheets/{id} (thread telas-soltas/04b).
 *
 * Lei: `Editor.charter.md`. Casos: `Editor.casos.md`. Receita:
 * `memory/requisitos/Spreadsheet/RUNBOOK-editor.md`. Forma:
 * `prototipo-ui/cowork/Wagner/planilhas-page.jsx` → `Editor`.
 *
 * A grade é o Luckysheet, o mesmo da Blade, carregado do mesmo CDN. Gravar usa os endpoints de
 * sempre (`store`/`update`) com o mesmo formato: `sheet_data = JSON.stringify(getAllSheets())`.
 * Desde o F5 de 2026-12-17 não há Blade: `?legacy=1` redireciona para esta tela (UC-PLED-07).
 */

type Planilha = { id: number; nome: string; dados: unknown[] | null; minha: boolean; versao: string }
type Props = { planilha: Planilha | null; pasta_id: number | null; pode_gravar: boolean; voltar: string }

const CONTAINER = 'oi-luckysheet'

export default function SpreadsheetEditor({ planilha, pasta_id, pode_gravar, voltar }: Props) {
  const [nome, setNome] = useState(planilha?.nome ?? 'Planilha sem título')
  const [sujo, setSujo] = useState(false)
  const [erro, setErro] = useState<string | null>(null)
  const [aviso, setAviso] = useState<string | null>(null)
  const [pronto, setPronto] = useState(false)
  const [gravando, setGravando] = useState(false)
  const [erroGravar, setErroGravar] = useState<string | null>(null)
  const [conflito, setConflito] = useState(false)
  // Versão que está na grade. Só muda quando a gravação desta tela dá certo: numa recusa a página volta
  // com a versão nova, e usá-la faria o próximo clique gravar por cima da outra pessoa.
  const versao = useRef(planilha?.versao)
  const arquivo = useRef<HTMLInputElement>(null)
  const podeImportar = pode_gravar && (planilha === null || planilha.minha)

  const montar = (w: Janela, dados: unknown[] | null) => {
    w.luckysheet?.create({
      container: CONTAINER,
      showinfobar: false,
      lang: 'en',
      allowEdit: true,
      forceCalculation: false,
      ...(dados && dados.length ? { data: dados } : {}),
      hook: { updated: () => setSujo(true) },
    })
  }

  useEffect(() => {
    let vivo = true
    carregarEditor()
      .then((w) => {
        if (!vivo) return
        montar(w, planilha?.dados ?? null)
        setPronto(true)
      })
      .catch(() => vivo && setErro('O editor de planilhas não carregou. Confira a conexão e recarregue a página.'))
    return () => {
      vivo = false
      try { (window as unknown as Janela).luckysheet?.destroy() } catch { /* nada montado */ }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [planilha?.id])

  const importar = (e: ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0]
    e.target.value = ''
    if (!f) return
    if (!/\.xlsx$/i.test(f.name)) {
      setAviso('Só arquivos .xlsx — o conversor do módulo não lê .xls.')
      return
    }
    const w = window as unknown as Janela
    if (!w.LuckyExcel) {
      setAviso('O conversor de .xlsx não carregou. Recarregue a página e tente de novo.')
      return
    }
    setAviso(`Lendo “${f.name}”…`)
    try {
      w.LuckyExcel.transformExcelToLucky(f, (json) => {
        if (!json.sheets || json.sheets.length === 0) {
          setAviso('Não deu para ler o conteúdo do arquivo. Arquivos .xls não são aceitos.')
          return
        }
        w.luckysheet?.destroy()
        montar(w, json.sheets)
        setNome(f.name.replace(/\.xlsx$/i, ''))
        setSujo(true)
        setAviso(`“${f.name}” carregado — revise e salve para gravar.`)
      })
    } catch {
      setAviso('Não deu para ler o conteúdo do arquivo. Confira se é um .xlsx válido.')
    }
  }

  const salvar = () => {
    const w = window as unknown as Janela
    if (!w.luckysheet) return
    const corpo = { name: nome, sheet_data: JSON.stringify(w.luckysheet.getAllSheets()) }
    const fim = {
      onFinish: () => setGravando(false),
      onSuccess: (pagina: { props: object }) => {
        versao.current = (pagina.props as Partial<Props>).planilha?.versao
        setSujo(false)
        setErroGravar(null)
      },
      onError: (e: Record<string, string>) => {
        setConflito(Boolean(e.versao))
        setErroGravar(Object.values(e)[0] ?? 'Não deu para gravar. As alterações continuam na tela; tente de novo.')
      },
    }
    setErroGravar(null)
    setConflito(false)
    setGravando(true)
    if (planilha) {
      router.put(`/spreadsheet/sheets/${planilha.id}`, { ...corpo, versao: versao.current }, fim)
    } else {
      router.post('/spreadsheet/sheets', { ...corpo, folder_id: pasta_id }, fim)
    }
  }

  const estado = sujo ? 'alterações não salvas' : planilha ? 'salva' : 'nunca salva'

  return (
    <>
      <Head title={planilha ? planilha.nome : 'Nova planilha'} />

      <div className="px-6 py-4">
        <Inline wrap className="mb-3" data-contract="barra-editor">
          <Button asChild variant="outline">
            <a href={voltar}><ArrowLeft className="size-4" aria-hidden="true" /> Voltar</a>
          </Button>
          <Input
            className="!w-80"
            value={nome}
            onChange={(e) => { setNome(e.target.value); setSujo(true) }}
            aria-label="Nome da planilha"
            disabled={!pode_gravar}
          />
          <span className="text-sm text-muted-foreground" aria-live="polite">{estado}</span>
          <span className="flex-1" />
          {podeImportar && (
            <>
              <input ref={arquivo} type="file" accept=".xlsx" className="sr-only" onChange={importar} aria-label="Arquivo .xlsx" />
              <Button variant="outline" onClick={() => arquivo.current?.click()} disabled={!pronto}>
                <FileUp className="size-4" aria-hidden="true" /> Importar .xlsx
              </Button>
            </>
          )}
          <Button variant="outline" disabled title="O módulo ainda não tem rota de download.">
            <Download className="size-4" aria-hidden="true" /> Baixar
          </Button>
          {pode_gravar && (
            <Button onClick={salvar} disabled={!pronto || gravando}>
              <Save className="size-4" aria-hidden="true" /> {planilha ? 'Atualizar' : 'Salvar'}
            </Button>
          )}
        </Inline>

        {!pode_gravar && (
          <p className="mb-3 rounded-md border bg-muted/40 px-3 py-2 text-sm">
            Você só tem acesso de leitura: pode ver e mexer na planilha, mas as alterações não são gravadas.
          </p>
        )}
        {!pronto && !erro && (
          <p role="status" className="mb-3 text-sm text-muted-foreground" data-testid="editor-carregando">
            Carregando o editor de planilhas…
          </p>
        )}
        {erroGravar && <p role="alert" className="mb-3 rounded-md border border-destructive/40 px-3 py-2 text-sm text-destructive">
          {erroGravar}
          {conflito && planilha && (
            <> <a className="underline" href={`/spreadsheet/sheets/${planilha.id}`} target="_blank" rel="noreferrer">Abrir a versão atual em outra aba</a> e refaça lá o que mudou.</>
          )}
        </p>}
        {erro && <p role="alert" className="mb-3 rounded-md border border-destructive/40 px-3 py-2 text-sm text-destructive">{erro}</p>}
        {aviso && <p role="status" className="mb-3 rounded-md border bg-muted/40 px-3 py-2 text-sm">{aviso}</p>}

        <div id={CONTAINER} className="relative h-[calc(100vh-14rem)] min-h-[420px] w-full rounded-md border" />
      </div>
    </>
  )
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
SpreadsheetEditor.layout = (page: ReactNode) => {
  const { planilha } = dadosDaTela<Props>(page)
  const nome = planilha ? planilha.nome : 'Nova planilha'
  return (
    <AppShellV2 title={nome} breadcrumbItems={[{ label: 'Planilhas', href: '/spreadsheet/sheets' }, { label: nome }]}>
      {page}
    </AppShellV2>
  )
}
