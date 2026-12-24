// @memcofre tela=/oficina-auto/ordens-servico/create module=OficinaAuto
// V0 scaffold (US-OFICINA-001) — ADR 0137. Form criação de OS em Sheet lateral.
// RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-create.md
//
// 2026-05-26: refatorado de Page fullscreen pra Sheet 720px lateral (Wagner pedido).
// Consistente com ServiceOrderRichSheet padrão drawer OficinaAuto.
// 2026-05-31: P5 controles nativos → DS compound. <select> status → Select shadcn,
// <textarea> notes → Textarea DS, combobox de veículo (Popover + Command) com busca
// de placa/tipo (lista até 500 — <option> plano trava). Erros do useForm em TODOS
// os campos + auto-scroll pro 1º inválido.
// 2026-06-09 (sweep ADR 0265 front · avaliação [CC]):
//   - "Locação" removida do select de tipo (backend valida in:manutencao,mecanica
//     — a opção quebrava o submit com erro de validação).
//   - Select de Status removido da UI — status nasce 'aberta'; quem move é o FSM
//     (canon GUARD: nunca setar estágio manualmente).
//   - Combobox de Cliente (contact) — charter exige; renderiza quando o controller
//     passar `contacts` (graceful: sem prop, campo não aparece).
//   - Copy dev ("V0 — vínculo OS↔Vehicle obrigatório, status livre") trocada por
//     copy cliente-facing.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Wrench, Save, Check, ChevronsUpDown } from 'lucide-react';
import { cn } from '@/Lib/utils';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from '@/Components/ui/popover';
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/Components/ui/command';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/Components/ui/sheet';
import EntryCheckinFields from './_components/EntryCheckinFields';
import QuickAddVehicleSheet from '@/Pages/Sells/_components/QuickAddVehicleSheet';
import AvisosDaAbertura from '../_components/recursos/AvisosDaAbertura';
import ConfirmarKm from '../_components/recursos/ConfirmarKm';
import { ConfirmarAcaoDialog } from '../_components/ConfirmarAcaoDialog';
import { ResumoDeErros } from '@/Components/shared/ResumoDeErros';

/** Rótulo de cada campo, na ordem do formulário — alimenta o resumo de erros do topo. */
const ROTULOS_CAMPOS: Record<string, string> = {
  vehicle_id: 'Veículo',
  order_type: 'Tipo de OS',
  contact_id: 'Cliente',
  mileage_at_service: 'KM na entrada',
  entered_at: 'Data entrada',
  expected_completion: 'Previsão entrega',
  notes: 'Defeito / Observações',
  fuel_level_at_entry: 'Nível de combustível',
  agendamento_id: 'Agenda',
};

interface Vehicle {
  id: number;
  plate: string;
  secondary_plate: string | null;
  vehicle_type: string;
}

interface ContactOption {
  id: number;
  name: string;
}

interface Props {
  vehicles: Vehicle[];
  statuses: Record<string, string>;
  /** Clientes pro combobox (charter: Martinho atende caminhões de terceiros).
      Opcional — campo só renderiza quando o controller enviar. */
  contacts?: ContactOption[];
  /** Tipos de veículo — habilita o cadastro rápido de veículo dentro do drawer. */
  vehicleTypes?: Record<string, string>;
  /** A empresa ligou alguma função da oficina: mostra dívida, garantia, recusados e km antes de abrir. */
  avisos_ligados?: boolean;
  /** Entrada da Agenda que esta OS atende ("Chegou, abrir OS"); null = OS fora da agenda. */
  agendamento?: { id: number; quando: string; vehicle_id: number; contact_id: number | null; motivo: string | null } | null;
}

function vehicleLabel(v: Vehicle): string {
  const secondary = v.secondary_plate ? ` + ${v.secondary_plate}` : '';
  return `${v.plate}${secondary} (${v.vehicle_type})`;
}

