// Onda 5 (2026-12-09) · gaveta da ocorrência: a aprovação por valor (alçada) do rascunho acima do
// limite da empresa — quem pediu, quando, e o botão "Aprovar" para quem aprova — e o laudo da
// inspeção de cada item que volta, dado por quem recebe a mercadoria ("Receber mercadoria" leva o
// laudo junto). Avariado vai para Perdas; com a inspeção obrigatória, nenhum item volta sem laudo.
// REGRA MESTRE: a tela só lê; aprovar e receber vão ao servidor.

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { fmtBRL } from './ocorrencia';

export interface AprovacaoGaveta {
  limite: number | null;
  exige: boolean;
  pode_aprovar: boolean;
  pedida_em: string | null;
  aprovada_em: string | null;
  aprovada_total: number | null;
  aprovada: boolean;
}

export interface InspecaoGaveta {
  obrigatoria: boolean;
  condicoes: { valor: string; rotulo: string }[];
}

export interface LaudoDaGaveta {
  condicao: string;
  obs: string;
}

const titulo = 'mb-1 text-xs font-semibold uppercase text-muted-foreground';
const SEM_LAUDO = 'sem_laudo';

export function AprovacaoDaGaveta({
  aprovacao,
  podeAprovar,
  enviando,
  onAprovar,
}: {
  aprovacao: AprovacaoGaveta;
  podeAprovar: boolean;
  enviando: boolean;
  onAprovar: () => void;
}) {
  if (aprovacao.limite === null || (!aprovacao.exige && !aprovacao.aprovada_em)) return null;
  return (
    <section aria-labelledby="gav-aprovacao" data-contract="aprovacao">
      <h3 id="gav-aprovacao" className={titulo}>
        Aprovação
      </h3>
      <Stack gap={1}>
        {aprovacao.aprovada ? (
          <span data-contract="aprovada">
            Aprovada em {fmtData(aprovacao.aprovada_em)} até {fmtBRL(aprovacao.aprovada_total ?? 0)}.
          </span>
        ) : (
          <span>
            Passa do limite de {fmtBRL(aprovacao.limite)}: precisa de aprovação para concluir.
            {aprovacao.aprovada_em ? ' O rascunho foi editado para mais depois da aprovação.' : ''}
            {aprovacao.pedida_em ? ` Pedida em ${fmtData(aprovacao.pedida_em)}.` : ' Ainda não foi pedida.'}
          </span>
        )}
        {podeAprovar && (
          <Inline>
            <Button size="sm" disabled={enviando} onClick={onAprovar} data-contract="aprovar">
              Aprovar devolução
            </Button>
          </Inline>
        )}
      </Stack>
    </section>
  );
}

export function InspecaoDaGaveta({
  inspecao,
  itens,
  laudos,
  onChange,
}: {
  inspecao: InspecaoGaveta;
  itens: { id: number; produto: string }[];
  laudos: Record<number, LaudoDaGaveta>;
  onChange: (itemId: number, laudo: LaudoDaGaveta) => void;
}) {
  if (itens.length === 0) return null;
  return (
    <section aria-labelledby="gav-inspecao" data-contract="inspecao">
      <h3 id="gav-inspecao" className={titulo}>
        Inspeção no recebimento{inspecao.obrigatoria ? ' (obrigatória)' : ''}
      </h3>
      <Stack gap={2}>
        {itens.map((i) => {
          const laudo = laudos[i.id] ?? { condicao: '', obs: '' };
          return (
            <Stack key={i.id} gap={1} data-contract="inspecao-item">
              <strong className="min-w-0 break-words">{i.produto}</strong>
              <Inline gap={2}>
                <Select value={laudo.condicao || SEM_LAUDO} onValueChange={(v) => onChange(i.id, { ...laudo, condicao: v === SEM_LAUDO ? '' : v })}>
                  <SelectTrigger className="h-[32px] w-48" aria-label={`Inspeção de ${i.produto}`}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={SEM_LAUDO}>Sem laudo</SelectItem>
                    {inspecao.condicoes.map((c) => (
                      <SelectItem key={c.valor} value={c.valor}>
                        {c.rotulo}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <Input
                  className="h-[32px] min-w-0 flex-1"
                  placeholder="Observação"
                  aria-label={`Observação da inspeção de ${i.produto}`}
                  maxLength={255}
                  value={laudo.obs}
                  onChange={(e) => onChange(i.id, { ...laudo, obs: e.target.value })}
                />
              </Inline>
            </Stack>
          );
        })}
        {itens.some((i) => laudos[i.id]?.condicao === 'avariado') && (
          <span className="text-xs text-muted-foreground" data-contract="inspecao-avariado">
            Item avariado vai para Perdas, qualquer que seja o depósito do motivo.
          </span>
        )}
      </Stack>
    </section>
  );
}
