// @memcofre
//   tela: /ia/pro
//   adrs: 0140 (Jana Pro SaaS), 0110 (Cockpit V2), 0190/0235 (primary roxo), 0093 (Tier 0)
//   design: prototipos/jana-pro/Jana Pro - Paywall CC.html (gate F1.5 PASS 90)
//   status: F3 (Cowork → Inertia) — billing real é Sprint JANA-B (ADR 0140)
//   module: Jana
//
// Paywall / upgrade da Jana Pro. Tradução fiel do protótipo aprovado pelo loop
// Cowork (COMPARISON.md + critique-score.json). Shell = AppShellV2 (sidebar dark
// Cockpit V2); a página é "modo FOCO" (sem SubNav de ghosts) — decisão de compra,
// análoga a um checkout Stripe, conforme COMPARISON dim. 2 + pageheader-canon.

import { type ReactNode, useEffect, useState } from 'react'
import { router } from '@inertiajs/react'
import AppShellV2 from '@/Layouts/AppShellV2'
import { PageHeader } from '@/Components/PageHeader'
import { fmtDataBr } from '@/Lib/datetime-br'
import {
  ArrowLeft,
  ArrowRight,
  BadgeCheck,
  Check,
  Lock,
  Shield,
  Sparkles,
  X,
} from 'lucide-react'

// ── Props (de ProController@index) ───────────────────────────────────────────
interface ProofAngles {
  bruto: number
  liquido: number
  caixa: number
}

interface Props {
  plan: 'free' | 'pro'
  pricing: { monthly: number; trialDays: number }
  proof: ProofAngles
  business: { id: number | null; name: string }
  /** O que aconteceu com o pedido da empresa. Só a plataforma liga. */
  pedido?: { situacao: 'nenhum' | 'pedido' | 'ativo' | 'recusado' | 'desligado' | 'desistiu'; quando: string | null; motivo: string | null }
  pode_pedir?: boolean
}

/** O que o rodapé diz: "ativo" só quando está ativo. */
function recadoDoPedido(plan: Props['plan'], pedido: Props['pedido'], avisado: boolean): string {
  if (plan === 'pro') return 'A Jana Pro está ativa na sua empresa.'
  if (pedido?.situacao === 'pedido') return `Pedido enviado em ${fmtDataBr(pedido.quando)}. Ligamos a Jana Pro depois de confirmar o pagamento; nada foi cobrado ainda.`
  if (avisado) return 'Só o administrador da empresa pede a Jana Pro. Nada foi cobrado nem ativado.'
  if (pedido?.situacao === 'recusado') return `O último pedido não foi aceito: ${pedido.motivo ?? 'fale com o suporte'}`
  if (pedido?.situacao === 'desligado') return `A Jana Pro foi desligada em ${fmtDataBr(pedido.quando)}: ${pedido.motivo ?? 'fale com o suporte'}`
  return ''
}

// ── Cores do card de prova — "ilha" dark dentro de página que pode estar clara ──
// O namespace `--sb-*` é o dos tokens DARK-FIXOS do cockpit: mesmo valor nos dois temas.
// A sidebar é a instancia original (preta nos 2 modos, UI-0023); esta ilha é a segunda.
// Os semânticos (`--pos`, `--accent-soft`, `--bubble-them`, `--color-*`) têm par de tema e
// não servem aqui: no claro o verde escurece sobre fundo escuro e a bolha embranquece.
// Fonte dos valores: resources/css/tokens/semantic.tokens.json → cockpit.surface.
//
// Eram 13 atributos `style` inline (thread 03 do playbook Jana). Viraram classes Tailwind que
// apontam para os MESMOS tokens — a cor resolvida não muda, só sai do `style`. As classes
// ficam aqui, e não em `cockpit.css`, por custo medido: `resources/css/**` o `ui-impact.mjs`
// classifica como `fundacao-visual` → escopo GLOBAL; `Pro.tsx` sozinho fica `targeted`.
// `color:` explícito onde o Tailwind teria de adivinhar o tipo do `var()`.
const PROOF_SURFACE = 'bg-[color:var(--sb-bg)] text-[color:var(--sb-text-hi)]'
const PROOF_MUTE = 'text-[color:var(--sb-text-dim)]'
const PROOF_OVERLAY = 'bg-[radial-gradient(120%_80%_at_100%_0%,var(--sb-accent-glow),transparent_60%)]'
const BUB_THEM = 'bg-[color:var(--sb-active)]'
const BUB_JANA = 'bg-[color:var(--sb-accent-soft)]'
const PROOF_RULE = 'border-[color:var(--sb-border)]'
const NUM_POS = 'text-[color:var(--sb-pos)]'
const NUM_POS_DOT = 'bg-[color:var(--sb-pos)] shadow-[0_0_0_3px_var(--sb-pos-glow)]'
const AVATAR_BG = 'bg-[linear-gradient(135deg,var(--sb-accent),var(--sb-accent-2))]'

