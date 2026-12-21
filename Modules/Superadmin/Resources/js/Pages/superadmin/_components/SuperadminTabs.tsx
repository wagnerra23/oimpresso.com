// SuperadminTabs — as abas do módulo Superadmin, abaixo do PageHeader canon (slot `below`).
//
// [W] 2026-12-21: o dropdown `moduleNav` ao lado do título saiu ("remover o menu") e a navegação
// do módulo passa a ser abas, como no protótipo (`prototipo-ui/cowork/Wagner/superadmin-page.jsx`
// → `SaSubnav` / `SA_ABAS`). A lista não mora aqui: vem dos `ghosts` do item "Super Admin" que o
// `DataController` do módulo publica no menu — o sidebar e as abas leem a mesma fonte (ADR 0180).
// A aba ativa sai da rota (prefixo mais longo), então o detalhe do Usuário 360° acende "Usuário 360°".

import ModuleTabs from '@/Components/shared/ModuleTabs';

export default function SuperadminTabs() {
  return (
    <div className="px-6 pt-3">
      <ModuleTabs modulo={['Super Admin', 'Superadmin']} />
    </div>
  );
}
