// UC-CLI-SUB-01 — As mensalidades da Cobrança Recorrente na aba Assinaturas da ficha do cliente.
// Fonte: GET /cliente/{id}/mensalidades-json (ContactController::mensalidadesJson →
// Modules/RecurringBilling/Services/AssinaturasDoContato). Desenho: prototipo-ui/cowork/Wagner/
// cliente-drawer760.jsx, sub-aba "subscriptions" (bloco cd-assin).
//
// Sem o pacote da Recorrência ou sem permissão, o servidor responde `disponivel: false` e este
// bloco não aparece (nem o título). Só leitura: "abrir" leva à lista da Recorrência filtrada pelo
// cliente, onde o drawer da assinatura abre.

import { useEffect, useState } from 'react';
import { ExternalLink } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Inline, Stack } from '@/Components/layout';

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

const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

const dataBR = (iso: string | null) => {
  if (!iso) return '—';
  const [a, m, d] = iso.slice(0, 10).split('-');
  return a && m && d ? `${d}/${m}/${a}` : iso;
};

const NOTA_LABEL: Record<string, string> = { nfse: 'NFS-e', nfe: 'NF-e', none: 'sem nota' };

type Tom = 'success' | 'warning' | 'danger' | 'neutral';

const tomDaAssinatura = (status: string): Tom =>
  status === 'active' || status === 'trialing' ? 'success' : status === 'past_due' ? 'danger' : status === 'paused' ? 'warning' : 'neutral';

const tomDaFatura = (situacao: string): Tom =>
  situacao === 'paga' ? 'success' : situacao === 'vencida' ? 'danger' : situacao === 'em aberto' ? 'warning' : 'neutral';

const tomDaNota = (situacao: string): Tom =>
  situacao === 'emitida' ? 'success' : situacao === 'erro' ? 'danger' : situacao === 'pendente' ? 'warning' : 'neutral';

function Pill({ tom, children, testId }: { tom: Tom; children: string; testId?: string }) {
  return (
    <Badge variant={tom} data-testid={testId} className="text-[10px] uppercase tracking-wider">
      {children}
    </Badge>
  );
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

export default function MensalidadesRecorrencia({ resp }: { resp: MensalidadesResposta }) {
  if (!resp.disponivel || resp.assinaturas.length === 0) return null;

  const abrir = `/recurring-billing?q=${encodeURIComponent(resp.busca ?? '')}`;

  return (
    <Stack asChild gap={4} className="p-4">
    <section data-testid="mensalidades-root">
      <h3 className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Cobrança Recorrente</h3>
      {resp.assinaturas.map((a) => (
        <Stack asChild gap={2} key={a.id}>
        <article data-testid="mensalidade-card">
          <Inline wrap gap={3} className="text-xs">
            <Stack gap={0} className="min-w-0 flex-1">
              <span className="text-sm font-medium text-foreground">
                {a.plano ?? (a.valor_origem === 'negociado' ? 'Valor negociado' : 'Assinatura')}
              </span>
              <span className="text-muted-foreground tabular-nums">
                {a.valor !== null ? brl.format(a.valor) : '—'}
                {a.valor_origem === 'negociado' && a.plano ? ' (negociado)' : ''}
                {a.ciclo ? ` · ${a.ciclo}` : ''}
                {a.proxima_cobranca && a.status !== 'canceled' ? ` · próxima cobrança ${dataBR(a.proxima_cobranca)}` : ''}
              </span>
            </Stack>
            <Pill tom={tomDaAssinatura(a.status)} testId="mensalidade-situacao">{a.situacao}</Pill>
            <span className="text-muted-foreground" data-testid="mensalidade-nota">
              Nota: {NOTA_LABEL[a.tipo_nota] ?? a.tipo_nota}
            </span>
            <a
              href={abrir}
              className="inline-flex items-center gap-1 text-primary hover:underline"
              title="Abrir a assinatura na Cobrança Recorrente"
            >
              abrir
              <ExternalLink size={11} aria-hidden />
            </a>
          </Inline>

          {a.faturas.length === 0 ? (
            <div className="rounded-md border border-dashed border-border p-3 text-center text-xs text-muted-foreground">
              Nenhuma fatura gerada ainda.
            </div>
          ) : (
            <table className="w-full table-fixed text-sm">
              <colgroup>
                <col className="w-[24%]" />
                <col className="w-[20%]" />
                <col className="w-[24%]" />
                <col />
              </colgroup>
              <thead className="bg-muted/50">
                <tr className="border-b border-border">
                  <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Vencimento</th>
                  <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Valor</th>
                  <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Situação</th>
                  <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">NFS-e</th>
                </tr>
              </thead>
              <tbody>
                {a.faturas.map((f) => (
                  <tr key={f.id} className="border-b border-border" data-testid="mensalidade-fatura">
                    <td className="px-3 py-2 text-xs tabular-nums text-muted-foreground">{dataBR(f.vencimento)}</td>
                    <td className="px-3 py-2 text-right text-xs tabular-nums text-foreground">{brl.format(f.valor)}</td>
                    <td className="px-3 py-2 text-xs">
                      <Pill tom={tomDaFatura(f.situacao)}>{f.situacao}</Pill>
                    </td>
                    <td className="px-3 py-2 text-xs">
                      {f.nfse === null ? (
                        <span className="text-muted-foreground">—</span>
                      ) : f.nfse.url ? (
                        <a href={f.nfse.url} className="inline-flex items-center gap-1 text-primary hover:underline" data-testid="mensalidade-nfse-link">
                          {f.nfse.situacao}
                          {f.nfse.numero ? ` nº ${f.nfse.numero}` : ''}
                          <ExternalLink size={11} aria-hidden />
                        </a>
                      ) : (
                        <Pill tom={tomDaNota(f.nfse.situacao)}>{f.nfse.situacao}</Pill>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </article>
        </Stack>
      ))}
    </section>
    </Stack>
  );
}