const fmtBRL = (n: number) =>
  new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
    maximumFractionDigits: 0,
  }).format(n)

// ── Botões (classes base — reúsam tokens canon, sem competir 2 roxos) ─────────
//
// O protótipo declara o anel de foco UMA vez, global (`:focus-visible` no `*`), então
// todo interativo dele o herda. Aqui o Tailwind exige por-elemento, e a tradução F3
// pôs o anel só no `btnGhost` — a CTA primária, que é a ação da tela e o alvo natural
// do Tab, ficava sem indicação visível de foco. É o UX target "foco visível em todo
// interativo" do charter, cumprido pela metade. Extraído pra constante porque a
// duplicação foi o que permitiu o esquecimento.
const focusRing =
  'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary'

const btnGhost =
  `inline-flex items-center gap-2 rounded-md border border-border bg-card px-3.5 py-2 text-[13px] font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:border-foreground/15 ${focusRing}`

// ── Linha da tabela de comparação ────────────────────────────────────────────
function CmpRow({
  title,
  sub,
  free,
  pro,
}: {
  title: string
  sub: string
  free: ReactNode
  pro: ReactNode
}) {
  return (
    <div className="grid grid-cols-[1fr_130px_150px] items-center border-t border-muted">
      <div className="px-[18px] py-3">
        <b className="block text-[13.5px] font-medium text-foreground">{title}</b>
        <small className="text-[11.5px] text-muted-foreground">{sub}</small>
      </div>
      <div className="px-[18px] py-3 text-center text-[12.5px] text-foreground/80">{free}</div>
      <div className="border-l border-primary/15 bg-primary/[0.06] px-[18px] py-3 text-center text-[12.5px] font-semibold text-primary">
        {pro}
      </div>
    </div>
  )
}

const IcCheck = () => <Check className="inline-block size-4 align-[-3px] text-success" strokeWidth={3} />
const IcX = () => <X className="inline-block size-[15px] align-[-2px] text-muted-foreground/45" strokeWidth={2.5} />

