// UC-CIDX-51 — busca as mensalidades da Cobrança Recorrente do contato
// (GET /cliente/{id}/mensalidades-json). Separado do componente para o react-refresh.

import { useEffect, useState } from 'react';

export interface NfseDaFatura {
  id: number | null;
  situacao: string;
  numero: string | null;
  url: string | null;
}

export interface FaturaDaMensalidade {
  id: number;
  numero: string | null;
  vencimento: string | null;
  valor: number;
  situacao: string;
  nfse: NfseDaFatura | null;
}

export interface MensalidadeItem {
  id: number;
  plano: string | null;
  valor: number | null;
  valor_origem: 'negociado' | 'plano' | null;
  ciclo: string | null;
  proxima_cobranca: string | null;
  status: string;
  situacao: string;
  tipo_nota: string;
  faturas: FaturaDaMensalidade[];
}

export interface MensalidadesResposta {
  disponivel: boolean;
  assinaturas: MensalidadeItem[];
  busca?: string;
}

export function useMensalidades(contactId?: number) {
  const [resp, setResp] = useState<MensalidadesResposta | null>(null);
  const [falhou, setFalhou] = useState(false);

  useEffect(() => {
    if (!contactId) return;
    let cancelado = false;
    setResp(null);
    setFalhou(false);
    fetch(`/cliente/${contactId}/mensalidades-json`, {
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      credentials: 'same-origin',
    })
      .then((r) => {
        if (!r.ok) throw new Error(`HTTP ${r.status}`);
        return r.json();
      })
      .then((j: MensalidadesResposta) => {
        if (!cancelado) setResp(j && Array.isArray(j.assinaturas) ? j : { disponivel: false, assinaturas: [] });
      })
      .catch(() => {
        if (!cancelado) setFalhou(true);
      });
    return () => {
      cancelado = true;
    };
  }, [contactId]);

  return { resp, falhou, carregando: !!contactId && resp === null && !falhou };
}
