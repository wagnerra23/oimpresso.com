// Dossie — peças do dossiê do paciente, iguais para a equipe e para cada profissão
// (US-ASSOC-023 · protótipo prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html).
// Cabeçalho com etiquetas e quem vê, faixa "para que serve", trilha de etapas e cartões de linhas
// com selo. Cada tela monta o dossiê com estas peças; o conteúdo de cada profissão continua no
// módulo dela (ADR 0461 D4).
import type { ReactNode } from 'react';
import { Check, Info, Lock } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { cn } from '@/Lib/utils';

export type VarianteDossie = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface EtiquetaDossie { texto: string; variante: VarianteDossie }

export function DossieCabecalho({ nome, trilha, linha, etiquetas, tranca, responsavel, acoes }: {
  nome: string;
  trilha: string;
  linha: string;
  etiquetas: EtiquetaDossie[];
  tranca: string;
  responsavel?: string | null;
  acoes?: ReactNode;
}) {
  const iniciais = nome.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]?.toUpperCase() ?? '').join('');
  return (
    <header className="flex flex-wrap items-start justify-between gap-4" data-contract="dossie-cabecalho">
      <div className="flex min-w-0 items-center gap-4">
        <div aria-hidden="true" className="flex size-14 shrink-0 items-center justify-center rounded-full bg-primary/10 text-lg font-bold text-primary">{iniciais || '·'}</div>
        <div className="min-w-0">
          <p className="text-sm text-muted-foreground">{trilha}</p>
          <h1 className="text-2xl font-bold leading-tight">{nome}</h1>
          <p className="text-sm text-muted-foreground">{linha}</p>
          {etiquetas.length > 0 && (
            <div className="mt-2 flex flex-wrap gap-1.5">
              {etiquetas.map((e) => <Badge key={e.texto} variant={e.variante}>{e.texto}</Badge>)}
            </div>
          )}
        </div>
      </div>
      <div className="flex flex-col items-end gap-2">
        <span className="inline-flex items-center gap-1.5 rounded-lg border border-dashed px-2.5 py-1.5 text-xs text-muted-foreground">
          <Lock className="size-3.5 text-warning-fg" aria-hidden="true" />{tranca}
        </span>
        {responsavel && <span className="text-xs text-muted-foreground">{responsavel}</span>}
        {acoes && <div className="flex flex-wrap justify-end gap-2">{acoes}</div>}
      </div>
    </header>
  );
}

export function DossieFaixa({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <div className="flex items-start gap-2.5 rounded-lg bg-primary/5 px-4 py-3 text-sm" role="note">
      <Info className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />
      <p className="leading-relaxed"><span className="font-semibold">{titulo}</span> {children}</p>
    </div>
  );
}

export interface EtapaDossie { titulo: string; estado: 'feito' | 'agora' | 'depois' }

export function DossieTrilha({ titulo, meta, etapas }: { titulo: string; meta?: string; etapas: EtapaDossie[] }) {
  return (
    <section className="rounded-lg border bg-card p-4" aria-label={titulo} data-contract="dossie-trilha">
      <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-base font-semibold">{titulo}</h2>
        {meta && <span className="text-sm text-muted-foreground">{meta}</span>}
      </div>
      <ol className="flex flex-col gap-2 sm:flex-row">
        {etapas.map((e, i) => (
          <li key={e.titulo} className={cn('flex-1 border-t-4 pt-2', e.estado === 'feito' ? 'border-success' : e.estado === 'agora' ? 'border-primary' : 'border-border')}>
            <span className={cn('flex items-center gap-1 text-xs font-semibold', e.estado === 'feito' ? 'text-success-fg' : e.estado === 'agora' ? 'text-primary' : 'text-muted-foreground')}>
              {e.estado === 'feito' && <Check className="size-3" aria-hidden="true" />}
              {i + 1}{e.estado === 'feito' ? ' · feito' : e.estado === 'agora' ? ' · agora' : ''}
            </span>
            <span className={cn('mt-0.5 block text-sm font-medium', e.estado === 'depois' && 'text-muted-foreground')}>{e.titulo}</span>
          </li>
        ))}
      </ol>
    </section>
  );
}

export interface LinhaDossie { titulo: string; sub?: string | null; selo?: string | null; variante?: VarianteDossie; acao?: ReactNode }

export function DossieCartao({ titulo, meta, linhas, vazio, cabecalho, children, id }: {
  titulo: string;
  meta?: string;
  linhas?: LinhaDossie[];
  vazio?: string;
  cabecalho?: ReactNode;
  children?: ReactNode;
  id?: string;
}) {
  return (
    <section className="rounded-lg border bg-card p-4" aria-labelledby={id} data-contract={id}>
      <div className="mb-1 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id={id} className="text-base font-semibold">{titulo}</h2>
        <div className="flex items-center gap-2">
          {meta && <span className="text-sm text-muted-foreground">{meta}</span>}
          {cabecalho}
        </div>
      </div>
      {linhas && (linhas.length === 0 ? <p className="py-3 text-sm text-muted-foreground">{vazio ?? 'Nada por aqui ainda.'}</p> : (
        <ul className="divide-y divide-border">
          {linhas.map((l, i) => (
            <li key={`${l.titulo}-${i}`} className="flex items-center justify-between gap-3 py-2.5">
              <div className="min-w-0">
                <p className="text-sm font-medium">{l.titulo}</p>
                {l.sub && <p className="text-xs text-muted-foreground">{l.sub}</p>}
              </div>
              <div className="flex shrink-0 items-center gap-2">
                {l.selo && <Badge variant={l.variante ?? 'neutral'}>{l.selo}</Badge>}
                {l.acao}
              </div>
            </li>
          ))}
        </ul>
      ))}
      {children}
    </section>
  );
}
