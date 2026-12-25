// nota-detalhe.ts — o detalhe da nota que a gaveta busca ao abrir (UC-FNFE-88), repartido entre as
// seções Itens/Cobrança/Eventos/Auditoria (`NotaDrawerDetalhe`) e a sugestão da Jana (`JanaSugere`, UC-FNFE-95).
// Os dados vêm de GET /fiscal/nfe/{id}/detalhe quando a gaveta abre, não com a lista: são três
// consultas e a leitura do XML por nota.

import { useEffect, useState } from 'react';

export interface NotaDetalhe {
  /** `produtoId` só vem nos itens da venda: é o cadastro onde se corrige o NCM (UC-FNFE-95). */
  itens: Array<{ nome: string; codigo: string; qtd: number; unidade: string; valor: number; produtoId?: number }>;
  /** `xml` = itens do documento autorizado; `venda` = a nota ainda não tem XML, vêm da venda. */
  itensOrigem: 'xml' | 'venda' | null;
  eventos: Array<{ id: number; tipo: string; sequencia: number | null; descricao: string; status: string; cstat: number | null; quando: string }>;
  auditoria: Array<{ quando: string; autor: string; acao: string }>;
  /** Cliente da venda, só em nota que a SEFAZ não aceitou. Telefone e e-mail só com o canal liberado (LGPD). */
  cliente?: { id: number; nome: string; telefone: string | null; email: string | null } | null;
  /**
   * Cobrança da venda da nota no Financeiro (UC-FNFE-97), pelo contrato `CobrancaDasVendas`. `null` = nota
   * sem venda. "restrita" = quem não vê contas a receber: sem número nem valor.
   */
  cobranca?: {
    situacao: 'sem_venda' | 'sem_titulo' | 'restrita' | 'sem_valor' | 'aberta' | 'paga';
    titulo?: string;
    valor?: number;
    aberto?: number;
    vencimento?: string;
    href?: string;
  } | null;
  /** Imposto devido a outro estado (GNRE). Sem `href`, a guia sai no portal do próprio estado. */
  guias?: Array<{ nome: string; valor: number; vencimento: string; href: string | null }>;
}

export type DetalheEstado = { fase: 'carregando' } | { fase: 'erro' } | { fase: 'pronto'; dados: NotaDetalhe };

/**
 * Busca o detalhe da nota uma vez por nota aberta. A gaveta reparte o resultado entre estas seções e a
 * sugestão da Jana (UC-FNFE-95), que precisa do produto do item e do cliente. `null` = gaveta fechada.
 */
export function useNotaDetalhe(notaId: number | null): DetalheEstado {
  // O resultado guarda de qual nota ele é: ao trocar de nota com a gaveta aberta, o primeiro desenho
  // já sai "carregando", e não com os itens da nota anterior.
  const [resultado, setResultado] = useState<{ id: number; estado: DetalheEstado } | null>(null);

  useEffect(() => {
    if (notaId === null) return undefined;
    const ctrl = new AbortController();
    const setEstado = (estado: DetalheEstado) => setResultado({ id: notaId, estado });
    fetch(`/fiscal/nfe/${notaId}/detalhe`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      signal: ctrl.signal,
    })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then((dados: NotaDetalhe) => setEstado({ fase: 'pronto', dados }))
      .catch(() => {
        if (!ctrl.signal.aborted) setEstado({ fase: 'erro' });
      });
    return () => ctrl.abort();
  }, [notaId]);

  return resultado && resultado.id === notaId ? resultado.estado : { fase: 'carregando' };
}

