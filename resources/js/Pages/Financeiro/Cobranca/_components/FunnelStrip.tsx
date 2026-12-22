// FunnelStrip.tsx — funil 5 etapas + chip lateral mandato cancelado
import { brl, cn, type CobrancaFunil } from '../_lib/cobranca-shared';

// FIN-5: `mesAno` ("Setembro 2026") nomeia o mês como no protótipo; sem ele, cai no texto antigo.
export default function FunnelStrip({ funil, mesAno }: { funil: CobrancaFunil; mesAno?: string }) {
  return (
    <div className="border border-border bg-card rounded-md overflow-hidden">
      <div className="px-3.5 py-1.5 text-[11px] uppercase tracking-widest font-medium text-muted-foreground border-b border-border flex items-center justify-between">
        <span>Funil de cobrança · {mesAno ? mesAno.toLowerCase() : 'mês corrente'}</span>
        {funil.mandatos_cancelados > 0 && (
          <span className="inline-flex items-center gap-1 text-[11px] font-medium px-1.5 py-0.5 rounded border bg-destructive-soft text-destructive-fg border-destructive/20">
            <span className="w-1 h-1 rounded-full bg-destructive" />
            {funil.mandatos_cancelados} mandato(s) cancelado(s)
          </span>
        )}
      </div>
      <div className="flex flex-wrap">
        {[
          { l: 'Em aberto',        v: funil.aberto.qtd,         vv: funil.aberto.valor ? brl(funil.aberto.valor) : (funil.aberto.desc || '—'), active: true },
          { l: '→ Lembrete',       v: funil.lembrete.qtd,       vv: funil.lembrete.desc || '3 dias antes do vencimento' },
          { l: '→ Cobrança ativa', v: funil.cobranca_ativa.qtd, vv: funil.cobranca_ativa.desc || '1 a 5 dias após o vencimento' },
          { l: '→ Vencidos há mais de 5 dias',   v: funil.vencido_5d.qtd,     vv: funil.vencido_5d.valor ? brl(funil.vencido_5d.valor) : (funil.vencido_5d.desc || '—'), alert: funil.vencido_5d.qtd > 0 },
          { l: '→ Protesto',       v: funil.protesto.qtd,       vv: funil.protesto.desc || '30 dias ou mais' },
        ].map((s, i) => (
          <div key={i} className={cn(
            // Abaixo de sm cada etapa é uma linha: nome e explicação à esquerda, número à direita.
            'basis-full sm:basis-0 sm:grow px-4 py-2 sm:py-3 border-b sm:border-b-0 sm:border-r border-border last:border-b-0 sm:last:border-r-0 max-sm:grid max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:items-center max-sm:gap-x-3',
            s.active && 'bg-primary/5',
            s.alert && 'bg-destructive/5',
          )}>
            <div className={cn(
              'text-[11px] font-medium',
              s.alert ? 'text-destructive-fg' : s.active ? 'text-primary' : 'text-muted-foreground',
            )}>{s.l}</div>
            <div className="text-[18px] font-semibold tabular-nums tracking-tight mt-1 max-sm:mt-0 max-sm:col-start-2 max-sm:row-start-1 max-sm:row-span-2">{s.v}</div>
            <div className={cn(
              'text-[11px] tabular-nums mt-0.5 max-sm:col-start-1',
              s.alert ? 'text-destructive-fg' : 'text-muted-foreground',
            )}>{s.vv}</div>
          </div>
        ))}
      </div>
    </div>
  );
}
