// SuperadminTabs — as abas das telas da PLATAFORMA, abaixo do PageHeader canon (slot `below`).
//
// [W] 2026-12-22: PLATAFORMA tem 8 itens no sidebar e as telas irmãs são abas dentro deles. A lista
// vem dos `ghosts` do item "Super Admin" que o `DataController` do Superadmin publica: `area` diz a
// que item a tela pertence, e o `ModuleTabs` mostra só as da área aberta. Quem não é superadmin não
// tem o item no menu, então não vê aba nenhuma. Substitui as 6 abas do hub /plataforma.

import ModuleTabs from '@/Components/shared/ModuleTabs';

export default function SuperadminTabs() {
  return (
    <div className="px-6 pt-3 empty:hidden">
      <ModuleTabs modulo={['Super Admin', 'Superadmin']} />
    </div>
  );
}
