import { Badge, badgeVariants } from '@/Components/ui/badge';
import { cn } from '@/Lib/utils';
import type { VariantProps } from 'class-variance-authority';

/**
 * StatusBadge — badge semântica por domínio.
 *
 * Cada `kind` tem um mapping interno de value → {variant, label}. Se o value
 * não for reconhecido, cai em fallback (outline + value bruto em title case).
 *
 * Uso:
 *   <StatusBadge kind="intercorrencia" value="pendente" />
 *   <StatusBadge kind="aprovacao" value="aprovada" />
 *   <StatusBadge kind="payment" value="paid" />
 *
 * Adicionar novo domínio: estender `mappings` abaixo + commitar.
 *
 * `dot` LIGADO por padrão nos dois caminhos (mapeado e fallback): este componente é status
 * POR DEFINIÇÃO, e é exatamente dele que o AP7 fala (*"status badges — usa dot + texto
 * colorido"*). No `Badge` cru o dot fica opt-in, porque lá a variante também rotula coisa que
 * não é estado — a justificativa medida está no docblock de `ui/badge.tsx`.
 */
/**
 * DERIVADO do `badgeVariants`, não restateado.
 *
 * Até 2026-08-26 esta linha era uma cópia à mão — `'default' | 'secondary' | 'destructive' |
 * 'outline' | 'ghost' | 'link'` — e ficou parada quando o #2641 (Onda M1) acrescentou ao
 * `badge.tsx` as variantes de ESTADO tokenizadas (`success`, `warning`, `danger`, `info`,
 * `neutral`), que rendem fundo `-soft` + texto `-fg` + borda com alpha 22%.
 *
 * O efeito não foi um tipo desatualizado e inofensivo: como o tipo não deixava escrever a
 * resposta certa, cada mapping novo escreveu a ERRADA — `variant: 'default'` mais um
 * `className: 'bg-success text-success-foreground'` sólido por cima. Medido no dia da correção:
 * 49 entradas em fill sólido, o que é o AP7 do PRE-MERGE-UI violado por construção, na camada
 * compartilhada que o resto do app consome.
 *
 * Derivar fecha a porta: variante nova no DS passa a existir aqui no mesmo commit, e variante
 * removida de lá quebra AQUI, em vez de virar string morta.
 *
 * 2026-09-23 — AP7 aplicado no mapa inteiro (decisão [W] 2026-09-01, playbook
 * `ds-atomos` thread 08): as 36 entradas `variant:'default'` + `className:'bg-<tom> …'`
 * viraram a variante soft do tom (`success`/`warning`/`info`), e as 19 `destructive`
 * (fill vermelho) viraram `danger` (par soft). As 9 `secondary` (fill cinza `bg-secondary`)
 * viraram `neutral` ([W] 2026-09-23, no mesmo PR). `outline` fica: não tem fill.
 * `animate-pulse` do ápice de severidade é movimento, não fill, e continua.
 */
type Variant = NonNullable<VariantProps<typeof badgeVariants>['variant']>;

type StatusEntry = { variant: Variant; label: string; className?: string };

