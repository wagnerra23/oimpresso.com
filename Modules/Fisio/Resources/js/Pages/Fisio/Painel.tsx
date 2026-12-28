// @memcofre
//   tela: /fisio
//   module: Fisio
//   stories: US-FISIO-010 (UC-FPN-02..06), US-FISIO-009 (UC-FPN-09), US-FISIO-071, US-FISIO-072 (UC-FPN-12..14)
//   permissao: fisio.access
//
// Painel do profissional (PT-04 Dashboard), desenhado a partir de
// `prototipo-ui/cowork/Wagner/prototipos/fisio/Main.dc.html`: KPI em destaque + 3 KPIs (mono 30px),
// "Fila de atenção" ao lado da "Agenda de hoje", tabela de pacientes e "Prescrever" como ação
// primária (abre o seletor de paciente e leva ao programa dele).
// Mostra adesão, dor e quem precisa de atenção, a partir do que o paciente registrou. Só sinaliza:
// não sugere conduta, não muda programa e não fala com o paciente (ADR 0437 §5). Os números vêm do
// servidor (calculadores puros); nada é calculado aqui.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import FisioAreaHeader from './_components/FisioAreaHeader';
import { ROTULO_STATUS, type Atendimento } from './Agenda/_components/semana';
import KpiCard from '@/Components/shared/KpiCard';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import { Icon } from '@/Components/Icon';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { CommandDialog, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { relogioDaEmpresa } from '@/Lib/datetime-br';

type Motivo = 'dor_subiu' | 'dor_alta' | 'sem_registro' | 'sinal_de_alerta';

interface Kpis {
  adesao_media_7d: number | null;
  pacientes_ativos: number;
  dor_media: number | null;
  checkins_7d: number;
  /** Variações calculadas no servidor (US-FISIO-072); a tela só escreve o texto. */
  variacao?: { adesao_pontos_30d: number | null; dor_30d: number | null; novos_pacientes_30d: number; checkins_vs_7d_antes: number };
  /** 5 pontos semanais (28 dias atrás → hoje) para a linha de cada KPI. */
  tendencia?: { adesao: Array<number | null>; pacientes: Array<number | null>; dor: Array<number | null>; checkins: Array<number | null> };
}
interface ItemAtencao {
  patient_id: number;
  nome: string | null;
  motivos: Motivo[];
  clinico: Motivo[];
  abandono: Motivo[];
  ultima_dor: number | null;
  ultimo_registro: string | null;
}
interface LinhaPaciente {
  id: number;
  nome: string | null;
  sessions_per_week: number;
  programa_ativo: boolean;
  adesao_7d: number | null;
  ultima_dor: number | null;
  ultimo_registro: string | null;
  nivel: number;
  sequencia: number;
  em_pausa: boolean;
  /** Colunas do protótipo (US-FISIO-072) — todas montadas no servidor (ColunasDoPainel). */
  dor_4sem?: number[];
  questionario?: { instrumento: string; escore: string; variacao: number | null; respondido_em: string } | null;
  pacote?: { usadas: number; total: number; restantes: number; situacao: 'ativo' | 'esgotado' | 'vencido'; valido_ate: string | null } | null;
  proxima?: string | null;
  em_risco?: boolean;
  alta_proxima?: boolean;
}
interface Regras {
  subida_minima_dor: number;
  limiar_dor_padrao: number;
  dias_sem_registro: number;
}
interface EnvioFalho {
  patient_id: number;
  nome: string | null;
  tipo: 'lembrete' | 'programa';
  motivo: 'falhou' | 'nao_saiu' | 'sem_canal';
  detalhe: string | null;
  wa_me: string[];
  sem_link: 'sem_consentimento' | 'sem_permissao' | 'reenviar_pela_ficha' | null;
}
interface Props {
  regras: Regras;
  kpis?: Kpis;
  atencao?: ItemAtencao[];
  pacientes?: LinhaPaciente[];
  envios_falhos?: EnvioFalho[];
  /** Sessões de hoje do profissional logado (protótipo Main.dc.html §agenda). */
  agenda_hoje?: Atendimento[];
}

const dataCurta = (d: string | null) =>
  d ? new Date(`${d}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) : '—';

function rotuloMotivo(m: Motivo, r: Regras): string {
  switch (m) {
    case 'dor_subiu': return `Dor subiu ${r.subida_minima_dor}+ pontos`;
    case 'dor_alta': return 'Dor alta no último registro';
    case 'sem_registro': return `${r.dias_sem_registro}+ dias sem registro`;
    case 'sinal_de_alerta': return 'Sinal de alerta marcado';
  }
}

/** Seção do protótipo: cartão com cabeçalho em caixa-alta (12px, 600, muted) e borda embaixo. */
function Secao({ id, titulo, acao, children, className = '', contrato }: {
  id: string; titulo: ReactNode; acao?: ReactNode; children: ReactNode; className?: string; contrato?: string;
}) {
  return (
    <section aria-labelledby={id} data-contract={contrato} className={`min-w-0 overflow-hidden rounded-lg border border-border bg-card ${className}`}>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-3">
        <h2 id={id} className="m-0 text-xs font-semibold uppercase tracking-wider text-muted-foreground">{titulo}</h2>
        {acao}
      </div>
      {children}
    </section>
  );
}

const sinal = (n: number, casas = 0) =>
  `${n > 0 ? '+' : n < 0 ? '−' : '±'}${Math.abs(n).toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas })}`;

function PainelKpis({ kpis }: { kpis: Kpis }) {
  const v = kpis.variacao;
  const t = kpis.tendencia;
  return (
    <section aria-label="Indicadores" className="grid grid-cols-2 gap-3 lg:grid-cols-4" data-contract="fisio-painel-kpis">
      <KpiCard
        size="hero"
        variant="feature"
        className="rounded-lg"
        label="Adesão média"
        value={kpis.adesao_media_7d === null ? '—' : `${kpis.adesao_media_7d}%`}
        sparkline={t?.adesao}
        trend={v?.adesao_pontos_30d != null
          ? { text: `${sinal(v.adesao_pontos_30d)} ${Math.abs(v.adesao_pontos_30d) === 1 ? 'ponto' : 'pontos'} em 30 dias`, tone: v.adesao_pontos_30d > 0 ? 'success' : v.adesao_pontos_30d < 0 ? 'danger' : 'neutral' }
          : { text: 'Dias com exercício ÷ meta, 7 dias', tone: 'neutral' }}
      />
      <KpiCard
        size="hero"
        className="rounded-lg"
        label="Pacientes ativos"
        value={kpis.pacientes_ativos}
        sparkline={t?.pacientes}
        trend={{ text: v ? `${v.novos_pacientes_30d} ${v.novos_pacientes_30d === 1 ? 'novo' : 'novos'} em 30 dias` : 'Sem os bloqueados', tone: 'neutral' }}
      />
      <KpiCard
        size="hero"
        className="rounded-lg"
        label="Dor média"
        value={kpis.dor_media === null ? '—' : kpis.dor_media.toLocaleString('pt-BR', { minimumFractionDigits: 1 })}
        sparkline={t?.dor}
        trend={v?.dor_30d != null
          ? { text: `${sinal(v.dor_30d, 1)} em 30 dias`, tone: v.dor_30d < 0 ? 'success' : v.dor_30d > 0 ? 'warning' : 'neutral' }
          : { text: 'Último registro de cada um, 0 a 10', tone: 'neutral' }}
      />
      <KpiCard
        size="hero"
        className="rounded-lg"
        label="Registros em 7 dias"
        value={kpis.checkins_7d}
        sparkline={t?.checkins}
        trend={{ text: v ? `${sinal(v.checkins_vs_7d_antes)} vs. semana anterior` : 'Check-ins do portal', tone: 'info' }}
      />
    </section>
  );
}

// Iniciais do avatar da fila (protótipo Main): "Rafael C." → "RC".
const iniciais = (nome: string | null) =>
  (nome ?? '?').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]!.toUpperCase()).join('');

const TOM = {
  clinico: { barra: 'bg-destructive', fundo: 'bg-destructive/5', badge: 'danger' as const, rotulo: 'Alerta' },
  abandono: { barra: 'bg-warning', fundo: '', badge: 'warning' as const, rotulo: 'Risco de abandono' },
};

function FilaItem({ item, regras, eixo, ativo, onFoco }: {
  item: ItemAtencao; regras: Regras; eixo: 'clinico' | 'abandono'; ativo: boolean; onFoco: () => void;
}) {
  const tom = TOM[eixo];
  return (
    <li
      data-fila-item={item.patient_id}
      aria-current={ativo ? 'true' : undefined}
      onMouseEnter={onFoco}
      onFocus={onFoco}
      className={`relative grid grid-cols-[32px_minmax(0,1fr)_auto] items-center gap-3 border-b border-border/60 px-4 py-3 last:border-b-0 ${ativo ? 'bg-primary/10' : tom.fundo}`}
    >
      <span aria-hidden="true" className={`absolute bottom-0 left-0 top-0 w-0.5 ${ativo ? 'bg-primary' : tom.barra}`} />
      <span aria-hidden="true" className="grid h-8 w-8 place-items-center rounded-full bg-muted text-[11px] font-semibold text-muted-foreground">
        {iniciais(item.nome)}
      </span>
      <div className="flex min-w-0 flex-col gap-0.5">
        <span className="flex flex-wrap items-center gap-2">
          <Link href={`/fisio/pacientes/${item.patient_id}`} data-fila-nome className="truncate rounded-sm font-semibold hover:underline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring">
            {item.nome ?? 'Contato sem nome'}
          </Link>
          <Badge variant={tom.badge}>{tom.rotulo}</Badge>
        </span>
        <span className="text-sm tabular-nums text-muted-foreground">
          {item[eixo].map((m) => rotuloMotivo(m, regras)).join(' · ')}
          {' · '}último registro {dataCurta(item.ultimo_registro)}{item.ultima_dor !== null ? ` · dor ${item.ultima_dor}` : ''}
        </span>
      </div>
      <Button asChild size="sm" variant="outline">
        <Link href={`/fisio/pacientes/${item.patient_id}`} data-fila-acao>{eixo === 'clinico' ? 'Ver evolução' : 'Abrir ficha'}</Link>
      </Button>
    </li>
  );
}

const ehCampoDeTexto = (alvo: EventTarget | null) => {
  const el = alvo as HTMLElement | null;
  return !!el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
};

function Tecla({ children }: { children: ReactNode }) {
  return <kbd className="rounded border border-border bg-muted px-1 font-mono text-[10px] leading-4 text-muted-foreground">{children}</kbd>;
}

/**
 * A fila única do protótipo: alertas clínicos primeiro (barra vermelha), depois risco de abandono (âmbar).
 * Teclado (UC-FPN-13): J desce, K sobe, E abre a ação do item marcado — fora de campos de texto.
 */
function FilaDeAtencao({ itens, regras }: { itens: ItemAtencao[]; regras: Regras }) {
  const { clinicos, abandono, ordem } = useMemo(() => {
    const c = itens.filter((i) => i.clinico.length > 0);
    const a = itens.filter((i) => i.abandono.length > 0 && i.clinico.length === 0);
    return { clinicos: c, abandono: a, ordem: [...c, ...a] };
  }, [itens]);
  const total = ordem.length;
  const [ativo, setAtivo] = useState(0);
  const lista = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (total === 0) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.metaKey || e.ctrlKey || e.altKey || ehCampoDeTexto(e.target)) return;
      const k = e.key.toLowerCase();
      if (k === 'j' || k === 'k') {
        e.preventDefault();
        const prox = Math.min(total - 1, Math.max(0, ativo + (k === 'j' ? 1 : -1)));
        const alvo = lista.current?.querySelector<HTMLElement>(`[data-fila-item="${ordem[prox]!.patient_id}"]`);
        alvo?.scrollIntoView({ block: 'nearest' });
        // Foco de verdade no nome: o leitor de tela anuncia o paciente e Enter também abre.
        alvo?.querySelector<HTMLElement>('[data-fila-nome]')?.focus({ preventScroll: true });
        setAtivo(prox);
      } else if (k === 'e') {
        e.preventDefault();
        const item = ordem[Math.min(ativo, total - 1)];
        if (item) router.visit(`/fisio/pacientes/${item.patient_id}`);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [ordem, total, ativo]);

  const item = (i: ItemAtencao, eixo: 'clinico' | 'abandono') => {
    const n = ordem.indexOf(i);
    return <FilaItem key={i.patient_id} item={i} regras={regras} eixo={eixo} ativo={n === ativo} onFoco={() => setAtivo(n)} />;
  };

  return (
    <Secao
      id="fisio-fila"
      titulo={<>Fila de atenção · <span className="font-mono tabular-nums">{total}</span></>}
      acao={total > 0 ? (
        <span className="hidden items-center gap-1 text-xs text-muted-foreground sm:flex" data-contract="fisio-painel-fila-teclado">
          <Tecla>J</Tecla><Tecla>K</Tecla> navegar · <Tecla>E</Tecla> resolver
        </span>
      ) : undefined}
      className="flex-[1.5_1_440px]"
    >
      {total === 0 ? (
        <EmptyState icon="check-circle" title="Ninguém precisa de atenção agora" description="Todos registraram nos últimos dias, sem dor alta nem sinal de alerta." className="py-8" />
      ) : (
        <div ref={lista}>
          {clinicos.length > 0 && (
            <ul className="m-0 list-none p-0" data-contract="fisio-painel-fila-clinico">
              {clinicos.map((i) => item(i, 'clinico'))}
            </ul>
          )}
          {abandono.length > 0 && (
            <ul className="m-0 list-none border-t border-border/60 p-0" data-contract="fisio-painel-fila-abandono">
              {abandono.map((i) => item(i, 'abandono'))}
            </ul>
          )}
          <p className="m-0 border-t border-border/60 px-4 py-2 text-xs text-muted-foreground">
            Alerta: dor ≥ {regras.limiar_dor_padrao}, subida de {regras.subida_minima_dor}+ ou sinal marcado · abandono: {regras.dias_sem_registro}+ dias sem registro
          </p>
        </div>
      )}
    </Secao>
  );
}

const horaCurta = (iso: string) => relogioDaEmpresa(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

/** "Agenda de hoje" do protótipo (`Main.dc.html` §agenda): as sessões do profissional logado. */
function AgendaDeHoje({ itens }: { itens: Atendimento[] }) {
  return (
    <Secao
      id="fisio-agenda-hoje"
      contrato="fisio-painel-agenda-hoje"
      titulo="Agenda de hoje"
      acao={<Link href="/fisio/agenda" className="text-xs font-medium text-primary hover:underline">Abrir agenda</Link>}
      className="flex-[1_1_300px]"
    >
      {itens.length === 0 ? (
        <p className="px-4 py-6 text-sm text-muted-foreground">Nenhuma sessão marcada para você hoje.</p>
      ) : (
        <ul className="m-0 list-none p-0">
          {itens.map((a) => (
            <li key={a.id} className="grid grid-cols-[44px_minmax(0,1fr)_auto] items-center gap-3 border-b border-border/60 px-4 py-2.5 last:border-b-0">
              <span className="font-mono text-sm tabular-nums">{horaCurta(a.inicio)}</span>
              <span className="flex min-w-0 flex-col">
                <Link href={`/fisio/pacientes/${a.patient_id}`} className="truncate font-medium hover:underline">{a.paciente}</Link>
                {a.tipo && <span className="text-xs text-muted-foreground">{a.tipo}</span>}
              </span>
              <Badge variant="outline">{ROTULO_STATUS[a.status] ?? a.status}</Badge>
            </li>
          ))}
        </ul>
      )}
    </Secao>
  );
}

const ROTULO_MOTIVO_ENVIO: Record<EnvioFalho['motivo'], string> = {
  falhou: 'Falhou no envio',
  nao_saiu: 'Não saiu da fila',
  sem_canal: 'WhatsApp da clínica desconectado',
};
const ROTULO_SEM_LINK: Record<NonNullable<EnvioFalho['sem_link']>, string> = {
  sem_consentimento: 'Sem consentimento de WhatsApp',
  sem_permissao: 'Peça a quem edita programas',
  reenviar_pela_ficha: 'Reenvie pela ficha do paciente',
};

// T-09e · fallback humano: só aparece quando algum envio de hoje não chegou (UC-FPN-09).
function EnviosFalhos({ itens }: { itens: EnvioFalho[] }) {
  if (itens.length === 0) return null;
  return (
    <Secao
      id="fisio-envios-falhos"
      titulo={<>WhatsApp que não chegou hoje · <span className="font-mono tabular-nums">{itens.length}</span></>}
      acao={<span className="text-xs text-muted-foreground">Mande à mão pelo seu WhatsApp: o texto já vai preenchido.</span>}
      className="border-warning/40"
    >
      <ul className="m-0 list-none p-0" data-contract="fisio-painel-envios-falhos">
        {itens.map((i) => (
          <li key={`${i.tipo}-${i.patient_id}`} className="flex flex-wrap items-center gap-2 border-b border-border/60 px-4 py-3 last:border-b-0">
            <Link href={`/fisio/pacientes/${i.patient_id}`} className="min-w-0 flex-1 text-sm font-medium hover:underline">
              {i.nome ?? 'Contato sem nome'}
            </Link>
            <Badge variant="outline">{i.tipo === 'lembrete' ? 'Lembrete' : 'Programa'}</Badge>
            <span className="text-xs text-muted-foreground" title={i.detalhe ?? undefined}>{ROTULO_MOTIVO_ENVIO[i.motivo]}</span>
            {i.sem_link !== null ? (
              <span className="text-xs text-muted-foreground">{ROTULO_SEM_LINK[i.sem_link]}</span>
            ) : (
              i.wa_me.map((href, n) => (
                <Button key={href} asChild size="sm" variant="outline">
                  <a href={href} target="_blank" rel="noopener noreferrer">
                    {i.wa_me.length > 1 ? (n === 0 ? 'Enviar link' : 'Enviar código') : 'Enviar pelo WhatsApp'}
                  </a>
                </Button>
              ))
            )}
          </li>
        ))}
      </ul>
    </Secao>
  );
}

function corAdesao(v: number): string {
  return v >= 70 ? 'bg-success' : v >= 40 ? 'bg-warning' : 'bg-destructive';
}

/** Série de dor das últimas 4 semanas (protótipo "Dor · 4 sem"); escala fixa 0–10, último ponto marcado. */
function SerieDor({ pontos, limiar }: { pontos: number[]; limiar: number }) {
  if (pontos.length < 2) return null;
  const W = 72;
  const H = 18;
  const x = (i: number) => (i / (pontos.length - 1)) * (W - 4) + 2;
  const y = (v: number) => H - 2 - (Math.min(10, Math.max(0, v)) / 10) * (H - 4);
  const d = pontos.map((v, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)},${y(v).toFixed(1)}`).join(' ');
  const ultimo = pontos[pontos.length - 1]!;
  return (
    <svg aria-hidden="true" width={W} height={H} viewBox={`0 0 ${W} ${H}`} className="shrink-0 overflow-visible">
      <path d={d} fill="none" strokeWidth={1.25} className="stroke-muted-foreground/70" />
      <circle cx={x(pontos.length - 1)} cy={y(ultimo)} r={2.25} className={ultimo >= limiar ? 'fill-destructive' : 'fill-primary'} />
    </svg>
  );
}

