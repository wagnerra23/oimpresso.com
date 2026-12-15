// Cartão de meta (farol, período, sparkline). Mora aqui, e não na página, porque tem dois
// consumidores: a página da Jana (`Pages/Jana/Index.tsx`) e o painel de Metas da tela única
// (`_components/unica/PainelAoLado.tsx`). Importar de dentro de outra página trazia a página
// inteira junto (lição da nota da tela única, 2026-12-15).

import { Badge } from '@/Components/ui/badge'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Minus, TrendingDown, TrendingUp } from 'lucide-react'
import {
  FAROL_CLASSES,
  farolDaMeta,
  formatValue,
  type Apuracao,
  type Meta,
  type Periodo,
} from './metaFormat'

// Rótulo do período no card de meta (âncora: `jm-meta-p` no header do
// `JmMetaCard` — `grep -n "jm-meta-p" prototipo-ui/cowork/Wagner/jana-merge.css`).
//
// ⚠️ NÃO usar `new Date('2026-05-01')`: a string date-only é parseada como UTC
// meia-noite pelo JS, e em BRT (UTC-3) isso volta 30/abr — o card mostraria o mês
// ERRADO em todo período que começa no dia 1º. Fatiar os 10 primeiros chars evita
// o fuso inteiro, e funciona tanto pra 'YYYY-MM-DD' quanto pro ISO completo que o
// cast `date` do Eloquent pode emitir.
//
// O protótipo mostra sempre "mai/2026" porque os períodos dele são mensais por
// construção. Aqui o período é dado real e pode cruzar meses (`MetaPeriodo` tem
// data_ini/data_fim livres), então um período trimestral vira "mai–jul/2026" em
// vez de mentir com um mês só.
const MESES_PT = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez']

function mesAno(iso: string | null | undefined): { mes: string; ano: string } | null {
  if (!iso) return null
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso)
  // `ano`/`mm` saem como `string | undefined` sob `noUncheckedIndexedAccess`;
  // o guard explícito é o que faz o tipo fechar — e de quebra cobre o caso real
  // de `data_fim` ausente, que existe no payload (`periodo_atual` é nullable).
  const ano = m?.[1]
  const mm = m?.[2]
  if (!ano || !mm) return null
  const mes = MESES_PT[Number(mm) - 1]
  if (!mes) return null
  return { mes, ano }
}

function periodoLabel(periodo: Periodo): string | null {
  const ini = mesAno(periodo.data_ini)
  const fim = mesAno(periodo.data_fim)
  if (!ini) return null
  if (!fim || (ini.mes === fim.mes && ini.ano === fim.ano)) return `${ini.mes}/${ini.ano}`
  if (ini.ano === fim.ano) return `${ini.mes}–${fim.mes}/${fim.ano}`
  return `${ini.mes}/${ini.ano}–${fim.mes}/${fim.ano}`
}

function Sparkline({ dados }: { dados: Apuracao[] }) {
  if (dados.length < 2) {
    return <div data-contract="painel-meta-sem-historico" className="h-8 text-xs text-muted-foreground flex items-center">Sem histórico</div>
  }

  const valores = dados.map(d => d.valor_realizado)
  const min = Math.min(...valores)
  const max = Math.max(...valores)
  const range = max - min || 1
  const w = 120
  const h = 32
  const pts = valores.map((v, i) => {
    const x = (i / (valores.length - 1)) * w
    const y = h - ((v - min) / range) * h
    return `${x},${y}`
  })

  const last = valores[valores.length - 1] ?? 0
  const prev = valores[valores.length - 2] ?? 0
  const tendencia = last > prev ? 'up' : last < prev ? 'down' : 'flat'

  return (
    <div className="flex items-center gap-2">
      <svg width={w} height={h} className="text-primary overflow-visible" aria-hidden="true">
        <polyline
          points={pts.join(' ')}
          fill="none"
          stroke="currentColor"
          strokeWidth={2}
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      </svg>
      {tendencia === 'up'   && <TrendingUp   className="h-4 w-4 text-success" />}
      {tendencia === 'down' && <TrendingDown  className="h-4 w-4 text-destructive" />}
      {tendencia === 'flat' && <Minus         className="h-4 w-4 text-muted-foreground" />}
    </div>
  )
}

