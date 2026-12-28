// Rota PÚBLICA sem login — o cliente vê em que etapa está o pedido (US-COMVIS-049)
// Charter: AndamentoPublico.charter.md · Casos: AndamentoPublico.casos.md
// Só leitura. Nunca mostra valor, nome, endereço nem quem produz: o link pode ser repassado (Tier 0, ADR 0093).
import { Head } from '@inertiajs/react';
import { CheckCircle2, Circle, CircleDot } from 'lucide-react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Inline, Stack } from '@/Components/layout';
import { fmtDataBr } from '@/Lib/datetime-br';

interface Props {
  andamento: {
    empresa: string;
    numero: string;
    prazo: string | null;
    entregue_em: string | null;
    esperando_cliente: boolean;
    passos: { nome: string; situacao: 'feito' | 'agora' | 'depois' }[];
    /** `entregue`: quantas já saíram, na entrega em partes. */
    pecas: { descricao: string; quantidade: number; entregue?: number }[];
  };
}

const ICONE = {
  feito: <CheckCircle2 className="size-5 text-success-fg" aria-hidden="true" />,
  agora: <CircleDot className="size-5 text-primary" aria-hidden="true" />,
  depois: <Circle className="size-5 text-muted-foreground" aria-hidden="true" />,
};
const DITO = { feito: 'feito', agora: 'agora', depois: 'ainda não' };

export default function AndamentoPublico({ andamento: a }: Props) {
  return (
    <Inline align="stretch" justify="center" gap={0} className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={`Pedido ${a.numero}`} />
      <main className="w-full max-w-md space-y-4" data-contract="andamento-publico">
        <header className="text-center">
          <p className="text-sm text-muted-foreground">{a.empresa}</p>
          <h1 className="text-xl font-bold">Pedido {a.numero}</h1>
          <p className="mt-1 text-sm text-muted-foreground">
            {a.entregue_em ? `Entregue em ${fmtDataBr(a.entregue_em)}` : a.prazo ? `Prazo combinado: ${fmtDataBr(a.prazo)}` : 'Prazo a combinar'}
          </p>
        </header>
        {a.esperando_cliente && !a.entregue_em && (
          <Alert data-contract="esperando"><AlertDescription>O pedido está parado esperando uma resposta sua. Fale com a gráfica.</AlertDescription></Alert>
        )}
        <Stack asChild gap={3}>
          <ol className="rounded-lg border bg-card p-5 shadow-sm" data-contract="passos">
            {a.passos.map((p) => (
              <Inline asChild gap={3} key={p.nome}>
                <li aria-current={p.situacao === 'agora' ? 'step' : undefined} className={p.situacao === 'agora' ? 'font-semibold' : p.situacao === 'depois' ? 'text-muted-foreground' : ''}>
                  {ICONE[p.situacao]} {p.nome}<span className="sr-only">, {DITO[p.situacao]}</span>
                </li>
              </Inline>
            ))}
          </ol>
        </Stack>
        <section className="rounded-lg border bg-card p-5 shadow-sm" aria-labelledby="pecas-titulo">
          <h2 id="pecas-titulo" className="mb-2 text-sm font-semibold">Peças</h2>
          <ul className="divide-y divide-border">
            {a.pecas.map((p, i) => (
              <Inline asChild justify="between" gap={3} key={i}>
                <li className="py-2 text-sm"><span>{p.descricao}</span><span className="tabular-nums text-muted-foreground">{p.entregue ? (p.entregue >= p.quantidade ? `${p.quantidade} un., já entregue` : `${p.entregue} de ${p.quantidade} entregues`) : `${p.quantidade} un.`}</span></li>
              </Inline>
            ))}
          </ul>
        </section>
      </main>
    </Inline>
  );
}
