// @memcofre
//   tela: /crm/call-log
//   module: Crm
//   stories: thread Crm/12 (CallLogController@index · Blade → Inertia)
//   permissao: crm.view_all_call_log | crm.view_own_call_log (+ config enable_crm_call_log)
//
// Registro de chamadas do CRM, atrás da flag useV2CrmChamadas (OFF). Charter: ./Index.charter.md
// Casos: ./Index.casos.md · Âncora de design: prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Chamadas()
// Contrato: governance/design/contracts/crm-chamadas.contract.json
//
// Os registros chegam pelo app (API do Connector); a tela só lista e, para o admin, exclui em massa
// pela MESMA rota da Blade (`POST /crm/mass-delete-call-log`).
//
// Onda F de usabilidade (2026-12-14): molde de Leads (CrmFiltros com contador, CrmCartao "x de y",
// busca de 190px na barra, Confortável/Compacto no Segmented), selo do tipo no tom do CRM, exclusão em massa confirmada no AlertDialog do DS (sai o
// `window.confirm`), estado vazio com "Limpar filtros" e carga adiada que falha com "Tentar de novo".

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import {
  AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { toast } from 'sonner';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmBusca, CrmCartao, CrmDensidade, CrmFiltros, CrmLimparFiltros, CrmPilula, type TomPilula } from '../_components/CrmBlocos';
import { contarFiltros } from '../_components/filtros';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { useCockpit } from '@/Hooks/useCockpit';

const ROTA = '/crm/call-log';
const EXCLUIR = '/crm/mass-delete-call-log';
const TODOS = '__todos';
const CAMPOS_FILTRO = ['contact_id', 'user_id', 'start_time', 'end_time', 'q'];

interface Opcao { value: string; label: string }
interface Chamada {
  id: number; inicio: string | null; fim: string | null; duracao: string | null; tipo: string | null;
  numero: string; nome_no_celular: string | null; contato: string | null; usuario: string | null; criado_por: string | null;
}
type Filtros = Record<string, string | undefined>;
interface Props {
  filtros: Filtros;
  pode_excluir: boolean;
  opcoes?: { contatos: Opcao[]; usuarios: Opcao[] };
  chamadas?: PaginatorShape<Chamada>;
}

const TIPO: Record<string, { rotulo: string; tom: TomPilula }> = {
  incoming: { rotulo: 'Recebida', tom: 'info' },
  outgoing: { rotulo: 'Efetuada', tom: 'ok' },
  missed: { rotulo: 'Perdida', tom: 'neg' },
};

function filtrar(filtros: Filtros, mudanca: Filtros) {
  router.get(ROTA, { ...filtros, ...mudanca }, { preserveState: true, preserveScroll: true, replace: true });
}

