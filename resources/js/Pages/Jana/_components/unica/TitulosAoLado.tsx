// Os títulos de uma decisão ao lado da conversa (UC-JUNICA-97): uma linha por título, com o número, o
// vencimento e o valor. Tocar numa linha abre aquele título na sua aba. Cada linha é lida pela mesma porta da
// ficha (UC-JUNICA-16), que confere empresa e permissão: o que a pessoa não pode ver não aparece aqui.

import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import type { RegistroAberto } from './abas';
import { MolduraDoLado } from './MolduraDoLado';

type Campo = { chave: string; rotulo: string; valor: string };
type Linha = { estado: 'sem' } | { estado: 'falhou' } | { estado: 'ok'; titulo: string; campos: Campo[] };

/** Quantas linhas lê por vez: cada uma é um pedido ao servidor. */
const POR_VEZ = 10;

const ler = (id: number, signal: AbortSignal): Promise<Linha> =>
  fetch(`/ia/unica/ficha/titulo/${id}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal })
    .then(async (r): Promise<Linha> => {
      if (!r.ok) return { estado: r.status === 404 ? 'sem' : 'falhou' };
      const f = (await r.json()) as { titulo: string; campos: Campo[] };
      return { estado: 'ok', titulo: f.titulo, campos: f.campos };
    })
    .catch((): Linha => ({ estado: 'falhou' }));

export default function TitulosAoLado({
  registro,
  onAbrir,
  onFechar,
  onVoltar,
  abas,
  semCabecalho,
  porCima,
  focoVez,
  releitura = 0,
}: {
  /** A aba da lista: `itens` são os ids dos títulos. */
  registro: RegistroAberto;
  onAbrir: (r: RegistroAberto) => void;
  onFechar: () => void;
  onVoltar?: () => void;
  abas?: ReactNode;
  semCabecalho?: boolean;
  porCima?: boolean;
  focoVez?: number;
  /** Muda quando a conversa desfez algo: relê as linhas. */
  releitura?: number;
}) {
  const [linhas, setLinhas] = useState<Record<number, Linha>>({});
  const [ate, setAte] = useState(POR_VEZ);
  const [vez, setVez] = useState(0);
  const itens = registro.itens ?? [];
  const chave = itens.join(',');
  const lidos = itens.slice(0, ate);

  // Outra lista na mesma aba, "tentar de novo" ou um desfazer: larga o que estava lendo e começa do zero.
  const leitura = useRef({ parar: new AbortController(), pedidos: new Set<number>() });
  useEffect(() => {
    const parar = new AbortController();
    leitura.current = { parar, pedidos: new Set() };
    setLinhas({});
    return () => parar.abort();
  }, [chave, vez, releitura]);
  // Cada linha à vista é pedida uma vez só: o "Mostrar mais" não relê nem interrompe as anteriores.
  useEffect(() => {
    const { parar, pedidos } = leitura.current;
    chave.split(',').filter(Boolean).map(Number).slice(0, ate).forEach((id) => {
      if (pedidos.has(id)) return;
      pedidos.add(id);
      void ler(id, parar.signal).then((l) => {
        if (!parar.signal.aborted) setLinhas((m) => ({ ...m, [id]: l }));
      });
    });
  }, [chave, ate, vez, releitura]);

  const estado = (e: Linha['estado']) => lidos.filter((id) => linhas[id]?.estado === e).length;
  const escondidos = estado('sem');
  const falhas = estado('falhou');
  const faltam = itens.length - lidos.length;

  return (
    <MolduraDoLado titulo={registro.rotulo} onVoltar={onVoltar} onFechar={onFechar} abas={abas} semCabecalho={semCabecalho} porCima={porCima} focoVez={focoVez}>
      <Stack gap={3} className="text-sm" data-contract="titulos-ao-lado">
        {lidos.length > escondidos + falhas && (
          <ul aria-label="Títulos desta decisão" className="divide-y divide-border overflow-hidden rounded-lg border border-border">
            {lidos.map((id) => {
              const l = linhas[id];
              if (!l) {
                return (
                  <li key={id} aria-busy="true" className="px-3.5 py-3">
                    <Skeleton className="h-9 w-full" />
                  </li>
                );
              }
              if (l.estado !== 'ok') return null;
              const campo = (c: string) => l.campos.find((x) => x.chave === c);
              const vencimento = campo('vencimento');
              const parcela = campo('parcela');
              return (
                <li key={id}>
                  <Button
                    variant="ghost"
                    className="h-auto min-h-11 w-full justify-between gap-3 rounded-none px-3.5 py-2.5 text-left font-normal"
                    onClick={() => onAbrir({ tipo: 'titulo', id, rotulo: l.titulo, valor: null, destaque: 'vencimento' })}
                  >
                    <span className="min-w-0">
                      <span className="block truncate font-medium">{l.titulo}</span>{' '}
                      <span className="block truncate text-xs text-muted-foreground">
                        {[vencimento && `${vencimento.rotulo} ${vencimento.valor}`, parcela && `parcela ${parcela.valor}`].filter(Boolean).join(' · ')}
                      </span>
                    </span>{' '}
                    <span className="shrink-0 tabular-nums">{campo('valor')?.valor}</span>
                  </Button>
                </li>
              );
            })}
          </ul>
        )}
        {escondidos > 0 && (
          <p role="status" className="text-muted-foreground">
            {escondidos === itens.length
              ? 'Não encontrei estes títulos, ou você não pode vê-los.'
              : `${escondidos === 1 ? '1 título não aparece' : `${escondidos} títulos não aparecem`}: não encontrei, ou você não pode ver.`}
          </p>
        )}
        {falhas > 0 && (
          <>
            <p role="alert">{falhas === 1 ? 'Não consegui abrir 1 título agora.' : `Não consegui abrir ${falhas} títulos agora.`}</p>
            <Inline>
              <Button size="sm" variant="outline" onClick={() => setVez((v) => v + 1)}>
                Tentar de novo
              </Button>
            </Inline>
          </>
        )}
        {faltam > 0 && (
          <Inline>
            <Button size="sm" variant="ghost" className="min-h-11 md:min-h-8" onClick={() => setAte((n) => n + POR_VEZ)}>
              Mostrar mais {Math.min(faltam, POR_VEZ)}
            </Button>
          </Inline>
        )}
      </Stack>
    </MolduraDoLado>
  );
}
