// Aba Evolução da ficha (US-FISIO-010; forma premium US-FISIO-073, protótipo `Evolucao.dc.html`):
// dor, último questionário, adesão e dias com exercício, o gráfico de dor e a grade "Sessões em casa".
// VISÃO DO PROFISSIONAL apenas — o gráfico de dor não vai ao portal do paciente (ADR 0437 §5,
// P11 da Anvisa). Só mostra o que o paciente registrou; não interpreta nem sugere conduta: as
// diferenças saem em chip neutro, sem verde/vermelho de juízo sobre o escore.
// O bloco "Medido pela câmera" do protótipo fica de fora: o Fisio não registra séries da câmera.
import { Chart } from '@/Components/shared/Chart';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { cn } from '@/Lib/utils';
import type { ColunaFicha } from './ColunaPaciente';
import { comSinal } from './coluna';

export interface PontoEvolucao {
  date: string;
  pain: number | null;
  feitos: number;
  red_flags: string[];
}
export interface Evolucao {
  dias: number;
  /** Último dia da janela, no fuso da clínica (servidor). */
  ate?: string;
  adesao_7d: number | null;
  sessions_per_week: number;
  /** Exercícios do programa ativo; nulo sem programa. Separa dia completo de parcial. */
  itens_programa?: number | null;
  pontos: PontoEvolucao[];
}

export interface PontoDor { date: string; pain: number }

const dia = (d: string) => `${d.slice(8, 10)}/${d.slice(5, 7)}`;

/** Dias da janela, do mais velho ao `ate` (aritmética de calendário em UTC, sem fuso do navegador). */
function diasDaJanela(ate: string, n: number): string[] {
  const fim = Date.UTC(Number(ate.slice(0, 4)), Number(ate.slice(5, 7)) - 1, Number(ate.slice(8, 10)));
  return Array.from({ length: n }, (_, i) => new Date(fim - (n - 1 - i) * 86_400_000).toISOString().slice(0, 10));
}

// Caixa de número do canvas Prescreve Pro (Evolucao.dc.html): rótulo 12px/600 caixa-alta,
// valor mono tabular, borda e raio rounded-lg (8px no DS) e padding 14.
const CAIXA = 'flex flex-col gap-1 rounded-lg border border-border bg-card p-3.5';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const VALOR = 'font-mono text-2xl font-normal tabular-nums';
const CHIP = 'w-fit rounded-md bg-muted px-1.5 py-0.5 font-mono text-xs tabular-nums text-muted-foreground';
const CARTAO = 'flex flex-col gap-3 rounded-lg border border-border bg-card p-4';

function Numero({ rotulo, valor, chip, contrato }: { rotulo: string; valor: string; chip?: string | null; contrato?: string }) {
  return (
    <div className={CAIXA} data-contract={contrato}>
      <dt className={ROTULO}>{rotulo}</dt>
      <dd className={VALOR}>{valor}</dd>
      {chip ? <dd className={CHIP}>{chip}</dd> : <dd className="h-5" aria-hidden />}
    </div>
  );
}

/** Grade de 30 dias: completo (todos os exercícios), parcial, sem registro. */
function SessoesEmCasa({ evolucao }: { evolucao: Evolucao }) {
  if (!evolucao.ate) return null;
  const porDia = new Map(evolucao.pontos.map((p) => [p.date, p]));
  const itens = evolucao.itens_programa ?? null;
  const dias = diasDaJanela(evolucao.ate, evolucao.dias);
  const estado = (d: string): 'completo' | 'parcial' | 'nada' => {
    const p = porDia.get(d);
    if (!p || p.feitos === 0) return 'nada';
    return itens === null || p.feitos >= itens ? 'completo' : 'parcial';
  };
  const ROTULO_ESTADO = { completo: 'todos os exercícios', parcial: 'parte dos exercícios', nada: 'sem registro' } as const;

  return (
    <section className={CARTAO} data-contract="fisio-evolucao-sessoes">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className={ROTULO}>Sessões em casa · {evolucao.dias} dias</h3>
        <div className="flex items-center gap-3 text-xs text-muted-foreground">
          <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-sm bg-success" aria-hidden />completo</span>
          <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-sm border border-success bg-success-soft" aria-hidden />parcial</span>
        </div>
      </div>
      <ol className="grid grid-cols-[repeat(15,minmax(0,1fr))] gap-1 sm:grid-cols-[repeat(30,minmax(0,1fr))]">
        {dias.map((d) => {
          const e = estado(d);
          const alerta = (porDia.get(d)?.red_flags.length ?? 0) > 0;
          return (
            <li
              key={d}
              title={`${dia(d)} · ${ROTULO_ESTADO[e]}${alerta ? ' · sinal de alerta' : ''}`}
              aria-label={`${dia(d)}: ${ROTULO_ESTADO[e]}${alerta ? ', sinal de alerta' : ''}`}
              className={cn(
                'h-5 rounded-sm',
                e === 'completo' && 'bg-success',
                e === 'parcial' && 'border border-success bg-success-soft',
                e === 'nada' && 'bg-muted',
                alerta && 'ring-2 ring-destructive ring-offset-1 ring-offset-card',
              )}
            />
          );
        })}
      </ol>
      <div className="flex justify-between font-mono text-xs tabular-nums text-muted-foreground">
        <span>{dia(dias[0] ?? evolucao.ate)}</span>
        <span>{dia(evolucao.ate)}</span>
      </div>
    </section>
  );
}

