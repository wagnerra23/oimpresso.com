// @memcofre tela=/repair/job-sheet/{id}/edit module=Repair
// Wave 3 B6 MWART — JobSheet Edit port Blade → Inertia.
// FSM transitions ficam no Show (não aqui).

import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm, Link, Deferred } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { AlertCircle, Loader2, Save, X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Checkbox } from '@/Components/ui/checkbox';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import SubNav from '@/Components/shared/SubNav';

interface JobSheetPayload {
  id: number;
  job_sheet_no: string | null;
  contact_id: number | null;
  service_type: string | null;
  brand_id: number | null;
  device_id: number | null;
  device_model_id: number | null;
  security_pwd: string | null;
  security_pattern: string | null;
  serial_no: string | null;
  status_id: number | null;
  delivery_date: string | null;
  estimated_cost: number | null;
  product_configuration: string | null;
  defects: string | null;
  product_condition: string | null;
  service_staff: number | null;
  pick_up_on_site_addr: string | null;
  comment_by_ss: string | null;
  custom_field_1: string | null;
  custom_field_2: string | null;
  custom_field_3: string | null;
  custom_field_4: string | null;
  custom_field_5: string | null;
  checklist: string[] | null;
}

interface DropdownOption {
  [key: string]: string;
}

interface Options {
  repair_statuses: DropdownOption;
  device_models: DropdownOption;
  brands: DropdownOption;
  devices: DropdownOption;
  technecians: DropdownOption;
  customer_groups: DropdownOption;
  repair_settings: {
    show_serial_no_in_job_sheet?: boolean;
    show_password_field_in_job_sheet?: boolean;
    show_pattern_field_in_job_sheet?: boolean;
    enable_brand_in_job_sheet?: boolean;
  };
}

interface Props {
  job_sheet: JobSheetPayload;
  options?: Options;
}

type TabId = 'cliente' | 'aparelho' | 'defeitos' | 'checklist';

// Campo → aba onde ele mora. Usado pelo indicador de erro da aba, pelo resumo de erros
// e para abrir a aba certa quando o servidor recusa o salvamento.
const CAMPO_ABA: Record<string, TabId> = {
  contact_id: 'cliente',
  service_type: 'cliente',
  service_staff: 'cliente',
  status_id: 'cliente',
  brand_id: 'aparelho',
  device_id: 'aparelho',
  device_model_id: 'aparelho',
  serial_no: 'aparelho',
  delivery_date: 'aparelho',
  estimated_cost: 'aparelho',
  defects: 'defeitos',
  product_condition: 'defeitos',
  product_configuration: 'defeitos',
  comment_by_ss: 'defeitos',
  repair_checklist: 'checklist',
};

const ROTULO_CAMPO: Record<string, string> = {
  contact_id: 'Código do cliente',
  service_type: 'Tipo de serviço',
  service_staff: 'Técnico responsável',
  status_id: 'Status',
  brand_id: 'Marca',
  device_id: 'Tipo de aparelho',
  device_model_id: 'Modelo',
  serial_no: 'Nº de série',
  delivery_date: 'Prazo de entrega',
  estimated_cost: 'Valor estimado',
  defects: 'Defeitos relatados',
  product_condition: 'Condição do produto',
  product_configuration: 'Configuração',
  comment_by_ss: 'Comentário interno',
  repair_checklist: 'Checklist',
};

/** Os 3 valores da coluna `repair_job_sheets.service_type` (enum NOT NULL). */
const TIPOS_DE_SERVICO = [
  { value: 'carry_in', label: 'Cliente traz ao balcão' },
  { value: 'pick_up', label: 'Coleta' },
  { value: 'on_site', label: 'No local' },
];

