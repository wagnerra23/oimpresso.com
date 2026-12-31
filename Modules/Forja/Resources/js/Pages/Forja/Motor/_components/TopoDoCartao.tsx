// O topo do cartão da decisão, o mesmo no computador e no celular: quem à esquerda, quanto à direita (desce
// quando não cabe) e o atraso logo abaixo do nome. Recado não tem dinheiro em jogo nem atraso.

import type { ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { nomeLegivel } from '@/Lib/nome-legivel';
import { ACAO_RECADO, brl, type Cartao } from './tipos';

export default function TopoDoCartao({ c, antes, nivel: Titulo = 'h3' }: { c: Cartao; antes?: ReactNode; nivel?: 'h2' | 'h3' }) {
  const recado = c.acao === ACAO_RECADO;
  const atraso = recado ? null : c.detalhe.maior_atraso_dias;
  return (
    <Inline wrap gap={4} align="start" justify="between" className="gap-y-1" data-contract="topo-do-cartao">
      <Inline gap={2} align="start" wrap={false} className="min-w-0 flex-1 basis-56">
        {antes}
        <Stack gap={0} className="min-w-0">
          <Titulo className="break-words text-base font-semibold leading-snug">{nomeLegivel(c.titulo)}</Titulo>
          {atraso != null && atraso > 0 && (
            <p className="text-sm font-medium text-destructive-fg">{atraso === 1 ? '1 dia de atraso' : `${atraso} dias de atraso`}</p>
          )}
        </Stack>
      </Inline>
      {!recado && c.rs_em_jogo > 0 && (
        <p className="shrink-0 whitespace-nowrap text-base font-semibold leading-snug tabular-nums md:text-right">
          {brl(c.rs_em_jogo)} <span className="text-xs font-normal text-muted-foreground md:block">em jogo</span>
        </p>
      )}
    </Inline>
  );
}
