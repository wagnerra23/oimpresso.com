// FiscalSplitCard — notas fiscais da OS por natureza (US-OFICINA-042): peça vira NF-e, mão de obra
// e serviço viram NFS-e. Só mostra a divisão; quem emite é a venda que a OS gera (ADR 0192).

import { Inline } from '@/Components/layout';
import type { ServiceOrderItemDto } from './ServiceOrderItemRow';
import Secao from './detalhe/Secao';
import { reais } from './detalhe/tipos';

interface Props {
  items: ServiceOrderItemDto[];
  /** O serviço já foi concluído e a venda existe. */
  faturada: boolean;
}

const soma = (itens: ServiceOrderItemDto[]) => itens.reduce((s, i) => s + (Number(i.valor_total) || 0), 0);

export default function FiscalSplitCard({ items, faturada }: Props) {
  if (items.length === 0) return null;
  const linhas: Array<[string, number]> = [
    ['Peças (NF-e)', soma(items.filter((i) => i.tipo === 'peca'))],
    ['Mão de obra (NFS-e)', soma(items.filter((i) => i.tipo === 'mao_obra' || i.tipo === 'servico_terceiro'))],
  ];

  return (
    <Secao titulo="Notas fiscais">
      <dl>
        {linhas.map(([rotulo, valor]) => (
          <Inline key={rotulo} justify="between" className="py-1">
            <dt className="text-muted-foreground">{rotulo}</dt>
            <dd className="tabular-nums text-foreground">{reais(valor)}</dd>
          </Inline>
        ))}
      </dl>
      <p className="mt-1.5 text-muted-foreground">
        {faturada ? 'Emita pela venda desta OS.' : 'Emitidas pela venda, depois que o serviço fica pronto.'}
      </p>
    </Secao>
  );
}
