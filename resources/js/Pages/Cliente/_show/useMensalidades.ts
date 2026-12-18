// UC-CLI-SUB-01 — busca as mensalidades da Recorrência do cliente (GET /cliente/{id}/mensalidades-json).
// Em arquivo próprio para o MensalidadesRecorrencia.tsx exportar só componente (react-refresh).

import { useEffect, useState } from 'react';
import type { MensalidadesResposta } from './MensalidadesRecorrencia';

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
