// @memcofre tela=/oficina-auto/ordens-servico/{id} module=OficinaAuto
// A OS em tela cheia: o mesmo detalhe da gaveta (ServiceOrderRichBody), com o resumo ao lado.
// Forma: prototipo-ui/cowork/Wagner/oficina-os-page.jsx, modo "pagina", aprovado [W] 2026-12-22.
// Contrato em Show.charter.md + Show.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-service-orders-show.md

import type { ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { ServiceOrderRichBody } from '../ProducaoOficina/_components/ServiceOrderRichSheet';
import type { DetalheOs } from './_components/detalhe/tipos';

export default function ServiceOrdersShow({ order }: { order: DetalheOs }) {
  return (
    <>
      <Head title={`OS #${order.id} · Oficina Auto`} />
      <PageHeader title="Oficina Auto" below={<ModuleTabs modulo="Oficina Auto" />} />
      {/* key: trocar de OS recomeça o detalhe do zero */}
      <ServiceOrderRichBody key={order.id} serviceOrderId={order.id} enabled modo="pagina" inicial={order} />
    </>
  );
}

ServiceOrdersShow.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