export default function ServiceOrdersCreate({ vehicles: veiculosIniciais, statuses, contacts, vehicleTypes, agendamento, avisos_ligados = false }: Props) {
  // Lista local: o veículo cadastrado no drawer rápido entra aqui sem recarregar a página
  // (a OS em preparo não se perde — antes o link levava a outra tela).
  const [vehicles, setVehicles] = useState<Vehicle[]>(veiculosIniciais);
  const [cadastroRapido, setCadastroRapido] = useState(false);
  const [buscaVeiculo, setBuscaVeiculo] = useState('');
  const podeCadastrar = !!vehicleTypes && Object.keys(vehicleTypes).length > 0;
  // Sheet abre por default (rota /create dedicada); fechar volta pra lista/producao
  const [open, setOpen] = useState(true);
  const [vehiclePickerOpen, setVehiclePickerOpen] = useState(false);
  const [contactPickerOpen, setContactPickerOpen] = useState(false);
  void statuses; // mantido na assinatura por compat — status é do FSM, não da UI

  // Prefill via ?vehicle={id} (CTA "Abrir OS" do kanban Produção — ADR 0265).
  // Só aceita id presente na lista `vehicles` (já scoped por business_id no
  // controller — Tier 0 ADR 0093): id de outro tenant simplesmente não prefilla.
  const prefillVehicleId = (() => {
    if (typeof window === 'undefined') return '';
    const raw = new URLSearchParams(window.location.search).get('vehicle');
    if (!raw) return '';
    return vehicles.some((v) => String(v.id) === raw) ? raw : '';
  })();

  const { data, setData, post, processing, errors, isDirty } = useForm({
    agendamento_id: agendamento?.id ?? '',
    vehicle_id: agendamento ? String(agendamento.vehicle_id) : prefillVehicleId,
    contact_id: agendamento?.contact_id ? String(agendamento.contact_id) : '',
    // Tipo de OS — 'mecanica' é o fluxo real de reparo de caminhão (ADR 0194),
    // default pra oficina do Martinho. Roda no pipeline FSM oficina_mecanica_os.
    order_type: 'mecanica',
    transaction_id: '',
    mileage_at_service: '',
    km_confirmado: false,
    fuel_level_at_entry: '',
    entry_damages: [] as string[],
    status: 'aberta',
    entered_at: '',
    expected_completion: '',
    notes: agendamento?.motivo ?? '',
  });

  const selectedVehicle = useMemo(
    () => vehicles.find((v) => String(v.id) === data.vehicle_id) ?? null,
    [vehicles, data.vehicle_id],
  );

  const selectedContact = useMemo(
    () => (contacts ?? []).find((c) => String(c.id) === data.contact_id) ?? null,
    [contacts, data.contact_id],
  );

  // Ctrl+Enter (ou ⌘+Enter) salva de qualquer campo, inclusive do texto livre. Listener nativo
  // no <form> (o atalho é do formulário inteiro, não de um campo).
  const salvarRef = useRef<() => void>(() => {});
  salvarRef.current = () => {
    if (!processing && vehicles.length > 0) post('/oficina-auto/ordens-servico');
  };
  // O <form> nasce dentro do portal do Sheet num render posterior: guarda o nó em estado para o
  // efeito rodar quando ele existir (ref.current no 1º efeito ainda é null).
  const [formEl, setFormEl] = useState<HTMLFormElement | null>(null);
  useEffect(() => {
    const form = formEl;
    if (!form) return;
    function onKey(e: KeyboardEvent) {
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
        e.preventDefault();
        salvarRef.current();
      }
    }
    form.addEventListener('keydown', onKey);
    return () => form.removeEventListener('keydown', onKey);
  }, [formEl]);

  // Foco/scroll no 1º campo inválido quando o backend devolve erros de validação.
  const formRef = useRef<HTMLFormElement>(null);
  useEffect(() => {
    const firstKey = Object.keys(errors)[0];
    if (!firstKey || !formRef.current) return;
    const field = formRef.current.querySelector<HTMLElement>(`[data-field="${firstKey}"]`);
    if (field) {
      field.scrollIntoView({ behavior: 'smooth', block: 'center' });
      field.querySelector<HTMLElement>('input,textarea,button')?.focus();
    }
  }, [errors]);

  // Fechar com o check-in já começado pede confirmação: antes o drawer fechava e o
  // formulário inteiro sumia sem aviso (gap Error-recovery do scorecard).
  const [confirmarDescarte, setConfirmarDescarte] = useState(false);

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    post('/oficina-auto/ordens-servico');
  }


  function pedirFechamento() {
    if (isDirty && !processing) {
      setConfirmarDescarte(true);
      return;
    }
    handleClose();
  }

  function handleClose() {
    setConfirmarDescarte(false);
    setOpen(false);
    // Aguardar animação de fechamento antes de navegar (200ms shadcn default)
    setTimeout(() => {
      // Preferir referer pra UX (drawer abriu de Producao, volta pra Producao)
      const referer = document.referrer;
      if (referer && referer.includes('/oficina-auto/')) {
        router.visit(referer);
      } else {
        router.visit('/oficina-auto/ordens-servico');
      }
    }, 200);
  }

  return (
    <>
      <Head title="Nova OS · Oficina Auto" />
      <Sheet open={open} onOpenChange={(o) => !o && pedirFechamento()}>
        <SheetContent
          side="right"
          className="w-full sm:max-w-[720px] overflow-y-auto"
        >
          <SheetHeader className="space-y-1 pb-3 border-b">
            <SheetTitle className="flex items-center gap-2 text-lg">
              <Wrench className="size-5" />
              Nova Ordem de Serviço
            </SheetTitle>
            <SheetDescription className="text-xs">
              Check-in do veículo — a OS abre em Recepção e segue o quadro de etapas.
            </SheetDescription>
          </SheetHeader>

          <form
            ref={(el) => {
              formRef.current = el;
              setFormEl(el);
            }}
            onSubmit={handleSubmit}
            aria-keyshortcuts="Control+Enter"
            className="space-y-4 pt-4 px-1"
          >
            <ResumoDeErros erros={errors} rotulos={ROTULOS_CAMPOS} />

            {agendamento ? (
              <p id="agendamento_id" tabIndex={-1} className="text-sm text-muted-foreground">
                Entrada marcada para {agendamento.quando}. Ao criar a OS, ela sai da agenda.
              </p>
            ) : null}

            {avisos_ligados ? <AvisosDaAbertura veiculo={data.vehicle_id} cliente={data.contact_id} km={data.mileage_at_service} /> : null}

            {/* Veículo — combobox com busca (placa/tipo); lista até 500 (ADR 0137) */}
            <div data-field="vehicle_id">
              <Label htmlFor="vehicle_id">Veículo *</Label>
              <Popover open={vehiclePickerOpen} onOpenChange={setVehiclePickerOpen}>
                <PopoverTrigger asChild>
                  <Button
                    id="vehicle_id"
                    type="button"
                    variant="outline"
                    role="combobox"
                    aria-expanded={vehiclePickerOpen}
                    aria-invalid={!!errors.vehicle_id}
                    disabled={vehicles.length === 0 && !podeCadastrar}
                    className="w-full justify-between font-normal"
                  >
                    <span className={cn(!selectedVehicle && 'text-muted-foreground')}>
                      {selectedVehicle ? vehicleLabel(selectedVehicle) : 'Selecione um veículo…'}
                    </span>
                    <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                  </Button>
                </PopoverTrigger>
                <PopoverContent
                  className="w-[var(--radix-popover-trigger-width)] p-0"
                  align="start"
                >
                  <Command>
                    <CommandInput
                      placeholder="Buscar por placa ou tipo…"
                      value={buscaVeiculo}
                      onValueChange={setBuscaVeiculo}
                    />
                    <CommandList>
                      <CommandEmpty>
                        Nenhum veículo encontrado.
                        {podeCadastrar && (
                          <Button
                            type="button"
                            variant="link"
                            size="sm"
                            className="block mx-auto"
                            onClick={() => {
                              setVehiclePickerOpen(false);
                              setCadastroRapido(true);
                            }}
                          >
                            Cadastrar {buscaVeiculo.trim() ? `"${buscaVeiculo.trim().toUpperCase()}"` : 'veículo'} agora
                          </Button>
                        )}
                      </CommandEmpty>
                      <CommandGroup>
                        {vehicles.map((v) => (
                          <CommandItem
                            key={v.id}
                            value={vehicleLabel(v)}
                            onSelect={() => {
                              setData('vehicle_id', String(v.id));
                              setVehiclePickerOpen(false);
                            }}
                          >
                            <Check
                              className={cn(
                                'mr-2 size-4',
                                data.vehicle_id === String(v.id) ? 'opacity-100' : 'opacity-0',
                              )}
                            />
                            {vehicleLabel(v)}
                          </CommandItem>
                        ))}
                      </CommandGroup>
                    </CommandList>
                  </Command>
                </PopoverContent>
              </Popover>
              {errors.vehicle_id && (
                <p className="text-sm text-destructive mt-1">{errors.vehicle_id}</p>
              )}
              {podeCadastrar ? (
                <Button
                  type="button"
                  variant="link"
                  size="sm"
                  className="px-0"
                  onClick={() => setCadastroRapido(true)}
                  data-testid="os-cadastrar-veiculo"
                >
                  {vehicles.length === 0 ? 'Nenhum veículo ainda — cadastrar agora' : '+ Veículo novo'}
                </Button>
              ) : (
                vehicles.length === 0 && (
                  <p className="text-sm text-muted-foreground mt-1">
                    Nenhum veículo cadastrado.{' '}
                    <Link href="/oficina-auto/veiculos/create" className="underline">
                      Cadastrar veículo
                    </Link>
                  </p>
                )
              )}
            </div>

            <div data-field="order_type">
              <Label htmlFor="order_type">Tipo de OS *</Label>
              <Select
                value={data.order_type}
                onValueChange={(value) => setData('order_type', value)}
              >
                <SelectTrigger id="order_type" aria-invalid={!!errors.order_type}>
                  <SelectValue placeholder="Selecione o tipo…" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="mecanica">Mecânica / Reparo (caminhão)</SelectItem>
                  <SelectItem value="manutencao">Manutenção simples</SelectItem>
                </SelectContent>
              </Select>
              {errors.order_type && (
                <p className="text-sm text-destructive mt-1">{errors.order_type}</p>
              )}
              <p className="text-xs text-muted-foreground mt-1">
                Mecânica usa o quadro de etapas (Recepção → Pronto p/ retirar).
              </p>
            </div>

            {/* Cliente — dono do caminhão (terceiro). Só renderiza quando o controller
                envia `contacts`; obrigatório pro gate de aprovação WhatsApp ter destinatário. */}
            {contacts && contacts.length > 0 && (
              <div data-field="contact_id">
                <Label htmlFor="contact_id">Cliente *</Label>
                <Popover open={contactPickerOpen} onOpenChange={setContactPickerOpen}>
                  <PopoverTrigger asChild>
                    <Button
                      id="contact_id"
                      type="button"
                      variant="outline"
                      role="combobox"
                      aria-expanded={contactPickerOpen}
                      aria-invalid={!!errors.contact_id}
                      className="w-full justify-between font-normal"
                    >
                      <span className={cn(!selectedContact && 'text-muted-foreground')}>
                        {selectedContact ? selectedContact.name : 'Selecione o cliente…'}
                      </span>
                      <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                    </Button>
                  </PopoverTrigger>
                  <PopoverContent
                    className="w-[var(--radix-popover-trigger-width)] p-0"
                    align="start"
                  >
                    <Command>
                      <CommandInput placeholder="Buscar cliente…" />
                      <CommandList>
                        <CommandEmpty>Nenhum cliente encontrado.</CommandEmpty>
                        <CommandGroup>
                          {contacts.map((c) => (
                            <CommandItem
                              key={c.id}
                              value={c.name}
                              onSelect={() => {
                                setData('contact_id', String(c.id));
                                setContactPickerOpen(false);
                              }}
                            >
                              <Check
                                className={cn(
                                  'mr-2 size-4',
                                  data.contact_id === String(c.id) ? 'opacity-100' : 'opacity-0',
                                )}
                              />
                              {c.name}
                            </CommandItem>
                          ))}
                        </CommandGroup>
                      </CommandList>
                    </Command>
                  </PopoverContent>
                </Popover>
                {errors.contact_id && (
                  <p className="text-sm text-destructive mt-1">{errors.contact_id}</p>
                )}
              </div>
            )}

            <div className="grid grid-cols-2 gap-4">
              <div data-field="mileage_at_service">
                <Label htmlFor="mileage_at_service">KM na entrada</Label>
                <Input
                  id="mileage_at_service"
                  type="number"
                  value={data.mileage_at_service}
                  onChange={(e) => setData('mileage_at_service', e.target.value)}
                  min={0}
                  aria-invalid={!!errors.mileage_at_service}
                />
                {errors.mileage_at_service && (
                  <p className="text-sm text-destructive mt-1">{errors.mileage_at_service}</p>
                )}
                <ConfirmarKm erro={errors.mileage_at_service} marcado={data.km_confirmado} onMarcar={(v) => setData('km_confirmado', v)} />
              </div>
              <div data-field="entered_at">
                <Label htmlFor="entered_at">Data entrada</Label>
                <Input
                  id="entered_at"
                  type="datetime-local"
                  value={data.entered_at}
                  onChange={(e) => setData('entered_at', e.target.value)}
                  aria-invalid={!!errors.entered_at}
                />
                {errors.entered_at && (
                  <p className="text-sm text-destructive mt-1">{errors.entered_at}</p>
                )}
              </div>
              <div data-field="expected_completion">
                <Label htmlFor="expected_completion">Previsão entrega</Label>
                <Input
                  id="expected_completion"
                  type="datetime-local"
                  value={data.expected_completion}
                  onChange={(e) => setData('expected_completion', e.target.value)}
                  aria-invalid={!!errors.expected_completion}
                />
                {errors.expected_completion && (
                  <p className="text-sm text-destructive mt-1">{errors.expected_completion}</p>
                )}
              </div>
            </div>

            <div data-field="notes">
              <Label htmlFor="notes">Defeito / Observações</Label>
              <Textarea
                id="notes"
                value={data.notes}
                onChange={(e) => setData('notes', e.target.value)}
                rows={4}
                aria-invalid={!!errors.notes}
                placeholder="Descrição do serviço solicitado, defeitos relatados, observações…"
              />
              {errors.notes && (
                <p className="text-sm text-destructive mt-1">{errors.notes}</p>
              )}
            </div>

            <EntryCheckinFields
              fuelLevel={data.fuel_level_at_entry}
              damages={data.entry_damages}
              onFuelChange={(v) => setData('fuel_level_at_entry', v)}
              onDamagesChange={(v) => setData('entry_damages', v)}
              fuelError={errors.fuel_level_at_entry}
            />

            <div className="flex justify-end gap-2 pt-4 border-t sticky bottom-0 bg-background -mx-1 px-1 pb-2">
              <span className="mr-auto self-center text-xs text-muted-foreground">
                <kbd className="rounded border px-1 font-mono">Ctrl</kbd>+
                <kbd className="rounded border px-1 font-mono">Enter</kbd> cria a OS
              </span>
              <Button variant="outline" type="button" onClick={pedirFechamento}>
                Cancelar
              </Button>
              <Button type="submit" disabled={processing || vehicles.length === 0}>
                <Save className="size-4 mr-1" />
                {processing ? 'Criando…' : 'Criar OS'}
              </Button>
            </div>
          </form>
        </SheetContent>
      </Sheet>
      {podeCadastrar && (
        <QuickAddVehicleSheet
          open={cadastroRapido}
          onClose={() => setCadastroRapido(false)}
          contactId={data.contact_id ? Number(data.contact_id) : null}
          vehicleTypes={vehicleTypes!}
          prefillPlate={buscaVeiculo.trim().toUpperCase()}
          onCreated={(v) => {
            setVehicles((lista) => [
              ...lista,
              { id: v.id, plate: v.plate, secondary_plate: v.secondary_plate ?? null, vehicle_type: String(v.vehicle_type ?? '') },
            ]);
            setData('vehicle_id', String(v.id));
            setBuscaVeiculo('');
          }}
        />
      )}
      <ConfirmarAcaoDialog
        aberto={confirmarDescarte}
        titulo="Descartar a OS em preparo?"
        descricao="O que você já preencheu no check-in não foi salvo e será perdido."
        confirmar="Descartar"
        cancelar="Continuar preenchendo"
        destrutivo
        onConfirmar={handleClose}
        onFechar={() => setConfirmarDescarte(false)}
      />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ServiceOrdersCreate.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
