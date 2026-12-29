// @memcofre tela=/oficina-auto/veiculos/{id}/edit module=OficinaAuto
// V0 scaffold (US-OFICINA-001) — ADR 0137. Edição de veículo.
// RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-edit.md
// Charter: Edit.charter.md (paridade de campos + erros em todos os campos com Create).

import * as React from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, Save, Search } from 'lucide-react';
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
import { PageHeader } from '@/Components/PageHeader';
import MercosulPlate from '@/Components/shared/MercosulPlate';
import { Inline } from '@/Components/layout';
import { useConsultaPlaca } from './_components/useConsultaPlaca';
import { RetornoConsultaPlaca } from './_components/RetornoConsultaPlaca';
import { ROTULOS_VEICULO } from './_components/rotulosVeiculo';
import DonoEModelo from './_components/DonoEModelo';
import type { ClienteOpcao } from '../ServiceOrders/_components/CampoCliente';
import { ResumoDeErros } from '@/Components/shared/ResumoDeErros';

interface Vehicle {
  id: number;
  plate: string;
  secondary_plate: string | null;
  contact_id: number | null;
  brand: string | null;
  model: string | null;
  chassis: string | null;
  secondary_chassis: string | null;
  vehicle_type: string;
  manufacture_year: number | null;
  model_year: number | null;
  renavam: string | null;
  engine: string | null;
  mileage_at_entry: number | null;
  next_service_km: number | null;
  next_service_date: string | null;
  fuel_type: string | null;
  color: string | null;
  notes: string | null;
}

interface Props {
  vehicle: Vehicle;
  vehicleTypes: Record<string, string>;
  clientes: ClienteOpcao[];
}

// Ordem de foco/scroll quando o servidor retorna erros de validação.
const FIELD_ORDER = [
  'plate',
  'secondary_plate',
  'contact_id',
  'brand',
  'model',
  'chassis',
  'secondary_chassis',
  'vehicle_type',
  'manufacture_year',
  'model_year',
  'renavam',
  'engine',
  'fuel_type',
  'color',
  'mileage_at_entry',
  'next_service_km',
  'next_service_date',
  'notes',
] as const;

