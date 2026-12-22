import { Check } from 'lucide-react';
import { Grid, Inline, Stack } from '@/Components/layout';

const ETAPAS = ['Orçamento', 'Aprovação', 'Arte', 'Impressão', 'Instalação'];
const FEITAS = 2;

const DADOS = [
  { rotulo: 'Medida', valor: '4,00 × 1,50 m' },
  { rotulo: 'Área', valor: '6,00 m²' },
  { rotulo: 'Material', valor: 'Lona' },
];

/**
 * O pedido que a página promete, desenhado: a peça em escala com as medidas, a área que forma o
 * preço e a etapa em que está. É ilustração: sem cliente e sem valor (TEXTOS-DE-VENDA §0).
 */
export default function OrcamentoExemplo() {
  return (
    <figure className="relative w-full max-w-xl">
      <div className="overflow-hidden rounded-xl border border-border bg-card shadow-2xl shadow-primary/10">
        <figcaption className="border-b border-border px-5 py-4 sm:px-6">
          <Inline justify="between" gap={3}>
            <span className="text-sm font-semibold text-foreground">Fachada em lona</span>
            <span className="text-xs text-muted-foreground">Exemplo de orçamento</span>
          </Inline>
        </figcaption>

        <div className="bg-muted/40 px-3 pb-4 pt-6 sm:px-6">
          {/* 100 unidades = 1 metro: 400 × 150 é a peça de 4,00 × 1,50 m em escala. */}
          <svg
            viewBox="0 0 476 196"
            className="h-auto w-full"
            role="img"
            aria-label="Desenho de uma fachada de 4 metros de largura por 1 metro e meio de altura"
          >
            <rect x="8" y="8" width="400" height="150" rx="3" className="fill-primary" />
            {[20, 208, 396].flatMap((x) =>
              [20, 146].map((y) => <circle key={`${x}-${y}`} cx={x} cy={y} r="3.5" className="fill-card" />),
            )}
            <text x="208" y="80" textAnchor="middle" className="fill-primary-foreground text-3xl font-semibold tracking-tight">
              Sua fachada aqui
            </text>
            <text x="208" y="106" textAnchor="middle" className="fill-primary-foreground/80 text-sm">
              da medida à instalação
            </text>

            <g className="stroke-muted-foreground" strokeWidth="1" fill="none">
              <path d="M8 168 V186 M408 168 V186 M8 177 H168 M248 177 H408" />
              <path d="M435 8 H453 M435 158 H453 M444 8 V66 M444 100 V158" />
            </g>
            <text x="208" y="182" textAnchor="middle" className="fill-foreground text-sm font-medium tabular-nums">
              4,00 m
            </text>
            <text x="444" y="88" textAnchor="middle" className="fill-foreground text-sm font-medium tabular-nums">
              1,50 m
            </text>
          </svg>
        </div>

        <Grid asChild cols={3} gap={0}>
          <dl className="divide-x divide-border border-y border-border">
            {DADOS.map((d) => (
              <div key={d.rotulo} className="px-3 py-4 sm:px-6">
                <dt className="text-xs text-muted-foreground">{d.rotulo}</dt>
                <dd className="mt-1 whitespace-nowrap text-sm font-semibold tabular-nums tracking-tight text-foreground sm:tracking-normal">{d.valor}</dd>
              </div>
            ))}
          </dl>
        </Grid>

        <Inline asChild gap={2} align="start">
          <ol className="px-5 pb-6 pt-5 sm:px-6">
            {ETAPAS.map((etapa, i) => (
              <li key={etapa} className="min-w-0 flex-1">
                <span aria-hidden className={`block h-1 rounded-full ${i < FEITAS ? 'bg-primary' : 'bg-border'}`} />
                <span
                  className={`mt-2 block text-xs ${
                    i === FEITAS ? 'font-semibold text-foreground' : 'hidden text-muted-foreground sm:block'
                  }`}
                >
                  {etapa}
                </span>
              </li>
            ))}
          </ol>
        </Inline>
      </div>

      <div className="absolute -bottom-12 -left-6 hidden rounded-lg border border-border bg-card py-3 pl-3 pr-5 shadow-xl sm:block">
        <Inline gap={3}>
          <Inline justify="center" className="size-9 rounded-full bg-primary text-primary-foreground">
            <Check aria-hidden className="size-4" strokeWidth={2.5} />
          </Inline>
          <Stack gap={0}>
            <span className="text-sm font-semibold text-foreground">Orçamento aprovado</span>
            <span className="text-xs text-muted-foreground">pelo celular do cliente</span>
          </Stack>
        </Inline>
      </div>
    </figure>
  );
}
