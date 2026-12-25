// Rodapé da Lista do POS: os totais e as contagens do filtro inteiro, somados no servidor (UC-POS-01 e UC-POS-10).
import type { ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { SITUACOES_DO_POS, brl, type Contagem, type Meta, type Totals } from './pos';

function Contagens({ titulo, itens, rotulo }: { titulo: string; itens: Contagem[] | undefined; rotulo: (c: Contagem) => string }): ReactNode {
  if (!itens?.length) return null;
  return (
    <Inline gap={2} wrap className="gap-y-1 text-xs text-muted-foreground" role="group" aria-label={titulo}>
      <span>{titulo}:</span>
      {itens.map((c) => (
        <span key={c.chave} className="rounded-md border border-border px-2 py-0.5 text-foreground">
          {rotulo(c)} <b className="tabular-nums">{c.qtd}</b>
        </span>
      ))}
    </Inline>
  );
}

export default function RodapeDoPos({ totals, meta, page, onPagina }: { totals: Totals | null; meta: Meta; page: number; onPagina: (p: number) => void }) {
  return (
    <Stack data-contract="rodape" gap={3} className="border-t border-border px-4 py-3 text-sm">
      <Inline gap={3} wrap>
        <span>
          Total: <b className="tabular-nums">{brl.format(totals?.sum_final_total ?? 0)}</b>
          {' · '}pago <b className="tabular-nums">{brl.format(totals?.sum_total_paid ?? 0)}</b>
          {' · '}em aberto <b className="tabular-nums">{brl.format(totals?.sum_due ?? 0)}</b>
          {(totals?.devolucao_a_acertar ?? 0) !== 0 && <>{' · '}devolução a acertar <b className="tabular-nums">{brl.format(totals?.devolucao_a_acertar ?? 0)}</b></>}
        </span>
        <span className="text-xs text-muted-foreground">soma de todas as páginas do filtro</span>
      </Inline>
      <Contagens titulo="Por situação" itens={totals?.por_situacao} rotulo={(c) => SITUACOES_DO_POS[c.chave] ?? c.chave} />
      <Contagens titulo="Por forma de pagamento" itens={totals?.por_forma} rotulo={(c) => c.rotulo ?? c.chave} />
      <Contagens titulo="Por tipo de serviço" itens={totals?.por_servico} rotulo={(c) => c.rotulo ?? c.chave} />
      <Inline gap={2} className="ml-auto text-xs text-muted-foreground">
        Página {meta.current_page} de {meta.last_page}
        <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => onPagina(page - 1)}>Anterior</Button>
        <Button variant="outline" size="sm" disabled={page >= meta.last_page} onClick={() => onPagina(page + 1)}>Próxima</Button>
      </Inline>
    </Stack>
  );
}