const mappings: Record<string, Record<string, StatusEntry>> = {
  intercorrencia: {
    rascunho:  { variant: 'outline',     label: 'Rascunho' },
    pendente:  { variant: 'neutral',     label: 'Pendente' },
    aprovada:  { variant: 'success',     label: 'Aprovada' },
    rejeitada: { variant: 'danger',      label: 'Rejeitada' },
    aplicada:  { variant: 'info',        label: 'Aplicada' },
    cancelada: { variant: 'outline',     label: 'Cancelada' },
  },
  aprovacao: {
    pendente:  { variant: 'neutral',     label: 'Pendente' },
    aprovada:  { variant: 'success',     label: 'Aprovada' },
    rejeitada: { variant: 'danger',      label: 'Rejeitada' },
    aprovada_em_lote: { variant: 'success', label: 'Lote OK' },
  },
  prioridade: {
    baixa:   { variant: 'outline',     label: 'Baixa' },
    normal:  { variant: 'neutral',     label: 'Normal' },
    alta:    { variant: 'danger',      label: 'Alta' },
    urgente: { variant: 'danger',      label: 'Urgente', className: 'animate-pulse' },
  },
  /**
   * `documento` — `transactions.status` de pedido de venda, ordem de compra e requisição.
   *
   * POR QUE ESTE KIND EXISTE (medido 2026-09-03): a Visão geral chama
   * `colunaSituacao('documento')` em 3 abas (GradesPainel.tsx:163,170,177) e
   * `colunaSituacao('os')` numa quarta (:184). Nenhum dos dois existia aqui, então o
   * fallback abaixo pintava badge cinza com `toTitle(valor_cru)` — a tela mostrava
   * **"Ordered", "Received", "Packed", "Shipped"** em inglês, num ERP PT-BR.
   *
   * Os rótulos NÃO são escolha minha: vêm do dicionário que o projeto já usa nos
   * Blades — `lang/pt/lang_v1.php` (`received`/`pending`/`ordered`/`partial`/`final`)
   * e `lang/pt/sale.php` (`draft`). As chaves são os valores que o service devolve
   * cru de `transactions.status` (GradesDoPainelService.php:502), filtrados em
   * `:415` (`partial`,`ordered`) e `:433` (tudo menos `completed`).
   */
  documento: {
    draft:      { variant: 'outline',   label: 'Rascunho' },
    pending:    { variant: 'neutral',   label: 'Pendente' },
    ordered:    { variant: 'neutral',   label: 'Solicitado' },
    partial:    { variant: 'warning',   label: 'Parcial' },
    received:   { variant: 'success',   label: 'Recebido' },
    final:      { variant: 'success',   label: 'Final' },
    completed:  { variant: 'success',   label: 'Concluído' },
    cancelled:  { variant: 'outline',   label: 'Cancelado' },
  },
  /**
   * `os` — `transactions.shipping_status` (expedição).
   *
   * As 5 chaves são exatamente as de `Util::shipping_statuses()` (app/Utils/Util.php:1342),
   * a lista que os Blades de venda/compra já oferecem no `<select>`; os rótulos são os
   * mesmos `lang/pt/lang_v1.php` que aquele método resolve. Uma fonte só, não duas.
   */
  // Manufacturing — situação da ordem de produção (US-MANU-004, handoff §4.5).
  // `mfg_is_final` é booleano no banco; o domínio nomeia os dois estados que a tela mostra.
  producao: {
    finalizada: { variant: 'success',   label: 'Finalizada' },
    // Contorno, sem cor: o protótipo atual (`manufacturing-producao.jsx`, `MfgProducaoView`, desde
    // o commit 83e3b6652b de 2026-09-28) usa `tone="outline"` no rascunho e `success` na
    // finalizada. UI-0029 — o protótipo é soberano na FORMA. Até 2026-10-05 o rascunho era âmbar
    // (`warning`), porque o protótipo anterior o pintava com `.mfg-pill.warn`.
    rascunho:   { variant: 'outline',   label: 'Rascunho' },
  },
  os: {
    ordered:    { variant: 'neutral',   label: 'Solicitado' },
    packed:     { variant: 'info',      label: 'Embalado' },
    shipped:    { variant: 'info',      label: 'Enviado' },
    delivered:  { variant: 'success',   label: 'Entregue' },
    cancelled:  { variant: 'outline',   label: 'Cancelado' },
  },
  payment: {
    pending:        { variant: 'neutral',     label: 'Pendente' },
    partial:        { variant: 'warning',     label: 'Parcial' },
    paid:           { variant: 'success',     label: 'Pago' },
    due:            { variant: 'danger',      label: 'Vencido' },
    overdue:        { variant: 'danger',      label: 'Atrasado' },
  },
  financeiro_titulo: {
    aberto:    { variant: 'neutral',     label: 'Aberto' },
    parcial:   { variant: 'warning',     label: 'Parcial' },
    quitado:   { variant: 'success',     label: 'Quitado' },
    cancelado: { variant: 'outline',     label: 'Cancelado' },
  },
  importacao: {
    pendente:    { variant: 'neutral',   label: 'Pendente' },
    processando: { variant: 'info',      label: 'Processando' },
    sucesso:     { variant: 'success',   label: 'Sucesso' },
    erro:        { variant: 'danger',      label: 'Erro' },
  },
  nfse: {
    rascunho:    { variant: 'outline',     label: 'Rascunho' },
    processando: { variant: 'info',        label: 'Processando' },
    emitida:     { variant: 'success',     label: 'Emitida' },
    // Cancelada com tom próprio (UC-NFSD-04): até 2026-11-16 era 'outline', igual a Rascunho.
    cancelada:   { variant: 'warning',     label: 'Cancelada' },
    erro:        { variant: 'danger',      label: 'Erro' },
  },
  rep: {
    REP_P: { variant: 'outline', label: 'REP-P' },
    REP_C: { variant: 'outline', label: 'REP-C' },
    REP_A: { variant: 'outline', label: 'REP-A' },
  },
  // Onda 1 PR D 2026-05-26 — status de Vehicle (OficinaAuto). Frota Martinho.
  vehicle: {
    active:         { variant: 'success',     label: 'Ativo' },
    in_service:     { variant: 'info',        label: 'Em serviço' },
    awaiting_parts: { variant: 'warning',     label: 'Aguardando peças' },
    inactive:       { variant: 'outline',     label: 'Inativo' },
    written_off:    { variant: 'danger',      label: 'Baixado' },
  },
  ads_destination: {
    blocked:        { variant: 'danger',      label: 'Bloqueado' },
    pending_wagner: { variant: 'warning',     label: 'Aguardando você' },
    brain_b:        { variant: 'info',        label: 'Brain B' },
    brain_a:        { variant: 'success',     label: 'Brain A' },
    queued:         { variant: 'outline',     label: 'Na fila' },
  },
  // Ramp de severidade de 4 níveis SEM token "orange" (Onda M1): colapsa nos 3
  // semânticos (success→warning→destructive); o ÁPICE (Crítico) pulsa pra ficar
  // visualmente distinto do Alto. Ambos vermelhos, label reforça. DS-puro.
  ads_risco: {
    Baixo:   { variant: 'success',     label: 'Risco Baixo' },
    Médio:   { variant: 'warning',     label: 'Risco Médio' },
    Alto:    { variant: 'danger',      label: 'Risco Alto' },
    Crítico: { variant: 'danger',      label: 'Risco Crítico', className: 'animate-pulse' },
  },
  mcp_status: {
    ok:             { variant: 'success',     label: 'ok' },
    denied:         { variant: 'warning',     label: 'denied' },
    error:          { variant: 'danger',      label: 'error' },
    quota_exceeded: { variant: 'danger',      label: 'quota_exceeded' },
  },
  // Admin Center (Centro de Operações) — semáforo green/yellow/red dos health
  // snapshots + estado online/offline de infra. Substitui bg-(green|amber|red)-100
  // inline repetido 6x no Admin/Index.tsx (tokenização DS, ADR UI-0013).
  admin_health: {
    green:   { variant: 'success',     label: 'green' },
    yellow:  { variant: 'warning',     label: 'yellow' },
    red:     { variant: 'danger',      label: 'red' },
    unknown: { variant: 'outline',     label: 'unknown' },
  },
  admin_reachable: {
    online:  { variant: 'success',     label: 'online' },
    offline: { variant: 'danger',      label: 'offline' },
  },
  // Officeimpresso — estado de licença desktop (Onda 1 da migração React,
  // memory/requisitos/Officeimpresso/RUNBOOK-logs.md §4). Substitui as pills
  // `.oi-pill-ok`/`.oi-pill-blocked` do design-system próprio do módulo, que
  // não atravessa (Camada 1 da Constituição UI v2).
  //
  // Os dois bloqueios são estados SEPARADOS de propósito: no Blade eles eram
  // duas pills visualmente parecidas e o de empresa é o mais grave (derruba o
  // cliente inteiro, não uma máquina). O label carrega a diferença.
  licenca: {
    ativa:              { variant: 'success',     label: 'Ativa' },
    maquina_bloqueada:  { variant: 'danger',      label: 'Máquina bloqueada' },
    empresa_bloqueada:  { variant: 'danger',      label: 'Empresa bloqueada' },
  },
  // Situação da mensalidade do cliente, para o time da operadora (Officeimpresso ·
  // SituacaoPagamento). Só a palavra: o valor fica na empresa das mensalidades.
  // `sem_vinculo` é neutro de propósito — não conferido não pode parecer "em dia".
  mensalidade: {
    em_dia:      { variant: 'success', label: 'Em dia' },
    em_atraso:   { variant: 'danger',  label: 'Em atraso' },
    sem_vinculo: { variant: 'outline', label: 'Sem mensalidade vinculada' },
  },
  // Estado da licença NO MOMENTO do último acesso logado — eixo diferente do
  // `licenca` (que é o estado ATUAL). Tri-estado: sem log nenhum, a tela mostra
  // travessão em vez de badge; ver a pegadinha 5 do RUNBOOK.
  licenca_no_acesso: {
    liberada:  { variant: 'success',     label: 'Liberada' },
    bloqueada: { variant: 'danger',      label: 'Bloqueada' },
  },
  // Prazo de guarda de um arquivo (Modules/Arquivos · US-ARQ-013). Três estados, e a
  // escolha do vocabulário é do protótipo, não minha: ele usa PRAZO (No prazo · Vencendo ·
  // Vencido) e **não** frescor/idade (recente · frio · distante). O próprio protótipo
  // registra por que trocou — `frescor` é IDADE e estava sendo usado pra prazo, o que
  // produzia a pílula verde "recente · em 1824 dias".
  //
  // Reusa as variantes que já existem (`success`/`warning`/`destructive`): nenhuma cor
  // nova entra no DS por esta linha. As fronteiras (0 e 30 dias) são as mesmas que a
  // coluna já usava pra decidir a cor do texto — o que muda é a FORMA (pílula), não a regra.
  //
  // 2026-08-26 — os três saíram do FILL SÓLIDO pro par SOFT. Estavam em `variant:'default'`
  // + `className:'bg-success/bg-warning …'` (e `destructive` no vencido), que é exatamente o
  // AP7 que o PRE-MERGE-UI proíbe: status é ESTADO, e estado usa fundo tintado + borda, não
  // fill. É o mesmo remédio do #6268, que reclassificou 9 badges de estado, e do #6325, que
  // registrou a distinção com todas as letras — "`danger` é o par SOFT (AP7: fundo tintado +
  // borda), `destructive` é o fill".
  //
  // Nenhuma cor nova entra no DS: `success`/`warning`/`danger` já são variantes tokenizadas do
  // `Components/ui/badge.tsx` desde o #2641 (`bg-*-soft` + `text-*-fg` + `border-*/20`). O que
  // muda é parar de sobrescrever a variante com um `bg-*` sólido por cima dela.
  arquivo_prazo: {
    no_prazo:  { variant: 'success', label: 'No prazo' },
    vencendo:  { variant: 'warning', label: 'Vencendo' },
    vencido:   { variant: 'danger',  label: 'Vencido' },
  },
  /**
   * `ajuste_estoque` — `stock_adjustments.adjustment_type` (R-ADJ-002 do
   * `StockAdjustment/Index.charter.md`: o domínio é fechado em {normal, abnormal}).
   *
   * Antes vivia como `TYPE_PILL` à mão dentro da própria tela, com `bg-fill` no ramo
   * `normal` (`bg-stone-50`) — que é o AP7 do PRE-MERGE-UI violado. O ramo `abnormal` já
   * usava o par soft à mão (`bg-destructive-soft` + `text-destructive-fg` +
   * `border-destructive/20`), que é exatamente o que a variante `danger` rende: migrar
   * preserva o pixel dele e para de duplicar o DS na tela.
   */
  ajuste_estoque: {
    normal:   { variant: 'neutral', label: 'Normal' },
    abnormal: { variant: 'danger',  label: 'Anormal (perda)' },
  },
  /**
   * `transferencia_estoque` — status de `sell_transfer` COMO A TELA O RECEBE.
   *
   * Cuidado com o vocabulário: o payload Inertia NÃO espelha o banco. O
   * `StockTransferController@indexInertia` normaliza `final` → `completed` na
   * montagem da linha, e os DOIS caminhos de escrita fazem o inverso
   * (`store()` e `updateStatus()`: `completed` → `final`). Ou seja, `completed`
   * aqui é o alias de UI do terminal `final` do banco — medido nos 3 sites.
   *
   * As variantes preservam a leitura de cor que a tela já tinha à mão
   * (pending=vermelho, in_transit=âmbar, completed=verde); o que muda é sair da
   * paleta crua (`bg-rose-50`/`bg-amber-50`/`bg-emerald-50`) para o par SOFT
   * tokenizado, que é o AP7 do PRE-MERGE-UI.
   *
   * `final` fica mapeado por completude do tipo `TransferStatus`, embora hoje
   * seja INALCANÇÁVEL pela tela por causa da normalização acima.
   */
  transferencia_estoque: {
    pending:    { variant: 'danger',  label: 'Pendente' },
    in_transit: { variant: 'warning', label: 'Em trânsito' },
    completed:  { variant: 'success', label: 'Concluída' },
    final:      { variant: 'success', label: 'Concluída' },
  },
  /**
   * `sla` · `frescor` · `atendimento` — os três kinds que só o StatusBadge do DS tinha
   * (decisão D-SB-KINDS, [W] 2026-09-24; playbook `ds-atomos` thread 05).
   *
   * Chaves e rótulos são LITERAIS do `MAP` do StatusBadge em
   * `prototipo-ui/design-system/_ds_bundle.js`. A cor não é: o bundle nomeia os tokens como
   * `--color-sla-*` e `--color-canal-*-soft`, que NÃO existem no app. Os que existem (e foram
   * lidos com `getComputedStyle` dentro de `.cockpit`, light e dark, em 2026-09-25) são
   * `--sla-{fresh,aging,late,expired}[-soft]` e `--canal-{email,ig,fb,ml}-{tint,fg}`, saída do
   * Style Dictionary em `tokens/_generated-cockpit-{light,dark}.css`. Nenhum token novo.
   *
   * Forma AP7: `outline` (sem fill) + fundo tintado + texto, com o dot do `Badge` em
   * `currentColor`. `--canal-*-bg` é o chip SÓLIDO e fica de fora de propósito.
   * Atrasado (`late`) e Vencido (`expired`) têm tokens distintos — emenda [W]
   * 2026-09-24: "pode ter cores diferentes atrasado e vencido". Os valores moram em
   * `semantic.tokens.json`; o dark de Vencido foi separado em 2026-09-28 (v1.5.0 dos tokens).
   *
   * Os tokens vivem em `.cockpit`: fora do AppShellV2 a pílula sai sem cor. Não duplicar
   * token para cobrir isso — reportar a tela.
   *
   * FORA por decisão: `fiscal` (fonte única é `FiscalStatusBadge`) e `tipo` PJ/PF (exigiria
   * token que não existe).
   */
  sla: {
    fresh:   { variant: 'outline', label: 'No prazo', className: 'bg-[var(--sla-fresh-soft)] text-[var(--sla-fresh)] border-transparent' },
    aging:   { variant: 'outline', label: 'Vencendo', className: 'bg-[var(--sla-aging-soft)] text-[var(--sla-aging)] border-transparent' },
    late:    { variant: 'outline', label: 'Atrasado', className: 'bg-[var(--sla-late-soft)] text-[var(--sla-late)] border-transparent' },
    expired: { variant: 'outline', label: 'Vencido',  className: 'bg-[var(--sla-expired-soft)] text-[var(--sla-expired)] border-transparent' },
  },
  // Recência de compra do cliente (CRM). O DS deriva de `--color-success/-warning/-destructive`
  // a 16% — é o par soft que as variantes do `ui/badge` já rendem.
  frescor: {
    recente:  { variant: 'success', label: 'recente' },
    fresc:    { variant: 'warning', label: 'fresc' },
    frio:     { variant: 'danger',  label: 'frio' },
    distante: { variant: 'danger',  label: 'distante' },
  },
  // Canal do atendimento (inbox omnichannel). WhatsApp não tem token de canal: o DS usa o
  // verde do SLA. É pílula soft de status, não CTA.
  atendimento: {
    email:        { variant: 'outline', label: 'E-mail',        className: 'bg-[var(--canal-email-tint)] text-[var(--canal-email-fg)] border-transparent' },
    instagram:    { variant: 'outline', label: 'Instagram',     className: 'bg-[var(--canal-ig-tint)] text-[var(--canal-ig-fg)] border-transparent' },
    facebook:     { variant: 'outline', label: 'Facebook',      className: 'bg-[var(--canal-fb-tint)] text-[var(--canal-fb-fg)] border-transparent' },
    mercadolivre: { variant: 'outline', label: 'Mercado Livre', className: 'bg-[var(--canal-ml-tint)] text-[var(--canal-ml-fg)] border-transparent' },
    whatsapp:     { variant: 'outline', label: 'WhatsApp',      className: 'bg-[var(--sla-fresh-soft)] text-[var(--sla-fresh)] border-transparent' },
  },
};

