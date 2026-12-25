// @memcofre tela=/repair/status/create module=Repair
// Novo status e editar status do reparo — páginas das rotas /repair/status/create e
// /repair/status/{id}/edit. FORMA de prototipo-ui/cowork/Wagner/repair-status-form.jsx
// (`StatusPagina`, ADR UI-0029). Página e não modal: o charter de Status/Index proíbe modal
// para editar. Antes destas páginas as duas rotas devolviam um fragmento de modal Blade e o
// botão da lista abria a janela de erro do Inertia (auditoria Repair 2026-12-22, lote 0.3).
// RUNBOOK: memory/requisitos/Repair/RUNBOOK-repair-status.md · Charter: Form.charter.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Grid, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Icon } from '@/Components/Icon';

interface StatusDados {
  id: number;
  name: string;
  color: string | null;
  sort_order: number | null;
  is_completed_status: number;
  whatsapp_template_aviso: 'ready' | 'waiting_parts' | null;
  sms_template: string | null;
  email_subject: string | null;
  email_body: string | null;
}

interface Props {
  status: StatusDados | null;
  job_sheets_count?: number;
  /** Etiquetas que o backend substitui (RepairUtil::getRepairStatusTemplateTags). */
  tags: string[];
  /** Cor sugerida para um status novo (vem do servidor). */
  cor_padrao: string;
}

/** Radix não aceita item de valor vazio — "não avisar" usa um sentinela (§5 2026-06-29). */
const SEM_AVISO = '__nao_avisa__';
const AVISOS = [
  { value: SEM_AVISO, label: 'Não avisar' },
  { value: 'ready', label: 'Mensagem de pronto' },
  { value: 'waiting_parts', label: 'Mensagem de aguardando peças' },
];

// OS fictícia para a pré-visualização — nunca dado de cliente.
const EXEMPLO: Record<string, string> = {
  '{customer_name}': 'Cliente Exemplo', '{job_sheet_no}': 'OS-0042', '{serial_number}': 'SN-000123',
  '{delivery_date}': '30/10/2026', '{service_staff}': 'Técnico Exemplo', '{brand}': 'Marca',
  '{device}': 'Aparelho', '{device_model}': 'Modelo', '{business_name}': 'Sua empresa',
};

function preencher(texto: string, nome: string): string {
  let s = texto;
  Object.entries({ ...EXEMPLO, '{status}': nome || 'Status' }).forEach(([k, v]) => {
    s = s.split(k).join(v);
  });
  return s;
}

type CampoMensagem = 'sms_template' | 'email_subject' | 'email_body';
const ROTULO_CAMPO: Record<CampoMensagem, string> = {
  sms_template: 'SMS',
  email_subject: 'Assunto',
  email_body: 'Corpo',
};

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="mt-1 text-xs text-destructive">{msg}</p> : null;
}