const ROTULO_PACOTE = { esgotado: 'Pacote esgotado', vencido: 'Pacote vencido' } as const;

function Financeiro({ pacote }: { pacote: LinhaPaciente['pacote'] }) {
  if (!pacote) return <Badge variant="neutral">Avulso</Badge>;
  if (pacote.situacao !== 'ativo') return <Badge variant="danger">{ROTULO_PACOTE[pacote.situacao]}</Badge>;
  return (
    <Badge variant={pacote.restantes <= 2 ? 'warning' : 'info'} className="font-mono tabular-nums">
      Pacote {pacote.usadas}/{pacote.total}
    </Badge>
  );
}

const DIA_SEMANA = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
function proximaCurta(iso: string): string {
  const d = relogioDaEmpresa(iso);
  const hoje = new Date();
  const amanha = new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate() + 1);
  const mesmoDia = (a: Date, b: Date) => a.toDateString() === b.toDateString();
  const dia = mesmoDia(d, hoje) ? 'hoje' : mesmoDia(d, amanha) ? 'amanhã'
    : (d.getTime() - hoje.getTime()) < 6 * 864e5 ? DIA_SEMANA[d.getDay()] : d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
  return `${dia} ${horaCurta(iso)}`;
}

type Filtro = 'todos' | 'risco' | 'alta';

