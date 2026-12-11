// PurchaseReturn/Index · gaveta: seções "Estoque" (expedição) e "Acerto no Financeiro" da devolução
// ao fornecedor (onda 7 do roteiro Devolução V3.2). Só mostra: os números chegam em texto do servidor
// (ConsultaDevolucoesCompra::detalhe) e as mudanças são feitas no Financeiro ou pela NF-e.

import { Link } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Grid, Stack } from '@/Components/layout';
import type { AcertoNaGaveta, ExpedicaoNaGaveta } from './acertoCompra';

export function ExpedicaoNaGavetaSecao({ expedicao }: { expedicao: ExpedicaoNaGaveta }) {
  return (
    <section aria-labelledby="gav-expedicao" data-contract="gaveta-expedicao">
      <h3 id="gav-expedicao" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
        Estoque
      </h3>
      <Stack gap={1}>
        <div>
          <Badge variant={expedicao.saiu ? 'info' : 'warning'} dot>
            {expedicao.saiu ? 'Expedida' : 'A expedir'}
          </Badge>
        </div>
        <p>{expedicao.texto}</p>
        {expedicao.locais.length > 0 && (
          <p className="text-xs text-muted-foreground">
            {expedicao.saiu ? 'Saiu de' : 'Vai sair de'}: {expedicao.locais.join(', ')}
            {expedicao.expedida_em ? ` · em ${expedicao.expedida_em}` : ''}
          </p>
        )}
      </Stack>
    </section>
  );
}

export function AcertoNaGavetaSecao({ acerto }: { acerto: AcertoNaGaveta }) {
  const t = acerto.titulo;
  return (
    <section aria-labelledby="gav-acerto" data-contract="gaveta-acerto">
      <h3 id="gav-acerto" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
        Acerto no Financeiro
      </h3>
      <Stack gap={1}>
        <p>
          <strong>{acerto.rotulo}</strong> · <span className="font-mono">{acerto.valor_texto}</span>
          {acerto.desfeita && <span className="text-muted-foreground"> · desfeito no cancelamento</span>}
        </p>
        {t && (
          <Grid asChild cols={2} gap={1}>
            <dl data-contract="acerto-titulo">
              <dt className="text-muted-foreground">Parcela a receber</dt>
              <dd className="text-right">
                <Link href={`/financeiro/unificado?titulo=${t.id}`} className="font-mono font-semibold">
                  {t.numero}
                </Link>
              </dd>
              <dt className="text-muted-foreground">Vencimento</dt>
              <dd className="text-right">{t.vencimento_texto ?? '—'}</dd>
              <dt className="text-muted-foreground">Em aberto</dt>
              <dd className="text-right font-mono">{t.aberto_texto}</dd>
              <dt className="text-muted-foreground">Situação</dt>
              <dd className="text-right">{t.status}</dd>
            </dl>
          </Grid>
        )}
        {acerto.forma && <p className="text-xs text-muted-foreground">Forma: {acerto.forma}</p>}
        {acerto.opcao === 'abater' && !acerto.agrupamento && !acerto.desfeita && (
          <p className="text-xs text-muted-foreground" data-contract="acerto-agrupar">
            Falta agrupar no Financeiro com {acerto.agrupar_com.length > 0 ? acerto.agrupar_com.join(', ') : 'a parcela a pagar da compra'}: o que sobra vira a nova parcela a pagar.
          </p>
        )}
        {acerto.agrupamento && (
          <p className="text-xs text-muted-foreground" data-contract="acerto-agrupamento">
            Agrupada em {acerto.agrupamento.numero}
            {acerto.agrupamento.titulo_numero ? `: nova parcela ${acerto.agrupamento.titulo_numero} de ${acerto.agrupamento.saldo_texto}` : ''}.
          </p>
        )}
        {acerto.opcao === 'credito' && !acerto.desfeita && (
          <p className="text-xs text-muted-foreground">A parcela da compra continua a pagar; o crédito fica de saldo com o fornecedor (adiantamento) e não vence.</p>
        )}
      </Stack>
    </section>
  );
}
