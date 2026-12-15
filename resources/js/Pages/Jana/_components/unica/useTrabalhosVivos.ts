// Pergunta ao servidor, de tempos em tempos, como estão as tarefas da Jana. Pede só elas e por fora
// do Inertia: recarregar a tela poderia apagar o que a pessoa está escrevendo.

import { useEffect, useState } from 'react';
import type { TrabalhoDoGerente } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/tipos';

const TRABALHANDO = 30_000;
const PARADA = 120_000;

export function useTrabalhosVivos(daTela: TrabalhoDoGerente[] | undefined): TrabalhoDoGerente[] | undefined {
  const [vivos, setVivos] = useState<{ de: typeof daTela; lista: TrabalhoDoGerente[] } | null>(null);
  // A tela trouxe uma lista nova (a pessoa decidiu algo): ela vale mais que a última pergunta.
  const lista = vivos && vivos.de === daTela ? vivos.lista : daTela;
  const ativo = daTela !== undefined;
  const ritmo = lista?.some((t) => t.estado === 'trabalhando') ? TRABALHANDO : PARADA;

  useEffect(() => {
    if (!ativo) return;
    let vale = true;
    const id = window.setInterval(async () => {
      if (document.visibilityState === 'hidden') return;
      try {
        const r = await fetch('/ia/unica/trabalhos', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const corpo: { trabalhos?: unknown } | null = r.ok ? await r.json() : null;
        if (vale && Array.isArray(corpo?.trabalhos)) setVivos({ de: daTela, lista: corpo.trabalhos as TrabalhoDoGerente[] });
      } catch {
        // sem rede: fica a última lista e tenta de novo na próxima volta
      }
    }, ritmo);
    return () => {
      vale = false;
      window.clearInterval(id);
    };
  }, [ativo, ritmo, daTela]);

  return lista;
}
