// @memcofre
//   tela: /crm/campaigns
//   module: Crm
//   stories: thread Crm/11 (CampaignController@index · Blade → Inertia, detalhe em drawer)
//   permissao: crm.access_all_campaigns | crm.access_own_campaigns
//
// Lista de campanhas do CRM, atrás da flag useV2CrmCampanhas (OFF). Charter: ./Index.charter.md
// Casos: ./Index.casos.md · Âncora de design: prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Campanhas()
// Contrato: governance/design/contracts/crm-campanhas.contract.json
//
// Só leitura. Criar e editar levam às páginas da Blade; excluir e ENVIAR continuam na tela clássica
// (`?classico=1`). Esta tela nunca dispara notificação (RUNBOOK-campanhas §6).
//
// Onda F de usabilidade (2026-12-14): molde de Leads (CrmFiltros, CrmCartao "x de y", busca de 190px
// na barra, Confortável/Compacto), coluna "Ação" do protótipo (ver, editar, ir à tela clássica), selos no tom
// do CRM, gaveta CrmGaveta do CRM, estado vazio que diz o próximo passo e carga adiada com "Tentar de novo".

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState, type ReactNode } from 'react';
import { ChevronDown, Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import CrmCabecalho from '../_components/CrmCabecalho';
import {
  CRM_BOTAO, CrmBusca, CrmCartao, CrmDensidade, CrmFiltros, CrmGaveta, CrmLimparFiltros, CrmMini, CrmPilula, CrmSecao,
} from '../_components/CrmBlocos';
import { contarFiltros } from '../_components/filtros';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { useCockpit } from '@/Hooks/useCockpit';

const ROTA = '/crm/campaigns';
const CLASSICO = `${ROTA}?classico=1`;
const TODOS = '__todos';
const CAMPOS_FILTRO = ['campaign_type', 'q'];

interface Campanha {
  id: number; nome: string; tipo: 'sms' | 'email'; contatos: number; criado_por: string | null;
  criado_em: string | null; enviada_em: string | null; assunto: string | null; corpo: string;
}
type Filtros = Record<string, string | undefined>;
interface Props {
  filtros: Filtros;
  campanhas?: PaginatorShape<Campanha>;
  campanha?: Campanha | null;
}

const rotuloTipo = (t: Campanha['tipo']) => (t === 'sms' ? 'SMS' : 'E-mail');

function filtrar(filtros: Filtros, mudanca: Filtros) {
  router.get(ROTA, { ...filtros, ...mudanca }, { preserveState: true, preserveScroll: true, replace: true });
}

function verCampanha(filtros: Filtros, id: number | null) {
  router.get(ROTA, id ? { ...filtros, campanha: String(id) } : filtros, {
    only: ['campanha'], preserveState: true, preserveScroll: true, replace: true,
  });
}

export default function CampanhasIndex({ filtros, campanhas, campanha }: Props) {
  const cockpit = useCockpit();
  const [compacta, setCompacta] = useState(false);
  const semFiltro = !contarFiltros(filtros, CAMPOS_FILTRO);

  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Campanhas" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <CrmFiltros data-contract="crm-filtros" ativos={contarFiltros(filtros, ['campaign_type'])}>
          <div className="grid gap-3 sm:grid-cols-4">
            <div className="flex flex-col gap-1">
              <Label>Tipo de campanha</Label>
              <Select
                value={filtros.campaign_type || TODOS}
                onValueChange={(v) => filtrar(filtros, { campaign_type: v === TODOS ? undefined : v })}
              >
                <SelectTrigger aria-label="Tipo de campanha"><SelectValue /></SelectTrigger>
                <SelectContent container={cockpit}>
                  <SelectItem value={TODOS}>Todos</SelectItem>
                  <SelectItem value="sms">SMS</SelectItem>
                  <SelectItem value="email">E-mail</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </CrmFiltros>

        <CrmCartao
          data-contract="crm-campanhas"
          titulo="Todas as campanhas"
          nota={campanhas ? `${campanhas.data.length} de ${campanhas.total}` : null}
          semPadding
        >
          <div className="flex flex-col gap-3 p-3">
            <div className="flex flex-wrap items-center gap-2" data-contract="crm-toolbar">
              <CrmBusca rota={ROTA} filtros={filtros} placeholder="Buscar campanha" />
              <div className="ml-auto flex flex-wrap items-center gap-2">
                <CrmDensidade compacta={compacta} onChange={setCompacta} />
                <Button asChild size="sm" className={CRM_BOTAO}><a href={`${ROTA}/create`}><Plus /> Adicionar</a></Button>
              </div>
            </div>

            <DeferredComErro data="campanhas" titulo="Não foi possível carregar as campanhas." fallback={<Skeleton className="h-64 w-full" />}>
              {campanhas ? (
                <>
                  <DataTable<Campanha>
                    caption="Campanhas"
                    columns={colunas(filtros, cockpit)}
                    data={campanhas.data}
                    pagination={campanhas}
                    endpoint={ROTA}
                    filters={filtros}
                    showSearch={false}
                    emptyMessage={semFiltro
                      ? 'Nenhuma campanha criada. Use Adicionar para montar a primeira (SMS ou e-mail para um grupo de contatos).'
                      : 'Nenhuma campanha com esses filtros'}
                    rowKey={(r) => r.id}
                    onRowClick={(r) => verCampanha(filtros, r.id)}
                    density={compacta ? 'grid' : 'grid-relaxed'}
                    zebra={false}
                    tableWrapperClassName="overflow-hidden rounded-md border border-border"
                  />
                  {campanhas.data.length === 0 ? <CrmLimparFiltros rota={ROTA} filtros={filtros} campos={CAMPOS_FILTRO} /> : null}
                </>
              ) : null}
            </DeferredComErro>
          </div>
        </CrmCartao>
      </div>

      {campanha ? (
        <CrmGaveta
          onFechar={() => verCampanha(filtros, null)}
          selo={<>
            <CrmPilula tom={campanha.tipo === 'sms' ? 'warn' : 'info'}>{rotuloTipo(campanha.tipo)}</CrmPilula>
            <CrmPilula tom={campanha.enviada_em ? 'ok' : 'mute'}>{campanha.enviada_em ? 'Enviada' : 'Não enviada'}</CrmPilula>
          </>}
          titulo={campanha.nome}
          subtitulo={campanha.enviada_em ? `Enviada em ${campanha.enviada_em}` : 'Ainda não enviada'}
          rodape={<>
            <Button asChild variant="outline"><a href={CLASSICO} title="Excluir e enviar ainda moram na tela clássica">Excluir ou enviar na tela clássica</a></Button>
            {campanha.enviada_em ? null : <Button asChild><a href={`${ROTA}/${campanha.id}/edit`}>Editar</a></Button>}
          </>}
        >
          <CrmSecao titulo="Campanha">
            <CrmMini linhas={[
              ['Assunto', campanha.assunto || '—'], ['Contatos', String(campanha.contatos)],
              ['Criada por', campanha.criado_por || '—'], ['Criada em', campanha.criado_em || '—'],
            ]} />
          </CrmSecao>
          <CrmSecao titulo={campanha.tipo === 'sms' ? 'Corpo do SMS' : 'Corpo do e-mail'}>
            <p className="m-0 whitespace-pre-line" style={{ color: 'var(--text-dim)' }}>{campanha.corpo || '—'}</p>
          </CrmSecao>
        </CrmGaveta>
      ) : null}
    </div>
  );
}

