// UC-FUNI-46 · A conta recebida em parte que ganhou outro vencimento sai da lista do período, mas o que já entrou
// continua no Recebido dele. Esta linha diz de onde vem esse valor. Só exibe.

import { Stack } from '@/Components/layout';

export interface DeFora {
  valor: number;
  qtd: number;
  /** As primeiras contas; `qtd` conta todas. */
  contas: { id: number; nome: string; vencimento: string; valor: number }[];
}

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string) => iso.split('-').reverse().join('/');

function Linha({ cartao, d }: { cartao: 'Recebido' | 'Pago'; d: DeFora }) {
  const mais = d.qtd - d.contas.length;
  return (
    <p>
      {cartao}: <b className="tabular-nums text-foreground">{brl(d.valor)}</b> {d.qtd === 1 ? 'vêm de uma conta que agora vence' : `vêm de ${d.qtd} contas que agora vencem`} fora deste período:{' '}
      {d.contas.map((c) => `${c.nome} (${dia(c.vencimento)})`).join('; ')}
      {mais > 0 ? ` e mais ${mais}` : ''}.
    </p>
  );
}

export function FinDeFora({ recebido, pago }: { recebido?: DeFora; pago?: DeFora }) {
  if (!recebido && !pago) return null;
  return (
    <Stack gap={1} className="mt-2 text-xs text-muted-foreground" data-contract="recebido-de-fora">
      {recebido && <Linha cartao="Recebido" d={recebido} />}
      {pago && <Linha cartao="Pago" d={pago} />}
    </Stack>
  );
}
