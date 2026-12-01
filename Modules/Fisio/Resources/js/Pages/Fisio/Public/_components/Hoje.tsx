// Tela "Hoje" do portal do paciente (US-FISIO-007b · UC-FPP-17, UC-FPP-18, UC-FPP-24, UC-FPP-25;
// forma do protótipo PacienteHoje.dc.html na US-FISIO-074): selo do nível com a sequência, barra do
// XP, o próximo exercício em destaque (dose, recado da fisio, como fazer), a lista do dia e o atalho
// "hoje estou em crise" quando a fisio escreveu a versão de crise. O paciente marca as vezes aqui;
// o "Como foi hoje" leva isso. Nada de ranking; nada calculado como conduta (ADR 0437 §5).
import { Check, ChevronDown, Flame, HeartHandshake, Minus, Plus, ShieldCheck } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/utils';
import { diasDaSemanaAtual, dose, hojePorExtenso, progressoNivel, type ItemHoje, type Jogo, type Ritmo } from './portal';

const LETRA = ['S', 'T', 'Q', 'Q', 'S', 'S', 'D'];

/** A semana corrente, segunda a domingo (protótipo): dia cumprido, hoje e o que vem. Só constância. */
function SemanaDoPaciente({ semana }: { semana: Ritmo['semana'] }) {
  const feitos = semana.filter((e) => e === 'feito').length;
  const numeros = diasDaSemanaAtual();
  return (
    <ol className="grid grid-cols-7 gap-1.5" aria-label={`Esta semana: ${feitos} ${feitos === 1 ? 'dia cumprido' : 'dias cumpridos'}`} data-contract="fisio-portal-semana">
      {semana.map((estado, i) => (
        <li key={i} className="flex flex-col items-center gap-1 text-xs text-muted-foreground">
          <span className={cn('grid size-9 place-items-center rounded-full font-mono text-[13px] tabular-nums',
            estado === 'feito' && 'bg-primary text-primary-foreground',
            estado === 'hoje' && 'border-2 border-foreground bg-card text-foreground',
            (estado === 'vazio' || estado === 'futuro') && 'border border-border bg-card text-foreground')}>
            {numeros[i]}
          </span>
          <span aria-hidden="true">{LETRA[i]}</span>
          <span className="sr-only">{estado === 'feito' ? 'cumprido' : estado === 'hoje' ? 'hoje' : estado === 'futuro' ? 'a vir' : 'sem registro'}</span>
        </li>
      ))}
    </ol>
  );
}

/** Hexágono do nível (forma do protótipo): só tokens, o número em mono. */
export function Hexagono({ nivel, className, numero = 'text-sm' }: { nivel: number; className?: string; numero?: string }) {
  return (
    <span className={cn('relative inline-grid shrink-0 place-items-center', className)} aria-hidden="true">
      <svg viewBox="0 0 168 184" className="absolute inset-0 size-full">
        <path d="M84 6l70 38v86l-70 46-70-46V44z" className="fill-primary stroke-primary/50" strokeWidth="10" />
      </svg>
      <span className={cn('relative font-mono font-semibold tabular-nums text-primary-foreground', numero)}>{nivel}</span>
    </span>
  );
}

