// @memcofre tela=/oficina-auto/ordens-servico/{id}/edit module=OficinaAuto
// Editar OS: o mesmo formulário da Nova OS, com a situação, as datas e os itens da OS.
// Forma: prototipo-ui/cowork/Wagner/oficina-forms.jsx §OsFormulario, aprovado [W] 2026-12-22.
// Contrato em Edit.charter.md + Edit.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-edit.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, useForm } from '@inertiajs/react';
import { useCallback, useRef, useState, type ReactNode } from 'react';
import { Box } from '@/Components/layout';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { pedir } from '../_components/recursos/api';
import CampoCliente, { type ClienteOpcao } from './_components/CampoCliente';
import EntryCheckinFields from './_components/EntryCheckinFields';
import type { ServiceOrderItemDto } from './_components/ServiceOrderItemRow';
import CampoDeData from './_components/formulario/CampoDeData';
import EscolhaDoVeiculo from './_components/formulario/EscolhaDoVeiculo';
import ItensDaOs from './_components/formulario/ItensDaOs';
import PaginaDoFormulario from './_components/formulario/PaginaDoFormulario';
import Quilometragem from './_components/formulario/Quilometragem';
import QuemEPrazo from './_components/formulario/QuemEPrazo';
import RelatoDoCliente from './_components/formulario/RelatoDoCliente';
import { clienteAoTrocar } from './_components/formulario/clienteDoVeiculo';
import { useConferencia } from './_components/formulario/conferencia';
import { ALTURA, Campo, Grupo } from './_components/formulario/partes';
import { paraCampoDeData, type Historico, type Opcoes, type VeiculoOpcao } from './_components/formulario/tipos';

/** Rótulo de cada campo, na ordem do formulário: alimenta o resumo de erros do topo. */
const ROTULOS: Record<string, string> = {
  vehicle_id: 'Veículo',
  contact_id: 'Cliente',
  notes: 'Relato',
  mileage_at_service: 'Quilometragem',
  fuel_level_at_entry: 'Combustível',
  expected_completion: 'Prazo combinado',
  assigned_user_id: 'Mecânico',
  box_label: 'Box ou elevador',
  status: 'Situação',
  entered_at: 'Entrada',
  completed_at: 'Concluída em',
  delivered_at: 'Entregue em',
};

interface ServiceOrder {
  id: number;
  vehicle_id: number;
  contact_id: number | null;
  transaction_id: number | null;
  status: string;
  mileage_at_service: number | null;
  fuel_level_at_entry: number | null;
  entry_damages: string[] | null;
  entered_at: string | null;
  expected_completion: string | null;
  completed_at: string | null;
  delivered_at: string | null;
  assigned_user_id?: number | null;
  box_label?: string | null;
  notes: string | null;
  current_stage_id?: number | null;
  items?: ServiceOrderItemDto[];
}

interface Props {
  order: ServiceOrder;
  vehicles: VeiculoOpcao[];
  statuses: Record<string, string>;
  contacts?: ClienteOpcao[];
  vehicleTypes?: Record<string, string>;
  historico?: Historico;
  opcoes?: Opcoes;
  /** Função `controle`: a versão da OS que esta tela abriu. null = função desligada. */
  versao?: string | null;
}