/** Filtros do protótipo (UC-FPN-12): Todos · Em risco · Alta próxima, com a contagem de cada. */
function FiltrosTabela({ pacientes, filtro, onFiltro }: { pacientes: LinhaPaciente[]; filtro: Filtro; onFiltro: (f: Filtro) => void }) {
  const opcoes: Array<{ id: Filtro; rotulo: string; n: number; dica: string }> = [
    { id: 'todos', rotulo: 'Todos', n: pacientes.length, dica: 'Todos os pacientes ativos' },
    { id: 'risco', rotulo: 'Em risco', n: pacientes.filter((p) => p.em_risco).length, dica: 'Quem está na fila de atenção' },
    { id: 'alta', rotulo: 'Alta próxima', n: pacientes.filter((p) => p.alta_proxima).length, dica: 'Pacote ativo com até 2 sessões restantes' },
  ];
  return (
    <div role="group" aria-label="Filtrar pacientes" className="flex flex-wrap gap-1.5" data-contract="fisio-painel-filtros">
      {opcoes.map((o) => (
        <Button
          key={o.id}
          type="button"
          size="sm"
          variant="outline"
          title={o.dica}
          aria-pressed={filtro === o.id}
          onClick={() => onFiltro(o.id)}
          className="h-7 rounded-full px-3 aria-pressed:border-primary aria-pressed:bg-primary/10 aria-pressed:text-primary"
        >
          {o.rotulo} · <span className="font-mono tabular-nums">{o.n}</span>
        </Button>
      ))}
    </div>
  );
}