export default function EvolucaoPaciente({ evolucao, serieDor, coluna }: { evolucao: Evolucao; serieDor: PontoDor[]; coluna?: ColunaFicha | null }) {
  const diasFeitos = evolucao.pontos.filter((p) => p.feitos > 0).length;
  const alertas = evolucao.pontos.filter((p) => p.red_flags.length > 0);
  const primeiraDor = serieDor[0];
  const ultimaDor = serieDor[serieDor.length - 1];
  const questionario = coluna?.avaliacao[0] ?? null;

  if (evolucao.pontos.length === 0 && !questionario) {
    return (
      <EmptyState
        icon="line-chart"
        title={`Nenhum registro nos últimos ${evolucao.dias} dias`}
        description="A evolução aparece quando o paciente fizer check-in pelo portal."
      />
    );
  }

  return (
    <div className="flex flex-col gap-4" data-contract="fisio-evolucao">
      <dl className="grid grid-cols-2 gap-3 text-sm xl:grid-cols-4">
        <Numero
          rotulo="Dor em casa"
          valor={ultimaDor ? `${ultimaDor.pain}/10` : '—'}
          chip={primeiraDor && serieDor.length > 1 ? `era ${primeiraDor.pain} em ${dia(primeiraDor.date)}` : null}
          contrato="fisio-evolucao-dor"
        />
        <Numero
          rotulo={questionario ? questionario.rotulo : 'Questionário'}
          valor={questionario ? `${questionario.escore}${questionario.maximo !== null ? `/${questionario.maximo}` : ''}` : '—'}
          chip={questionario ? (questionario.variacao !== null ? `${comSinal(questionario.variacao)} pontos` : `em ${dia(questionario.respondido_em)}`) : null}
          contrato="fisio-evolucao-questionario"
        />
        <Numero
          rotulo="Adesão · 7 dias"
          valor={evolucao.adesao_7d === null ? '—' : `${evolucao.adesao_7d}%`}
          chip={`meta ${evolucao.sessions_per_week}× semana`}
        />
        <Numero
          rotulo={`Dias com exercício · ${evolucao.dias}d`}
          valor={String(diasFeitos)}
          chip={`de ${evolucao.dias} dias`}
        />
      </dl>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <section className={CARTAO}>
          <div className="flex flex-wrap items-baseline gap-x-2">
            <h3 className={ROTULO}>Dor registrada (0 a 10)</h3>
            <span className="text-xs text-muted-foreground">informada pelo paciente no check-in</span>
          </div>
          {serieDor.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhum registro com dor informada.</p>
          ) : (
            <Chart
              type="line"
              color="var(--color-primary)"
              height={140}
              data={serieDor.map((p) => ({ label: dia(p.date), value: p.pain }))}
              formatValue={(v) => `dor ${v}`}
            />
          )}
        </section>
        <section className={CARTAO}>
          <div className="flex flex-wrap items-baseline gap-x-2">
            <h3 className={ROTULO}>Exercícios feitos por dia</h3>
            {evolucao.itens_programa ? <span className="text-xs text-muted-foreground">de {evolucao.itens_programa} no programa</span> : null}
          </div>
          {evolucao.pontos.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhum check-in nos últimos {evolucao.dias} dias.</p>
          ) : (
            <Chart
              type="bar"
              height={140}
              color="var(--color-muted-foreground)"
              data={evolucao.pontos.map((p) => ({ label: dia(p.date), value: p.feitos }))}
              formatValue={(v) => `${v} feito(s)`}
            />
          )}
        </section>
      </div>

      <SessoesEmCasa evolucao={evolucao} />

      {alertas.length > 0 && (
        <div className="flex flex-wrap items-center gap-2 text-sm" data-contract="fisio-evolucao-alertas">
          <span className="text-muted-foreground">Sinal de alerta marcado em:</span>
          {alertas.map((p) => <Badge key={p.date} variant="outline" className="font-mono tabular-nums">{dia(p.date)}</Badge>)}
        </div>
      )}
    </div>
  );
}
