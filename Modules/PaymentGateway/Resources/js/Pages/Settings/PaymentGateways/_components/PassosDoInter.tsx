// PassosDoInter.tsx — os três passos do dia, com quantos boletos e quanto dinheiro há em cada um (UC-PGCNAB-22).
// Cada passo é um botão: o de hoje já vem aberto, e a pessoa pode olhar os outros.
import { Check } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { cn } from '@/Lib/utils';
import { dinheiro, qtd, type PassosInter, type PassoVisivel } from '../_lib/arquivos-inter';

interface Item { id: PassoVisivel; nome: string; valor: string; detalhe: string; situacao: 'feito' | 'atencao' | 'espera' }

function itens(p: PassosInter): Item[] {
  const { enviar, confirmar, pagamentos, recusados } = p;
  const naFila = enviar.boletos + enviar.baixas;
  const jaFoi = confirmar.boletos + pagamentos.boletos + recusados.total > 0 || p.ultimo_retorno !== null;
  const temRecusa = recusados.total > 0;
  return [
    {
      id: 'enviar',
      nome: 'Enviar ao banco',
      valor: naFila > 0 ? (enviar.boletos > 0 ? dinheiro(enviar.total_centavos) : qtd(enviar.baixas, 'cancelamento', 'cancelamentos')) : jaFoi ? 'Em dia' : '—',
      detalhe: naFila === 0 ? 'nada para enviar' : [
        enviar.boletos > 0 ? qtd(enviar.boletos, 'boleto para enviar', 'boletos para enviar') : 'para pedir ao banco',
        enviar.boletos > 0 && enviar.baixas > 0 ? qtd(enviar.baixas, 'cancelamento', 'cancelamentos') : '',
      ].filter(Boolean).join(' e '),
      situacao: naFila === 0 && jaFoi ? 'feito' : 'espera',
    },
    {
      id: 'confirmar',
      nome: 'Trazer a confirmação',
      valor: confirmar.boletos > 0 ? dinheiro(confirmar.total_centavos) : jaFoi ? (temRecusa ? qtd(recusados.total, 'recusado', 'recusados') : 'Em dia') : '—',
      detalhe: confirmar.boletos > 0 ? qtd(confirmar.boletos, 'boleto esperando o banco', 'boletos esperando o banco')
        : temRecusa ? 'corrija o cadastro' : jaFoi ? 'nenhum boleto esperando' : 'nenhum boleto no banco ainda',
      situacao: confirmar.boletos > 0 || !jaFoi ? 'espera' : temRecusa ? 'atencao' : 'feito',
    },
    {
      id: 'pagamentos',
      nome: 'Trazer os pagamentos',
      valor: pagamentos.boletos > 0 ? dinheiro(pagamentos.total_centavos) : p.ultimo_retorno ? 'Em dia' : '—',
      detalhe: pagamentos.boletos > 0 ? qtd(pagamentos.boletos, 'boleto em aberto', 'boletos em aberto')
        : p.ultimo_retorno ? 'nenhum boleto em aberto' : 'começa depois da confirmação',
      situacao: p.falta_retorno || (pagamentos.boletos === 0 && !p.ultimo_retorno) ? 'espera' : 'feito',
    },
  ];
}

interface Props { passos: PassosInter; aberto: PassoVisivel; onAbrir: (p: PassoVisivel) => void }

export default function PassosDoInter({ passos, aberto, onAbrir }: Props) {
  return (
    <div className="grid overflow-hidden rounded-lg border border-border bg-card sm:grid-cols-3" role="group" aria-label="Passos do dia">
      {itens(passos).map((i, n) => {
        const agora = passos.passo === i.id;
        return (
          <button
            key={i.id}
            type="button"
            aria-pressed={aberto === i.id}
            aria-current={agora ? 'step' : undefined}
            onClick={() => onAbrir(i.id)}
            className={cn(
              'grid grid-cols-[1fr_auto] items-center gap-x-3 border-b border-border px-4 py-3 text-left transition-colors last:border-b-0 hover:bg-muted/40',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring',
              'sm:block sm:border-b-0 sm:border-r sm:border-t-2 sm:border-t-transparent sm:pb-4 sm:last:border-r-0',
              aberto === i.id && 'bg-primary/5 hover:bg-primary/5 sm:border-t-primary',
            )}
          >
            <span className="row-span-2 flex min-h-6 items-center gap-2 text-[13px] font-medium text-foreground">
              <span
                aria-hidden="true"
                className={cn(
                  'grid size-5 shrink-0 place-items-center rounded-full border text-[11px] font-semibold tabular-nums',
                  agora ? 'border-primary bg-primary text-primary-foreground'
                    : i.situacao === 'feito' ? 'border-success/30 bg-success-soft text-success-fg'
                      : i.situacao === 'atencao' ? 'border-destructive/30 bg-destructive-soft text-destructive-fg'
                        : 'border-border bg-muted text-muted-foreground',
                )}
              >
                {agora || i.situacao === 'espera' ? n + 1 : i.situacao === 'feito' ? <Check className="size-3" /> : '!'}
              </span>
              {i.nome}
              {agora && <Badge variant="outline" className="ml-auto border-primary/25 bg-primary/10 text-primary max-sm:hidden">agora</Badge>}
            </span>
            <span className="block text-right text-base font-semibold tabular-nums tracking-tight text-foreground sm:mt-2 sm:text-left sm:text-xl">{i.valor}</span>
            <span className={cn('block text-right text-xs tabular-nums sm:mt-0.5 sm:text-left', i.situacao === 'atencao' ? 'text-destructive-fg' : 'text-muted-foreground')}>
              {i.detalhe}
            </span>
          </button>
        );
      })}
    </div>
  );
}
