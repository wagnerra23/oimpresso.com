// @memcofre
//   tela: /connector/avisos
//   module: Connector
//   stories: US-CONN-021
//   permissao: administrador da empresa, com `avisos_proprios` liberado pela plataforma
//
// Charter: ./Avisos.charter.md · Casos: ./Avisos.casos.md
// A mesma aba Webhooks do painel da plataforma, para o administrador cuidar dos destinos da própria empresa.
import { useEffect, useState, type ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { WebhooksAba, type EventoDeAviso, type SegredoDoDestino, type Webhooks } from './_components/WebhooksAba';

interface Props { webhooks: Webhooks; webhook_eventos: EventoDeAviso[]; webhook_segredo: SegredoDoDestino | null; empresa: { id: number; nome: string } }

function Avisos({ webhooks, webhook_eventos, webhook_segredo, empresa }: Props) {
  // O segredo aparece uma vez e sai da página guardada no navegador na hora.
  const [segredo, setSegredo] = useState<SegredoDoDestino | null>(webhook_segredo);
  useEffect(() => {
    if (webhook_segredo) { setSegredo(webhook_segredo); router.replaceProp('webhook_segredo', null); }
  }, [webhook_segredo]);

  return (
    <div className="pb-8" data-contract="avisos-a-sistemas">
      <PageHeader title="Avisos a outros sistemas" subtitle="Outro programa da empresa é avisado na hora em que algo acontece aqui"
        actions={<Button asChild size="sm" variant="outline"><Link href="/seguranca">Voltar para Segurança</Link></Button>} />
      <div className="px-6 pt-4">
        <WebhooksAba dados={webhooks} eventos={webhook_eventos} empresa={empresa} demo={false} segredo={segredo} onFecharSegredo={() => setSegredo(null)} />
      </div>
    </div>
  );
}

Avisos.layout = (page: ReactNode) => <AppShellV2 title="Avisos a outros sistemas">{page}</AppShellV2>;

export default Avisos;