interface Props {
  kind: keyof typeof mappings | string;
  value: string;
  className?: string;
  /** Override label se necessário (útil quando o DB retorna string diferente). */
  label?: string;
  /**
   * Sufixo de tempo relativo, depois do rótulo com separador `·` (ex.: `rel="há 1 sem"` →
   * "recente · há 1 sem"). Vale em qualquer kind. Ausente = markup de hoje, sem nó a mais.
   */
  rel?: string;
  /**
   * Sobrescreve a variante do mapa (e a `outline` do fallback). Tipado pelo `Variant` derivado
   * do `badgeVariants`: tom fora do DS não compila. Com `tone`, a `className` de cor da entrada
   * sai junto — ela é a cor DAQUELE tom, e somar as duas deixaria a do mapa vencer por cima.
   */
  tone?: Variant;
}

export default function StatusBadge({ kind, value, className, label, rel, tone }: Props) {
  const dict = mappings[kind as string] ?? {};
  const entry = dict[value?.toLowerCase?.() ?? value];
  const sufixo = rel ? (
    <>
      <span data-slot="status-rel-sep" aria-hidden="true" className="opacity-55">·</span>
      <span data-slot="status-rel" className="font-normal opacity-85">{rel}</span>
    </>
  ) : null;

  if (!entry) {
    return (
      <Badge variant={tone ?? 'outline'} dot className={cn('font-medium', className)}>
        {label ?? toTitle(value)}
        {sufixo}
      </Badge>
    );
  }

  return (
    <Badge
      variant={tone ?? entry.variant}
      dot
      className={cn('font-medium', tone ? undefined : entry.className, className)}
    >
      {label ?? entry.label}
      {sufixo}
    </Badge>
  );
}

function toTitle(s: string): string {
  if (!s) return '—';
  return s.replace(/[_-]/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
