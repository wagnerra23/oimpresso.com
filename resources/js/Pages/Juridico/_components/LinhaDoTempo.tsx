// Linha do tempo única do caso do escritório (US-JURIDICO-016 · ADR 0468). Provas do escritório e eventos/documentos
// recebidos do cliente (US-JURIDICO-015) numa lista só, por data, agrupada por ano; sem data, no fim. Desenho:
// prototipo-ui/cowork/Wagner/prototipos/advpericia/LinhaTempo.dc.html (filtros por tipo, "Só marcos", marcos em
// destaque). A ordem vem do servidor; aqui só se filtra e agrupa.
import { Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { fmtDataBr } from '@/Lib/datetime-br';

export interface ItemDaLinha {
  data: string | null;
  tipo: string;
  titulo: string;
  origem: string;
  marco: boolean;
  prova_id: number | null;
  /** Situação da leitura da prova (pendente|lida|conferida|falhou), quando o servidor mandar. */
  leitura?: string;
}

/** Tipo do evento do cliente (jr_eventos_funcionais.tipo) → rótulo. Prova do escritório/pacote cai em "Provas". */
const CATEGORIA: Record<string, string> = {
  clinico: 'Clínico',
  funcional: 'Funcional',
  trabalho: 'Trabalho',
  processo: 'Processo',
  prova: 'Provas',
};

const ORIGEM: Record<string, string> = { escritorio: 'Escritório', pacote: 'Enviada pelo cliente', evento: 'Registro do cliente' };

function categoria(i: ItemDaLinha): string {
  return i.origem === 'evento' ? i.tipo : 'prova';
}

export function LinhaDoTempo({ itens, casoId }: { itens: ItemDaLinha[]; casoId?: number }) {
  const [filtro, setFiltro] = useState<string>('tudo');

  const contagem = useMemo(() => {
    const c: Record<string, number> = { tudo: itens.length, marcos: itens.filter((i) => i.marco).length };
    for (const i of itens) c[categoria(i)] = (c[categoria(i)] ?? 0) + 1;
    return c;
  }, [itens]);

  const grupos = useMemo(() => {
    const visiveis = itens.filter((i) => filtro === 'tudo' || (filtro === 'marcos' ? i.marco : categoria(i) === filtro));
    const out: { ano: string; itens: ItemDaLinha[] }[] = [];
    for (const i of visiveis) {
      const ano = i.data ? i.data.slice(0, 4) : 'Sem data';
      const ultimo = out[out.length - 1];
      if (ultimo && ultimo.ano === ano) ultimo.itens.push(i);
      else out.push({ ano, itens: [i] });
    }
    return out;
  }, [itens, filtro]);

  if (itens.length === 0) {
    return <EmptyState title="Linha do tempo vazia" description="As provas e os registros do cliente entram aqui pela data." />;
  }

  const filtros = [
    ['tudo', 'Tudo'],
    ...Object.keys(CATEGORIA)
      .filter((k) => contagem[k])
      .map((k) => [k, CATEGORIA[k]]),
    ['marcos', 'Só marcos'],
  ] as [string, string][];

  return (
    <div data-contract="linha-do-tempo">
    <Stack gap={3}>
      <Inline gap={2} wrap role="group" aria-label="Filtrar a linha do tempo">
        {filtros.map(([chave, rotulo]) => (
          <Button key={chave} size="sm" variant={filtro === chave ? 'default' : 'outline'} aria-pressed={filtro === chave} onClick={() => setFiltro(chave)}>
            {rotulo} · {contagem[chave] ?? 0}
          </Button>
        ))}
      </Inline>
      <p className="text-xs text-muted-foreground">Marcos em destaque entram no dossiê.</p>

      {grupos.length === 0 ? (
        <EmptyState title="Nada neste filtro" description="Escolha outro filtro para ver os demais itens." />
      ) : (
        grupos.map((g) => (
          <section key={g.ano} aria-label={g.ano}>
            <h3 className="mb-2 font-mono text-sm font-semibold tabular-nums text-muted-foreground">{g.ano}</h3>
            <ol className="space-y-2 border-l border-border pl-4">
              {g.itens.map((i, n) => {
                const titulo =
                  casoId && i.prova_id !== null ? (
                    <Link className="hover:underline" href={`/juridico/escritorio/casos/${casoId}/provas/${i.prova_id}`}>
                      {i.titulo}
                    </Link>
                  ) : (
                    i.titulo
                  );
                return (
                  <li
                    key={`${i.origem}-${i.prova_id ?? 'e'}-${n}`}
                    className={`rounded-lg border bg-card p-3 ${i.marco ? 'border-warning/60' : 'border-border'}`}
                  >
                    <Inline gap={2} align="center" justify="between" wrap>
                      <span className="font-mono text-sm tabular-nums">{i.data ? fmtDataBr(i.data) : 'sem data'}</span>
                      <Inline gap={1}>
                        {i.marco && <Badge variant="warning">marco</Badge>}
                        {i.leitura === 'lida' && <Badge variant="secondary">rascunho da IA</Badge>}
                        <Badge variant="outline">{CATEGORIA[categoria(i)] ?? i.tipo}</Badge>
                      </Inline>
                    </Inline>
                    <p className={`mt-1 text-sm ${i.marco ? 'font-medium' : ''}`}>{titulo}</p>
                    <p className="text-xs text-muted-foreground">
                      {i.origem === 'evento' ? ORIGEM.evento : `${i.tipo} · ${ORIGEM[i.origem] ?? i.origem}`}
                    </p>
                  </li>
                );
              })}
            </ol>
          </section>
        ))
      )}
    </Stack>
    </div>
  );
}
