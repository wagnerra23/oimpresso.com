// As duas leituras do relatório de atendentes, as abas da versão clássica: pedidos (uma linha por venda) e itens.
import { router } from '@inertiajs/react';
import SubNav from '@/Components/shared/SubNav';

const VARIANTES = [
  { valor: 'pedidos', rotulo: 'Pedidos', url: '/reports/service-staff-report' },
  { valor: 'itens', rotulo: 'Itens dos pedidos', url: '/reports/service-staff-line-orders' },
] as const;

export function VariantesAtendentes({ atual, filtros }: { atual: 'pedidos' | 'itens'; filtros: Record<string, string> }) {
  return (
    <div className="print:hidden">
      <SubNav
        ariaLabel="Leituras do relatório de atendentes"
        value={atual}
        onChange={v => {
          const destino = VARIANTES.find(x => x.valor === v);
          if (destino && v !== atual) router.get(destino.url, { tela: 'nova', ...filtros });
        }}
        items={VARIANTES.map(x => ({ value: x.valor, label: x.rotulo, testId: `variante-${x.valor}` }))}
      />
    </div>
  );
}
