// Apoio das listas simples do módulo Vendas (Cotações, Rascunhos, Assinaturas).
//
// As três telas são o mesmo padrão PT-01 sobre o endpoint DataTables legado, carregado no
// navegador. O PT-01 (memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md §Estados
// obrigatórios e §Atalhos canônicos) pede: esqueleto enquanto carrega, erro de carga com
// "tentar de novo", busca com `/`, J/K + Enter nas linhas e cabeçalho ordenável anunciado.
// Antes desta peça as três mostravam "Carregando…" em texto, e uma falha de rede virava a
// mensagem de lista vazia ("Nenhuma cotação") — o usuário lia "não tem" quando era "não carregou".
//
// Só apresentação: nada aqui calcula valor nem muda o que o servidor manda. A ordenação é da
// lista já carregada, como a busca que as telas já faziam.

import type { ReactNode } from 'react';
import { AlertTriangle, ArrowDown, ArrowUp, ArrowUpDown, RotateCw } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack } from '@/Components/layout';

import type { Ordem } from './listaSimplesHooks';

/** Cabeçalho de coluna ordenável: `scope="col"`, `aria-sort` e botão alcançável por teclado. */
export function CabecalhoOrdenavel<K extends string>({
  rotulo,
  chave,
  ordem,
  onOrdenar,
  alinhar = 'left',
  className = '',
}: {
  rotulo: string;
  chave: K;
  ordem: Ordem<K>;
  onOrdenar: (chave: K) => void;
  alinhar?: 'left' | 'right';
  className?: string;
}) {
  const ativa = ordem?.chave === chave;
  const Icone = !ativa ? ArrowUpDown : ordem.dir === 'asc' ? ArrowUp : ArrowDown;
  const proxima = ativa && ordem.dir === 'asc' ? 'decrescente' : 'crescente';
  return (
    <th
      scope="col"
      aria-sort={ativa ? (ordem.dir === 'asc' ? 'ascending' : 'descending') : 'none'}
      className={`${alinhar === 'right' ? 'text-right' : 'text-left'} py-2 font-medium ${className}`}
    >
      <button
        type="button"
        onClick={() => onOrdenar(chave)}
        title={`Ordenar por ${rotulo.toLowerCase()} (${proxima})`}
        className="inline-flex items-center gap-1 uppercase tracking-wide hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm"
      >
        {rotulo}
        <Icone className={`h-3 w-3 ${ativa ? 'text-foreground' : 'opacity-50'}`} aria-hidden="true" />
      </button>
    </th>
  );
}

/** Esqueleto de tabela enquanto a lista carrega (PT-01 estado 4). */
export function TabelaCarregando({ rotulo, colunas, linhas = 5 }: { rotulo: string; colunas: number; linhas?: number }) {
  return (
    <div role="status" aria-busy="true" aria-live="polite" className="p-4 space-y-3">
      <span className="sr-only">{rotulo}</span>
      {Array.from({ length: linhas }).map((_, i) => (
        <Inline key={i} gap={4} aria-hidden="true">
          {Array.from({ length: colunas }).map((__, c) => (
            <Skeleton key={c} className={`h-4 ${c === 0 ? 'w-20' : 'flex-1'}`} />
          ))}
        </Inline>
      ))}
    </div>
  );
}

/** Erro de carga com o motivo e o botão de tentar de novo (PT-01 estado 6). */
export function ErroAoCarregar({ mensagem, onTentarDeNovo }: { mensagem: string; onTentarDeNovo: () => void }) {
  return (
    <Stack role="alert" gap={3} align="center" className="p-8 text-center">
      <AlertTriangle className="h-6 w-6 text-destructive" aria-hidden="true" />
      <p className="text-sm text-foreground">{mensagem}</p>
      <Button variant="outline" size="sm" onClick={onTentarDeNovo}>
        <RotateCw className="h-3.5 w-3.5 mr-1.5" aria-hidden="true" />
        Tentar de novo
      </Button>
    </Stack>
  );
}

/** Contagem da lista, anunciada a leitor de tela quando a busca muda o resultado. */
export function ContagemLista({ mostrando, total, singular, plural }: { mostrando: number; total: number; singular: string; plural: string }) {
  const nome = total === 1 ? singular : plural;
  return (
    <p className="text-xs text-muted-foreground" aria-live="polite" data-testid="lista-contagem">
      {mostrando === total ? `${total} ${nome}` : `${mostrando} de ${total} ${nome}`}
    </p>
  );
}

/** Dica de atalhos mostrada ao lado da busca. */
export function DicaAtalhos({ children }: { children?: ReactNode }) {
  return (
    <p className="hidden md:block text-xs text-muted-foreground">
      <kbd className="rounded border border-border px-1">/</kbd> buscar ·{' '}
      <kbd className="rounded border border-border px-1">J</kbd>/<kbd className="rounded border border-border px-1">K</kbd> linhas ·{' '}
      <kbd className="rounded border border-border px-1">Enter</kbd> abrir ·{' '}
      <kbd className="rounded border border-border px-1">N</kbd> novo
      {children}
    </p>
  );
}
