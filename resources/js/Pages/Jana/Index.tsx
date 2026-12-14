// @memcofre
//   tela: /copiloto/dashboard
//   stories: US-COPI-010, US-COPI-011, US-COPI-012
//   rules: R-COPI-002, R-COPI-FAROL-001
//   adrs: 0026, 0031, 0035, 0036
//   tests: tests/Feature/Modules/Copiloto/MemoriaContratoTest
//   status: implementada
//   module: Copiloto

import React, { useState } from 'react'
import AppShellV2 from '@/Layouts/AppShellV2'
import { Link } from '@inertiajs/react'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Grid } from '@/Components/layout/grid'
import { Badge } from '@/Components/ui/badge'
import EmptyState from '@/Components/shared/EmptyState'
import { MessageSquare, TrendingUp, TrendingDown, Minus, Sparkles, Settings, Download, Target } from 'lucide-react'
import FabJana from './_components/FabJana'
import { JanaAreaHeader } from './_components/JanaAreaHeader'
import JanaCockpit, { SectionTitle, type JanaCockpitProps } from './_components/JanaCockpit'
import JanaConfigDrawer from './_components/JanaConfigDrawer'
import { JanaPlanoBadge } from './_components/JanaPlanoBadge'
import { useJanaPro } from './_components/useJanaPro'
import JanaMetaDrawer from './_components/JanaMetaDrawer'
import JanaMetaNovaDrawer from './_components/JanaMetaNovaDrawer'
import { useJanaConfig } from './_components/useJanaConfig'
// Tipos e formatadores com DOIS consumidores (Index + JanaMetaDrawer) moram em
// `_components/metaFormat.ts` desde 2026-08-17: arquivo de componente não exporta
// não-componente (`react-refresh`, a mesma regressão que separou o `useJanaConfig`).
// `periodoLabel`/`mesAno`/`Sparkline` FICARAM aqui — são do card, e o drawer
// recebe o período já formatado como prop.
import {
  FAROL_CLASSES,
  farolDaMeta,
  formatValue,
  type Apuracao,
  type Meta,
  type Periodo,
} from './_components/metaFormat'

interface Props {
  metas: Meta[]
  /** Jana V2 cockpit payload (movido de /sells Onda 2026-05-26). */
  sellKpis: JanaCockpitProps['sellKpis']
  insightsAggregates: JanaCockpitProps['insightsAggregates']
  coworkAggregates?: JanaCockpitProps['coworkAggregates']
  janaContext: {
    businessId: number | null
    businessName: string
    userName: string | null
  }
}

// Onda de fidelidade (2026-08-07): o farol NÃO é calculado aqui. O charter
// proibia em dois lugares — §Goals ("frontend só consome") e §Anti-hooks ("⛔
// Cálculo de farol no frontend") — e a regra vivia no frontend mesmo assim. A
// fonte autoritativa é `ApuracaoService::farol()`, e `farolDaMeta` (em
// `metaFormat.ts`) só lê o campo que chega no payload.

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



