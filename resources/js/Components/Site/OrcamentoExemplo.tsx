import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';

const telas = [
  { title: 'Orçamento', src: '' },
  { title: 'Aprovação', src: '/img/site/aceite.webp', alt: 'Opções de aprovação do orçamento pelo celular', caption: 'O cliente abre o link no celular e aprova sem senha.' },
  { title: 'Produção', src: '/img/site/peca.webp', alt: 'Trecho da ordem de serviço de uma lona de fachada', caption: 'A equipe acompanha a ordem de serviço por etapas.' },
];

export default function OrcamentoExemplo() {
  const [selected, select] = useState(telas[0]!);
  const [failed, setFailed] = useState(false);
  return (
    <figure className="w-full min-w-0 max-w-xl overflow-hidden rounded-2xl border border-border bg-card shadow-xl shadow-primary/10">
      <Inline asChild gap={2} justify="between" wrap className="border-b border-border px-5 py-4">
        <figcaption>
          <strong>Fachada em lona</strong>
          <span className="text-sm text-muted-foreground">Exemplo de pedido</span>
        </figcaption>
      </Inline>
      <Stack gap={5} justify="center" className="min-h-64 bg-muted/40 px-3 py-6 sm:min-h-72 sm:px-6">
        {selected.src ? (
          <>
            {!failed && (
              <img key={selected.src} className="mx-auto w-full max-w-md rounded-lg" alt={selected.alt}
                src={selected.src} onError={() => setFailed(true)} />
            )}
            <p className="text-center text-base">{selected.caption}</p>
          </>
        ) : (
          <svg
            viewBox="0 0 476 286"
            className="mx-auto max-h-64 w-full"
            role="img"
            aria-label="Desenho de uma fachada de 5 metros de largura por 3 metros de altura"
          >
            <rect x="8" y="8" width="400" height="240" rx="3" className="fill-primary" />
            <g className="fill-primary-foreground" opacity=".14">
              <path d="M8 170 Q84 240 177 183 T408 164 V248 H8Z" />
              <path d="M8 214 Q104 142 219 212 T408 175 V248 H8Z" />
              <circle cx="335" cy="65" r="38" />
            </g>
            {[20, 208, 396].flatMap((x) =>
              [20, 236].map((y) => <circle key={`${x}-${y}`} cx={x} cy={y} r="3.5" className="fill-card" />),
            )}
            <text x="208" y="122" textAnchor="middle" className="fill-primary-foreground text-3xl font-semibold tracking-tight">
              Lona de fachada
            </text>
            <text x="208" y="148" textAnchor="middle" className="fill-primary-foreground/80 text-sm">
              Orçamento por m²
            </text>

            <g className="stroke-muted-foreground" strokeWidth="1" fill="none">
              <path d="M8 258 V276 M408 258 V276 M8 267 H168 M248 267 H408" />
              <path d="M435 8 H453 M435 248 H453 M444 8 V110 M444 144 V248" />
            </g>
            <text x="208" y="272" textAnchor="middle" className="fill-foreground text-sm font-medium tabular-nums">
              5 m
            </text>
            <text x="444" y="133" textAnchor="middle" className="fill-foreground text-sm font-medium tabular-nums">
              3 m
            </text>
          </svg>
        )}
      </Stack>
      <Inline gap={1} className="border-t border-border p-2" role="group" aria-label="Etapa do exemplo">
        {telas.map((item) => (
          <button key={item.title} type="button" aria-pressed={selected === item}
            onClick={() => { setFailed(false); select(item); }}
            className="min-h-11 flex-1 cursor-pointer rounded-lg text-xs font-semibold hover:bg-muted aria-pressed:bg-primary aria-pressed:text-primary-foreground sm:text-sm">
            {item.title}
          </button>
        ))}
      </Inline>
    </figure>
  );
}