/** Cabeçalho escuro da Jornada: nível, XP para o próximo, sequência, dias e medalhas. */
export function CartaoJogo({ jogo, medalhas }: { jogo: Jogo; medalhas?: number }) {
  const pct = progressoNivel(jogo);
  const total = jogo.xp_para_proximo === null ? null : jogo.xp_no_nivel + jogo.xp_para_proximo;
  const stats: Array<{ valor: number; rotulo: string; icone?: ReactNode }> = [
    { valor: jogo.sequencia, rotulo: jogo.sequencia === 1 ? 'dia seguido' : 'dias seguidos', icone: <Flame className="size-4 text-warning" aria-hidden="true" /> },
    { valor: jogo.dias_cumpridos, rotulo: jogo.dias_cumpridos === 1 ? 'dia cumprido' : 'dias cumpridos' },
  ];
  if (medalhas !== undefined) stats.push({ valor: medalhas, rotulo: medalhas === 1 ? 'medalha' : 'medalhas' });
  return (
    <section aria-label="Seu nível" data-contract="fisio-portal-jogo"
      className="-mx-4 flex flex-col gap-4 bg-foreground px-5 pt-6 pb-5 text-background">
      <div className="flex items-center gap-4">
        <Hexagono nivel={jogo.nivel} className="h-[70px] w-16" numero="text-2xl" />
        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
          <span className="text-xs font-semibold uppercase tracking-wider text-background/75">Nível {jogo.nivel}</span>
          <span className="text-xl font-semibold leading-tight">
            {jogo.em_pausa ? 'Sequência protegida' : jogo.xp_para_proximo === null ? 'Nível máximo' : `Rumo ao nível ${jogo.nivel + 1}`}
          </span>
          <span className="font-mono text-xs tabular-nums text-background/75">
            {total === null ? `${jogo.xp.toLocaleString('pt-BR')} XP no total` : `${jogo.xp_no_nivel.toLocaleString('pt-BR')} / ${total.toLocaleString('pt-BR')} XP para o nível ${jogo.nivel + 1}`}
          </span>
        </div>
      </div>
      <div className="h-2 overflow-hidden rounded-full bg-background/20" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label="Progresso do nível">
        <div className="h-2 rounded-full bg-primary" style={{ width: `${pct}%` }} />
      </div>
      <div className={cn('grid gap-2', stats.length === 3 ? 'grid-cols-3' : 'grid-cols-2')}>
        {stats.map((s) => (
          <div key={s.rotulo} className="flex flex-col items-center rounded-lg bg-background/10 px-1 py-2">
            <span className="inline-flex items-center gap-1 font-mono text-lg font-semibold tabular-nums">{s.icone}{s.valor}</span>
            <span className="text-xs text-background/75">{s.rotulo}</span>
          </div>
        ))}
      </div>
      {(jogo.em_pausa || jogo.sequencia === 0) && (
        <p className="text-sm text-background/80">
          {jogo.em_pausa
            ? 'Sua sequência está protegida. Descanse e siga o que a sua fisio orientou.'
            : jogo.dias_cumpridos > 0
              ? 'Recomece hoje: o próximo registro reabre a sequência.'
              : 'Seu primeiro registro começa a sua sequência.'}
        </p>
      )}
    </section>
  );
}

/** Selo do cabeçalho do Hoje: nível + sequência; leva à Jornada. */
function SeloNivel({ jogo, onClick }: { jogo: Jogo; onClick?: () => void }) {
  return (
    <button type="button" onClick={onClick} data-contract="fisio-portal-selo-nivel"
      aria-label={`Nível ${jogo.nivel}, ${jogo.sequencia} ${jogo.sequencia === 1 ? 'dia seguido' : 'dias seguidos'}. Abrir sua jornada`}
      className="flex min-h-11 shrink-0 items-center gap-2 rounded-lg bg-foreground py-1.5 pr-3 pl-1.5 text-background outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
      <Hexagono nivel={jogo.nivel} className="h-[33px] w-[30px]" numero="text-[13px]" />
      <span className="inline-flex items-center gap-1 font-mono text-[15px] font-semibold tabular-nums">
        <Flame className="size-3.5 text-warning" aria-hidden="true" />{jogo.sequencia}
      </span>
    </button>
  );
}

