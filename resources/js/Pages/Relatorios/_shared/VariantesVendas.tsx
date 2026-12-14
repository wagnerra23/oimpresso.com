// As três leituras do mesmo relatório de vendas por produto (detalhado, agrupado por dia, com a compra de
// origem) eram telas soltas. Esta barra liga as três no topo de cada uma, levando os filtros escolhidos
// (as três aceitam os mesmos parâmetros), para trocar de leitura sem refazer o recorte.
import { router } from '@inertiajs/react';
import SubNav from '@/Components/shared/SubNav';

export type VarianteVendas = 'detalhado' | 'agrupado' | 'com-compra';

const VARIANTES: { valor: VarianteVendas; rotulo: string; url: string }[] = [
  { valor: 'detalhado', rotulo: 'Detalhado', url: '/reports/product-sell-report' },
  { valor: 'agrupado', rotulo: 'Agrupado por dia', url: '/reports/product-sell-grouped-report' },
  { valor: 'com-compra', rotulo: 'Com a compra de origem', url: '/reports/product-sell-report-with-purchase' },
];

export function VariantesVendas({ atual, filtros }: { atual: VarianteVendas; filtros: Record<string, string> }) {
  return (
    <SubNav
      ariaLabel="Leituras do relatório de vendas por produto"
      value={atual}
      onChange={(v) => {
        const destino = VARIANTES.find((x) => x.valor === v);
        if (destino && v !== atual) router.get(destino.url, { tela: 'nova', ...filtros });
      }}
      items={VARIANTES.map((x) => ({ value: x.valor, label: x.rotulo, testId: `variante-${x.valor}` }))}
    />
  );
}
