// @memcofre tela=/oficina-auto/ordens-servico/create module=OficinaAuto
// Nova OS: a página de recepção do veículo, dentro da moldura do módulo.
// Forma: prototipo-ui/cowork/Wagner/oficina-forms.jsx §OsFormulario, aprovado [W] 2026-12-22.
// Contrato em Create.charter.md + Create.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-create.md
//
//   Veículo → O que o cliente relatou → Estado na chegada → Quem faz e para quando → Dados da OS
//
// A OS nasce `aberta`, em Recepção: quem move etapa é o fluxo (ADR 0143), nunca esta tela.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Box } from '@/Components/layout';
import AvisosDaAbertura from '../_components/recursos/AvisosDaAbertura';
import CampoCliente, { type ClienteOpcao } from './_components/CampoCliente';
import EntryCheckinFields from './_components/EntryCheckinFields';
import CampoDeData from './_components/formulario/CampoDeData';
import EscolhaDoVeiculo from './_components/formulario/EscolhaDoVeiculo';
import PaginaDoFormulario from './_components/formulario/PaginaDoFormulario';
import Quilometragem from './_components/formulario/Quilometragem';
import QuemEPrazo from './_components/formulario/QuemEPrazo';
import RelatoDoCliente from './_components/formulario/RelatoDoCliente';
import { useConferencia } from './_components/formulario/conferencia';
import { clienteAoTrocar } from './_components/formulario/clienteDoVeiculo';
import { ALTURA, Campo, Grupo } from './_components/formulario/partes';
import type { Historico, Opcoes, VeiculoOpcao } from './_components/formulario/tipos';

/** Rótulo de cada campo, na ordem do formulário: alimenta o resumo de erros do topo. */
const ROTULOS: Record<string, string> = {
  agendamento_id: 'Agenda',
  vehicle_id: 'Veículo',
  contact_id: 'Cliente',
  notes: 'Relato',
  mileage_at_service: 'Quilometragem',
  fuel_level_at_entry: 'Combustível',
  expected_completion: 'Prazo combinado',
  assigned_user_id: 'Mecânico',
  box_label: 'Box ou elevador',
  order_type: 'Tipo de OS',
  entered_at: 'Entrada',
};

interface Props {
  vehicles: VeiculoOpcao[];
  contacts?: ClienteOpcao[];
  /** Tipos de veículo: habilita o cadastro rápido sem sair da OS. */
  vehicleTypes?: Record<string, string>;
  historico?: Historico;
  opcoes?: Opcoes;
  /** A empresa ligou alguma função da oficina: mostra dívida, garantia, recusados e km antes de abrir. */
  avisos_ligados?: boolean;
  /** Entrada da Agenda que esta OS atende ("Chegou, abrir OS"); null = OS fora da agenda. */
  agendamento?: { id: number; quando: string; vehicle_id: number; contact_id: number | null; motivo: string | null } | null;
}

/** ?vehicle={id}: só vale id que veio na lista, que já é da empresa (Tier 0, ADR 0093). */
function veiculoDaUrl(vehicles: VeiculoOpcao[]): string {
  const id = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('vehicle');
  return id && vehicles.some((v) => String(v.id) === id) ? id : '';
}