export default function ServiceOrdersEdit({ order, vehicles, statuses, contacts: daEmpresa = [], vehicleTypes, historico, opcoes, versao = null }: Props) {
  const [novos, setNovos] = useState<ClienteOpcao[]>([]); // cadastrados aqui mesmo, sem sair da OS
  const contacts = [...novos, ...daEmpresa];
  const url = `/oficina-auto/ordens-servico/${order.id}`;
  // OS no fluxo de etapas e ainda não concluída: concluir só pela ação do fluxo, que gera a venda e
  // baixa o estoque (UC-OED-16). O servidor também recusa.
  const concluirSoPeloFluxo = order.current_stage_id != null && order.status !== 'concluida';
  // Depois de faturada o cliente é o da venda: trocar o veículo não mexe nele.
  const clienteMuda = order.transaction_id === null;

  const { data, setData, put, processing, errors, isDirty, transform } = useForm({
    vehicle_id: String(order.vehicle_id),
    contact_id: order.contact_id ? String(order.contact_id) : '',
    mileage_at_service: order.mileage_at_service?.toString() ?? '',
    km_confirmado: false,
    fuel_level_at_entry: order.fuel_level_at_entry?.toString() ?? '',
    entry_damages: order.entry_damages ?? [],
    status: order.status,
    entered_at: paraCampoDeData(order.entered_at),
    expected_completion: paraCampoDeData(order.expected_completion),
    completed_at: paraCampoDeData(order.completed_at),
    delivered_at: paraCampoDeData(order.delivered_at),
    assigned_user_id: order.assigned_user_id ? String(order.assigned_user_id) : '',
    box_label: order.box_label ?? '',
    notes: order.notes ?? '',
  });

  // Os itens são gravados um a um, aqui mesmo: cada um muda a versão, e quem salva é a mesma pessoa.
  const versaoAtual = useRef(versao);
  if (versao !== null) transform((d) => ({ ...d, versao: versaoAtual.current }));
  const relerVersao = useCallback(() => {
    if (versaoAtual.current === null) return;
    pedir<{ versao: string }>(`ordens-servico/${order.id}/recursos`).then((r) => { versaoAtual.current = r.versao; }).catch(() => undefined);
  }, [order.id]);

  // A OS que nasceu sem relato (da venda, do app) continua podendo ser salva; a que tem não o perde.
  const exigeRelato = !!order.notes?.trim();
  const { formRef, erros, tentar } = useConferencia({
    locais: {
      vehicle_id: data.vehicle_id ? undefined : 'Escolha o veículo',
      notes: exigeRelato && !data.notes.trim() ? 'Anote o que o cliente relatou' : undefined,
    },
    doServidor: errors,
    enviando: processing,
    enviar: () => put(url),
  });

  return (
    <>
      <Head title={`Editar OS #${order.id} · Oficina Auto`} />
      <PaginaDoFormulario
        titulo={`Editar OS #${order.id}`}
        formRef={formRef}
        erros={erros}
        rotulos={ROTULOS}
        sujo={isDirty}
        enviando={processing}
        enviar={{ rotulo: 'Salvar', durante: 'Salvando…', dica: 'salva' }}
        descarte={{
          titulo: 'Sair sem salvar?',
          descricao: 'As alterações da OS que você fez neste formulário não foram salvas. Os itens já lançados continuam gravados.',
          confirmar: 'Sair sem salvar',
          cancelar: 'Continuar editando',
        }}
        voltarPara={url}
        onEnviar={tentar}
      >
        <Grupo titulo="Veículo">
          <EscolhaDoVeiculo
            veiculos={vehicles}
            valor={data.vehicle_id}
            cliente={contacts.find((c) => String(c.id) === data.contact_id)?.name}
            tipos={vehicleTypes}
            contatoId={data.contact_id ? Number(data.contact_id) : null}
            erro={erros.vehicle_id}
            onEscolher={(novo) => {
              const anterior = vehicles.find((v) => String(v.id) === data.vehicle_id);
              setData('vehicle_id', novo ? String(novo.id) : '');
              if (clienteMuda) setData('contact_id', clienteAoTrocar(data.contact_id, novo, contacts, anterior));
            }}
          />
          {clienteMuda && contacts.length > 0 ? (
            <Box className="col-span-full">
              <CampoCliente clientes={contacts} valor={data.contact_id} erro={erros.contact_id} onEscolher={(id) => setData('contact_id', id)} onNovo={(c) => setNovos((l) => [...l, c])} />
            </Box>
          ) : null}
        </Grupo>

        <RelatoDoCliente valor={data.notes} obrigatorio={exigeRelato} erro={erros.notes} onMudar={(v) => setData('notes', v)} />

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

        <Grupo titulo="Dados da OS">
          <Campo id="status" rotulo="Situação" cheio erro={erros.status}>
            <Select value={data.status} onValueChange={(v) => setData('status', v)}>
              <SelectTrigger id="status" className={ALTURA} aria-invalid={!!erros.status}><SelectValue /></SelectTrigger>
              <SelectContent>
                {Object.entries(statuses)
                  .filter(([k]) => k !== '' && (k !== 'concluida' || !concluirSoPeloFluxo))
                  .map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          {([['entered_at', 'Entrada'], ['completed_at', 'Concluída em'], ['delivered_at', 'Entregue em']] as const).map(([campo, rotulo]) => (
            <CampoDeData key={campo} id={campo} rotulo={rotulo} valor={data[campo]} erro={erros[campo]} onMudar={(v) => setData(campo, v)} />
          ))}
        </Grupo>

        <ItensDaOs osId={order.id} iniciais={order.items ?? []} onMudou={relerVersao} />
      </PaginaDoFormulario>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ServiceOrdersEdit.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