export default function ChamadasIndex({ filtros, pode_excluir, opcoes, chamadas }: Props) {
  const cockpit = useCockpit();
  const [compacta, setCompacta] = useState(false);
  const [marcadas, setMarcadas] = useState<number[]>([]);
  const [confirmando, setConfirmando] = useState(false);
  const pagina = chamadas?.data ?? [];
  const todasMarcadas = pagina.length > 0 && pagina.every((c) => marcadas.includes(c.id));
  const qtd = marcadas.length === 1 ? '1 registro de chamada' : `${marcadas.length} registros de chamada`;

  function excluir() {
    const n = marcadas.length;
    router.post(EXCLUIR, { selected_rows: marcadas.join(',') }, {
      preserveScroll: true,
      onSuccess: () => { setMarcadas([]); setConfirmando(false); toast.success(n === 1 ? '1 registro excluído.' : `${n} registros excluídos.`); },
      onError: () => toast.error('Não foi possível excluir. Nada foi apagado; tente de novo.'),
    });
  }

  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Registro de chamadas" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <CrmFiltros data-contract="crm-filtros" ativos={contarFiltros(filtros, ['contact_id', 'user_id', 'start_time', 'end_time'])}>
          <DeferredComErro data="opcoes" titulo="Não foi possível carregar os filtros." fallback={<Skeleton className="h-16 w-full" />}>
            <div className="grid gap-3 sm:grid-cols-4">
              <Filtro rotulo="Contato" campo="contact_id" lista={opcoes?.contatos} filtros={filtros} />
              <Filtro rotulo="Registro criado por" campo="user_id" lista={opcoes?.usuarios} filtros={filtros} />
              <div className="flex flex-col gap-1">
                <Label htmlFor="cha-de">Intervalo de datas — de</Label>
                <Input id="cha-de" type="date" value={filtros.start_time ?? ''} onChange={(e) => filtrar(filtros, { start_time: e.target.value || undefined })} />
              </div>
              <div className="flex flex-col gap-1">
                <Label htmlFor="cha-ate">até</Label>
                <Input id="cha-ate" type="date" value={filtros.end_time ?? ''} onChange={(e) => filtrar(filtros, { end_time: e.target.value || undefined })} />
              </div>
            </div>
          </DeferredComErro>
        </CrmFiltros>

        <CrmCartao
          data-contract="crm-chamadas"
          titulo="Registro de chamadas"
          nota={chamadas ? `${chamadas.data.length} de ${chamadas.total}` : null}
          semPadding
        >
          <div className="flex flex-col gap-3 p-3">
            <div className="flex flex-wrap items-center gap-2" data-contract="crm-toolbar">
              <CrmBusca rota={ROTA} filtros={filtros} placeholder="Buscar por contato ou número" />
              <div className="ml-auto flex flex-wrap items-center gap-2">
                <CrmDensidade compacta={compacta} onChange={setCompacta} />
              </div>
            </div>

            <DeferredComErro data="chamadas" titulo="Não foi possível carregar as chamadas." fallback={<Skeleton className="h-64 w-full" />}>
              {chamadas ? (
                <>
                  <DataTable<Chamada>
                    caption="Registro de chamadas"
                    columns={COLUNAS}
                    data={chamadas.data}
                    pagination={chamadas}
                    endpoint={ROTA}
                    filters={filtros}
                    showSearch={false}
                    emptyMessage={contarFiltros(filtros, CAMPOS_FILTRO)
                      ? 'Nenhum registro com esses filtros'
                      : 'Nenhuma chamada registrada ainda. As chamadas chegam pelo aplicativo do celular.'}
                    rowKey={(r) => r.id}
                    density={compacta ? 'grid' : 'grid-relaxed'}
                    zebra={false}
                    tableWrapperClassName="overflow-hidden rounded-md border border-border"
                    selection={pode_excluir ? {
                      isSelected: (r) => marcadas.includes(r.id),
                      onToggle: (r) => setMarcadas((m) => (m.includes(r.id) ? m.filter((x) => x !== r.id) : [...m, r.id])),
                      allState: todasMarcadas ? 'all' : marcadas.length ? 'some' : 'none',
                      onToggleAll: (marcar) => setMarcadas(marcar ? pagina.map((c) => c.id) : []),
                      rowLabel: (r) => `chamada de ${r.inicio ?? r.numero}`,
                    } : undefined}
                  />
                  {chamadas.data.length === 0 ? <CrmLimparFiltros rota={ROTA} filtros={filtros} campos={CAMPOS_FILTRO} /> : null}
                  {pode_excluir ? (
                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground" data-contract="crm-rodape">
                      <span>{marcadas.length ? `${qtd} selecionado(s)` : 'Selecione linhas para excluir em massa.'}</span>
                      <Button className={`ml-auto ${CRM_BOTAO}`} variant="outline" size="sm" disabled={!marcadas.length} onClick={() => setConfirmando(true)}>Excluir selecionados</Button>
                    </div>
                  ) : null}
                </>
              ) : null}
            </DeferredComErro>
          </div>
        </CrmCartao>
      </div>

      <AlertDialog open={confirmando} onOpenChange={setConfirmando}>
        <AlertDialogContent container={cockpit}>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir {qtd}?</AlertDialogTitle>
            <AlertDialogDescription>
              Os registros somem da lista e dos relatórios do CRM. Esta ação não pode ser desfeita.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <Button variant="destructive" onClick={excluir}>Excluir {qtd}</Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

function Filtro({ rotulo, campo, lista, filtros }: { rotulo: string; campo: string; lista?: Opcao[]; filtros: Filtros }) {
  const cockpit = useCockpit();
  return (
    <div className="flex flex-col gap-1">
      <Label>{rotulo}</Label>
      <Select value={filtros[campo] || TODOS} onValueChange={(v) => filtrar(filtros, { [campo]: v === TODOS ? undefined : v })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent container={cockpit}>
          <SelectItem value={TODOS}>Todos</SelectItem>
          {(lista ?? []).map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </div>
  );
}

const texto = (header: string, acc: (r: Chamada) => ReactNode, width = 150, mono = false): ColumnDef<Chamada> => ({
  id: header, header, cell: ({ row }) => acc(row.original) || '—', meta: { width, mono },
});

// Três colunas de tempo, como no protótipo (`Chamadas()` do crm-blade-telas.jsx) e no charter.
const COLUNAS: ColumnDef<Chamada>[] = [
  texto('Hora de início', (r) => r.inicio, 150, true),
  texto('Hora de término', (r) => r.fim, 150, true),
  texto('Duração da chamada', (r) => r.duracao, 156, true),
  texto('Tipo de chamada', (r) => {
    const t = r.tipo ? TIPO[r.tipo] : undefined;
    return t ? <CrmPilula tom={t.tom}>{t.rotulo}</CrmPilula> : r.tipo;
  }, 140),
  texto('Nº do contato', (r) => (r.nome_no_celular ? `${r.numero} (${r.nome_no_celular})` : r.numero), 168),
  texto('Contato', (r) => r.contato, 210),
  texto('Usuário', (r) => r.usuario, 160),
  texto('Registro criado por', (r) => r.criado_por, 170),
];

ChamadasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