export default function ServiceOrdersCreate({ vehicles, contacts: daEmpresa = [], vehicleTypes, historico, opcoes, agendamento, avisos_ligados = false }: Props) {
  const [novos, setNovos] = useState<ClienteOpcao[]>([]); // cadastrados aqui mesmo, sem sair da OS
  const contacts = [...novos, ...daEmpresa];
  const veiculoInicial = agendamento ? String(agendamento.vehicle_id) : veiculoDaUrl(vehicles);
  const { data, setData, post, processing, errors, isDirty } = useForm({
    agendamento_id: agendamento?.id ?? '',
    vehicle_id: veiculoInicial,
    contact_id: agendamento?.contact_id ? String(agendamento.contact_id)
      : clienteAoTrocar('', vehicles.find((v) => String(v.id) === veiculoInicial), contacts),
    order_type: 'mecanica',
    mileage_at_service: '',
    km_confirmado: false,
    fuel_level_at_entry: '',
    entry_damages: [] as string[],
    status: 'aberta',
    entered_at: '',
    expected_completion: '',
    assigned_user_id: '',
    box_label: '',
    notes: agendamento?.motivo ?? '',
  });

  const { formRef, erros, tentar } = useConferencia({
    locais: {
      vehicle_id: data.vehicle_id ? undefined : 'Escolha o veículo',
      notes: data.notes.trim() ? undefined : 'Anote o que o cliente relatou',
    },
    doServidor: errors,
    enviando: processing,
    enviar: () => post('/oficina-auto/ordens-servico'),
  });

  return (
    <>
      <Head title="Nova OS · Oficina Auto" />
      <PaginaDoFormulario
        titulo="Nova OS"
        formRef={formRef}
        erros={erros}
        rotulos={ROTULOS}
        sujo={isDirty}
        enviando={processing}
        enviar={{ rotulo: 'Abrir OS', durante: 'Abrindo…', dica: 'abre a OS' }}
        descarte={{
          titulo: 'Descartar a OS em preparo?',
          descricao: 'O que você já preencheu não foi salvo e será perdido.',
          confirmar: 'Descartar',
          cancelar: 'Continuar preenchendo',
        }}
        voltarPara={agendamento ? '/oficina-auto/agenda' : '/oficina-auto/ordens-servico/board'}
        onEnviar={tentar}
      >
        {agendamento ? (
          <p id="agendamento_id" tabIndex={-1} className="pt-1 text-muted-foreground">
            Entrada marcada para {agendamento.quando}. Ao criar a OS, ela sai da agenda.
          </p>
        ) : null}

        <Grupo titulo="Veículo">
          <EscolhaDoVeiculo
            veiculos={vehicles}
            valor={data.vehicle_id}
            cliente={contacts.find((c) => String(c.id) === data.contact_id)?.name}
            tipos={vehicleTypes}
            contatoId={data.contact_id ? Number(data.contact_id) : null}
            erro={erros.vehicle_id}
            osAberta={historico?.aberta[data.vehicle_id]}
            onEscolher={(novo) => {
              const anterior = vehicles.find((v) => String(v.id) === data.vehicle_id);
              setData('vehicle_id', novo ? String(novo.id) : '');
              setData('contact_id', clienteAoTrocar(data.contact_id, novo, contacts, anterior));
            }}
          />
          {contacts.length > 0 ? (
            <Box className="col-span-full">
              <CampoCliente clientes={contacts} valor={data.contact_id} erro={erros.contact_id} onEscolher={(id) => setData('contact_id', id)} onNovo={(c) => setNovos((l) => [...l, c])} />
            </Box>
          ) : null}
          {avisos_ligados ? (
            <Box className="col-span-full empty:hidden">
              <AvisosDaAbertura veiculo={data.vehicle_id} cliente={data.contact_id} km={data.mileage_at_service} />
            </Box>
          ) : null}
        </Grupo>

        <RelatoDoCliente valor={data.notes} obrigatorio erro={erros.notes} onMudar={(v) => setData('notes', v)} />

        <Grupo titulo="Estado na chegada" sub="Protege a oficina e o cliente se houver dúvida na entrega.">
          <Quilometragem
            valor={data.mileage_at_service}
            ultimo={historico?.km[data.vehicle_id]}
            erro={erros.mileage_at_service}
            confirmado={data.km_confirmado}
            onMudar={(v) => setData('mileage_at_service', v)}
            onConfirmar={(v) => setData('km_confirmado', v)}
          />
          <EntryCheckinFields
            fuelLevel={data.fuel_level_at_entry}
            damages={data.entry_damages}
            onFuelChange={(v) => setData('fuel_level_at_entry', v)}
            onDamagesChange={(v) => setData('entry_damages', v)}
            fuelError={erros.fuel_level_at_entry}
          />
        </Grupo>

        <QuemEPrazo
          prazo={data.expected_completion}
          mecanico={data.assigned_user_id}
          box={data.box_label}
          opcoes={opcoes}
          erros={erros}
          onMudar={(campo, v) => setData(campo, v)}
        />

        <Grupo titulo="Dados da OS" sub="Já vem pronto para o caso comum.">
          <Campo id="order_type" rotulo="Tipo de OS" dica="Mecânica usa o quadro de etapas." erro={erros.order_type}>
            <Select value={data.order_type} onValueChange={(v) => setData('order_type', v)}>
              <SelectTrigger id="order_type" className={ALTURA} aria-invalid={!!erros.order_type}><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="mecanica">Mecânica / Reparo (caminhão)</SelectItem>
                <SelectItem value="manutencao">Manutenção simples</SelectItem>
              </SelectContent>
            </Select>
          </Campo>
          <CampoDeData id="entered_at" rotulo="Entrada" dica="Em branco, vale agora." valor={data.entered_at} erro={erros.entered_at} onMudar={(v) => setData('entered_at', v)} />
        </Grupo>
      </PaginaDoFormulario>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ServiceOrdersCreate.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
