// Lista da Gestão: busca quando a parte é aberta, com esqueleto, erro com "Tentar de novo" e vazio escrito.
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import { pedir } from '../recursos/api';

/** Lê uma rota GET. `url` nula = não lê. Só vale a última leitura pedida. */
export function useLeitura<T>(url: string | null): { dados: T | null; erro: string | null; reler: () => void } {
  const [dados, setDados] = useState<T | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const pedido = useRef(0);
  const reler = useCallback(() => {
    if (url === null) return;
    const meu = ++pedido.current;
    setErro(null);
    pedir<T>(url).then((r) => { if (meu === pedido.current) setDados(r); })
      .catch((e) => { if (meu === pedido.current) setErro(e instanceof Error ? e.message : 'Não foi possível carregar.'); });
  }, [url]);
  useEffect(() => { setDados(null); reler(); return () => { pedido.current++; }; }, [reler]);
  return { dados, erro, reler };
}

export function Parte({ titulo, nota, acao, children }: { titulo: string; nota?: string; acao?: ReactNode; children: ReactNode }) {
  return (
    <section className="mb-9">
      <Inline justify="between" align="end" gap={3} wrap className="mb-2.5">
        <div className="min-w-0">
          <h2 className="text-base font-semibold tracking-tight text-foreground">{titulo}</h2>
          {nota ? <p className="mt-0.5 text-sm text-muted-foreground">{nota}</p> : null}
        </div>
        {acao}
      </Inline>
      {children}
    </section>
  );
}

export function Carregando({ erro, reler }: { erro: string | null; reler: () => void }) {
  return erro ? (
    <Inline role="alert" justify="between" gap={3} className="rounded-lg border border-border bg-card px-4 py-3 text-sm text-muted-foreground">
      {erro}
      <Button type="button" size="sm" variant="outline" onClick={reler}>Tentar de novo</Button>
    </Inline>
  ) : <Skeleton className="h-24 w-full" aria-label="Carregando" />;
}

export interface Coluna<L> {
  titulo: string;
  /** Alinha à direita e em algarismos de mesma largura. */
  numero?: boolean;
  valor: (l: L) => ReactNode;
}

export function Tabela<L>({ rotulo, linhas, colunas, chave, vazio, acoes }: {
  rotulo: string; linhas: L[]; colunas: Array<Coluna<L>>; chave: (l: L) => string | number; vazio: string; acoes?: (l: L) => ReactNode;
}) {
  if (linhas.length === 0) return <p className="rounded-lg border border-dashed border-border px-4 py-5 text-sm text-muted-foreground">{vazio}</p>;
  return (
    <div className="overflow-x-auto rounded-lg border border-border bg-card">
      <table className="w-full text-sm" aria-label={rotulo}>
        <thead>
          <tr className="border-b border-border text-left text-xs text-muted-foreground">
            {colunas.map((c) => <th key={c.titulo} scope="col" className={cn('px-4 py-2 font-medium', c.numero && 'text-right')}>{c.titulo}</th>)}
            {acoes ? <th scope="col" className="px-4 py-2"><span className="sr-only">Ações</span></th> : null}
          </tr>
        </thead>
        <tbody className="divide-y divide-border/60">
          {linhas.map((l) => (
            <tr key={chave(l)}>
              {colunas.map((c) => <td key={c.titulo} className={cn('px-4 py-2.5 align-top text-foreground', c.numero && 'whitespace-nowrap text-right tabular-nums')}>{c.valor(l)}</td>)}
              {acoes ? <td className="px-4 py-1.5 text-right"><Inline justify="end" gap={1}>{acoes(l)}</Inline></td> : null}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** Uma parte inteira: lê a rota, mostra a tabela. */
export default function Lista<L>({ titulo, nota, url, chaveDados, ...tabela }: {
  titulo: string; nota?: string; url: string; chaveDados: string;
} & Omit<Parameters<typeof Tabela<L>>[0], 'linhas' | 'rotulo'>) {
  const { dados, erro, reler } = useLeitura<Record<string, L[]>>(url);
  return (
    <Parte titulo={titulo} nota={nota}>
      {dados === null || erro ? <Carregando erro={erro} reler={reler} /> : <Tabela rotulo={titulo} linhas={dados[chaveDados] ?? []} {...tabela} />}
    </Parte>
  );
}
