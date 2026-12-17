// NotaDrawerDetalhe.tsx — Itens, Eventos SEFAZ e Auditoria da gaveta da nota (UC-FNFE-88).
// Forma do `FxNotaDrawer` do protótipo (prototipo-ui/cowork/Wagner/fiscal-page.jsx): cada seção é
// uma `fx-list` com uma linha `fx-list-i` por registro. Os dados vêm de
// GET /fiscal/nfe/{id}/detalhe quando a gaveta abre, não com a lista: são três consultas e a
// leitura do XML por nota.

import { useEffect, useState } from 'react';

import { brl } from '../_lib/fiscal-helpers';

export interface NotaDetalhe {
  itens: Array<{ nome: string; codigo: string; qtd: number; unidade: string; valor: number }>;
  /** `xml` = itens do documento autorizado; `venda` = a nota ainda não tem XML, vêm da venda. */
  itensOrigem: 'xml' | 'venda' | null;
  eventos: Array<{ id: number; tipo: string; sequencia: number | null; descricao: string; status: string; cstat: number | null; quando: string }>;
  auditoria: Array<{ quando: string; autor: string; acao: string }>;
}

type Estado = { fase: 'carregando' } | { fase: 'erro' } | { fase: 'pronto'; dados: NotaDetalhe };

const qtdBr = (q: number) => q.toLocaleString('pt-BR', { maximumFractionDigits: 4 });

export default function NotaDrawerDetalhe({ notaId }: { notaId: number }) {
  const [estado, setEstado] = useState<Estado>({ fase: 'carregando' });

  useEffect(() => {
    const ctrl = new AbortController();
    setEstado({ fase: 'carregando' });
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

  if (estado.fase === 'carregando') {
    return <p className="fx-drawer-hint" role="status">Carregando itens, eventos e auditoria…</p>;
  }
  if (estado.fase === 'erro') {
    return <p className="fx-drawer-hint" role="alert">Não foi possível carregar itens, eventos e auditoria desta nota.</p>;
  }

  const { itens, itensOrigem, eventos, auditoria } = estado.dados;

  return (
    <>
      {itens.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>Itens</h4>
          {itensOrigem === 'venda' && (
            <p className="fx-drawer-hint">Da venda: a nota ainda não tem XML autorizado.</p>
          )}
          <div className="fx-list">
            {itens.map((it, i) => (
              <div className="fx-list-i" key={i}>
                <span><b>{it.nome}</b><br /><code>{it.codigo} · {qtdBr(it.qtd)}×</code></span>
                <span className="mono">{brl(it.valor)}</span>
              </div>
            ))}
          </div>
        </section>
      )}

      {eventos.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>Eventos SEFAZ</h4>
          <div className="fx-list">
            {eventos.map((e) => (
              <div className="fx-list-i" key={e.id}>
                <span>
                  <b>{e.tipo}{e.sequencia ? ` #${e.sequencia}` : ''}</b>
                  {e.descricao && <><br />{e.descricao}</>}
                </span>
                <span>{e.quando}{e.cstat ? ` · cstat ${e.cstat}` : ` · ${e.status}`}</span>
              </div>
            ))}
          </div>
        </section>
      )}

      {auditoria.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>Auditoria</h4>
          <div className="fx-list">
            {auditoria.map((a, i) => (
              <div className="fx-list-i" key={i}>
                <span><b>{a.autor}</b> {a.acao}</span>
                <span>{a.quando}</span>
              </div>
            ))}
          </div>
        </section>
      )}
    </>
  );
}
