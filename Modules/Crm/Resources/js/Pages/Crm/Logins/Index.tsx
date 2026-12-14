// @memcofre
//   tela: /crm/all-contacts-login
//   module: Crm
//   stories: thread Crm/16 (ContactLoginController@allContactsLoginList · Blade → Inertia · D3)
//   permissao: crm.access_contact_login
//
// Logins do portal do contato. Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Âncora de design: alvo crm--logins--index (A2) · prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Logins()
// Contrato: governance/design/contracts/crm-logins.contract.json
//
// Atrás da flag useV2CrmLogins. Editar login abre uma gaveta (onda F-backend, UC-CRMLOG-07) que lê e
// grava por JSON; adicionar e excluir seguem nos modais da Blade, aberta por `?classico=1`. A senha
// nunca chega às props nem à gaveta.
//
// Onda F de usabilidade (2026-12-14): molde de Leads (CrmFiltros recolhível com contador de filtros
// ligados, CrmCartao "x de y", busca de 190px na barra, Confortável/Compacto), "Editar login" com o nome
// da pessoa no rótulo acessível, estado vazio com "Limpar filtros" e carga adiada que falha com "Tentar de novo".

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useMemo, useState, type ReactNode } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmBusca, CrmCartao, CrmDensidade, CrmFiltros, CrmLimparFiltros } from '../_components/CrmBlocos';
import { contarFiltros } from '../_components/filtros';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { useCockpit } from '@/Hooks/useCockpit';
import CrmLoginGaveta from './_components/CrmLoginGaveta';

const ROTA = '/crm/all-contacts-login';
const CLASSICO = `${ROTA}?classico=1`;
const TODOS = '__todos';
const CAMPOS_FILTRO = ['contact_id', 'q'];

interface Opcao { value: string; label: string }
interface Login {
  id: number; contato: string; usuario: string; nome: string; email: string;
  departamento: string | null; designacao: string | null;
}
type Filtros = Record<string, string | undefined>;
interface Props {
  filtros: Filtros;
  opcoes?: { contatos: Opcao[] };
  logins?: PaginatorShape<Login>;
}

function filtrar(filtros: Filtros, mudanca: Filtros) {
  router.get(ROTA, { ...filtros, ...mudanca }, { preserveState: true, preserveScroll: true, replace: true });
}

const texto = (header: string, acc: (r: Login) => ReactNode, width = 160, mono = false): ColumnDef<Login> => ({
  id: header, header, cell: ({ row }) => acc(row.original) || '—', meta: { width, mono },
});

const colunas = (editar: (r: Login) => void): ColumnDef<Login>[] => [
  // Editar abre a gaveta na própria lista (UC-CRMLOG-07).
  texto('Ação', (r) => (
    <Button variant="outline" size="sm" className={CRM_BOTAO} aria-label={`Editar login de ${r.nome}`} onClick={() => editar(r)}>
      Editar login
    </Button>
  ), 110),
  texto('Contato', (r) => r.contato, 220),
  texto('Nome de usuário', (r) => r.usuario, 160, true),
  texto('Nome', (r) => r.nome, 180),
  texto('E-mail', (r) => r.email, 240),
  texto('Departamento', (r) => r.departamento, 150),
  texto('Designação', (r) => r.designacao),
];

export default function LoginsIndex({ filtros, opcoes, logins }: Props) {
  const cockpit = useCockpit();
  const [compacta, setCompacta] = useState(false);
  const [editando, setEditando] = useState<Login | null>(null);
  const [aviso, setAviso] = useState<string | null>(null);
  const COLUNAS = useMemo(() => colunas((r) => { setAviso(null); setEditando(r); }), []);
  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Login de contatos" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <CrmFiltros data-contract="crm-filtros" ativos={contarFiltros(filtros, ['contact_id'])}>
          <DeferredComErro data="opcoes" titulo="Não foi possível carregar a lista de contatos." fallback={<Skeleton className="h-16 w-full" />}>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              <div className="flex flex-col gap-1">
                <Label>Contato</Label>
                <Select value={filtros.contact_id || TODOS} onValueChange={(v) => filtrar(filtros, { contact_id: v === TODOS ? undefined : v })}>
                  <SelectTrigger aria-label="Contato"><SelectValue /></SelectTrigger>
                  <SelectContent container={cockpit}>
                    <SelectItem value={TODOS}>Todos</SelectItem>
                    {(opcoes?.contatos ?? []).map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
              </div>
            </div>
          </DeferredComErro>
        </CrmFiltros>

        <CrmCartao
          data-contract="crm-logins"
          titulo="Login de todos os contatos"
          nota={logins ? `${logins.data.length} de ${logins.total}` : null}
          semPadding
        >
          <div className="flex flex-col gap-3 p-3">
            <div className="flex flex-wrap items-center gap-2" data-contract="crm-toolbar">
              <CrmBusca rota={ROTA} filtros={filtros} placeholder="Buscar por nome ou usuário" />
              <div className="ml-auto flex flex-wrap items-center gap-2">
                <CrmDensidade compacta={compacta} onChange={setCompacta} />
                <Button asChild size="sm" className={CRM_BOTAO}>
                  <a href={CLASSICO} title="Cria o login na tela clássica"><Plus /> Adicionar</a>
                </Button>
              </div>
            </div>

            {aviso ? <p role="status" className="text-xs text-success">{aviso}</p> : null}
            <DeferredComErro data="logins" titulo="Não foi possível carregar os logins." fallback={<Skeleton className="h-64 w-full" />}>
              {logins ? (
                <>
                  <DataTable<Login>
                    caption="Login de todos os contatos"
                    columns={COLUNAS}
                    data={logins.data}
                    pagination={logins}
                    endpoint={ROTA}
                    filters={filtros}
                    showSearch={false}
                    emptyMessage={contarFiltros(filtros, CAMPOS_FILTRO)
                      ? 'Nada com esses filtros'
                      : 'Nenhum contato tem login no portal ainda. Use Adicionar para criar o primeiro.'}
                    rowKey={(r) => r.id}
                    density={compacta ? 'grid' : 'grid-relaxed'}
                    zebra={false}
                    tableWrapperClassName="overflow-hidden rounded-md border border-border"
                  />
                  {logins.data.length === 0 ? <CrmLimparFiltros rota={ROTA} filtros={filtros} campos={CAMPOS_FILTRO} /> : null}
                </>
              ) : null}
            </DeferredComErro>
          </div>
        </CrmCartao>
      </div>

      {editando ? (
        <CrmLoginGaveta
          id={editando.id}
          nome={editando.nome}
          onFechar={() => setEditando(null)}
          onSalvo={(msg) => {
            setEditando(null);
            setAviso(msg);
            router.reload({ only: ['logins'] });
          }}
        />
      ) : null}
    </div>
  );
}

LoginsIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