function ComoFazer({ item, escuro }: { item: ItemHoje; escuro?: boolean }) {
  const [aberto, setAberto] = useState(false);
  if (item.passos.length === 0 && item.cuidados.length === 0) return null;
  return (
    <div className="flex flex-col gap-2">
      <button type="button" aria-expanded={aberto} onClick={() => setAberto(!aberto)}
        className={cn('flex min-h-11 items-center gap-1 self-start rounded-md text-sm font-semibold outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50', escuro ? 'text-background' : 'text-primary')}>
        Como fazer <ChevronDown className={cn('size-4 transition-transform', aberto && 'rotate-180')} aria-hidden="true" />
      </button>
      {aberto && (
        <div className="flex flex-col gap-2 text-sm">
          {item.passos.length > 0 && <ol className="list-decimal space-y-1 pl-5">{item.passos.map((p, i) => <li key={i}>{p}</li>)}</ol>}
          {item.cuidados.length > 0 && (
            <ul className={cn('space-y-1 rounded-lg border p-2', escuro ? 'border-background/25' : 'border-border')}>
              {item.cuidados.map((c, i) => (
                <li key={i} className="flex gap-2"><ShieldCheck className={cn('mt-0.5 size-4 shrink-0', escuro ? 'text-background' : 'text-primary')} aria-hidden="true" />{c}</li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}

/** O próximo exercício em destaque (cartão escuro do protótipo). */
function CartaoProximo({ item, posicao, total, vezes, onChange }: { item: ItemHoje; posicao: number; total: number; vezes: number; onChange: (n: number) => void }) {
  const max = item.times_per_day;
  return (
    <section aria-labelledby="fisio-proximo" data-contract="fisio-portal-proximo" className="flex flex-col gap-3 rounded-lg bg-foreground p-4 text-background">
      <span id="fisio-proximo" className="text-xs font-semibold uppercase tracking-wider text-background/75">
        Próximo · <span className="font-mono tabular-nums">{posicao} de {total}</span>
      </span>
      <div className="flex flex-col gap-0.5">
        <span className="text-2xl leading-tight">{item.nome}</span>
        <span className="font-mono text-base tabular-nums text-background/85">
          {[dose(item), max > 1 ? `${max}x ao dia` : null].filter(Boolean).join(' · ') || 'Como a sua fisio orientou'}
        </span>
      </div>
      {item.notes && <p className="rounded-lg bg-background/10 px-3 py-2 text-sm">Da sua fisio: “{item.notes}”</p>}
      <ComoFazer item={item} escuro />
      {max <= 1 ? (
        <Button type="button" size="lg" className="h-13 rounded-lg text-base" onClick={() => onChange(1)}>
          <Check aria-hidden="true" />Marcar como feito
        </Button>
      ) : (
        <Button type="button" size="lg" className="h-13 rounded-lg text-base" onClick={() => onChange(vezes + 1)}>
          <Check aria-hidden="true" />Fiz mais uma vez <span className="font-mono tabular-nums">· {vezes}/{max}</span>
        </Button>
      )}
    </section>
  );
}

/** Uma linha da lista do dia: o círculo marca, o nome abre o como fazer. */
function LinhaExercicio({ item, vezes, atual, onChange }: { item: ItemHoje; vezes: number; atual: boolean; onChange: (n: number) => void }) {
  const max = item.times_per_day;
  const feito = vezes >= max;
  const [aberto, setAberto] = useState(false);
  const detalhes = item.passos.length > 0 || item.cuidados.length > 0 || !!item.notes;
  return (
    <li className="flex flex-col rounded-lg border border-border bg-card">
      <div className="flex min-h-14 items-center gap-2 pr-3 pl-1.5">
        {max <= 1 ? (
          <button type="button" aria-pressed={feito} aria-label={`${feito ? 'Desmarcar' : 'Marcar'} ${item.nome ?? 'exercício'}`} onClick={() => onChange(feito ? 0 : 1)}
            className="grid size-11 shrink-0 place-items-center rounded-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
            <span className={cn('grid size-7 place-items-center rounded-full border-2', feito ? 'border-success bg-success text-success-foreground' : atual ? 'border-primary' : 'border-border')}>
              {feito && <Check className="size-4" strokeWidth={3} aria-hidden="true" />}
            </span>
          </button>
        ) : (
          <span className="grid size-11 shrink-0 place-items-center" aria-hidden="true">
            <span className={cn('grid size-7 place-items-center rounded-full border-2', feito ? 'border-success bg-success text-success-foreground' : atual ? 'border-primary' : 'border-border')}>
              {feito && <Check className="size-4" strokeWidth={3} />}
            </span>
          </span>
        )}
        <button type="button" disabled={!detalhes} aria-expanded={detalhes ? aberto : undefined} onClick={() => setAberto(!aberto)}
          className="flex min-h-11 min-w-0 flex-1 items-center gap-1 rounded-md text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-default">
          <span className={cn('font-semibold leading-snug', feito && 'text-muted-foreground')}>{item.nome}</span>
          {detalhes && <ChevronDown className={cn('size-4 shrink-0 text-muted-foreground transition-transform', aberto && 'rotate-180')} aria-hidden="true" />}
        </button>
        {max > 1 ? (
          <div className="flex items-center gap-0.5" role="group" aria-label={`Vezes feitas de ${item.nome ?? 'exercício'}`}>
            <Button type="button" variant="ghost" size="icon" className="size-11 rounded-lg" aria-label="Uma vez a menos" disabled={vezes <= 0} onClick={() => onChange(vezes - 1)}>
              <Minus aria-hidden="true" />
            </Button>
            <span className="w-10 text-center font-mono text-sm tabular-nums" aria-live="polite">{vezes}/{max}</span>
            <Button type="button" variant="ghost" size="icon" className="size-11 rounded-lg" aria-label="Uma vez a mais" disabled={vezes >= max} onClick={() => onChange(vezes + 1)}>
              <Plus aria-hidden="true" />
            </Button>
          </div>
        ) : (
          <span className="max-w-[45%] shrink-0 text-right font-mono text-[13px] leading-tight tabular-nums text-muted-foreground">{dose(item)}</span>
        )}
      </div>
      {aberto && (
        <div className="flex flex-col gap-2 border-t border-border px-3 py-3 text-sm">
          {max > 1 && dose(item) && <span className="font-mono tabular-nums text-muted-foreground">{dose(item)} · {max}x ao dia</span>}
          {item.notes && <p className="rounded-lg bg-muted px-3 py-2">Da sua fisio: “{item.notes}”</p>}
          {item.passos.length > 0 && <ol className="list-decimal space-y-1 pl-5">{item.passos.map((p, i) => <li key={i}>{p}</li>)}</ol>}
          {item.cuidados.length > 0 && (
            <ul className="space-y-1 rounded-lg border border-border p-2">
              {item.cuidados.map((c, i) => <li key={i} className="flex gap-2"><ShieldCheck className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />{c}</li>)}
            </ul>
          )}
        </div>
      )}
    </li>
  );
}

interface HojeProps {
  itens: ItemHoje[];
  jogo: Jogo;
  vezes: Record<number, number>;
  onVezes: (id: number, n: number) => void;
  registradoHoje: boolean;
  temCrise: boolean;
  onCheckin: () => void;
  onCrise: () => void;
  /** Selo do nível leva à Jornada (barra inferior). */
  onJornada?: () => void;
  /** Cartões que a clínica pediu (pré-anamnese, questionário, estudo), logo abaixo do cabeçalho. */
  avisos?: ReactNode;
  /** Semana corrente dia a dia (US-FISIO-074). Ausente no dia de pausa. */
  ritmo?: Ritmo | null;
}

export function TelaHoje({ itens, jogo, vezes, onVezes, registradoHoje, temCrise, onCheckin, onCrise, onJornada, avisos, ritmo }: HojeProps) {
  const feitos = itens.filter((i) => (vezes[i.id] ?? 0) >= i.times_per_day).length;
  const pct = itens.length === 0 ? 0 : Math.round((feitos / itens.length) * 100);
  const idxProximo = itens.findIndex((i) => (vezes[i.id] ?? 0) < i.times_per_day);
  const proximo = idxProximo >= 0 ? itens[idxProximo] : null;
  const xp = progressoNivel(jogo);

  return (
    <div className="flex flex-1 flex-col gap-4" data-contract="fisio-portal-hoje">
      <header className="flex items-start justify-between gap-3">
        <div className="flex flex-col gap-0.5">
          <span className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{hojePorExtenso()}</span>
          <h1 className="text-[34px] font-semibold leading-tight">Hoje</h1>
        </div>
        <SeloNivel jogo={jogo} onClick={onJornada} />
      </header>

      <div className="flex items-center gap-2.5">
        <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={xp} aria-label="Progresso do nível">
          <div className="h-2 rounded-full bg-primary" style={{ width: `${xp}%` }} />
        </div>
        <span className="font-mono text-xs tabular-nums text-muted-foreground">
          {jogo.em_pausa ? 'sequência protegida' : jogo.xp_para_proximo === null ? 'nível máximo' : `faltam ${jogo.xp_para_proximo} XP`}
        </span>
      </div>

      {ritmo && <SemanaDoPaciente semana={ritmo.semana} />}

      {avisos}

      {itens.length === 0 ? (
        <div className="flex flex-col gap-1 rounded-lg border border-dashed border-border p-4" data-contract="fisio-portal-hoje-vazio">
          <span className="font-semibold">Seu programa ainda não começou</span>
          <span className="text-sm text-muted-foreground">Sua fisioterapeuta ainda não montou o programa. Assim que ela montar, ele aparece aqui.</span>
        </div>
      ) : (
        <>
          {proximo ? (
            <CartaoProximo key={proximo.id} item={proximo} posicao={idxProximo + 1} total={itens.length}
              vezes={vezes[proximo.id] ?? 0} onChange={(n) => onVezes(proximo.id, n)} />
          ) : (
            <div className="flex items-center gap-3 rounded-lg bg-success-soft p-4 text-success-fg" role="status">
              <Check className="size-6 shrink-0" aria-hidden="true" />
              <span className="font-semibold">Você fez os {itens.length} exercícios de hoje. Conte como foi para a sua fisio.</span>
            </div>
          )}

          <section aria-label="Programa de hoje" className="flex flex-col gap-2">
            <div className="flex items-center justify-between text-sm">
              <span className="font-semibold">Hoje · <span className="font-mono tabular-nums">{feitos} de {itens.length}</span> feitos</span>
              {registradoHoje && <Badge variant="secondary">Dia registrado</Badge>}
            </div>
            <div className="h-1.5 overflow-hidden rounded-full bg-muted"><div className="h-1.5 rounded-full bg-success" style={{ width: `${pct}%` }} /></div>
            <ol className="flex flex-col gap-2">
              {itens.map((i) => <LinhaExercicio key={i.id} item={i} vezes={vezes[i.id] ?? 0} atual={proximo?.id === i.id} onChange={(n) => onVezes(i.id, n)} />)}
            </ol>
          </section>
        </>
      )}

      <div className="mt-auto flex flex-col gap-1 pt-2">
        <Button type="button" size="lg" className="h-14 rounded-lg text-base" onClick={onCheckin} data-contract="fisio-portal-abrir-checkin">
          {registradoHoje ? 'Corrigir como foi hoje' : 'Como foi hoje?'}
        </Button>
        {temCrise && (
          <Button type="button" variant="link" className="h-11 text-sm" onClick={onCrise} data-contract="fisio-portal-abrir-crise">
            <HeartHandshake aria-hidden="true" />Hoje estou em crise
          </Button>
        )}
      </div>
    </div>
  );
}

export function TelaCrise({ itens, sequencia, onVoltar, onComecar }: { itens: string[]; sequencia: number; onVoltar: () => void; onComecar: () => void }) {
  return (
    <div className="-mx-4 -mt-6 -mb-4 flex flex-1 flex-col gap-4 bg-primary/5 px-4 pt-6 pb-4" data-contract="fisio-portal-crise">
      <button type="button" className="flex min-h-11 items-center self-start rounded-md text-sm font-semibold text-primary outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50" onClick={onVoltar}>← Voltar para hoje</button>
      <h1 className="text-[28px] font-semibold leading-tight">Dia de crise, tudo bem.</h1>
      <p className="text-muted-foreground">Hoje vale fazer a versão curta que a sua fisio deixou para você.</p>
      <section aria-label="Versão curta" className="flex flex-col gap-2">
        <ol className="flex flex-col gap-2">
          {itens.map((t, i) => (
            <li key={i} className="flex min-h-14 items-center gap-3 rounded-lg border border-border bg-card px-3.5 py-3">
              <span className="grid size-7 shrink-0 place-items-center rounded-full bg-primary/10 font-mono text-[13px] tabular-nums text-primary">{i + 1}</span>
              <span className="font-medium">{t}</span>
            </li>
          ))}
        </ol>
      </section>
      <div className="flex items-center gap-2.5 rounded-lg bg-success-soft px-3.5 py-3 text-success-fg">
        <ShieldCheck className="size-5 shrink-0" aria-hidden="true" />
        <span className="text-[15px]">
          Conta como dia cumprido.{sequencia > 0 && <> Sua sequência de <b className="font-semibold tabular-nums">{sequencia} {sequencia === 1 ? 'dia' : 'dias'}</b> fica protegida.</>}
        </span>
      </div>
      <Button type="button" size="lg" className="mt-auto h-14 rounded-lg text-base" onClick={onComecar}>Fiz a versão curta · registrar</Button>
    </div>
  );
}