export default function StatusForm({ status, job_sheets_count, tags, cor_padrao }: Props) {
  const novo = status === null;
  const { data, setData, post, put, processing, errors, transform } = useForm({
    name: status?.name ?? '',
    color: status?.color ?? cor_padrao,
    sort_order: status?.sort_order == null ? '' : String(status.sort_order),
    is_completed_status: status?.is_completed_status === 1,
    whatsapp_template_aviso: status?.whatsapp_template_aviso ?? SEM_AVISO,
    sms_template: status?.sms_template ?? '',
    email_subject: status?.email_subject ?? '',
    email_body: status?.email_body ?? '',
  });
  const [campoAlvo, setCampoAlvo] = useState<CampoMensagem>('sms_template');

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    // `transform` é método do useForm, não opção do envio: passado como opção, o Inertia ignora e o
    // sentinela "não avisar" chegaria ao servidor.
    transform((d) => ({
      ...d,
      is_completed_status: d.is_completed_status ? 1 : 0,
      whatsapp_template_aviso: d.whatsapp_template_aviso === SEM_AVISO ? '' : d.whatsapp_template_aviso,
    }));
    if (novo) {
      post('/repair/status');
    } else {
      put(`/repair/status/${status.id}`);
    }
  };

  return (
    <form onSubmit={enviar} className="container mx-auto max-w-3xl space-y-4 p-4">
      <PageHeader
        below={<ModuleTabs modulo="Assistência técnica" />}
        title={novo ? 'Novo status' : `Editar status: ${status.name}`}
        subtitle={
          novo ? (
            'Nome, cor e ordem definem a coluna no kanban. Os modelos de mensagem saem quando a OS entra neste status.'
          ) : (
            <Deferred data="job_sheets_count" fallback="Contando as folhas neste status…">
              <span>
                {job_sheets_count ?? 0} folha(s) estão neste status agora. Mudar o nome ou a cor muda o que elas mostram.
              </span>
            </Deferred>
          )
        }
        actions={
          <Inline gap={2} align="stretch">
            <Button type="button" variant="outline" size="sm" asChild>
              <Link href="/repair/status">Cancelar</Link>
            </Button>
            <Button type="submit" size="sm" disabled={processing}>
              <Icon name="save" className="mr-1 h-4 w-4" />
              {processing ? 'Salvando…' : 'Salvar'}
            </Button>
          </Inline>
        }
      />

      <section className="space-y-4 rounded-lg border border-border bg-card p-5">
        <h2 className="text-sm font-semibold">Identificação</h2>
        <div>
          <Label htmlFor="name">
            Nome do status <span className="text-destructive">*</span>
          </Label>
          <Input id="name" value={data.name} required autoFocus placeholder="Ex.: Aguardando aprovação"
            onChange={(e) => setData('name', e.target.value)} />
          <Erro msg={errors.name} />
        </div>
        <Grid gap={4} className="grid-cols-1 sm:grid-cols-2">
          <div>
            <Label htmlFor="color">Cor</Label>
            <Inline gap={2}>
              <Input id="color" value={data.color} placeholder={cor_padrao} onChange={(e) => setData('color', e.target.value)} />
              <span aria-label={`Amostra da cor ${data.color}`} className="h-6 w-6 shrink-0 rounded-full border border-border"
                style={{ backgroundColor: data.color || undefined }} />
            </Inline>
            <Erro msg={errors.color} />
          </div>
          <div>
            <Label htmlFor="sort_order">Ordem</Label>
            <Input id="sort_order" inputMode="numeric" value={data.sort_order} placeholder="1"
              onChange={(e) => setData('sort_order', e.target.value)} />
            <p className="mt-1 text-xs text-muted-foreground">Posição no kanban e na lista. Número menor aparece antes.</p>
            <Erro msg={errors.sort_order} />
          </div>
        </Grid>
        <Inline asChild gap={2} align="start" className="text-sm"><label htmlFor="is_completed_status">
          <Checkbox id="is_completed_status" checked={data.is_completed_status} onCheckedChange={(v) => setData('is_completed_status', v === true)} />
          <span>
            Marcar este status como conclusão da folha
            <span className="block text-xs text-muted-foreground">Folha neste status sai de “Pendentes” e conta como concluída.</span>
          </span>
        </label></Inline>
      </section>

      <section className="space-y-2 rounded-lg border border-border bg-card p-5">
        <h2 className="text-sm font-semibold">Aviso ao cliente</h2>
        <Label htmlFor="whatsapp_template_aviso">Avisar o cliente quando a OS entrar aqui</Label>
        <Select value={data.whatsapp_template_aviso} onValueChange={(v) => setData('whatsapp_template_aviso', v as typeof data.whatsapp_template_aviso)}>
          <SelectTrigger id="whatsapp_template_aviso" className="w-full sm:w-80"><SelectValue /></SelectTrigger>
          <SelectContent>
            {AVISOS.map((a) => <SelectItem key={a.value} value={a.value}>{a.label}</SelectItem>)}
          </SelectContent>
        </Select>
        <p className="text-xs text-muted-foreground">
          Pelo WhatsApp, só para cliente que não recusou receber mensagens. Cada número tem dois modelos aprovados — pronto e
          aguardando peças —, por isso são as duas únicas opções.
        </p>
      </section>

      <section className="space-y-4 rounded-lg border border-border bg-card p-5">
        <h2 className="text-sm font-semibold">Modelos de mensagem</h2>
        <Inline role="group" aria-label="Etiquetas disponíveis" gap={1} wrap className="gap-1.5 text-xs">
          <span className="text-muted-foreground">Etiquetas (inserem no campo “{ROTULO_CAMPO[campoAlvo]}”):</span>
          {tags.map((t) => (
            <Button key={t} type="button" variant="outline" size="sm" className="h-6 px-2 font-mono text-[11px]"
              aria-label={`Inserir etiqueta ${t}`} onClick={() => setData(campoAlvo, (data[campoAlvo] || '') + t)}>
              {t}
            </Button>
          ))}
        </Inline>
        <div>
          <Label htmlFor="sms_template">Modelo de SMS</Label>
          <Textarea id="sms_template" rows={3} value={data.sms_template} onFocus={() => setCampoAlvo('sms_template')}
            placeholder="Olá {customer_name}, sua OS {job_sheet_no} está em {status}."
            onChange={(e) => setData('sms_template', e.target.value)} />
        </div>
        <div>
          <Label htmlFor="email_subject">Assunto do e-mail</Label>
          <Input id="email_subject" value={data.email_subject} onFocus={() => setCampoAlvo('email_subject')}
            placeholder="{status} — OS {job_sheet_no}" onChange={(e) => setData('email_subject', e.target.value)} />
        </div>
        <div>
          <Label htmlFor="email_body">Corpo do e-mail</Label>
          <Textarea id="email_body" rows={5} value={data.email_body} onFocus={() => setCampoAlvo('email_body')}
            onChange={(e) => setData('email_body', e.target.value)} />
        </div>
        <div aria-live="polite" className="space-y-1 rounded-md bg-muted p-3 text-sm">
          <p className="font-semibold">Como o cliente lê (OS de exemplo)</p>
          <p><span className="mr-2 font-mono text-xs text-muted-foreground">SMS</span>
            {data.sms_template ? preencher(data.sms_template, data.name) : <i>sem modelo de SMS</i>}</p>
          <p><span className="mr-2 font-mono text-xs text-muted-foreground">E-mail</span>
            <b>{data.email_subject ? preencher(data.email_subject, data.name) : 'sem assunto'}</b></p>
          {data.email_body && <p className="whitespace-pre-line">{preencher(data.email_body, data.name)}</p>}
        </div>
      </section>
    </form>
  );
}

StatusForm.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