export default function Dashboard({ metas, sellKpis, insightsAggregates, coworkAggregates, janaContext }: Props) {
  // Config da tela. Mora AQUI, e não no drawer, porque tem dois consumidores:
  // o drawer escreve e o `JanaCockpit` lê pra decidir quais análises renderiza.
  const { config, alternarAnalise } = useJanaConfig()
  const [configAberto, setConfigAberto] = useState(false)
  // Tier do pacote (`jana_pro_module`), não estado do cliente — ver JanaPlanoBadge.
  const pro = useJanaPro()
  // Meta aberta no drawer. Guarda o OBJETO + o período já formatado pelo card:
  // o payload veio inteiro no first render, então reabrir não custa consulta, e
  // o `periodoLabel` continua morando num lugar só.
  const [metaAberta, setMetaAberta] = useState<{ meta: Meta; periodo: string | null } | null>(null)
  // PR-2b: criar meta passou a acontecer no Painel. Antes o botão era `<a href>` nativo
  // porque a rota devolvia Blade; agora a gaveta faz o POST e a rota `create` fica órfã.
  const [novaMetaAberta, setNovaMetaAberta] = useState(false)

  return (
    <>
      {/* JanaAreaHeader — barra ÚNICA da área Jana (PageHeader canon).
          Onda de fusão 2026-08-07: identidade (business + biz), "Atualizado" e
          as ações Configurar/Exportar SUBIRAM do header próprio do JanaCockpit,
          que era a segunda barra da tela e foi removido. Gate F1.5 em
          memory/requisitos/Jana/Chat-header-tabs-visual-comparison.md */}
      <JanaAreaHeader
        active="dashboard"
        businessName={janaContext.businessName || undefined}
        businessId={janaContext.businessId ?? undefined}
        actions={
          <>
            {/* Selo de plano — ANTES de Configurar, como na âncora
                (`chat-jana.jsx:217`: `{plano}` precede os botões da zona direita). */}
            <JanaPlanoBadge pro={pro} onConfigurar={() => setConfigAberto(true)} />
            {/* Até 2026-08-17 este botão era clicável, sem rota e sem `disabled`,
                anunciando Brain B como "em breve" — promessa que a tela não
                cumpria, e por isso o contrato manteve os dois botões FORA dele
                ("pinar uma promessa é congelá-la"). Agora abre o drawer.
                Âncora: `jana-merge.jsx` §JmConfigDrawer.
                (A frase antiga não é repetida aqui de propósito: o UC-10 asserta
                a ausência dela, e citá-la no comentário criaria o falso-positivo
                que o §5 2026-07-26 cataloga.) */}
            <Button
              variant="outline"
              size="sm"
              onClick={() => setConfigAberto(true)}
              aria-haspopup="dialog"
              aria-expanded={configAberto}
            >
              <Settings className="h-3.5 w-3.5" /> Configurar
            </Button>
            <Button variant="outline" size="sm" title="Exportar relatório">
              <Download className="h-3.5 w-3.5" /> Exportar
            </Button>
          </>
        }
      />

      {/* Aviso de viewport — só abaixo de 768px (`md:hidden`, que é exatamente o
          breakpoint do `@media (max-width:768px)` da âncora em jana-merge.css).
          Âncora de SÍMBOLO: `grep -n "jm-nota-mob" prototipo-ui/cowork/Wagner/jana-merge.css`.
          Copy literal do protótipo (`jana-merge.jsx`, símbolo `jm-nota-mob`).

          Por que existe: o charter fixa "1 viewport scroll desktop 1280px" como
          alvo de UX (§UX targets) — no celular os cards abaixo ficam apertados, e
          o honesto é DIZER isso em vez de deixar o usuário achar que quebrou.
          Tom `warning` (mesma família do protótipo, que usa `--warn`), via token —
          não escala crua. */}
      <div className="px-6 pt-6 md:hidden">
        <p className="rounded-[10px] border border-warning/30 bg-warning/8 px-3 py-2.5 text-[11.5px] leading-relaxed text-muted-foreground">
          O painel foi desenhado pro escritório (1280px). No celular, a Conversa dá conta — os cards
          abaixo ficam apertados.
        </p>
      </div>

      {/* JanaCockpit — conteúdo primário PT-04 (bifurcação do antigo JanaCockpitV2, US-COPI-146).
          Sem wrapper .sells-cowork: o cockpit agora usa shared KpiGrid/KpiCard + Card +
          tokens Tailwind (dark herda nativo), zero ilha CSS. Este comentário dizia que a
          tab Insights de /sells "segue no JanaCockpitV2" — era falso: aquela tab já não
          existe e o V2 tinha 0 imports; foi removido em 2026-08-10.
          shrink-0: .main-body é flex-column + overflow-y:auto (cockpit.css); sem ele o
          flex encolhia o wrapper e o conteúdo (mais alto) vazava sobre o bloco Metas. */}
      <div className="px-6 pt-6 shrink-0">
        <JanaCockpit
          // Tier da Jana: governa brief, análises e ações. A const já existia — até
          // aqui ela só alimentava o `JanaPlanoBadge` do header, então a tela exibia o
          // selo "Grátis" ao lado do conteúdo que o `/ia/pro` vende (ADR 0140).
          pro={pro}
          // METAS na posição da âncora: logo depois dos KPIs, antes das análises.
          // Estava no fim da página, depois das ações — [W] 2026-08-17: "layout
          // esta diferente". Ordem medida no render do protótipo:
          // header → tabs → nota-mob → brief → KPIs → METAS → análises → ações.
          aposKpis={
            <>
          {/* METAS — face PRIMÁRIA do painel, logo abaixo dos KPIs, como na âncora.
              O comentário aqui dizia "bloco secundário … não é mais a face primária":
              era verdade enquanto o bloco vivia no fim da página, e deixou de ser no
              instante em que ele subiu. Corrigido junto, não depois.
              Sem `p-6`/`shrink-0`: agora está DENTRO do cockpit, que já vive em
              `px-6 pt-6`. */}
        {/* `mb-1.5` (6px) — esta seção é a ÚNICA que foge do ritmo de 18px, e foge na
            âncora também: medido em 2026-09-21, `.jm-metas` → `h2` de Análises é **6px**
            lá, contra 16px aqui. Sem este `mb`, o `space-y-[18px]` do cockpit a levaria
            para 18px e trocaria um erro de 10px por um de 12px, no sentido oposto.
            Vence o container sem `!important` porque o `space-y` gera `:where(...)`,
            de especificidade 0.

            ⚠️ O comentário do #7653 dizia aqui "o `pt-6` FICA, e é dívida declarada" —
            era verdade NAQUELE PR, cujo pedido era só o `margin-bottom`, e deixou de ser
            neste: o padding saiu logo abaixo. O fato datado fica; a afirmação em presente
            se corrige no mesmo PR que a torna falsa (regra de precedência).

            Sem `pt-6`: o ritmo ENTRE seções já vem do container (`space-y` do pai), e o
            padding somava por cima. MEDIDO em 2026-09-21 (staging, dark, 1440): do fim
            dos KPIs até o TEXTO de "METAS ATIVAS" eram **46px** — 16 da margem do bloco
            anterior + 24 deste `pt-6` + 6 do `mt-1.5` do h2.

            ⚠️ ERRATA (2026-09-21, pós-deploy): este comentário dizia que a âncora tinha
            **24px** ali (18 de ritmo + 6 do h2) e que os dois consertos fechariam em "24
            exatos". **Os dois números estavam errados, e o erro é meu** (#7653): eu SOMEI
            18 + 6 em vez de medir. MEDIDO na âncora renderizada, o trecho é **18px** —
            tanto até a CAIXA quanto até o TEXTO, porque o `margin-top: 6px` do `.jc-h2`
            **COLAPSA** com a margem do pai (primeiro filho, e a `.jm-metas` não tem
            padding-top nem border para barrar o colapso). Foi exatamente o `pt-6` daqui
            que barrava o colapso do lado de cá e fazia o 6 aparecer somado.

            O desfecho não muda e ficou certo: medido em prod depois dos dois merges, o
            trecho dá **18px**, igual à âncora. Os dois consertos continuam complementares;
            só o alvo era 18, não 24.

            O comentário mais antigo justificava o `pt-6` com "agora está DENTRO do
            cockpit, que já vive em px-6 pt-6": valia quando o bloco ficava no FIM da
            página, e deixou de valer quando ele subiu pra logo após os KPIs. */}
        <div className="space-y-6 mb-1.5">
          {/* Cabeçalho de METAS — UMA linha, como a âncora `jana-merge.jsx` §`JmMetasSecao`:
              `<h2 class="jc-h2"><JcIcon name="target"/> METAS ATIVAS <span class="jm-per">…`,
              com os controles no `jm-per` (`margin-left:auto`). Âncora de SÍMBOLO:
              `grep -n "JmMetasSecao" prototipo-ui/cowork/Wagner/jana-merge.jsx`.

              ⚠️ ATÉ 2026-09-18 eram QUATRO linhas: badge `METAS` + "Acompanhamento contínuo"
              + h2 de 20px "Metas ativas" + a contagem "N metas ativas — visão consolidada do
              business". A âncora não tem nenhuma das três últimas. A divergência estava MEDIDA
              e registrada desde 2026-08-31, e NÃO foi corrigida na época porque
              `Acompanhamento contínuo` e `Metas ativas` são copy PINADA no
              `governance/design/contracts/jana-painel.contract.json` §`painel-metas-header`,
              e copy de contrato é soberania [W] (`memory/proibicoes.md` §Comportamento).
              [W] decidiu em 2026-09-18 FECHAR a paridade e apagar a copy — o contrato foi
              atualizado no MESMO PR, senão o gate `contrato-de-tela` reprova.

              O `data-contract` migrou pro h2: a seção continua ancorada e vigiada, com a copy
              que sobreviveu. O `<Badge>` de versão saiu junto — a âncora não o tem, e ele
              rotulava "Jana V2", nomenclatura que nenhuma outra parte da tela usa. */}
          <SectionTitle icon={<Target size={14} />} data-contract="painel-metas-header">
            Metas ativas
            <span className="ml-auto flex flex-wrap items-center gap-2">
              {/* "Nova meta" — a âncora põe este botão no cabeçalho da seção METAS.

                  ⚠️ ATÉ 2026-09-07 este botão era um `<a href>` NATIVO, e o comentário
                  abaixo explicava por quê: `MetasController@create` devolvia Blade, e um
                  `<Link>` do Inertia viraria no-op silencioso. Isso mudou no PR-2b — criar
                  virou gaveta no próprio Painel (`JanaMetaNovaDrawer`), e a rota `create`
                  ficou órfã (o cutover dela é o PR-4 do RUNBOOK-metas §9.4). O texto
                  original fica abaixo como registro do que era verdade até aquela data.
                  (`jana-merge.jsx`, símbolo `JmMetasSecao`; re-localize com
                  `grep -n "Nova meta" prototipo-ui/cowork/Wagner/jana-merge.jsx`).

                  ⚠️ `<a href>` NATIVO, nunca `<Link>` do Inertia — e isto não é
                  estilo, é a diferença entre funcionar e não funcionar.
                  `MetasController@create` retorna BLADE (`view('copiloto::metas.create')`,
                  MetasController.php:25-28), não `Inertia::render`. Um `<Link>` pediria
                  resposta Inertia, não receberia, e o clique viraria NO-OP SILENCIOSO —
                  exatamente o defeito que fez [W] remover o ghost 'metas' do
                  DataController em 2026-05-23 (o comentário lá ainda descreve o caso).
                  Navegação full-page entrega a tela real. Quando o MetasController for
                  migrado via MWART, isto vira `<Link>` no mesmo PR.

                  O charter proíbe "prometer no botão o que a rota não entrega"
                  (§Anti-hooks) — a rota entrega: `Modules/Jana/Resources/views/metas/create.blade.php`
                  existe e o prefixo do grupo é `ia` (routes.php:51). */}
              <Button variant="outline" className="gap-2" onClick={() => setNovaMetaAberta(true)}>
                <Target className="h-4 w-4" />
                Nova meta
              </Button>
              {/* Entry-point pro paywall Jana Pro (ADR 0140). Upsell discreto —
                  a ação primária da Dashboard continua sendo "Conversar". */}
              <Link href="/ia/pro">
                <Button variant="outline" className="gap-2">
                  <Sparkles className="h-4 w-4 text-primary" />
                  Jana Pro
                </Button>
              </Link>
              {/* Âncora `painel-cta-conversar` — seção PINADA do
                  `jana-painel.contract.json`, e copy é lei [W]. Ela morava dentro do
                  `ProximaAcaoCard`, bloco declarado "Mock pra demo" que saiu nesta
                  onda. NÃO foi perdida nem reescrita: mudou de hospedeiro, do card
                  mock pro botão real que já existia aqui e leva pro mesmo lugar.
                  A copy "Conversar com a Jana" é a que este botão sempre teve e é
                  exatamente a que o contrato pina. */}
              <Link href="/ia/conversa">
                <Button data-contract="painel-cta-conversar" variant="outline" className="gap-2">
                  <MessageSquare className="h-4 w-4" />
                  Conversar com a Jana
                </Button>
              </Link>
            </span>
          </SectionTitle>



          {/* Empty state = `EmptyState` shared, o que o charter §UX targets já
              pedia — a assinatura casa 1:1 com o que estava à mão (círculo do
              ícone + título + descrição + CTA), então nada de copy mudou.

              A âncora `painel-metas-vazio` mudou de hospedeiro: o atributo saiu
              do `<p>` do título e foi pro CARD, porque o `EmptyState` não
              repassa props arbitrárias. Ancorar no container é MAIS fiel ao
              UC-JPAIN-05, que pede as DUAS strings "sob" a âncora — antes só o
              título estava. A posição no arquivo não mudou: segue depois de
              `painel-metas-header` e `painel-cta-conversar`, que é o que o
              UC-JPAIN-09 mede.

              O valor NÃO é repetido em prosa aqui de propósito — o
              `PainelContratoTest` casa a string literal do atributo, e um
              comentário que a contém satisfaz o teste sozinho (LC-11). */}
          {/* A `.jm-metas-grid` da ancora e `repeat(auto-fit,minmax(232px,1fr))` com `gap:10px`,
                e o dono disso aqui e o `Grid` (ADR 0253), que ja expoe `auto-fit` por TOKEN —
                o docblock dele e explicito: "largura minima vem de token, nao de px solto no
                call-site". Por isso NAO se escreve a classe crua, mesmo sendo mais literal.

                Residual DECLARADO: `fit="sm"` e 14rem (224px) e `gap={2}` e 8px, contra 232px
                e 10px da ancora. Medido no container de 1117px: a ancora da 4 colunas de
                271,8px e este da 4 colunas de 273,2px — **1,4px de diferenca (0,5%)**, e o
                numero de colunas, que e o que [W] enxerga, e o MESMO. Fechar os 1,4px exigiria
                token novo no DS, que e decisao [W], nao desta tela.

                Nao se traduz `auto-fit` para breakpoint fixo: aproximar num breakpoint E a
                divergencia, nao uma traducao dela (licao do UC-JPAIN-31, na grade de Analises).
                Antes daqui a prod tinha 3 colunas de 361,7px com gap 16px. */}
          {metas.length === 0 ? (
            <Card data-contract="painel-metas-vazio" className="border-dashed">
              <EmptyState
                icon="sparkles"
                title="Nenhuma meta cadastrada ainda"
                description="Pergunte algo à Jana — ela aprende o que importa pro seu business e cria metas com base no que conversamos."
                action={
                  <Link href="/ia/conversa">
                    <Button className="gap-2">
                      <MessageSquare className="h-4 w-4" />
                      Pergunte algo a Jana
                    </Button>
                  </Link>
                }
              />
            </Card>
          ) : (
            <Grid fit="sm" gap={2}>
              {metas.map(meta => (
                <MetaCard
                  key={meta.id}
                  meta={meta}
                  onOpen={(m, periodo) => setMetaAberta({ meta: m, periodo })}
                />
              ))}
            </Grid>
          )}
        </div>

        <JanaConfigDrawer
          open={configAberto}
          onClose={() => setConfigAberto(false)}
          config={config}
          onAlternarAnalise={alternarAnalise}
        />

        {/* A meta abre AQUI, não noutra tela — âncora §JmMetaDrawer. */}
            </>
          }
          sellKpis={sellKpis}
          insightsAggregates={insightsAggregates}
          coworkAggregates={coworkAggregates}
          userName={janaContext.userName ?? undefined}
          analisesVisiveis={config.analises}
        />
      </div>

      <JanaMetaNovaDrawer aberto={novaMetaAberta} onClose={() => setNovaMetaAberta(false)} />

      <JanaMetaDrawer
        meta={metaAberta?.meta ?? null}
        periodo={metaAberta?.periodo ?? null}
        onClose={() => setMetaAberta(null)}
      />

      <FabJana contextRoute="/ia/dashboard" />
    </>
  )
}

Dashboard.layout = (page: React.ReactNode) => (
  // `breadcrumbItems` removido — dado morto: o AppShellV2 só renderiza breadcrumb sob
  // `{!hideTopbar && …}` (:559) e `hideTopbar` é `true` por default (:243). Nenhuma tela
  // da Jana passa `hideTopbar={false}`, então o array nunca chegou à tela. Exibir de fato
  // é decisão de layout da área, não desta linha.
  <AppShellV2 title="Jana — Painel">
    {page}
  </AppShellV2>
)
