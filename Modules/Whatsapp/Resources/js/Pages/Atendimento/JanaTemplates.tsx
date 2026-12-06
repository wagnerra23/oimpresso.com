// @memcofre
//   tela: /atendimento/canais/jana-templates
//   stories: US-WA-070 (renomeação pós-Canais)
//   herda: US-WA-067 (bloco Templates+Bot Jana migrado de /whatsapp/settings)
//   charter: resources/js/Pages/Atendimento/JanaTemplates.charter.md
//   spec: memory/requisitos/Whatsapp/SPEC.md
//   permissao: whatsapp.settings.manage

import { useState, type FormEvent } from 'react';
import { Deferred, router, usePage } from '@inertiajs/react';
import { Bot, Loader2 } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import ReguaRelacionamentoCard, { type ReguasPayload } from './_components/ReguaRelacionamentoCard';

interface ConfigForUi {
  bot_enabled: boolean;
  template_repair_ready_name: string | null;
  template_repair_waiting_parts_name: string | null;
  template_billing_due_name: string | null;
  template_billing_paid_name: string | null;
}

interface Props {
  config: ConfigForUi | null;
  /** US-WA-328 — régua de relacionamento (deferida). */
  reguas?: ReguasPayload;
}

export default function JanaTemplates({ config, reguas }: Props) {
  const [botEnabled, setBotEnabled] = useState(config?.bot_enabled ?? false);
  const [tplReady, setTplReady] = useState(config?.template_repair_ready_name ?? '');
  const [tplWaiting, setTplWaiting] = useState(config?.template_repair_waiting_parts_name ?? '');
  const [tplBillingDue, setTplBillingDue] = useState(config?.template_billing_due_name ?? '');
  const [tplBillingPaid, setTplBillingPaid] = useState(config?.template_billing_paid_name ?? '');

  const [submitting, setSubmitting] = useState(false);
  // Erros de validação do backend (Inertia devolve em props.errors) — antes não apareciam na tela.
  const errors = (usePage().props as { errors?: Record<string, string> }).errors ?? {};

  function onSubmit(e: FormEvent) {
    e.preventDefault();
    setSubmitting(true);

    router.put(
      route('atendimento.canais.jana_templates.update'),
      {
        bot_enabled: botEnabled,
        template_repair_ready_name: tplReady || null,
        template_repair_waiting_parts_name: tplWaiting || null,
        template_billing_due_name: tplBillingDue || null,
        template_billing_paid_name: tplBillingPaid || null,
      },
      {
        preserveScroll: true,
        onFinish: () => setSubmitting(false),
      },
    );
  }

  return (
    <div className="space-y-6">
      <PageHeader
        leading={<Bot className="h-5 w-5 text-primary" aria-hidden="true" />}
        title="Templates + Bot Jana"
        subtitle="Toggle do bot Jana e nomes dos templates HSM que disparam automaticamente (cobrança, repair). Drivers Whatsapp ficam em Canais."
      />

      <form onSubmit={onSubmit} className="space-y-6">
        <Card>
          <CardHeader>
            <CardTitle>Templates + Bot</CardTitle>
            <CardDescription>
              Nome de cada modelo de mensagem que sai sozinho. No canal oficial (Meta) é o nome do
              template aprovado no WhatsApp Manager, igualzinho; em Z-API/Baileys, o nome do modelo local.
              Deixe em branco para não enviar aquele aviso.
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-5">
            <div className="flex items-start gap-3 rounded-md border p-3">
              <Switch id="bot_enabled" checked={botEnabled} onCheckedChange={setBotEnabled} aria-describedby="bot_enabled_ajuda" />
              <div>
                <Label htmlFor="bot_enabled">Bot Jana responde primeiro</Label>
                <p id="bot_enabled_ajuda" className="text-xs text-muted-foreground">
                  A Jana atende e passa para um atendente humano quando precisa.
                </p>
              </div>
            </div>
            <fieldset className="space-y-2">
              <legend className="text-sm font-semibold">Ordem de serviço</legend>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <CampoTemplate id="tpl_ready" rotulo="Serviço pronto para retirar" valor={tplReady} onChange={setTplReady} exemplo="repair_status_ready" erro={errors.template_repair_ready_name} />
                <CampoTemplate id="tpl_waiting" rotulo="Aguardando peças" valor={tplWaiting} onChange={setTplWaiting} exemplo="repair_status_waiting_parts" erro={errors.template_repair_waiting_parts_name} />
              </div>
            </fieldset>
            <fieldset className="space-y-2">
              <legend className="text-sm font-semibold">Cobrança</legend>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <CampoTemplate id="tpl_due" rotulo="Vencimento próximo" valor={tplBillingDue} onChange={setTplBillingDue} exemplo="billing_due_reminder" erro={errors.template_billing_due_name} />
                <CampoTemplate id="tpl_paid" rotulo="Pagamento confirmado" valor={tplBillingPaid} onChange={setTplBillingPaid} exemplo="billing_paid_thank_you" erro={errors.template_billing_paid_name} />
              </div>
            </fieldset>
            {errors.bot_enabled && <p role="alert" className="text-xs text-destructive">{errors.bot_enabled}</p>}
          </CardContent>
        </Card>

        <div className="flex justify-end gap-2">
          <Button type="submit" disabled={submitting}>
            {submitting ? <><Loader2 className="h-4 w-4 animate-spin mr-1" /> Salvando...</> : 'Salvar templates'}
          </Button>
        </div>
      </form>

      <Deferred data="reguas" fallback={<Card className="p-4 text-sm text-muted-foreground">Carregando a régua de relacionamento…</Card>}>
        {reguas ? <ReguaRelacionamentoCard dados={reguas} /> : <></>}
      </Deferred>
    </div>
  );
}

function CampoTemplate({ id, rotulo, valor, onChange, exemplo, erro }: {
  id: string; rotulo: string; valor: string; onChange: (v: string) => void; exemplo: string; erro?: string;
}) {
  return (
    <div className="space-y-1">
      <Label htmlFor={id}>{rotulo}</Label>
      <Input
        id={id}
        value={valor}
        onChange={(e) => onChange(e.target.value)}
        placeholder={exemplo}
        aria-invalid={erro ? true : undefined}
        aria-describedby={erro ? `${id}_erro` : undefined}
        autoComplete="off"
        spellCheck={false}
      />
      {erro && <p id={`${id}_erro`} role="alert" className="text-xs text-destructive">{erro}</p>}
    </div>
  );
}

JanaTemplates.layout = (page: any) => <AppShellV2>{page}</AppShellV2>;
