import { Grid, Inline } from '@/Components/layout';

// Lona de exemplo: a conta sai destes números, nada é digitado à parte. Preços fictícios.
const LARGURA = 5;
const ALTURA = 3;
const PASSO_ILHOS = 0.5;
const PERIMETRO = 2 * (LARGURA + ALTURA);
const ILHOSES = PERIMETRO / PASSO_ILHOS;
const PRECO = { lona: 50, bainha: 3, ilhos: 1, emenda: 10 };

const LINHAS = [
  { nome: 'Lona', qtd: LARGURA * ALTURA, un: ' m²', preco: PRECO.lona },
  { nome: 'Bainha', qtd: PERIMETRO, un: ' m', preco: PRECO.bainha },
  { nome: 'Ilhós', qtd: ILHOSES, un: '', preco: PRECO.ilhos },
  { nome: 'Emenda', qtd: LARGURA, un: ' m', preco: PRECO.emenda, destaque: true },
];
export const TOTAL_DO_EXEMPLO = LINHAS.reduce((soma, l) => soma + l.qtd * l.preco, 0);

const reais = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

// Desenho em escala: 100 unidades por metro, com folga em volta para as medidas.
const MARGEM = 40;
const RECUO = 12;
const W = LARGURA * 100;
const H = ALTURA * 100;

function ilhoses(): { x: number; y: number }[] {
  const pontos: { x: number; y: number }[] = [];
  const nx = LARGURA / PASSO_ILHOS;
  const ny = ALTURA / PASSO_ILHOS;
  const px = (i: number) => MARGEM + RECUO + (i * (W - 2 * RECUO)) / nx;
  const py = (i: number) => MARGEM + RECUO + (i * (H - 2 * RECUO)) / ny;
  for (let i = 0; i <= nx; i++) pontos.push({ x: px(i), y: py(0) }, { x: px(i), y: py(ny) });
  for (let i = 1; i < ny; i++) pontos.push({ x: px(0), y: py(i) }, { x: px(nx), y: py(i) });
  return pontos;
}

function LonaEmEscala() {
  const meio = MARGEM + H / 2;
  const centro = MARGEM + W / 2;
  return (
    <svg
      viewBox={`0 0 ${W + 100} ${H + 100}`}
      role="img"
      aria-label={`Lona de ${LARGURA} por ${ALTURA} metros com emenda no meio e ${ILHOSES} ilhós na borda`}
      className="h-auto w-full"
    >
      <rect x={MARGEM} y={MARGEM} width={W} height={H} rx="3" className="fill-primary" />
      <rect x={MARGEM + 24} y={MARGEM + 24} width={W - 48} height={H - 48} strokeDasharray="5 5" className="fill-none stroke-primary-foreground/50" />
      <line x1={MARGEM} x2={MARGEM + W} y1={meio} y2={meio} strokeWidth="3" className="stroke-primary-foreground" />
      {ilhoses().map((p) => (
        <circle key={`${p.x}-${p.y}`} cx={p.x} cy={p.y} r="5" strokeWidth="2" className="fill-background stroke-foreground" />
      ))}
      <g textAnchor="middle" fontSize="19" fontWeight="600" className="fill-primary-foreground">
        <text x={centro} y={MARGEM + 62}>{ILHOSES} ilhós</text>
        <text x={centro} y={meio - 14}>emenda de {LARGURA} m</text>
        <text x={centro} y={MARGEM + H - 44}>bainha em toda a volta</text>
      </g>
      <g textAnchor="middle" fontSize="20" fontWeight="600" className="fill-foreground">
        <text x={centro} y={MARGEM + H + 42}>{LARGURA} m</text>
        <text x={MARGEM + W + 32} y={meio + 6}>{ALTURA} m</text>
      </g>
    </svg>
  );
}

/** A conta de uma lona, linha por linha. Prova do cálculo: OrcamentoPerdaEmendaContratoTest. */
export default function OrcamentoExemplo() {
  return (
    <section id="exemplo" className="py-20 sm:py-24">
      <Grid gap={12} className="mx-auto max-w-7xl items-center px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
        <LonaEmEscala />
        <div>
          <h2 className="text-3xl font-bold tracking-tight text-foreground sm:text-4xl">
            A emenda que ninguém lembrou de cobrar já está na conta.
          </h2>
          <p className="mt-4 text-base text-muted-foreground">
            Esta lona é mais larga que a bobina. O sistema percebe e soma a emenda por você. O cliente recebe o
            orçamento por link e aceita sem criar senha.
          </p>
          <dl className="mt-6 divide-y divide-border text-base text-foreground">
            {LINHAS.map((l) => (
              <Inline key={l.nome} justify="between" gap={4} className={l.destaque ? 'rounded-md bg-primary/10 px-3 py-3 font-semibold' : 'px-3 py-3'}>
                <dt>
                  {l.nome}, {l.qtd}
                  {l.un} a {reais(l.preco)}
                </dt>
                <dd className="tabular-nums">{reais(l.qtd * l.preco)}</dd>
              </Inline>
            ))}
            <Inline justify="between" gap={4} className="px-3 pt-4">
              <dt className="text-lg font-semibold">Total</dt>
              <dd className="text-3xl font-bold tabular-nums">{reais(TOTAL_DO_EXEMPLO)}</dd>
            </Inline>
          </dl>
          <p className="mt-4 px-3 text-sm text-muted-foreground">
            Preços de exemplo. No seu sistema entram os seus materiais e os seus preços.
          </p>
        </div>
      </Grid>
    </section>
  );
}