function colunas(filtros: Filtros, cockpit: HTMLElement | null): ColumnDef<Campanha>[] {
  return [
    {
      // A coluna "Ação" do protótipo (`Kebab` de `Campanhas()`): ver e editar. Enviar segue na tela clássica.
      id: 'Ação', header: 'Ação', meta: { width: 92, resizable: false },
      cell: ({ row }) => (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="outline" size="sm" className="h-[26px] text-[11.5px]" aria-label={`Ações de ${row.original.nome}`}
              onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>Ações <ChevronDown className="size-3" /></Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent container={cockpit} align="start" onClick={(e) => e.stopPropagation()}>
            <DropdownMenuItem onSelect={() => verCampanha(filtros, row.original.id)}>Ver campanha</DropdownMenuItem>
            {row.original.enviada_em ? null : (
              <DropdownMenuItem asChild><a href={`${ROTA}/${row.original.id}/edit`}>Editar</a></DropdownMenuItem>
            )}
            <DropdownMenuItem asChild><a href={CLASSICO}>Excluir ou enviar na tela clássica</a></DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      ),
    },
    {
      id: 'nome', header: 'Nome da campanha', meta: { width: 280 },
      cell: ({ row }) => (
        <span className="inline-flex items-center gap-2">
          {row.original.nome}
          {row.original.enviada_em ? <span title={`Enviada em ${row.original.enviada_em}`}><CrmPilula tom="ok">Enviada</CrmPilula></span> : null}
        </span>
      ),
    },
    {
      id: 'tipo', header: 'Tipo de campanha', meta: { width: 150 },
      cell: ({ row }) => <CrmPilula tom={row.original.tipo === 'sms' ? 'warn' : 'info'}>{rotuloTipo(row.original.tipo)}</CrmPilula>,
    },
    { id: 'contatos', header: 'Contatos', meta: { width: 108, mono: true, align: 'right' }, cell: ({ row }) => row.original.contatos },
    { id: 'criado_por', header: 'Criado por', meta: { width: 160 }, cell: ({ row }) => row.original.criado_por || '—' },
    { id: 'criado_em', header: 'Criado em', meta: { width: 160, mono: true }, cell: ({ row }) => row.original.criado_em || '—' },
  ];
}

CampanhasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