function Constancia({ p }: { p: LinhaPaciente }) {
  return (
    <span className="block text-xs tabular-nums text-muted-foreground">
      {p.programa_ativo ? `meta ${p.sessions_per_week}×/sem` : 'sem programa ativo'}
      {' · '}nível {p.nivel} · sequência {p.sequencia} {p.sequencia === 1 ? 'dia' : 'dias'}
      {p.em_pausa && ' (em pausa)'}
    </span>
  );
}

function Questionario({ q }: { q: LinhaPaciente['questionario'] }) {
  if (!q) return <span className="text-muted-foreground">—</span>;
  return (
    <span title={`Respondido em ${dataCurta(q.respondido_em)}`}>
      {q.instrumento} {q.escore}
      {q.variacao !== null && q.variacao !== 0 && (
        <span className="ml-1 text-muted-foreground">{sinal(q.variacao, Number.isInteger(q.variacao) ? 0 : 1)}</span>
      )}
    </span>
  );
}

function Dado({ rotulo, children }: { rotulo: string; children: ReactNode }) {
  return <div className="min-w-0"><dt className="text-xs text-muted-foreground">{rotulo}</dt><dd className="font-mono tabular-nums">{children}</dd></div>;
}

function Tabela({ pacientes, filtro, regras }: { pacientes: LinhaPaciente[]; filtro: Filtro; regras: Regras }) {
  if (pacientes.length === 0) {
    return (
      <EmptyState
        icon="users"
        title="Nenhum paciente ativo"
        description="Cadastre um paciente a partir de um contato para ele aparecer aqui."
        action={<Button asChild variant="outline"><Link href="/fisio/pacientes?novo=1">Novo paciente</Link></Button>}
        className="py-8"
      />
    );
  }
  const visiveis = pacientes.filter((p) => filtro === 'todos' || (filtro === 'risco' ? p.em_risco : p.alta_proxima));
  if (visiveis.length === 0) {
    return (
      <p className="px-4 py-8 text-center text-sm text-muted-foreground">
        {filtro === 'risco' ? 'Ninguém em risco agora.' : 'Nenhum pacote perto do fim.'}
      </p>
    );
  }
  return (
    <>
    {/* Abaixo de md a tabela de 860px vira um cartão por paciente, com os mesmos dados. */}
    <ul className="m-0 list-none p-0 md:hidden" data-contract="fisio-painel-cartoes">
      {visiveis.map((p) => (
        <li key={p.id} className="flex flex-col gap-2 border-b border-border/60 px-4 py-3 text-sm last:border-b-0">
          <div>
            <Link href={`/fisio/pacientes/${p.id}`} className="font-medium hover:underline">{p.nome ?? 'Contato sem nome'}</Link>
            <Constancia p={p} />
          </div>
          <dl className="grid grid-cols-2 gap-x-4 gap-y-2">
            <Dado rotulo="Adesão 7d">{p.adesao_7d === null ? '—' : `${p.adesao_7d}%`}</Dado>
            <Dado rotulo="Última dor">{p.ultima_dor ?? '—'}</Dado>
            <Dado rotulo="Questionário"><Questionario q={p.questionario} /></Dado>
            <Dado rotulo="Próxima">{p.proxima ? proximaCurta(p.proxima) : '—'}</Dado>
            <Dado rotulo="Financeiro"><Financeiro pacote={p.pacote} /></Dado>
          </dl>
        </li>
      ))}
    </ul>
    <div className="hidden overflow-x-auto md:block">
      <table className="w-full min-w-[860px] border-collapse text-sm" data-contract="fisio-painel-tabela">
        <thead>
          <tr className="bg-muted/50 text-left text-[11px] uppercase tracking-wider text-muted-foreground">
            <th scope="col" className="h-8 px-4 font-semibold">Paciente</th>
            <th scope="col" className="px-3 font-semibold">Adesão 7d</th>
            <th scope="col" className="px-3 font-semibold">Dor · 4 sem</th>
            <th scope="col" className="px-3 font-semibold">Questionário</th>
            <th scope="col" className="px-3 font-semibold">Financeiro</th>
            <th scope="col" className="px-4 font-semibold">Próxima</th>
          </tr>
        </thead>
        <tbody>
          {visiveis.map((p) => (
            <tr key={p.id} className="h-12 border-t border-border/60 hover:bg-muted/30">
              <td className="px-4 py-1.5">
                <Link href={`/fisio/pacientes/${p.id}`} className="font-medium hover:underline">{p.nome ?? 'Contato sem nome'}</Link>
                <Constancia p={p} />
              </td>
              <td className="px-3">
                {p.adesao_7d === null ? (
                  <span className="font-mono text-muted-foreground">—</span>
                ) : (
                  <span className="flex items-center gap-2">
                    <span aria-hidden="true" className="h-1.5 w-[72px] overflow-hidden rounded-full bg-muted">
                      <span className={`block h-full rounded-full ${corAdesao(p.adesao_7d)}`} style={{ width: `${Math.min(100, Math.max(0, p.adesao_7d))}%` }} />
                    </span>
                    <span className="font-mono tabular-nums">{p.adesao_7d}%</span>
                  </span>
                )}
              </td>
              <td className="px-3">
                <span className="flex items-center gap-2" title={`Último registro ${dataCurta(p.ultimo_registro)}`}>
                  <SerieDor pontos={p.dor_4sem ?? []} limiar={regras.limiar_dor_padrao} />
                  <span className="font-mono tabular-nums">{p.ultima_dor ?? '—'}</span>
                </span>
              </td>
              <td className="px-3 font-mono tabular-nums">
                <Questionario q={p.questionario} />
              </td>
              <td className="px-3"><Financeiro pacote={p.pacote} /></td>
              <td className="px-4 font-mono tabular-nums">
                {p.proxima ? proximaCurta(p.proxima) : <span className="text-muted-foreground">—</span>}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
    </>
  );
}

/**
 * US-FISIO-071 · "Prescrever" direto do Painel (protótipo Main.dc.html, botão primário do cabeçalho).
 * Escolhe o paciente e abre a aba Programa da ficha, onde o editor de programa já vive. Atalho: P.
 */
function SeletorPrescrever({ aberto, onAberto, pacientes }: { aberto: boolean; onAberto: (v: boolean) => void; pacientes?: LinhaPaciente[] }) {
  return (
    <CommandDialog open={aberto} onOpenChange={onAberto} title="Prescrever para quem?" description="Escolha o paciente para abrir o programa dele.">
      <CommandInput placeholder="Buscar paciente…" />
      <CommandList data-contract="fisio-painel-prescrever">
        <CommandEmpty>
          {pacientes === undefined ? 'Carregando pacientes…' : 'Nenhum paciente ativo com esse nome.'}
        </CommandEmpty>
        {(pacientes ?? []).map((p) => (
          <CommandItem
            key={p.id}
            value={`${p.nome ?? 'Contato sem nome'} ${p.id}`}
            onSelect={() => { onAberto(false); router.visit(`/fisio/pacientes/${p.id}/programa`); }}
          >
            <span className="grid h-6 w-6 place-items-center rounded-full bg-muted text-[10px] font-semibold text-muted-foreground">{iniciais(p.nome)}</span>
            <span className="flex-1 truncate">{p.nome ?? 'Contato sem nome'}</span>
            <span className="text-xs text-muted-foreground">{p.programa_ativo ? 'programa ativo' : 'sem programa'}</span>
          </CommandItem>
        ))}
      </CommandList>
    </CommandDialog>
  );
}

const hojePorExtenso = () => {
  const s = new Date().toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
  return s.charAt(0).toUpperCase() + s.slice(1);
};

export default function FisioPainel({ regras, kpis, atencao, pacientes, envios_falhos, agenda_hoje }: Props) {
  const [prescrevendo, setPrescrevendo] = useState(false);
  const [filtro, setFiltro] = useState<Filtro>('todos');
  const semRegistro = kpis !== undefined && kpis.checkins_7d === 0 && (pacientes?.length ?? 0) > 0;
  const precisam = atencao?.filter((i) => i.clinico.length > 0 || i.abandono.length > 0).length;

  // Atalho P abre o "Prescrever" (fora de campos de texto).
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const alvo = e.target as HTMLElement | null;
      if (e.key.toLowerCase() !== 'p' || e.metaKey || e.ctrlKey || e.altKey) return;
      if (alvo && (alvo.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(alvo.tagName))) return;
      e.preventDefault();
      setPrescrevendo(true);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  const subtitulo = precisam === undefined
    ? hojePorExtenso()
    : `${hojePorExtenso()} · ${precisam === 0 ? 'ninguém precisa de você agora' : `${precisam} ${precisam === 1 ? 'paciente precisa' : 'pacientes precisam'} de você hoje`}`;

  return (
    <>
      <FisioAreaHeader active="painel"
        title="Painel da fisioterapia"
        subtitle={subtitulo}
        actions={
          <>
            <Button variant="outline" asChild><Link href="/fisio/pacientes?novo=1">Novo paciente</Link></Button>
            <Button onClick={() => setPrescrevendo(true)} data-contract="fisio-painel-btn-prescrever" title="Prescrever (P)">
              <Icon name="clipboard-plus" size={16} />
              Prescrever
            </Button>
          </>
        }
      />
      <SeletorPrescrever aberto={prescrevendo} onAberto={setPrescrevendo} pacientes={pacientes} />

      <div data-screen-label="Fisio · Painel" className="mx-auto flex w-full max-w-[1200px] flex-col gap-6 p-6">
        <DeferredComErro data="kpis" titulo="Não foi possível carregar os indicadores." fallback={<Skeleton className="h-[116px] w-full rounded-lg" />}>
          {kpis ? <PainelKpis kpis={kpis} /> : <span />}
        </DeferredComErro>

        {semRegistro && (
          <p className="rounded-lg border border-border bg-muted/40 p-3 text-sm text-muted-foreground" data-contract="fisio-painel-sem-registro">
            Nenhum paciente registrou o dia nos últimos 7 dias. Os números de adesão e dor aparecem quando os check-ins do portal chegarem.
          </p>
        )}

        <Deferred data="envios_falhos" fallback={null}>
          <EnviosFalhos itens={envios_falhos ?? []} />
        </Deferred>

        <div className="flex flex-wrap items-start gap-6">
          <DeferredComErro data="atencao" titulo="Não foi possível carregar a fila de atenção." className="w-auto flex-[1.5_1_440px]" fallback={<Skeleton className="h-56 min-w-0 flex-[1.5_1_440px] rounded-lg" />}>
            <FilaDeAtencao itens={atencao ?? []} regras={regras} />
          </DeferredComErro>
          <DeferredComErro data="agenda_hoje" titulo="Não foi possível carregar a agenda de hoje." className="w-auto flex-[1_1_300px]" fallback={<Skeleton className="h-56 min-w-0 flex-[1_1_300px] rounded-lg" />}>
            <AgendaDeHoje itens={agenda_hoje ?? []} />
          </DeferredComErro>
        </div>

        <Secao
          id="fisio-pacientes-ativos"
          titulo="Pacientes ativos"
          acao={pacientes && pacientes.length > 0
            ? <FiltrosTabela pacientes={pacientes} filtro={filtro} onFiltro={setFiltro} />
            : <Link href="/fisio/pacientes" className="text-xs font-medium text-primary hover:underline">Ver todos</Link>}
        >
          <DeferredComErro data="pacientes" titulo="Não foi possível carregar os pacientes." fallback={<Skeleton className="m-4 h-40" />}>
            <Tabela pacientes={pacientes ?? []} filtro={filtro} regras={regras} />
          </DeferredComErro>
        </Secao>
      </div>
    </>
  );
}

FisioPainel.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
