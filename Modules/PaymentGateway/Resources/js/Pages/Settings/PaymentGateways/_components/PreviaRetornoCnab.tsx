// PreviaRetornoCnab.tsx — antes→depois do arquivo de retorno, antes de aplicar (UC-PGCNAB-12).
//
// Contrato backend: Modules/PaymentGateway/Services/Cnab/CnabRetornoLeitura.php :: previa()
//   (mesma regra do processador; não grava nada). Quem aplica é
//   POST /settings/payment-gateways/{credentialId}/cnab-retorno/{uploadId}/confirmar.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Card } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Inline, Stack } from '@/Components/layout';

export interface PreviaLinha {
  nosso_numero: string;
  cobranca_id: number | null;
  pagador: string | null;
  acao: 'paga' | 'cancelada' | 'registrada' | 'recusada' | 'sem_mudanca' | 'sem_match' | 'erro';
  status_antes: string | null;
  status_depois: string | null;
  valor_cobranca_centavos: number | null;
  valor_arquivo_centavos: number | null;
  valor_divergente: boolean;
  vencida: boolean;
  erro: string | null;
}

export interface Previa {
  erro_leitura: string | null;
  totais: Record<
    | 'paga' | 'cancelada' | 'registrada' | 'vencida' | 'sem_mudanca' | 'sem_match' | 'erro'
    | 'valor_divergente' | 'valor_cobranca_centavos' | 'valor_arquivo_centavos',
    number
  > & { recusada?: number };
  linhas: PreviaLinha[];
  linhas_total: number;
}

interface Props {
  credentialId: number;
  upload: { id: number; arquivo_nome_original: string };
  previa?: Previa;
}

const STATUS: Record<string, string> = {
  pending: 'Pendente', emitida: 'Emitida', paga: 'Paga', vencida: 'Vencida', cancelada: 'Cancelada', erro: 'Com erro',
};
const nomeStatus = (s: string | null) => (s ? STATUS[s] ?? s : '—');

const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const dinheiro = (c: number | null) => (c === null ? '—' : brl.format(c / 100));

function resultado(l: PreviaLinha): string {
  if (l.acao === 'sem_match') return 'Cobrança não encontrada nesta empresa';
  if (l.acao === 'erro') return l.erro ?? 'Não será aplicada';
  if (l.acao === 'sem_mudanca') return 'Nada muda';
  if (l.acao === 'recusada') return `Recusada pelo banco${l.erro ? `: ${l.erro}` : ''}`;
  return `${nomeStatus(l.status_antes)} → ${nomeStatus(l.status_depois)}`;
}

export default function PreviaRetornoCnab({ credentialId, upload, previa }: Props) {
  const [enviando, setEnviando] = useState(false);
  if (!previa) return null;

  const { totais: t, linhas, linhas_total: total, erro_leitura: erroLeitura } = previa;
  const base = `/settings/payment-gateways/${credentialId}/cnab-retorno`;
  const recusadas = t.recusada ?? 0;
  const muda = t.paga + t.cancelada + t.registrada + recusadas > 0;

  const confirmar = () => {
    router.post(`${base}/${upload.id}/confirmar`, {}, {
      onStart: () => setEnviando(true),
      onFinish: () => setEnviando(false),
    });
  };

  return (
    <Card className="p-4" role="region" aria-label="Prévia do retorno">
      <Stack gap={4}>
        <div>
          <h2 className="text-sm font-semibold text-foreground">Confira antes de aplicar</h2>
          <p className="mt-1 text-xs text-muted-foreground">
            {upload.arquivo_nome_original} · {total} linha(s). Nada foi alterado ainda.
          </p>
        </div>

        {erroLeitura ? (
          <p role="alert" className="text-sm text-destructive">
            Não foi possível ler o arquivo: {erroLeitura}. Baixe o retorno de novo no site do banco e envie outra vez.
          </p>
        ) : (
          <>
            <Inline gap={2} wrap data-contract="cnab-previa-totais">
              <Badge variant="success">{t.paga} serão pagas</Badge>
              <Badge variant="neutral">{t.cancelada} serão canceladas</Badge>
              <Badge variant="neutral">{t.registrada} registradas</Badge>
              <Badge variant="neutral">{t.sem_mudanca} sem mudança</Badge>
              {recusadas > 0 && <Badge variant="danger">{recusadas} recusadas pelo banco</Badge>}
              {t.vencida > 0 && <Badge variant="warning">{t.vencida} vencidas</Badge>}
              {t.sem_match > 0 && <Badge variant="warning">{t.sem_match} não encontradas</Badge>}
              {t.erro > 0 && <Badge variant="danger">{t.erro} não serão aplicadas</Badge>}
            </Inline>

            {t.paga > 0 && (
              <p className="text-sm tabular-nums text-foreground">
                Total das cobranças que serão pagas: {dinheiro(t.valor_cobranca_centavos)}. Total recebido no arquivo:{' '}
                {dinheiro(t.valor_arquivo_centavos)}.
              </p>
            )}
            {t.valor_divergente > 0 && (
              <p className="text-sm text-warning-fg">
                {t.valor_divergente} cobrança(s) com valor recebido diferente do valor cobrado. Elas serão marcadas como
                pagas com o valor do arquivo.
              </p>
            )}

            <div className="overflow-x-auto rounded-md border border-border">
              <table className="w-full text-xs tabular-nums">
                <thead className="border-b border-border bg-muted/40 text-left text-muted-foreground">
                  <tr>
                    <th className="px-3 py-2 font-medium">Nosso número</th>
                    <th className="px-3 py-2 font-medium">Pagador</th>
                    <th className="px-3 py-2 font-medium">O que acontece</th>
                    <th className="px-3 py-2 text-right font-medium">Valor cobrado</th>
                    <th className="px-3 py-2 text-right font-medium">Valor recebido</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {linhas.map((l, i) => (
                    <tr key={i}>
                      <td className="px-3 py-2 text-foreground">{l.nosso_numero || '—'}</td>
                      <td className="px-3 py-2 text-muted-foreground">{l.pagador ?? '—'}</td>
                      <td className="px-3 py-2 text-foreground">
                        {resultado(l)}
                        {l.vencida && <span className="text-warning-fg"> · vencimento já passou</span>}
                      </td>
                      <td className="px-3 py-2 text-right text-foreground">{dinheiro(l.valor_cobranca_centavos)}</td>
                      <td className="px-3 py-2 text-right text-foreground">
                        {dinheiro(l.valor_arquivo_centavos)}
                        {l.valor_divergente && <span className="block text-warning-fg">diferente do cobrado</span>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {total > linhas.length && (
              <p className="text-xs text-muted-foreground">
                Mostrando as primeiras {linhas.length} de {total} linhas. Os totais acima são do arquivo inteiro.
              </p>
            )}
            {!muda && <p className="text-sm text-muted-foreground">Este arquivo não muda nenhuma cobrança.</p>}
          </>
        )}

        <Inline gap={2} wrap>
          <Button type="button" onClick={confirmar} disabled={enviando || !!erroLeitura || !muda}>
            {enviando ? 'Aplicando…' : 'Confirmar e aplicar'}
          </Button>
          <Button type="button" variant="ghost" onClick={() => router.visit(base)} disabled={enviando}>
            Agora não
          </Button>
        </Inline>
      </Stack>
    </Card>
  );
}
