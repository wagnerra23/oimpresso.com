// Dossie — peças do dossiê do paciente, iguais para a equipe e para cada profissão
// (US-ASSOC-023 · protótipo prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html).
// Cabeçalho com etiquetas e quem vê, faixa "para que serve", trilha de etapas e cartões de linhas
// com selo. Cada tela monta o dossiê com estas peças; o conteúdo de cada profissão continua no
// módulo dela (ADR 0461 D4).
import type { ReactNode } from 'react';
import { Check, Info, Lock } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { cn } from '@/Lib/utils';
import { Inline, Stack } from '@/Components/layout';

export type VarianteDossie = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface EtiquetaDossie { texto: string; variante: VarianteDossie }

export function DossieCabecalho({ nome, trilha, linha, etiquetas, tranca, responsavel, acoes }: {
  nome: string;
  trilha: string;
  linha: string;
  etiquetas: EtiquetaDossie[];
  /** Quem vê (com cadeado). Opcional: o dossiê da associação mostra só a data de atualização. */
  tranca?: string | null;
  responsavel?: string | null;
  acoes?: ReactNode;
}) {
  const iniciais = nome.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]?.toUpperCase() ?? '').join('');
  return (
    <Inline asChild wrap align="start" justify="between" gap={4}>
      <header data-contract="dossie-cabecalho">
        <Inline gap={4} className="min-w-0">
          <div aria-hidden="true" className="grid place-items-center size-14 shrink-0 rounded-full bg-primary/10 text-lg font-bold text-primary">{iniciais || '\u00b7'}</div>
          <div className="min-w-0">
            <p className="text-sm text-muted-foreground">{trilha}</p>
            <h1 className="text-2xl font-bold leading-tight">{nome}</h1>
            <p className="text-sm text-muted-foreground">{linha}</p>
            {etiquetas.length > 0 && (
              <Inline wrap gap={2} className="mt-2">
                {etiquetas.map((e) => <Badge key={e.texto} variant={e.variante}>{e.texto}</Badge>)}
              </Inline>
            )}
          </div>
        </Inline>
        <Stack align="end" gap={2}>
          {tranca && <DossieQuemVe texto={tranca} />}
          {responsavel && <span className="text-xs text-muted-foreground">{responsavel}</span>}
          {acoes && <Inline wrap justify="end" gap={2}>{acoes}</Inline>}
        </Stack>
      </header>
    </Inline>
  );
}

/** Quem lê este dossiê, com cadeado. O texto tem de dizer o acesso que o backend aplica, não o desejado. */
export function DossieQuemVe({ texto }: { texto: string }) {
  return (
    <span data-contract="dossie-quem-ve" className="inline-flex items-center gap-1.5 rounded-lg border border-dashed px-2.5 py-1.5 text-xs text-muted-foreground">
      <Lock className="size-3.5 text-warning-fg" aria-hidden="true" />{texto}
    </span>
  );
}

export function DossieFaixa({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <Inline align="start" gap={3} className="rounded-lg bg-primary/5 px-4 py-3 text-sm" role="note">
      <Info className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />
      <p className="leading-relaxed"><span className="font-semibold">{titulo}</span> {children}</p>
    </Inline>
  );
}

export interface EtapaDossie { titulo: string; estado: 'feito' | 'agora' | 'depois'; sub?: string | null }

export function DossieTrilha({ titulo, meta, etapas }: { titulo: string; meta?: string; etapas: EtapaDossie[] }) {
  return (
    <section className="rounded-lg border bg-card p-4" aria-label={titulo} data-contract="dossie-trilha">
      <Inline wrap align="baseline" justify="between" gap={2} className="mb-3">
        <h2 className="text-base font-semibold">{titulo}</h2>
        {meta && <span className="text-sm text-muted-foreground">{meta}</span>}
      </Inline>
      <Stack asChild gap={2} className="sm:flex-row">
        <ol>
          {etapas.map((e, i) => (
            <li key={e.titulo} className={cn('flex-1 border-t-4 pt-2', e.estado === 'feito' ? 'border-success' : e.estado === 'agora' ? 'border-primary' : 'border-border')}>
              <Inline asChild gap={1}>
                <span className={cn('text-xs font-semibold', e.estado === 'feito' ? 'text-success-fg' : e.estado === 'agora' ? 'text-primary' : 'text-muted-foreground')}>
                  {e.estado === 'feito' && <Check className="size-3" aria-hidden="true" />}
                  {i + 1}{e.estado === 'feito' ? ' \u00b7 feito' : e.estado === 'agora' ? ' \u00b7 agora' : ''}
                </span>
              </Inline>
              <span className={cn('mt-0.5 block text-sm font-medium', e.estado === 'depois' && 'text-muted-foreground')}>{e.titulo}</span>
              {e.sub && <span className="mt-0.5 block text-xs text-muted-foreground">{e.sub}</span>}
            </li>
          ))}
        </ol>
      </Stack>
    </section>
  );
}

export interface LinhaDossie { titulo: string; sub?: string | null; selo?: string | null; variante?: VarianteDossie; acao?: ReactNode }

export function DossieCartao({ titulo, meta, origem, linhas, vazio, cabecalho, children, id }: {
  titulo: string;
  meta?: string;
  /** De onde veio o dado (ex.: "Documentos"), num selo tracejado abaixo do título. */
  origem?: string;
  linhas?: LinhaDossie[];
  vazio?: string;
  cabecalho?: ReactNode;
  children?: ReactNode;
  id?: string;
}) {
  return (
    <section className="rounded-lg border bg-card p-4" aria-labelledby={id} data-contract={id}>
      <Inline wrap align="baseline" justify="between" gap={2} className="mb-1">
        <h2 id={id} className="text-base font-semibold">{titulo}</h2>
        <Inline gap={2}>
          {meta && <span className="text-sm text-muted-foreground">{meta}</span>}
          {cabecalho}
        </Inline>
      </Inline>
      {origem && (
        <span className="mb-1 inline-block whitespace-nowrap rounded-md border border-dashed px-1.5 text-xs text-muted-foreground" data-contract="dossie-origem">origem: {origem}</span>
      )}
      {linhas && (linhas.length === 0 ? <p className="py-3 text-sm text-muted-foreground">{vazio ?? 'Nada por aqui ainda.'}</p> : (
        <ul className="divide-y divide-border">
          {linhas.map((l, i) => (
            <Inline asChild key={`${l.titulo}-${i}`} justify="between" gap={3}>
              <li className="py-2.5">
                <div className="min-w-0">
                  <p className="text-sm font-medium">{l.titulo}</p>
                  {l.sub && <p className="text-xs text-muted-foreground">{l.sub}</p>}
                </div>
                <Inline gap={2} className="shrink-0">
                  {l.selo && <Badge variant={l.variante ?? 'neutral'}>{l.selo}</Badge>}
                  {l.acao}
                </Inline>
              </li>
            </Inline>
          ))}
        </ul>
      ))}
      {children}
    </section>
  );
}