// As cinco leituras do mesmo relatório de vendas por produto, as abas da versão clássica: detalhado, com a compra de
// origem, por dia, por categoria e por marca. Esta barra liga as cinco no topo de cada uma, levando os filtros
// escolhidos (todas aceitam os mesmos parâmetros), para trocar de leitura sem refazer o recorte.
import { router } from '@inertiajs/react';
import SubNav from '@/Components/shared/SubNav';

export type VarianteVendas = 'detalhado' | 'agrupado' | 'com-compra' | 'categoria' | 'marca';

const VARIANTES: { valor: VarianteVendas; rotulo: string; url: string; group_by?: string }[] = [
  { valor: 'detalhado', rotulo: 'Detalhado', url: '/reports/product-sell-report' },
  { valor: 'com-compra', rotulo: 'Com a compra de origem', url: '/reports/product-sell-report-with-purchase' },
  { valor: 'agrupado', rotulo: 'Agrupado por dia', url: '/reports/product-sell-grouped-report' },
  { valor: 'categoria', rotulo: 'Por categoria', url: '/reports/product-sell-grouped-by', group_by: 'category' },
  { valor: 'marca', rotulo: 'Por marca', url: '/reports/product-sell-grouped-by', group_by: 'brand' },
];

export function VariantesVendas({ atual, filtros }: { atual: VarianteVendas; filtros: Record<string, string | undefined> }) {
  return (
    <div className="print:hidden">
      <SubNav
        ariaLabel="Leituras do relatório de vendas por produto"
        value={atual}
        onChange={(v) => {
          const destino = VARIANTES.find((x) => x.valor === v);
          if (destino && v !== atual) router.get(destino.url, { tela: 'nova', ...(destino.group_by ? { group_by: destino.group_by } : {}), ...filtros });
        }}
        items={VARIANTES.map((x) => ({ value: x.valor, label: x.rotulo, testId: `variante-${x.valor}` }))}
      />
    </div>
  );
}