function ProPage({ plan, pricing, proof, pedido, pode_pedir = false }: Props) {
  // O clique registra o pedido; quem liga é a plataforma, depois do pagamento. A tela nunca mostra
  // "ativa" sem estar ativa. A cobrança pela tela é Sprint JANA-B (ADR 0140).
  const [avisado, setAvisado] = useState(false)
  const [enviando, setEnviando] = useState(false)
  const emAberto = pedido?.situacao === 'pedido'
  const activate = () => {
    if (plan === 'pro' || emAberto || enviando) return
    if (!pode_pedir) { setAvisado(true); return }
    router.post('/ia/pro/pedido', {}, { preserveScroll: true, onStart: () => setEnviando(true), onFinish: () => setEnviando(false) })
  }
  const desistir = () => router.delete('/ia/pro/pedido', { preserveScroll: true })

  // "Voltar ao chat" e "Falar com a Jana" prometem a CONVERSA, e `/ia` deixou de ser
  // ela: a onda de fusão (US-COPI-148) fez `/ia` virar o Painel e moveu o chat pra
  // `/ia/conversa`. O destino ficou pra trás e o rótulo passou a mentir — quem clicava
  // "Voltar ao chat" caía num dashboard. O `Esc` compartilha esta função, então os TRÊS
  // consumidores (botão do header, botão do footer, atalho) se corrigem juntos.
  //
  // A copy NÃO muda: "Voltar ao chat" é literal do protótipo aprovado. Quem estava
  // errado era o endereço.
  const voltar = () => router.visit('/ia/conversa')

  // Atalhos teclado (Larissa = teclado): ⌘/Ctrl+Enter ativa · Esc volta ao chat.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') {
        e.preventDefault()
        activate()
      } else if (e.key === 'Escape') {
        voltar()
      }
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
    // activate muda com o plano e o pedido: sem isto o atalho pediria de novo o que já foi pedido.
  }, [plan, emAberto, enviando, pode_pedir])

  const priceLabel = fmtBRL(pricing.monthly)

  return (
    <div className="flex h-full min-h-0 flex-col bg-page-cream text-foreground">
      {/* ── Header (modo FOCO) ──
          Onda 1 da paridade da área Jana: era um <header> hand-rolled — a ÚNICA das 4
          telas fora do header do sistema. O charter justificava com "modo FOCO", mas
          modo FOCO é SEM SubNav, não SEM PageHeader: o canon sem a prop `subnav` dá
          exatamente o mesmo resultado. Ver `PARIDADE-area-jana-diagnostico-e-ondas.md`
          §4 (diagnóstico) e §8 (onda 1).

          O que a migração PRESERVA, item a item do `Pro.charter.md` §Goals:
            · "Jana · Plano"  → `subtitle` (era eyebrow ACIMA do h1; o canon põe o
                                subtítulo ABAIXO — é a única mudança de posição, e ela
                                vai ao gate F1.5 declarada, não de contrabando);
            · "Jana Pro"      → `title`;
            · tag UPGRADE     → `leading` (ANTES do título, não depois como no
                                protótipo) — a ÚNICA divergência visual desta onda, e
                                ela é de custo, não de gosto: ver o comentário no
                                `leading` abaixo;
            · "Voltar ao chat" → `actions`, copy e destino intactos (`/ia/conversa`).
          SEM o dot da área (hue 220) que as outras 3 telas põem no `leading`: ele não
          está no charter do Pro, e a 1ª versão deste PR o adicionava "por consistência"
          — o que era escopo extra e custou uma REGRESSÃO real de lint
          (`ds/no-inline-raw-color`, Pro.tsx 3 → 4, pego pelo ratchet do CI). A cor vinha
          crua no `style` inline, copiada do `JanaAreaHeader`, onde ela já é dívida
          registrada no baseline. Corrigir era ou duplicar a dívida, ou tokenizar o dot —
          e nenhum dos dois é assunto de um PR de header. Se o dot for desejado aqui, é
          onda própria: extrai o dot pra um componente da área, tokeniza a cor e troca
          nas 4 telas de uma vez. */}
      <PageHeader
        // A tag vai no `leading` (ANTES do título), não depois como no protótipo.
        // Motivo medido, não estético: pôr um slot novo no `PageHeader` faz o
        // `ui-impact.mjs` classificar o diff como `frontend-compartilhado` →
        // escopo GLOBAL → 37 telas afetadas, das quais 29 não têm entrada em
        // `visreg-screens.json` → `visual-regression` fail-closed. Gerar aquelas
        // baselines aqui seria criar contrato visual pra telas de Financeiro,
        // Ponto, Forja e team-mcp que este PR não toca — o próprio gate avisa que
        // isso "muda em silêncio a referência de telas que seu PR não toca".
        // O `leading` já existe no canon desde 2026-08-08, então usá-lo mantém o
        // diff em `targeted` na Jana/Pro, que TEM baseline.
        leading={
          <span className="mr-2 rounded-full border border-primary/25 bg-primary/5 px-[7px] py-0.5 align-middle text-[10px] font-bold tracking-wider text-primary">
            UPGRADE
          </span>
        }
        title="Jana Pro"
        subtitle={
          <>
            <b className="font-medium text-foreground/70">Jana</b> · Plano
          </>
        }
        actions={
          <button type="button" onClick={voltar} className={btnGhost}>
            <ArrowLeft className="size-3.5" /> Voltar ao chat
          </button>
        }
      />

      {/* ── Body (scroll) ── */}
      <div className="flex-1 overflow-y-auto p-7">
        <div className="mx-auto max-w-[1060px]">
          {/* ── Hero ── */}
          <div className="mb-[22px] grid grid-cols-1 gap-[22px] lg:grid-cols-[1.05fr_0.95fr]">
            {/* Hero esquerda — pitch */}
            <div className="flex flex-col justify-center rounded-lg border border-border bg-card px-[30px] py-7 shadow-sm">
              <div className="mb-3 flex items-center gap-[7px] text-[11px] font-semibold uppercase tracking-[0.12em] text-primary">
                <Sparkles className="size-[15px]" />
                A Jana já trabalha pra você
              </div>
              <h2 className="m-0 mb-3 text-[27px] font-bold leading-[1.18] tracking-[-0.02em]">
                Ela conhece o seu negócio.
                <br />O <em className="not-italic text-primary">Pro</em> tira as amarras.
              </h2>
              <p className="m-0 mb-[18px] max-w-[42ch] text-sm text-muted-foreground">
                No plano grátis a Jana responde com seus dados reais — mas esquece rápido e não age
                sozinha. O Pro dá a ela memória ilimitada, brief diário e análises que rodam no
                automático.
              </p>
              {plan === 'free' && (
                <div className="flex items-center gap-2.5 border-t border-muted pt-4 text-[12.5px] text-muted-foreground">
                  <span className="rounded-full border border-border bg-page-cream px-2 py-0.5 text-[11px] font-semibold text-foreground/70">
                    Seu plano hoje: Grátis
                  </span>
                  <span>· memória de 7 dias · 1 meta · sem brief automático</span>
                </div>
              )}
            </div>

            {/* Hero direita — card de prova (Jana lendo dados reais) */}
            <div className={`relative flex flex-col gap-3 overflow-hidden rounded-lg p-5 shadow-md ${PROOF_SURFACE}`}>
              <div aria-hidden className={`pointer-events-none absolute inset-0 ${PROOF_OVERLAY}`} />
              <div className="relative flex items-center gap-[9px]">
                <span
                  className={`grid size-[26px] flex-none place-items-center rounded-full text-xs font-bold text-white ${AVATAR_BG}`}
                >
                  J
                </span>
                <b className="text-[13px]">Jana</b>
                <small className={`ml-auto flex items-center gap-[5px] text-[11px] ${PROOF_MUTE}`}>
                  <span className={`size-1.5 rounded-full ${NUM_POS_DOT}`} />
                  exemplo
                </small>
              </div>

              <div
                className={`relative max-w-[90%] self-end rounded-md rounded-br-[2px] px-[13px] py-2.5 text-[13px] leading-[1.5] ${BUB_THEM}`}
              >
                Jana, como foi meu faturamento esse mês?
              </div>

              <div
                className={`relative max-w-[90%] self-start rounded-md rounded-bl-[2px] px-[13px] py-2.5 text-[13px] leading-[1.5] ${BUB_JANA}`}
              >
                Maio fechou acima de abril. Veja pelos 3 ângulos:
                <div className={`mt-[9px] flex gap-3.5 border-t pt-[9px] ${PROOF_RULE}`}>
                  <div className="flex flex-col">
                    <small className={`text-[9.5px] uppercase tracking-[0.08em] ${PROOF_MUTE}`}>Bruto</small>
                    <b className="font-mono text-sm tabular-nums text-white">{fmtBRL(proof.bruto)}</b>
                  </div>
                  <div className="flex flex-col">
                    <small className={`text-[9.5px] uppercase tracking-[0.08em] ${PROOF_MUTE}`}>Líquido</small>
                    <b className="font-mono text-sm tabular-nums text-white">{fmtBRL(proof.liquido)}</b>
                  </div>
                  <div className="flex flex-col">
                    <small className={`text-[9.5px] uppercase tracking-[0.08em] ${PROOF_MUTE}`}>Caixa</small>
                    <b className={`font-mono text-sm tabular-nums ${NUM_POS}`}>{fmtBRL(proof.caixa)}</b>
                  </div>
                </div>
              </div>

              <div className={`relative mt-0.5 flex items-center gap-[7px] text-[11px] ${PROOF_MUTE}`}>
                <Check className="size-[13px] text-primary" strokeWidth={2} />
                Exemplo com números inventados. A Jana responde com os da sua empresa.
              </div>
            </div>
          </div>

          {/* ── Comparação Grátis vs Pro ── */}
          <h3 className="m-0 mb-[13px] flex items-center gap-[9px] text-[13px] font-semibold tracking-[0.02em]">
            Grátis vs Pro
            <span className="h-px flex-1 bg-border" />
          </h3>
          <div className="mb-[22px] overflow-hidden rounded-lg border border-border bg-card shadow-sm">
            <div className="grid grid-cols-[1fr_130px_150px] items-center">
              <div className="px-[18px] py-3.5 text-[11px] font-semibold uppercase tracking-[0.1em] text-muted-foreground">
                Recurso
              </div>
              <div className="px-[18px] py-3.5 text-center text-xs font-semibold text-muted-foreground">Grátis</div>
              <div className="border-l border-primary/15 bg-primary/[0.06] px-[18px] py-3.5 text-center">
                <b className="text-[13px] font-bold tracking-[0.04em] text-primary">JANA PRO</b>
                <small className="block text-[10.5px] font-medium text-primary/80">tudo do Grátis, e mais</small>
              </div>
            </div>

            <CmpRow
              title="Brief diário às 06h"
              sub="resumo do dia pronto antes de você abrir a loja"
              free={<IcX />}
              pro={<IcCheck />}
            />
            <CmpRow
              title="Análises automáticas"
              sub="inadimplência, oportunidades, status de NF-e"
              free={<IcX />}
              pro={<IcCheck />}
            />
            <CmpRow
              title="Cockpit Saúde"
              sub="a Jana narra a saúde do negócio de hora em hora"
              free={<IcX />}
              pro={<IcCheck />}
            />
            <CmpRow
              title="Memória persistente"
              sub="lembra do seu negócio entre conversas"
              free="7 dias"
              pro={
                <>
                  Ilimitada
                  <span className="ml-[7px] rounded-full bg-primary px-1.5 py-px align-[1px] text-[10px] font-bold tracking-[0.03em] text-primary-foreground">
                    PRO
                  </span>
                </>
              }
            />
            <CmpRow
              title="Metas governadas + alertas"
              sub="acompanha e avisa quando desvia"
              free="1 meta"
              pro="Ilimitadas"
            />
            <CmpRow
              title="Chat com dados reais do ERP"
              sub="a base dos dois planos — vendas, clientes, NF-e sem integração"
              free={<IcCheck />}
              pro={<IcCheck />}
            />
          </div>

          {/* ── Preço + confiança ── */}
          <h3 className="m-0 mb-[13px] flex items-center gap-[9px] text-[13px] font-semibold tracking-[0.02em]">
            Preço honesto
            <span className="h-px flex-1 bg-border" />
          </h3>
          <div className="mb-1.5 grid grid-cols-1 gap-[22px] lg:grid-cols-[1.2fr_1fr]">
            {/* Preço */}
            <div className="rounded-lg border border-border bg-card px-[26px] py-6 shadow-sm">
              <div className="flex items-baseline gap-2.5">
                <span className="font-mono text-[38px] font-bold tracking-[-0.02em] tabular-nums">{priceLabel}</span>
                <span className="text-[13px] text-muted-foreground">/ mês · por empresa</span>
              </div>
              <p className="mt-2.5 text-[12.5px] text-muted-foreground">
                Conta Azul Numia: <s className="text-muted-foreground/70">R$ [redacted Tier 0]/mês</s> · Copilot for Finance:{' '}
                <s className="text-muted-foreground/70">R$ [redacted Tier 0]/mês</s> ·{' '}
                <b className="text-success">você economiza ~50%</b>
              </p>
              <ul className="mt-[18px] grid list-none gap-[9px] p-0">
                <li className="flex items-start gap-[9px] text-[13px] text-muted-foreground">
                  <Check className="mt-px size-4 flex-none text-success" strokeWidth={3} />
                  Sem fidelidade — cancela quando quiser
                </li>
                <li className="flex items-start gap-[9px] text-[13px] text-muted-foreground">
                  <Check className="mt-px size-4 flex-none text-success" strokeWidth={3} />
                  Custo de IA já incluso (você não paga por uso)
                </li>
                <li className="flex items-start gap-[9px] text-[13px] text-muted-foreground">
                  <Check className="mt-px size-4 flex-none text-success" strokeWidth={3} />
                  {pricing.trialDays} dias pra testar — ativa hoje, decide depois
                </li>
              </ul>
            </div>

            {/* Confiança */}
            <div className="rounded-lg border border-border bg-card px-6 py-[22px] shadow-sm">
              <h4 className="m-0 mb-3.5 text-[13px] font-semibold">Por que confiar</h4>
              <TrustRow
                icon={<Shield className="size-[17px] flex-none text-primary" strokeWidth={2} />}
                title="Seus dados são só seus"
                sub="Isolamento por empresa garantido no núcleo do sistema — ninguém vê o que é seu."
                first
              />
              <TrustRow
                icon={<BadgeCheck className="size-[17px] flex-none text-primary" strokeWidth={2} />}
                title="LGPD por padrão"
                sub="Retenção declarada por tipo de dado. Você decide o que a Jana guarda."
              />
              <TrustRow
                icon={<Lock className="size-[17px] flex-none text-primary" strokeWidth={2} />}
                title="Hospedado no Brasil"
                sub="Infra nacional, custo transparente. Sem dado saindo do país."
              />
            </div>
          </div>
        </div>
      </div>

      {/* ── Footer sticky ── */}
      <footer className="flex shrink-0 items-center gap-4 border-t border-border bg-card/85 px-7 py-3.5 backdrop-blur">
        <div className="text-[13px] text-muted-foreground">
          <b className="text-foreground">Jana Pro</b> ·{' '}
          <span className="font-mono font-semibold text-primary">{priceLabel}</span>/mês ·{' '}
          {pricing.trialDays} dias grátis
        </div>
        <div role="status" className="flex-1 text-right text-[13px] text-muted-foreground">
          {recadoDoPedido(plan, pedido, avisado)}
        </div>
        <button type="button" onClick={voltar} className={btnGhost}>
          Falar com a Jana sobre o Pro
        </button>
        {emAberto && pode_pedir && plan === 'free' && (
          <button type="button" onClick={desistir} className={btnGhost}>Desistir do pedido</button>
        )}
        {plan === 'free' && !emAberto && <button
          type="button"
          onClick={activate}
          disabled={enviando}
          className={`inline-flex items-center gap-2 rounded-md border border-primary bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 ${focusRing}`}
        >
          <ArrowRight className="size-3.5" /> Ativar Jana Pro
        </button>}
      </footer>
    </div>
  )
}

function TrustRow({
  icon,
  title,
  sub,
  first,
}: {
  icon: ReactNode
  title: string
  sub: string
  first?: boolean
}) {
  return (
    <div className={`flex items-start gap-[11px] py-2.5 ${first ? '' : 'border-t border-muted'}`}>
      <span className="mt-px">{icon}</span>
      <div>
        <b className="block text-[13px] font-medium">{title}</b>
        <small className="text-[11.5px] leading-[1.45] text-muted-foreground">{sub}</small>
      </div>
    </div>
  )
}

export default function Pro(props: Props) {
  return <ProPage {...props} />
}

Pro.layout = (page: ReactNode) => <AppShellV2 title="Jana Pro — Ativar">{page}</AppShellV2>
