// Gráfico único da evolução dos instrumentos comuns por marco (US-LC-005 · ADR 0461 D2/D8).
// Cada instrumento é desenhado na própria escala reescalada para 0–100%; o valor real vai na
// legenda e no título de cada ponto. Só reescala o número: a leitura é do profissional.
// SVG puro, cores de token (sem lib de gráfico — mesma escolha do shared/Chart).
import { Inline, Stack } from '@/Components/layout';
import { ROTULO_MARCO } from './Instrumentos';

export interface PontoSerie {
  marco: string;
  escore: number;
  percentual: number;
}

export interface SerieInstrumento {
  codigo: string;
  rotulo: string;
  escala: [number, number];
  pontos: PontoSerie[];
}

const CORES = ['var(--accent)', 'var(--info)', 'var(--warning)'];
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

export default function GraficoEvolucao({ marcos, serie }: { marcos: string[]; serie: SerieInstrumento[] }) {
  const comDados = serie.filter((s) => s.pontos.length > 0);
  const x = (marco: string) => (marcos.length <= 1 ? 50 : 6 + (marcos.indexOf(marco) / (marcos.length - 1)) * 88);
  const y = (p: number) => 92 - (p / 100) * 84;
  const descricao = comDados.map((s) => `${s.rotulo}: ${s.pontos.map((p) => `${ROTULO_MARCO[p.marco] ?? p.marco} ${p.escore}`).join(', ')}`).join('; ');

  return (
    <Stack gap={3} className={CARTAO} data-contract="lc-grafico-evolucao" aria-labelledby="lc-grafico-titulo" asChild>
      <section>
        <h2 id="lc-grafico-titulo" className={ROTULO}>Evolução por marco · escore calculado</h2>
        {comDados.length === 0 ? (
          <p className="text-sm text-muted-foreground">O gráfico aparece quando a equipe registrar o primeiro instrumento.</p>
        ) : (
          <>
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" className="h-40 w-full" role="img" aria-label={`Evolução dos instrumentos comuns. ${descricao}`}>
              {[0, 50, 100].map((g) => <line key={g} x1="4" x2="96" y1={y(g)} y2={y(g)} stroke="var(--border)" strokeWidth="0.4" vectorEffect="non-scaling-stroke" />)}
              {comDados.map((s, i) => (
                <g key={s.codigo}>
                  <polyline fill="none" stroke={CORES[i % CORES.length]} strokeWidth="2" vectorEffect="non-scaling-stroke"
                    points={s.pontos.map((p) => `${x(p.marco)},${y(p.percentual)}`).join(' ')} />
                  {s.pontos.map((p) => (
                    <circle key={p.marco} cx={x(p.marco)} cy={y(p.percentual)} r="1.4" fill={CORES[i % CORES.length]}>
                      <title>{`${s.rotulo} · ${ROTULO_MARCO[p.marco] ?? p.marco}: ${p.escore}`}</title>
                    </circle>
                  ))}
                </g>
              ))}
            </svg>
            <Inline gap={4} justify="between" className="text-xs text-muted-foreground">
              {marcos.map((m) => <span key={m}>{ROTULO_MARCO[m] ?? m}</span>)}
            </Inline>
            <Inline gap={4} wrap className="text-xs">
              {comDados.map((s, i) => (
                <Inline key={s.codigo} gap={1} align="center">
                  <span aria-hidden="true" className="inline-block size-2 rounded-full" style={{ background: CORES[i % CORES.length] }} />
                  {s.rotulo} <span className="text-muted-foreground">(escala {s.escala[0]}–{s.escala[1]})</span>
                </Inline>
              ))}
            </Inline>
          </>
        )}
      </section>
    </Stack>
  );
}
