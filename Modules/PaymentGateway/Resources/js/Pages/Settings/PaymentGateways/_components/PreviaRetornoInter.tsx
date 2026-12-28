// PreviaRetornoInter.tsx — conferir o retorno do Inter antes de aplicar (UC-PGCNAB-24).
//
// Mesmos dados e mesma rota da prévia dos outros bancos (PreviaRetornoCnab.tsx). O que muda é a ordem: primeiro o
// recusado, com o caminho para corrigir, depois os pagamentos; o que veio certo fica junto numa linha.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import type { Previa, PreviaLinha } from './PreviaRetornoCnab';
import { dinheiro, qtd, separarLinhas, tituloDaPrevia } from '../_lib/arquivos-inter';

type Linha = PreviaLinha & { contato_id?: number | null };

function oQueAcontece(l: Linha): { texto: string; tom?: 'ruim' | 'atencao' } {
  switch (l.acao) {
    case 'paga':
      return l.valor_divergente
        ? { texto: `Pago ${dinheiro(l.valor_arquivo_centavos ?? 0)}, diferente do cobrado`, tom: 'atencao' }
        : { texto: 'Pago: dá baixa' };
    case 'recusada': return { texto: `Recusado${l.erro ? `: ${l.erro}` : ' pelo banco'}`, tom: 'ruim' };
    case 'erro': return { texto: l.erro ?? 'Não será aplicado', tom: 'ruim' };
    case 'sem_match': return { texto: 'Boleto não encontrado nesta empresa', tom: 'atencao' };
    case 'cancelada': return { texto: 'Cancelado' };
    case 'registrada': return l.vencida ? { texto: 'Confirmado, mas o vencimento já passou', tom: 'atencao' } : { texto: 'Confirmado: ganha a linha digitável' };
    default: return { texto: 'Nada muda' };
  }
}

interface Props { credentialId: number; upload: { id: number; arquivo_nome_original: string }; previa?: Previa }

export default function PreviaRetornoInter({ credentialId, upload, previa }: Props) {
  const [enviando, setEnviando] = useState(false);
  const [todas, setTodas] = useState(false);
  if (!previa) return null;

  const { totais: t, linhas, linhas_total: total, erro_leitura: erroLeitura } = previa;
  const base = `/settings/payment-gateways/${credentialId}/cnab-retorno`;
  const recusados = t.recusada ?? 0;
  const muda = t.paga + t.cancelada + t.registrada + recusados > 0;
  const { conferir, certas } = separarLinhas(linhas);
  const visiveis: Linha[] = todas ? [...conferir, ...certas] : conferir;

  const confirmar = () => {
    router.post(`${base}/${upload.id}/confirmar`, {}, { onStart: () => setEnviando(true), onFinish: () => setEnviando(false) });
  };

  return (
    <Card className="p-5 sm:p-6" role="region" aria-label="Conferir o retorno">
      <Stack gap={4}>
        <div>
          <h2 className="text-[17px] font-semibold tracking-tight text-foreground">
            {erroLeitura ? 'Não consegui ler este arquivo' : tituloDaPrevia(previa)}
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            {erroLeitura ? upload.arquivo_nome_original : 'Confira antes de aplicar. Nada foi alterado ainda.'}
          </p>
        </div>

        {erroLeitura ? (
          <p role="alert" className="text-sm text-destructive-fg">{erroLeitura}. Baixe o retorno de novo no site do Inter e traga outra vez.</p>
        ) : (
          <>
            <Inline gap={2} wrap data-contract="inter-previa-totais">
              {t.paga > 0 && <Badge variant="success">{qtd(t.paga, 'pagamento', 'pagamentos')} · {dinheiro(t.valor_arquivo_centavos)}</Badge>}
              {t.registrada > 0 && <Badge variant="success">{qtd(t.registrada, 'confirmado', 'confirmados')}</Badge>}
              {recusados > 0 && <Badge variant="danger">{qtd(recusados, 'recusado', 'recusados')}</Badge>}
              {t.cancelada > 0 && <Badge variant="neutral">{qtd(t.cancelada, 'cancelado', 'cancelados')}</Badge>}
              {t.valor_divergente > 0 && <Badge variant="warning">{qtd(t.valor_divergente, 'valor diferente', 'valores diferentes')}</Badge>}
              {t.sem_match > 0 && <Badge variant="warning">{qtd(t.sem_match, 'não encontrado', 'não encontrados')}</Badge>}
              {t.erro > 0 && <Badge variant="danger">{qtd(t.erro, 'não será aplicado', 'não serão aplicados')}</Badge>}
            </Inline>

            {(visiveis.length > 0 || certas.length > 0) && (
              <div className="overflow-x-auto rounded-md border border-border">
                <table className="w-full text-xs tabular-nums">
                  <thead className="border-b border-border bg-muted/40 text-left text-muted-foreground">
                    <tr>
                      <th className="px-3 py-2 font-medium">Cliente</th>
                      <th className="px-3 py-2 font-medium">O que acontece</th>
                      <th className="px-3 py-2 text-right font-medium">Valor</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {visiveis.map((l, i) => {
                      const { texto, tom } = oQueAcontece(l);
                      return (
                        <tr key={`${l.cobranca_id ?? l.nosso_numero}-${i}`}>
                          <td className="px-3 py-2.5 text-foreground">{l.pagador ?? (l.nosso_numero || '—')}</td>
                          <td className={cn('px-3 py-2.5', tom === 'ruim' ? 'text-destructive-fg' : tom === 'atencao' ? 'text-warning-fg' : 'text-foreground')}>
                            {texto}
                            {l.acao === 'recusada' && l.contato_id && (
                              <a href={`/contacts/${l.contato_id}`} className="ml-3 whitespace-nowrap font-medium text-primary underline-offset-4 hover:underline max-sm:ml-0 max-sm:mt-1 max-sm:block">Corrigir cadastro</a>
                            )}
                          </td>
                          <td className="whitespace-nowrap px-3 py-2.5 text-right text-foreground">{l.valor_cobranca_centavos === null ? '—' : dinheiro(l.valor_cobranca_centavos)}</td>
                        </tr>
                      );
                    })}
                    {!todas && certas.length > 0 && (
                      <tr>
                        <td colSpan={3} className="px-3 py-1 text-muted-foreground">
                          {conferir.length > 0 ? 'mais ' : ''}{qtd(certas.length, 'boleto', 'boletos')} sem nada para corrigir
                          <Button type="button" variant="link" size="sm" onClick={() => setTodas(true)}>Ver todos</Button>
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            )}
            {total > linhas.length && (
              <p className="text-xs text-muted-foreground">Mostrando as primeiras {linhas.length} de {total} linhas. Os totais acima são do arquivo inteiro.</p>
            )}
          </>
        )}

        <Inline gap={2} wrap>
          <Button type="button" className="max-sm:w-full" onClick={confirmar} disabled={enviando || !!erroLeitura || !muda}>
            {enviando ? 'Aplicando…' : t.paga > 0 ? 'Confirmar e dar baixa' : 'Aplicar a confirmação'}
          </Button>
          <Button type="button" variant="ghost" className="max-sm:w-full" onClick={() => router.visit(base)} disabled={enviando}>Agora não</Button>
        </Inline>
      </Stack>
    </Card>
  );
}
