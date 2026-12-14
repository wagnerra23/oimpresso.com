// Hooks e constantes de apoio das listas simples do módulo Vendas (Cotações, Rascunhos, Assinaturas).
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

import { useCallback, useEffect, useMemo, useState, type RefObject } from 'react';

export type Direcao = 'asc' | 'desc';
export type Ordem<K extends string> = { chave: K; dir: Direcao } | null;

/** Ordena a lista carregada pela coluna escolhida. Sem coluna, mantém a ordem do servidor. */
export function useOrdenacao<T, K extends string>(
  linhas: T[],
  valores: Record<K, (l: T) => string | number>,
) {
  const [ordem, setOrdem] = useState<Ordem<K>>(null);

  const ordenadas = useMemo(() => {
    if (!ordem) return linhas;
    const pegar = valores[ordem.chave];
    const fator = ordem.dir === 'asc' ? 1 : -1;
    return [...linhas].sort((a, b) => {
      const va = pegar(a);
      const vb = pegar(b);
      if (typeof va === 'number' && typeof vb === 'number') return (va - vb) * fator;
      return String(va).localeCompare(String(vb), 'pt-BR', { numeric: true, sensitivity: 'base' }) * fator;
    });
    // `valores` é um objeto literal recriado a cada render; a ordem só depende da chave escolhida.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [linhas, ordem]);

  const alternar = useCallback((chave: K) => {
    setOrdem((atual) =>
      atual && atual.chave === chave ? { chave, dir: atual.dir === 'asc' ? 'desc' : 'asc' } : { chave, dir: 'asc' },
    );
  }, []);

  return { ordenadas, ordem, alternar };
}

/**
 * Atalhos de teclado da lista (PT-01): `/` põe o foco na busca; J/K andam entre as linhas;
 * Enter numa linha abre o registro. Fora de campo de texto e sem tecla modificadora, para não
 * brigar com o que o usuário digita.
 */
export function useAtalhosLista({
  busca,
  tabela,
  onAbrir,
}: {
  busca: RefObject<HTMLInputElement | null>;
  tabela: RefObject<HTMLTableSectionElement | null>;
  onAbrir: (id: string) => void;
}) {
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      const alvo = e.target as HTMLElement | null;
      if (
        alvo instanceof HTMLInputElement ||
        alvo instanceof HTMLTextAreaElement ||
        alvo instanceof HTMLSelectElement ||
        alvo?.isContentEditable
      ) {
        return;
      }
      if (e.metaKey || e.ctrlKey || e.altKey) return;

      if (e.key === '/') {
        e.preventDefault();
        busca.current?.focus();
        return;
      }

      const linhas = Array.from(tabela.current?.querySelectorAll<HTMLTableRowElement>('tr[data-linha]') ?? []);
      if (linhas.length === 0) return;
      const atual = linhas.findIndex((l) => l === document.activeElement);

      if (e.key === 'j' || e.key === 'k') {
        e.preventDefault();
        const prox = e.key === 'j' ? Math.min(atual + 1, linhas.length - 1) : Math.max(atual - 1, 0);
        linhas[atual === -1 ? 0 : prox]?.focus();
        return;
      }
      if (e.key === 'Enter' && atual !== -1) {
        e.preventDefault();
        onAbrir(linhas[atual]?.dataset.linha ?? '');
      }
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [busca, tabela, onAbrir]);
}

/** Classe da linha focável: foco visível do PT-01 (estado 5). */
export const CLASSE_LINHA_FOCAVEL =
  'outline-none focus-visible:bg-accent/40 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring';