export default function JobSheetEdit({ job_sheet, options }: Props) {
  const [activeTab, setActiveTab] = useState<TabId>('cliente');

  const { data, setData, processing, errors, put } = useForm({
    contact_id: job_sheet.contact_id ?? '',
    service_type: job_sheet.service_type ?? 'carry_in',
    brand_id: job_sheet.brand_id ?? '',
    device_id: job_sheet.device_id ?? '',
    device_model_id: job_sheet.device_model_id ?? '',
    security_pwd: job_sheet.security_pwd ?? '',
    security_pattern: job_sheet.security_pattern ?? '',
    serial_no: job_sheet.serial_no ?? '',
    status_id: job_sheet.status_id ?? '',
    delivery_date: job_sheet.delivery_date ?? '',
    estimated_cost: job_sheet.estimated_cost ?? '',
    product_configuration: job_sheet.product_configuration ?? '',
    defects: job_sheet.defects ?? '',
    product_condition: job_sheet.product_condition ?? '',
    service_staff: job_sheet.service_staff ?? '',
    pick_up_on_site_addr: job_sheet.pick_up_on_site_addr ?? '',
    comment_by_ss: job_sheet.comment_by_ss ?? '',
    custom_field_1: job_sheet.custom_field_1 ?? '',
    custom_field_2: job_sheet.custom_field_2 ?? '',
    custom_field_3: job_sheet.custom_field_3 ?? '',
    custom_field_4: job_sheet.custom_field_4 ?? '',
    custom_field_5: job_sheet.custom_field_5 ?? '',
    repair_checklist: job_sheet.checklist ?? [],
  });

  const errorEntries = Object.entries(errors as Record<string, string | undefined>).filter(([, msg]) => !!msg);
  const abaComErro = (aba: TabId) => errorEntries.some(([campo]) => (CAMPO_ABA[campo] ?? 'cliente') === aba);

  const irParaCampo = (campo: string) => {
    setActiveTab(CAMPO_ABA[campo] ?? 'cliente');
    // Espera a aba renderizar antes de focar o campo.
    window.setTimeout(() => document.getElementById(campo)?.focus(), 0);
  };

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    put(`/repair/job-sheet/${job_sheet.id}`, {
      preserveScroll: true,
      // Recusa do servidor: abre a aba do primeiro campo com erro (o erro numa aba fechada
      // passava despercebido).
      onError: (errs) => {
        const primeiro = Object.keys(errs)[0];
        if (primeiro) setActiveTab(CAMPO_ABA[primeiro] ?? 'cliente');
      },
    });
  };

  const tabs: Array<{ id: TabId; label: string; hasError: boolean }> = [
    { id: 'cliente', label: 'Cliente', hasError: abaComErro('cliente') },
    { id: 'aparelho', label: 'Aparelho', hasError: abaComErro('aparelho') },
    { id: 'defeitos', label: 'Defeitos', hasError: abaComErro('defeitos') },
    { id: 'checklist', label: 'Checklist', hasError: abaComErro('checklist') },
  ];

  return (
    <>
      {/* O <form> é só o painel: a barra de seções (SubNav do DS) fica fora dele, porque os
          botões dela não declaram type e, dentro do form, trocar de aba enviaria a OS. */}
      <div className="container mx-auto p-4 space-y-4">
        <PageHeader
          leading={<Icon name="edit" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
          title={`Editar OS #${job_sheet.job_sheet_no ?? job_sheet.id}`}
          subtitle="Atualize os dados da ordem de serviço. A etapa da OS muda na tela da OS, não aqui."
          actions={
            <div className="flex gap-2">
              <Button type="button" variant="outline" size="sm" asChild>
                <Link href={`/repair/job-sheet/${job_sheet.id}`}>
                  <X className="mr-1 h-4 w-4" /> Cancelar
                </Link>
              </Button>
              <Button type="submit" form="jobsheet-edit-form" size="sm" disabled={processing}>
                {processing ? (
                  <Loader2 className="mr-1 h-4 w-4 animate-spin" aria-hidden="true" />
                ) : (
                  <Save className="mr-1 h-4 w-4" aria-hidden="true" />
                )}
                {processing ? 'Salvando…' : 'Salvar'}
              </Button>
            </div>
          }
        />

        {errorEntries.length > 0 && (
          <div role="alert" className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm">
            <p className="flex items-center gap-2 font-medium text-destructive">
              <AlertCircle className="h-4 w-4" aria-hidden="true" />
              Não foi possível salvar — corrija {errorEntries.length === 1 ? 'o campo abaixo' : `os ${errorEntries.length} campos abaixo`}:
            </p>
            <ul className="mt-2 space-y-1">
              {errorEntries.map(([campo, msg]) => (
                <li key={campo}>
                  <button
                    type="button"
                    onClick={() => irParaCampo(campo)}
                    className="text-left text-destructive underline underline-offset-2 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm"
                  >
                    {ROTULO_CAMPO[campo] ?? campo}: {msg}
                  </button>
                </li>
              ))}
            </ul>
          </div>
        )}

        <SubNav
          ariaLabel="Seções da OS"
          value={activeTab}
          onChange={(v) => setActiveTab(v as TabId)}
          items={tabs.map((tab) => ({
            value: tab.id,
            label: tab.label,
            badge: tab.hasError ? 'com erro' : undefined,
            testId: `aba-${tab.id}`,
          }))}
        />

        <Deferred data="options" fallback={<p className="text-xs text-muted-foreground italic">Carregando opções…</p>}>
          <form
            id="jobsheet-edit-form"
            onSubmit={onSubmit}
            role="tabpanel"
            aria-label={tabs.find((t) => t.id === activeTab)?.label}
            className="rounded-lg border border-border bg-card p-4 space-y-4"
          >
            {activeTab === 'cliente' && (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                  <Label htmlFor="contact_id">Código do cliente</Label>
                  <Input
                    id="contact_id"
                    type="number"
                    inputMode="numeric"
                    aria-describedby="contact_id-ajuda"
                    aria-invalid={!!errors.contact_id}
                    value={data.contact_id as string | number}
                    onChange={(e) => setData('contact_id', e.target.value)}
                  />
                  <p id="contact_id-ajuda" className="text-xs text-muted-foreground mt-1">
                    Código do contato no cadastro. Só altere para trocar o cliente da OS.
                  </p>
                  {errors.contact_id && (
                    <p className="text-xs text-destructive mt-1">{errors.contact_id}</p>
                  )}
                </div>
                <div>
                  <Label htmlFor="service_type">Tipo de serviço</Label>
                  {/* Coluna enum NOT NULL (carry_in · pick_up · on_site), como os 3 rádios do Blade.
                      Texto livre aqui virava nulo e a OS não salvava. */}
                  <Select value={data.service_type} onValueChange={(v) => setData('service_type', v)}>
                    <SelectTrigger id="service_type" className="w-full">
                      <SelectValue placeholder="— Tipo de serviço —" />
                    </SelectTrigger>
                    <SelectContent>
                      {TIPOS_DE_SERVICO.map((t) => (
                        <SelectItem key={t.value} value={t.value}>
                          {t.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div>
                  <Label htmlFor="service_staff">Técnico responsável</Label>
                  <Select
                    value={String(data.service_staff || '__none__')}
                    onValueChange={(v) => setData('service_staff', v === '__none__' ? '' : v)}
                  >
                    <SelectTrigger id="service_staff" aria-label="Técnico responsável" className="w-full">
                      <SelectValue placeholder="— Sem responsável —" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="__none__">— Sem responsável —</SelectItem>
                      {options?.technecians &&
                        Object.entries(options.technecians).map(([id, name]) => (
                          <SelectItem key={id} value={id}>
                            {name}
                          </SelectItem>
                        ))}
                    </SelectContent>
                  </Select>
                </div>
                <div>
                  <Label htmlFor="status_id">Status</Label>
                  <Select
                    value={String(data.status_id || '__none__')}
                    onValueChange={(v) => setData('status_id', v === '__none__' ? '' : v)}
                  >
                    <SelectTrigger id="status_id" aria-label="Status" className="w-full">
                      <SelectValue placeholder="— Status —" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="__none__">— Status —</SelectItem>
                      {options?.repair_statuses &&
                        Object.entries(options.repair_statuses).map(([id, name]) => (
                          <SelectItem key={id} value={id}>
                            {name}
                          </SelectItem>
                        ))}
                    </SelectContent>
                  </Select>
                </div>
              </div>
            )}

            {activeTab === 'aparelho' && (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                {options?.repair_settings?.enable_brand_in_job_sheet && (
                  <div>
                    <Label htmlFor="brand_id">Marca</Label>
                    <Select
                      value={String(data.brand_id || '__none__')}
                      onValueChange={(v) => setData('brand_id', v === '__none__' ? '' : v)}
                    >
                      <SelectTrigger id="brand_id" aria-label="Marca" className="w-full">
                        <SelectValue placeholder="— Marca —" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="__none__">— Marca —</SelectItem>
                        {Object.entries(options.brands).map(([id, name]) => (
                          <SelectItem key={id} value={id}>
                            {name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                )}
                <div>
                  <Label htmlFor="device_id">Tipo de aparelho</Label>
                  <Select
                    value={String(data.device_id || '__none__')}
                    onValueChange={(v) => setData('device_id', v === '__none__' ? '' : v)}
                  >
                    <SelectTrigger id="device_id" aria-label="Tipo de aparelho" className="w-full">
                      <SelectValue placeholder="— Aparelho —" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="__none__">— Aparelho —</SelectItem>
                      {options?.devices &&
                        Object.entries(options.devices).map(([id, name]) => (
                          <SelectItem key={id} value={id}>
                            {name}
                          </SelectItem>
                        ))}
                    </SelectContent>
                  </Select>
                </div>
                <div>
                  <Label htmlFor="device_model_id">Modelo</Label>
                  <Select
                    value={String(data.device_model_id || '__none__')}
                    onValueChange={(v) => setData('device_model_id', v === '__none__' ? '' : v)}
                  >
                    <SelectTrigger id="device_model_id" aria-label="Modelo" className="w-full">
                      <SelectValue placeholder="— Modelo —" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="__none__">— Modelo —</SelectItem>
                      {options?.device_models &&
                        Object.entries(options.device_models).map(([id, name]) => (
                          <SelectItem key={id} value={id}>
                            {name}
                          </SelectItem>
                        ))}
                    </SelectContent>
                  </Select>
                </div>
                {options?.repair_settings?.show_serial_no_in_job_sheet !== false && (
                  <div>
                    <Label htmlFor="serial_no">Nº de série</Label>
                    <Input
                      id="serial_no"
                      value={data.serial_no}
                      onChange={(e) => setData('serial_no', e.target.value)}
                    />
                  </div>
                )}
                <div>
                  <Label htmlFor="delivery_date">Prazo de entrega</Label>
                  <Input
                    id="delivery_date"
                    type="date"
                    value={data.delivery_date}
                    onChange={(e) => setData('delivery_date', e.target.value)}
                  />
                </div>
                <div>
                  <Label htmlFor="estimated_cost">Valor estimado</Label>
                  <Input
                    id="estimated_cost"
                    type="number"
                    step="0.01"
                    value={data.estimated_cost as string | number}
                    onChange={(e) => setData('estimated_cost', e.target.value)}
                  />
                </div>
              </div>
            )}

            {activeTab === 'defeitos' && (
              <div className="space-y-3">
                <div>
                  <Label htmlFor="defects">Defeitos relatados</Label>
                  <Textarea
                    id="defects"
                    value={data.defects}
                    onChange={(e) => setData('defects', e.target.value)}
                    rows={4}
                  />
                </div>
                <div>
                  <Label htmlFor="product_condition">Condição do produto</Label>
                  <Textarea
                    id="product_condition"
                    value={data.product_condition}
                    onChange={(e) => setData('product_condition', e.target.value)}
                    rows={3}
                  />
                </div>
                <div>
                  <Label htmlFor="product_configuration">Configuração</Label>
                  <Textarea
                    id="product_configuration"
                    value={data.product_configuration}
                    onChange={(e) => setData('product_configuration', e.target.value)}
                    rows={2}
                  />
                </div>
                <div>
                  <Label htmlFor="comment_by_ss">Comentário interno (técnico)</Label>
                  <Textarea
                    id="comment_by_ss"
                    value={data.comment_by_ss}
                    onChange={(e) => setData('comment_by_ss', e.target.value)}
                    rows={2}
                  />
                </div>
              </div>
            )}

            {activeTab === 'checklist' && (
              <div className="space-y-2">
                <p className="text-xs text-muted-foreground">
                  Itens conferidos na entrada do aparelho (vêm do modelo). Aqui são só consulta — ficam
                  guardados como estão ao salvar.
                </p>
                {Array.isArray(data.repair_checklist) && data.repair_checklist.length > 0 ? (
                  data.repair_checklist.map((item, idx) => (
                    <div key={idx} className="flex items-center gap-2 text-sm">
                      <Checkbox checked disabled aria-label={item} />
                      <span>{item}</span>
                    </div>
                  ))
                ) : (
                  <p className="text-xs text-muted-foreground italic">Sem checklist definido.</p>
                )}
              </div>
            )}
          </form>
        </Deferred>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
JobSheetEdit.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
