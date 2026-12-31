// FinAuditTrail — histórico REAL do título na gaveta da Visão Unificada.
//
// Lê `GET /financeiro/unificado/{id}/audit` (UnificadoController::auditTrail), que devolve
// as linhas do registro de atividades do título, só da empresa do usuário:
//   { entries: [{ id, when, when_iso, who, action, event, diff?: { field, from, to } }], total }
//
// Antes (Onda 5 R1) a lista era INVENTADA a partir do id da linha — "edições de valor" e
// "conciliações" que nunca aconteceram, assinadas por uma pessoa do time. Isso gerava
// pergunta de suporte ("quem mudou o valor?"). Agora: o que o servidor registrou, ou
// "Nenhuma alteração registrada". Nunca fabricar evento.

import { useEffect, useState } from 'react';

export interface FinAuditEntry {
  id: number | string;
  when: string | null;
  when_iso?: string | null;
  who: string;
  action: string;
  event?: string | null;
  /** Frase pronta do servidor (receber, desfazer com o motivo); quando vem, vale no lugar da mudança de campo. */
  texto?: string | null;
  diff?: { field: string; from: unknown; to: unknown };
}

type Estado =
  | { fase: 'carregando' }
  | { fase: 'erro' }
  | { fase: 'ok'; entries: FinAuditEntry[] };

// Campos que o título registra (Titulo::getActivitylogOptions → logOnly).
const CAMPO_LABEL: Record<string, string> = {
  status: 'Situação',
  valor_total: 'Valor',
  valor_aberto: 'Valor em aberto',
  vencimento: 'Vencimento',
  cliente_id: 'Cliente',
};

const STATUS_LABEL: Record<string, string> = {
  aberto: 'em aberto',
  parcial: 'pago em parte',
  quitado: 'quitado',
  cancelado: 'cancelado',
};

const ACAO_LABEL: Record<string, string> = {
  criou: 'criou',
  editou: 'alterou',
  deletou: 'excluiu',
};

function brl(v: unknown): string {
  const n = typeof v === 'number' ? v : Number(v);
  if (v === null || v === undefined || v === '' || Number.isNaN(n)) return '—';
  return n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function dataBr(v: unknown): string {
  if (typeof v !== 'string' || v === '') return '—';
  const m = v.match(/^(\d{4})-(\d{2})-(\d{2})/);
  return m ? `${m[3]}/${m[2]}/${m[1]}` : v;
}

function valorDoCampo(field: string, v: unknown): string {
  if (field === 'valor_total' || field === 'valor_aberto') return brl(v);
  if (field === 'vencimento') return dataBr(v);
  if (field === 'status') return typeof v === 'string' ? (STATUS_LABEL[v] ?? v) : '—';
  return '';
}

/** Texto curto da mudança, ou null quando não há o que mostrar sem expor código interno. */
export function descreverMudanca(diff: FinAuditEntry['diff']): string | null {
  if (!diff || !diff.field) return null;
  const rotulo = CAMPO_LABEL[diff.field];
  if (!rotulo) return null;
  if (diff.field === 'cliente_id') return 'Cliente alterado';
  return `${rotulo}: ${valorDoCampo(diff.field, diff.from)} → ${valorDoCampo(diff.field, diff.to)}`;
}

function acaoLegivel(action: string): string {
  return ACAO_LABEL[action] ?? 'alterou';
}

interface FinAuditTrailProps {
  tituloId: number;
  /** Muda quando a conta muda (situação, valor): o histórico é lido de novo com a gaveta aberta. */
  versao?: string;
}

export function FinAuditTrail({ tituloId, versao }: FinAuditTrailProps) {
  const [estado, setEstado] = useState<Estado>({ fase: 'carregando' });

  useEffect(() => {
    let cancelado = false;
    setEstado({ fase: 'carregando' });
    (async () => {
      try {
        const resp = await fetch(`/financeiro/unificado/${tituloId}/audit`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
        });
        if (!resp.ok) throw new Error(String(resp.status));
        const data = await resp.json();
        if (cancelado) return;
        setEstado({ fase: 'ok', entries: Array.isArray(data?.entries) ? data.entries : [] });
      } catch {
        if (!cancelado) setEstado({ fase: 'erro' });
      }
    })();
    return () => { cancelado = true; };
  }, [tituloId, versao]);

  return (
    <div className="fin-audit" data-contract="historico-titulo">
      <div className="fin-audit-h">
        <h4>Histórico</h4>
        {estado.fase === 'ok' && estado.entries.length > 0 && (
          <small>
            {estado.entries.length} {estado.entries.length === 1 ? 'alteração' : 'alterações'}
          </small>
        )}
      </div>

      {estado.fase === 'carregando' && (
        <p className="text-[12.5px] text-muted-foreground" role="status">Carregando histórico…</p>
      )}

      {estado.fase === 'erro' && (
        <p className="text-[12.5px] text-muted-foreground" role="alert">
          Não foi possível carregar o histórico agora. Feche e abra o título de novo em instantes.
        </p>
      )}

      {estado.fase === 'ok' && estado.entries.length === 0 && (
        <p className="text-[12.5px] text-muted-foreground">Nenhuma alteração registrada.</p>
      )}

      {estado.fase === 'ok' && estado.entries.length > 0 && (
        <ul className="fin-audit-list">
          {estado.entries.map((e) => {
            const mudanca = e.texto || descreverMudanca(e.diff);
            return (
              <li key={e.id} className="fin-audit-row">
                <span className="fin-audit-ic" aria-hidden>·</span>
                <div className="fin-audit-body">
                  <header>
                    <b>{e.who}</b>
                    {!e.texto && <span className="fin-audit-action">{acaoLegivel(e.action)}</span>}
                    {e.when && <time dateTime={e.when_iso ?? undefined}>{e.when}</time>}
                  </header>
                  {mudanca && <p>{mudanca}</p>}
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}

export default FinAuditTrail;
