// Kit de avaliação de fibromialgia (US-FISIO-080; ADR 0461) — aba Avaliação da ficha.
// FIQR, TSK, PSFS, END, TC6, sentar e levantar em 30 s e TUG nos marcos T0, T4 e T12 semanas.
// O escore vem do servidor (KitAvaliacao + PontuacaoQuestionario); a tela só desenha o número.
// Sem "melhorou" nem faixa de gravidade (ADR 0437 §5): a leitura clínica é do fisioterapeuta.
import { Chart } from '@/Components/shared/Chart';
import { Badge } from '@/Components/ui/badge';

export type MarcoKit = 't0' | 't4' | 't12';
export interface PontoKit { data: string; escore: number; dias: number }
export interface InstrumentoKit {
  codigo: string;
  nome: string;
  direcao: string | null;
  faixa: [number, number] | null;
  unidade: string | null;
  liberado: boolean;
  marcos: Record<MarcoKit, PontoKit | null>;
}

const MARCOS: [MarcoKit, string][] = [['t0', 'T0'], ['t4', 'T4 sem.'], ['t12', 'T12 sem.']];
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

const num = (v: number, unidade: string | null) => `${v.toLocaleString('pt-BR', { maximumFractionDigits: 2 })}${unidade ? ` ${unidade}` : ''}`;
const data = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit' });

function temMedida(kit: InstrumentoKit[]): boolean {
  return kit.some((i) => MARCOS.some(([m]) => i.marcos[m] !== null));
}

export default function KitFibromialgia({ kit }: { kit: InstrumentoKit[] }) {
  return (
    <section className="flex flex-col gap-3" data-contract="fisio-kit-fibromialgia">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-base font-semibold">Kit de fibromialgia · T0, T4 e T12</h2>
        <p className="text-xs text-muted-foreground">T4 = resposta mais perto de 4 semanas (21 a 35 dias); T12 = de 12 semanas (70 a 98 dias).</p>
      </div>
      {!temMedida(kit) ? (
        <p className="text-sm text-muted-foreground">Nenhuma medida do kit ainda. Registre os questionários e testes abaixo; a primeira resposta de cada um vira o T0.</p>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {kit.map((i) => {
            const pontos = MARCOS.filter(([m]) => i.marcos[m] !== null);
            return (
              <article key={i.codigo} className="flex flex-col gap-2 rounded-lg border border-border bg-card p-3" data-contract={`fisio-kit-${i.codigo}`}>
                <div className="flex flex-wrap items-center gap-2">
                  <h3 className="text-sm font-semibold">{i.nome}</h3>
                  {!i.liberado && <Badge variant="outline">Aguarda licença</Badge>}
                </div>
                {i.direcao && <p className="text-xs text-muted-foreground">{i.direcao}{i.faixa ? ` · faixa ${i.faixa[0]} a ${i.faixa[1]}` : ''}</p>}
                {pontos.length > 0 ? (
                  <Chart
                    type="bar"
                    height={90}
                    color="var(--color-primary)"
                    data={pontos.map(([m, r]) => ({ label: r, value: i.marcos[m]!.escore }))}
                    formatValue={(v) => num(v, i.unidade)}
                  />
                ) : (
                  <p className="text-xs text-muted-foreground">Sem medida.</p>
                )}
                <dl className="grid grid-cols-3 gap-1 font-mono text-xs tabular-nums">
                  {MARCOS.map(([m, r]) => (
                    <div key={m} className="flex flex-col">
                      <dt className={ROTULO}>{r}</dt>
                      <dd>{i.marcos[m] ? num(i.marcos[m]!.escore, i.unidade) : '—'}</dd>
                      <dd className="text-muted-foreground">{i.marcos[m] ? data(i.marcos[m]!.data) : ''}</dd>
                    </div>
                  ))}
                </dl>
              </article>
            );
          })}
        </div>
      )}
    </section>
  );
}