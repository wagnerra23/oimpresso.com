// Onda 4 · gaveta da ocorrência: o que a refação e o abatimento geraram — as OS de retrabalho (com a
// etapa em que estão), a venda nova em rascunho da refação cobrável e a Nota de Crédito (ou o aviso de
// que o abatimento ficou só no financeiro). "Gerar documentos pendentes" refaz o que falhou na
// conclusão (POST /vendas/devolucoes/{id}/documentos, idempotente).

import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { toast } from 'sonner';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { enviar, fmtBRL } from './ocorrencia';

export interface RefacaoGaveta {
  tipo: 'garantia' | 'cobravel' | null;
  motivo: string | null;
  ordens: { item_id: number; ordem_id: number | null; situacao: string | null; quantidade: number }[];
  venda: { id: number; numero: string; status: string; total: number } | null;
  /** Venda vinda de OS da Oficina ou do Reparo: a refação abre uma OS nova no próprio módulo. */
  os_setor?: { modulo: string; rotulo: string; id: number; numero: string; situacao: string; url: string | null } | null;
  pendente: boolean;
}

export interface NotaCreditoGaveta {
  modo: 'nota' | 'financeiro' | 'bloqueado';
  motivo: string | null;
  emitida: { id: number; numero: string; serie: string; status: string; chave: string | null } | null;
  recusa: string | null;
  pendente: boolean;
}

const STATUS_NOTA: Record<string, string> = {
  autorizada: 'Autorizada',
  pendente: 'Pendente',
  enviando: 'Enviando',
  contingencia: 'Contingência',
};

const titulo = 'mb-1 text-xs font-semibold uppercase text-muted-foreground';

export function RefazerAbaterDaGaveta({
  ocorrenciaId,
  refacao,
  notaCredito,
  produtos,
  podeGerar,
  onMudou,
}: {
  ocorrenciaId: number;
  refacao: RefacaoGaveta | null;
  notaCredito: NotaCreditoGaveta | null;
  produtos: Record<number, string>;
  podeGerar: boolean;
  onMudou: () => void;
}) {
  const [enviando, setEnviando] = useState(false);
  if (!refacao && !notaCredito) return null;

  const gerar = async () => {
    setEnviando(true);
    const r = await enviar(`/vendas/devolucoes/${ocorrenciaId}/documentos`, 'POST');
    setEnviando(false);
    if (r.ok) toast.success(r.mensagem);
    else toast.error(r.mensagem);
    onMudou();
  };

  return (
    <Stack gap={4}>
      {refacao && (
        <section aria-labelledby="gav-refacao" data-contract="refacao">
          <h3 id="gav-refacao" className={titulo}>
            Refação
          </h3>
          <p className="text-xs text-muted-foreground">
            {refacao.tipo === 'cobravel' ? (refacao.os_setor ? 'Cobrável · na própria OS' : 'Cobrável · venda nova') : 'Garantia · sem cobrança'}
            {refacao.motivo ? ` · ${refacao.motivo}` : ''}
          </p>
          {refacao.os_setor && (
            <p className="text-xs" data-contract="refacao-os-setor">
              OS de garantia na {refacao.os_setor.rotulo}{' '}
              {refacao.os_setor.url ? (
                <Link href={refacao.os_setor.url} className="font-mono font-semibold">
                  {refacao.os_setor.numero}
                </Link>
              ) : (
                <span className="font-mono font-semibold">{refacao.os_setor.numero}</span>
              )}
              {refacao.os_setor.situacao ? ` · ${refacao.os_setor.situacao}` : ''}
            </p>
          )}
          <ul className="divide-y divide-[var(--border-2)]">
            {refacao.ordens.map((o) => (
              <li key={o.item_id} className="py-1.5" data-contract="refacao-os">
                <Inline justify="between" gap={2}>
                  <span className="min-w-0 break-words">
                    {produtos[o.item_id] ?? 'Item'} · {fmtQtd(o.quantidade)}
                  </span>
                  {o.ordem_id ? (
                    <Link href={`/producao/ordens/${o.ordem_id}`} className="font-mono text-xs">
                      OS {o.ordem_id}
                      {o.situacao ? ` · ${o.situacao}` : ''}
                    </Link>
                  ) : (
                    <Badge variant="warning">OS pendente</Badge>
                  )}
                </Inline>
              </li>
            ))}
          </ul>
          {refacao.tipo === 'cobravel' &&
            !refacao.os_setor &&
            (refacao.venda ? (
              <p className="text-xs" data-contract="refacao-venda">
                Venda nova{' '}
                <Link href={`/sells/${refacao.venda.id}/edit`} className="font-mono font-semibold">
                  #{refacao.venda.numero}
                </Link>{' '}
                · {refacao.venda.status === 'draft' ? 'rascunho' : refacao.venda.status} · {fmtBRL(refacao.venda.total)}
              </p>
            ) : (
              <p className="text-xs text-warning-fg">A venda nova da refação ainda não foi criada.</p>
            ))}
        </section>
      )}

      {notaCredito && (
        <section aria-labelledby="gav-nc" data-contract="nota-credito">
          <h3 id="gav-nc" className={titulo}>
            {notaCredito.modo === 'financeiro' ? 'Abatimento' : 'Nota de Crédito'}
          </h3>
          {notaCredito.emitida ? (
            <Stack gap={1}>
              <Inline gap={2}>
                <Badge variant={notaCredito.emitida.status === 'autorizada' ? 'success' : 'warning'}>{STATUS_NOTA[notaCredito.emitida.status] ?? notaCredito.emitida.status}</Badge>
                <span className="font-mono">
                  nº {notaCredito.emitida.numero} · série {notaCredito.emitida.serie}
                </span>
              </Inline>
              {notaCredito.emitida.chave && <span className="break-all font-mono text-xs text-muted-foreground">{notaCredito.emitida.chave}</span>}
            </Stack>
          ) : (
            <Stack gap={1}>
              <p className="text-xs text-muted-foreground">
                {notaCredito.modo === 'financeiro'
                  ? (notaCredito.motivo ?? 'O abatimento ficou só no financeiro, sem documento fiscal.')
                  : notaCredito.modo === 'bloqueado'
                    ? (notaCredito.motivo ?? 'A Nota de Crédito está bloqueada para esta venda.')
                    : 'A Nota de Crédito ainda não saiu.'}
              </p>
              {notaCredito.recusa && (
                <p className="text-xs text-destructive" data-contract="nota-credito-recusa">
                  Última tentativa: {notaCredito.recusa}
                </p>
              )}
            </Stack>
          )}
        </section>
      )}

      {podeGerar && (
        <Button size="sm" variant="outline" disabled={enviando} onClick={gerar} data-contract="gerar-documentos">
          Gerar documentos pendentes
        </Button>
      )}
    </Stack>
  );
}