export default function VehiclesEdit({ vehicle, vehicleTypes, clientes = [] }: Props) {
  const { data, setData, put, processing, errors } = useForm({
    plate: vehicle.plate,
    secondary_plate: vehicle.secondary_plate ?? '',
    contact_id: vehicle.contact_id?.toString() ?? '',
    brand: vehicle.brand ?? '',
    model: vehicle.model ?? '',
    chassis: vehicle.chassis ?? '',
    secondary_chassis: vehicle.secondary_chassis ?? '',
    vehicle_type: vehicle.vehicle_type,
    manufacture_year: vehicle.manufacture_year?.toString() ?? '',
    model_year: vehicle.model_year?.toString() ?? '',
    renavam: vehicle.renavam ?? '',
    engine: vehicle.engine ?? '',
    mileage_at_entry: vehicle.mileage_at_entry?.toString() ?? '',
    next_service_km: vehicle.next_service_km?.toString() ?? '',
    next_service_date: vehicle.next_service_date?.slice(0, 10) ?? '',
    fuel_type: vehicle.fuel_type ?? '',
    color: vehicle.color ?? '',
    notes: vehicle.notes ?? '',
  });

  // Mesma consulta de placa do Create: corrigir a placa e re-buscar os dados técnicos.
  const { buscar, buscando, retorno } = useConsultaPlaca(
    setData as unknown as Parameters<typeof useConsultaPlaca>[0],
  );

  // Foca + rola até o primeiro campo inválido quando o servidor responde com erros.
  React.useEffect(() => {
    const firstInvalid = FIELD_ORDER.find((field) => errors[field]);
    if (!firstInvalid) return;
    const el = document.getElementById(firstInvalid);
    if (el) {
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      el.focus({ preventScroll: true });
    }
  }, [errors]);

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    put(`/oficina-auto/veiculos/${vehicle.id}`);
  }

  return (
    <>
      <Head title={`Editar ${vehicle.plate} · Oficina Auto`} />
      <div className="px-4 py-6 max-w-3xl mx-auto">
        <div className="-mx-6">
        <PageHeader
          title={`Editar ${vehicle.plate}`}
          subtitle="Atualizar dados do veículo"
          actions={
            <Link href={`/oficina-auto/veiculos/${vehicle.id}`}>
              <Button variant="ghost">
                <ArrowLeft className="size-4 mr-1" />
                Voltar
              </Button>
            </Link>
          }
        />
        </div>

        <form onSubmit={handleSubmit} className="space-y-4 pt-4">
          <ResumoDeErros erros={errors} rotulos={ROTULOS_VEICULO} />
          <div className="grid grid-cols-2 gap-4">
            <div>
              <Label htmlFor="plate">Placa principal *</Label>
              <Inline gap={2} align="start">
                <Input
                  id="plate"
                  value={data.plate}
                  onChange={(e) => setData('plate', e.target.value.toUpperCase())}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                      e.preventDefault();
                      void buscar(data.plate);
                    }
                  }}
                  maxLength={10}
                  required
                  className="flex-1"
                  aria-describedby="plate-dica"
                  aria-invalid={!!errors.plate}
                />
                <Button
                  type="button"
                  variant="secondary"
                  onClick={() => void buscar(data.plate)}
                  disabled={buscando || !data.plate}
                  title="Buscar dados do veículo pela placa"
                >
                  {buscando ? <Loader2 className="size-4 animate-spin" /> : <Search className="size-4" />}
                  <span className="ml-1">Buscar</span>
                </Button>
              </Inline>
              {data.plate.trim() && <MercosulPlate plate={data.plate.trim()} size="sm" className="mt-2" />}
              {errors.plate && <p className="text-sm text-destructive mt-1">{errors.plate}</p>}
              <RetornoConsultaPlaca retorno={retorno} />
            </div>
            <div>
              <Label htmlFor="secondary_plate">Placa secundária (cavalo+reboque)</Label>
              <Input
                id="secondary_plate"
                value={data.secondary_plate}
                onChange={(e) => setData('secondary_plate', e.target.value.toUpperCase())}
                maxLength={10}
                aria-invalid={!!errors.secondary_plate}
              />
              {data.secondary_plate.trim() && (
                <MercosulPlate plate={data.secondary_plate.trim()} size="sm" className="mt-2" />
              )}
              {errors.secondary_plate && (
                <p className="text-sm text-destructive mt-1">{errors.secondary_plate}</p>
              )}
            </div>
          </div>

          <DonoEModelo clientes={clientes} valores={data} erros={errors} onMudar={(campo, valor) => setData(campo, valor)} />

          <div className="grid grid-cols-2 gap-4">
            <div>
              <Label htmlFor="chassis">Chassi</Label>
              <Input
                id="chassis"
                value={data.chassis}
                onChange={(e) => setData('chassis', e.target.value)}
                maxLength={30}
                aria-invalid={!!errors.chassis}
              />
              {errors.chassis && <p className="text-sm text-destructive mt-1">{errors.chassis}</p>}
            </div>
            <div>
              <Label htmlFor="secondary_chassis">Chassi secundário</Label>
              <Input
                id="secondary_chassis"
                value={data.secondary_chassis}
                onChange={(e) => setData('secondary_chassis', e.target.value)}
                maxLength={30}
                aria-invalid={!!errors.secondary_chassis}
              />
              {errors.secondary_chassis && (
                <p className="text-sm text-destructive mt-1">{errors.secondary_chassis}</p>
              )}
            </div>
          </div>

          <div className="grid grid-cols-3 gap-4">
            <div>
              <Label htmlFor="vehicle_type">Tipo *</Label>
              <Select value={data.vehicle_type} onValueChange={(v) => setData('vehicle_type', v)}>
                <SelectTrigger id="vehicle_type" aria-invalid={!!errors.vehicle_type}>
                  <SelectValue placeholder="Selecione o tipo" />
                </SelectTrigger>
                <SelectContent>
                  {Object.entries(vehicleTypes).map(([k, label]) => (
                    <SelectItem key={k} value={k}>
                      {label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {errors.vehicle_type && (
                <p className="text-sm text-destructive mt-1">{errors.vehicle_type}</p>
              )}
            </div>
            <div>
              <Label htmlFor="manufacture_year">Ano fabricação</Label>
              <Input
                id="manufacture_year"
                type="number"
                value={data.manufacture_year}
                onChange={(e) => setData('manufacture_year', e.target.value)}
                min={1900}
                max={2100}
                aria-invalid={!!errors.manufacture_year}
              />
              {errors.manufacture_year && (
                <p className="text-sm text-destructive mt-1">{errors.manufacture_year}</p>
              )}
            </div>
            <div>
              <Label htmlFor="model_year">Ano modelo</Label>
              <Input
                id="model_year"
                type="number"
                value={data.model_year}
                onChange={(e) => setData('model_year', e.target.value)}
                min={1900}
                max={2100}
                aria-invalid={!!errors.model_year}
              />
              {errors.model_year && (
                <p className="text-sm text-destructive mt-1">{errors.model_year}</p>
              )}
            </div>
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div>
              <Label htmlFor="renavam">Renavam</Label>
              <Input
                id="renavam"
                value={data.renavam}
                onChange={(e) => setData('renavam', e.target.value)}
                maxLength={11}
                aria-invalid={!!errors.renavam}
              />
              {errors.renavam && <p className="text-sm text-destructive mt-1">{errors.renavam}</p>}
            </div>
            <div>
              <Label htmlFor="engine">Motor</Label>
              <Input
                id="engine"
                value={data.engine}
                onChange={(e) => setData('engine', e.target.value)}
                maxLength={50}
                aria-invalid={!!errors.engine}
              />
              {errors.engine && <p className="text-sm text-destructive mt-1">{errors.engine}</p>}
            </div>
          </div>

          <div className="grid grid-cols-3 gap-4">
            <div>
              <Label htmlFor="fuel_type">Combustível</Label>
              <Input
                id="fuel_type"
                value={data.fuel_type}
                onChange={(e) => setData('fuel_type', e.target.value)}
                maxLength={30}
                aria-invalid={!!errors.fuel_type}
              />
              {errors.fuel_type && (
                <p className="text-sm text-destructive mt-1">{errors.fuel_type}</p>
              )}
            </div>
            <div>
              <Label htmlFor="color">Cor</Label>
              <Input
                id="color"
                value={data.color}
                onChange={(e) => setData('color', e.target.value)}
                maxLength={30}
                aria-invalid={!!errors.color}
              />
              {errors.color && <p className="text-sm text-destructive mt-1">{errors.color}</p>}
            </div>
            <div>
              <Label htmlFor="mileage_at_entry">KM entrada</Label>
              <Input
                id="mileage_at_entry"
                type="number"
                value={data.mileage_at_entry}
                onChange={(e) => setData('mileage_at_entry', e.target.value)}
                min={0}
                aria-invalid={!!errors.mileage_at_entry}
              />
              {errors.mileage_at_entry && (
                <p className="text-sm text-destructive mt-1">{errors.mileage_at_entry}</p>
              )}
            </div>
            <div>
              <Label htmlFor="next_service_km">Próxima revisão (km)</Label>
              <Input
                id="next_service_km"
                type="number"
                value={data.next_service_km}
                onChange={(e) => setData('next_service_km', e.target.value)}
                min={0}
                aria-invalid={!!errors.next_service_km}
              />
              {errors.next_service_km && (
                <p className="text-sm text-destructive mt-1">{errors.next_service_km}</p>
              )}
            </div>
            <div>
              <Label htmlFor="next_service_date">Próxima revisão (data)</Label>
              <Input
                id="next_service_date"
                type="date"
                value={data.next_service_date}
                onChange={(e) => setData('next_service_date', e.target.value)}
                aria-invalid={!!errors.next_service_date}
              />
              {errors.next_service_date && (
                <p className="text-sm text-destructive mt-1">{errors.next_service_date}</p>
              )}
            </div>
          </div>

          <div>
            <Label htmlFor="notes">Observações</Label>
            <Textarea
              id="notes"
              value={data.notes}
              onChange={(e) => setData('notes', e.target.value)}
              rows={3}
              aria-invalid={!!errors.notes}
            />
            {errors.notes && <p className="text-sm text-destructive mt-1">{errors.notes}</p>}
          </div>

          <div className="flex justify-end gap-2 pt-4 border-t">
            <Link href={`/oficina-auto/veiculos/${vehicle.id}`}>
              <Button variant="outline" type="button">Cancelar</Button>
            </Link>
            <Button type="submit" disabled={processing}>
              <Save className="size-4 mr-1" />
              {processing ? 'Salvando…' : 'Salvar alterações'}
            </Button>
          </div>
        </form>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
VehiclesEdit.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