// O card inteiro abre o drawer, e por isso é um `<button>` nativo em vez de
// `div[role=button]`: Enter/Espaço, foco e leitura de tela vêm de graça (mesma
// escolha do `AnalysisCard` do JanaCockpit e do `KpiCard` canônico).
//
// O link "Ver detalhe" que morava no rodapé SAIU — era ele que tirava o usuário
// do Painel (R5 do `Index-visual-comparison.md`, ordem 1). O destino não se
// perdeu: virou "Abrir a meta" no rodapé do drawer, junto da série de 12 janelas
// e da origem do número.
export function MetaCard({ meta, onOpen }: { meta: Meta; onOpen: (meta: Meta, periodo: string | null) => void }) {
  const farol        = farolDaMeta(meta)
  const realizado    = meta.ultima_apuracao?.valor_realizado ?? null
  const alvo         = meta.periodo_atual?.valor_alvo ?? null
  const progresso    = alvo && realizado !== null ? Math.min(100, (realizado / alvo) * 100) : null
  // `null` quando não há período OU quando a data não parseia — o card
  // simplesmente não mostra o rótulo, em vez de exibir "Invalid Date".
  const periodo      = meta.periodo_atual ? periodoLabel(meta.periodo_atual) : null

  return (
    // `<button>` por FORA do Card, e não `asChild`: o `Card` deste DS é um
    // `<div>` simples (`Components/ui/card.tsx:5`) e não implementa `asChild` —
    // passar a prop mandaria um atributo desconhecido pro DOM. O wrapper não
    // custa ao `layout:check`, que conta `className` com flex/grid, e este não
    // tem nenhum.
    <button
      type="button"
      onClick={() => onOpen(meta, periodo)}
      aria-label={`Abrir a meta ${meta.nome}`}
      className="w-full rounded-lg text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
    >
    {/* `gap-2 py-3` sobrescreve o `gap-6 py-6` do `Card` do DS: a ancora `.jm-meta`
          declara `gap:8px` e `padding:12px 13px`. Medido em 2026-09-21: o card da prod
          tinha 236px de altura contra 122px da ancora, e 48px disso era so o `py-6`.
          `rounded-xl` do Card ja bate com o `border-radius:12px` da ancora. */}
    <Card className="gap-2 py-3 relative h-full overflow-hidden transition-colors hover:border-primary/40">
      {/* Farol lateral */}
      <div className={`absolute left-0 top-0 h-full w-1 ${FAROL_CLASSES[farol]}`} aria-hidden="true" />

      {/* `px-[13px]`: a ancora `.jm-meta` tem `padding:12px 13px`. O `pl-5` (20px) existia
          por causa do farol lateral (`w-1` = 4px); 13px ainda deixa 9px de folga. */}
      <CardHeader className="px-[13px] pb-0">
        {/* 3 filhos no MESMO flex, sem wrapper novo: o título leva `flex-1` e
            empurra período + unidade pro canto direito. Um `<div>` agrupando os
            dois últimos seria um flex/grid solto A MAIS neste arquivo, e o
            `layout:check` é ratchet POR ARQUIVO (baseline: 11) — a regra existe
            justamente pra impedir que cada ajuste vá somando container. */}
        <div className="flex items-start justify-between gap-2">
          <CardTitle className="flex-1 text-base">{meta.nome}</CardTitle>
          {periodo && (
            <span className="shrink-0 font-mono text-[10.5px] leading-5 text-muted-foreground">
              {periodo}
            </span>
          )}
          <Badge variant="outline" className="shrink-0">{meta.unidade}</Badge>
        </div>
      </CardHeader>

      <CardContent className="px-[13px] space-y-2">
          {/* `.jm-meta-v b` da ancora: `font-family:var(--font-mono)`, `font-size:20px`,
                `font-weight:700`, `font-variant-numeric:tabular-nums`. A prod estava em sans
                24/600 — medido nos dois lados em 2026-09-21. `font-mono` aqui resolve pra
                "IBM Plex Mono", a MESMA familia da ancora (medido no computed style). */}
        {realizado !== null ? (
          <div className="font-mono text-[20px] font-bold tabular-nums">
            {formatValue(realizado, meta.unidade)}
            {/* `jm-meta-v` da âncora: `<b>{atual}</b><small>de {alvo}</small>` — o alvo é a
                régua do número e vive na MESMA linha, um degrau abaixo. `<small>` inline
                (não flex) pra baseline nativa e pra não somar container ao `layout:check`
                (ratchet POR ARQUIVO, baseline 11). */}
            {alvo !== null && (
              <small className="ml-1.5 text-[11px] font-normal text-muted-foreground">
                de {formatValue(alvo, meta.unidade)}
              </small>
            )}
          </div>
        ) : (
          <div data-contract="painel-meta-apurando" className="text-sm text-muted-foreground">Aguardando apuração…</div>
        )}

        {/* Barra de progresso — `jm-meta-track` da âncora. O número já existia
            abaixo; o que faltava era o comprimento, que é o que se lê de relance
            numa grade de N metas. `progresso` já vem travado em 100 pelo cálculo
            acima, então a largura não estoura o trilho. */}
        {progresso !== null && (
          <div className="h-1.5 overflow-hidden rounded-full bg-muted">
            <div
              className={`h-full rounded-full ${FAROL_CLASSES[farol]}`}
              style={{ width: `${progresso}%` }}
            />
          </div>
        )}

        {/* Rodapé do card — `jm-meta-f` da âncora: "% do alvo" à esquerda e a
            PROJEÇÃO empurrada pro canto direito (`.jm-meta-proj{margin-left:auto}`,
            `font-mono`, 10.5px). O protótipo CALCULA essa projeção no frontend
            (`jmMeta()`: `atualN * 1.3`) — aqui NÃO: consome-se `meta.projecao`, que
            o servidor manda (`ApuracaoService::projecao`), pela mesma porta do farol.
            Copia-se a APRESENTAÇÃO da âncora, nunca o cálculo dela — é o princípio
            que o `JanaMetaDrawer` §Situação já fixou.
            `null` = sem base pra projetar; não se desenha nada, porque ausência de
            projeção não é projeção de zero. */}
        {alvo !== null && (
          <div className="flex items-center gap-2.5 text-xs text-muted-foreground">
            {/* `jm-meta-f` da âncora: "{pct}% do alvo" — o substantivo fica com a
                porcentagem, e o alvo já foi lido na linha do valor (antes aparecia como
                rótulo "Alvo:" aqui e em lugar nenhum lá em cima). Sem apuração não existe
                "% do alvo": mostra-se só "alvo X", como o `jm-meta-apurando` da âncora —
                nunca "0% do alvo". */}
            <span>
              {progresso !== null
                ? `${progresso.toFixed(0)}% do alvo`
                : `alvo ${formatValue(alvo, meta.unidade)}`}
            </span>
            {meta.projecao && (
              <span className="ml-auto shrink-0 font-mono text-[10.5px] tabular-nums">
                {formatValue(meta.projecao.projetado, meta.unidade)} no fechamento
              </span>
            )}
          </div>
        )}

        {meta.apuracoes_recentes.length > 0 && (
          <Sparkline dados={meta.apuracoes_recentes} />
        )}
      </CardContent>
    </Card>
    </button>
  )
}
