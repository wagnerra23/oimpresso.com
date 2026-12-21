// Histórico de faturas dos últimos 12 meses no detalhe da assinatura (UC-RBSUB-17).
//
// Dado REAL: `historico` vem do servidor (SubscriptionIndexPresenter::historico12Meses), um item
// por mês pelo vencimento, com as contagens de faturas pagas, vencidas, em aberto e canceladas.
// Até 2026-12-19 as 12 células eram estimadas no front a partir de "pagas/falhas" da vida toda,
// e o título de cada célula afirmava um mês ("jan — falhou") que ninguém tinha medido.
// Aqui o título só diz o que foi contado. Nenhum valor em dinheiro passa por este componente.

import { Inline } from '@/Components/layout';
import { descreverMes, nomeDoMes, type EstadoMes, type HistoricoMes } from './historico';


const COR: Record<EstadoMes, string> = {
  paga: 'bg-success',
  vencida: 'bg-destructive/60',
  aberta: 'bg-warning/50',
  cancelada: 'bg-muted ring-1 ring-border',
  sem: 'bg-muted ring-1 ring-border',
};

export default function HistoricoPagamentos({ historico }: { historico?: HistoricoMes[] | null }) {
  if (!historico || historico.length === 0) {
    return (
      <div className="rounded-lg border border-border p-3 text-[11px] text-muted-foreground">
        Histórico de faturas indisponível.
      </div>
    );
  }
  const soma = (k: 'pagas' | 'vencidas' | 'abertas') => historico.reduce((acc, h) => acc + (h[k] || 0), 0);

  return (
    <div className="rounded-lg border border-border p-3" data-contract="historico-faturas">
      <div id="rb-hist-titulo" className="mb-2 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
        Faturas dos últimos 12 meses
      </div>
      <Inline asChild gap={1} align="stretch">
      <ol aria-labelledby="rb-hist-titulo">
        {historico.map((h) => {
          const texto = `${nomeDoMes(h.mes)} — ${descreverMes(h)}`;
          return (
            <li key={h.mes} className="flex-1 text-center" title={texto} aria-label={texto} data-estado={h.estado}>
              <div aria-hidden="true" className={`h-5 rounded-sm ${COR[h.estado]}`} />
              <div aria-hidden="true" className="mt-0.5 text-[9px] text-muted-foreground">
                {nomeDoMes(h.mes, 'short').slice(0, 1)}
              </div>
            </li>
          );
        })}
      </ol>
      </Inline>
      <Inline wrap gap={3} className="mt-2 text-[10px] text-muted-foreground">
        <span className="inline-flex items-center gap-1">
          <span aria-hidden="true" className="inline-block h-2 w-2 rounded-sm bg-success" /> paga ({soma('pagas')})
        </span>
        <span className="inline-flex items-center gap-1">
          <span aria-hidden="true" className="inline-block h-2 w-2 rounded-sm bg-destructive/60" /> vencida ({soma('vencidas')})
        </span>
        <span className="inline-flex items-center gap-1">
          <span aria-hidden="true" className="inline-block h-2 w-2 rounded-sm bg-warning/50" /> em aberto ({soma('abertas')})
        </span>
        <span className="inline-flex items-center gap-1">
          <span aria-hidden="true" className="inline-block h-2 w-2 rounded-sm bg-muted ring-1 ring-border" /> sem fatura
        </span>
      </Inline>
    </div>
  );
}
