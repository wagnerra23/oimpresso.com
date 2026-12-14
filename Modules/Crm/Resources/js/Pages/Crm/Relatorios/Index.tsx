// @memcofre
//   tela: /crm/reports
//   module: Crm
//   stories: thread Crm/13 (ReportController@index · Blade → Inertia)
//   permissao: admin do negócio (is_admin)
//
// Relatórios do CRM, atrás da flag useV2CrmRelatorios (OFF). Charter: ./Index.charter.md
// Casos: ./Index.casos.md · Âncora de design: prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Relatorios()
// Contrato: governance/design/contracts/crm-relatorios.contract.json
//
// Só leitura. As três matrizes saem das mesmas consultas que alimentavam os DataTables da Blade.
//
// Onda F de usabilidade (2026-12-14): blocos do CRM (CrmFiltros com contador, CrmCartao), tabelas no
// estilo `.pb-tbl` do protótipo (cabeçalho em caixa alta sobre `--bg-2`, números mono à direita),
// linha "Total" no rodapé de cada matriz (soma das contagens da própria tela), "Por contato" mostra os
// dez primeiros com "Ver todos", gaveta CrmGaveta, e carga adiada que falha com "Tentar de novo".

import AppShellV2 from '@/Layouts/AppShellV2';
import { router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmCartao, CrmFiltros, CrmGaveta, CrmMini, CrmSecao } from '../_components/CrmBlocos';
import { contarFiltros } from '../_components/filtros';
import { useCockpit } from '@/Hooks/useCockpit';

const ROTA = '/crm/reports';
const TODOS = '__todos';
/** Quantos contatos a matriz "por contatos" mostra antes de "Ver todos". */
const PRIMEIROS = 10;

interface Opcao { value: string; label: string }
type Contagens = Record<string, number>;
interface LinhaUsuario extends Contagens { id: number }
interface Conversao { id: number; nome: string; total: number }
interface Convertido { nome: string; convertido_em: string | null }
type Filtros = Record<string, string | undefined>;
interface Props {
  filtros: Filtros;
  status: Opcao[];
  categorias?: Opcao[];
  por_usuario?: (LinhaUsuario & { nome: string })[];
  por_contato?: (Contagens & { nome: string })[];
  conversao?: Conversao[];
  convertidos?: Convertido[] | null;
}

function filtrar(filtros: Filtros, mudanca: Filtros) {
  router.get(ROTA, { ...filtros, ...mudanca }, { preserveState: true, preserveScroll: true, replace: true });
}

function verConvertidos(filtros: Filtros, id: number | null) {
  router.get(ROTA, id ? { ...filtros, convertido_por: String(id) } : filtros, {
    only: ['convertidos'], preserveState: true, preserveScroll: true, replace: true,
  });
}

export default function RelatoriosIndex({ filtros, status, categorias, por_usuario, por_contato, conversao, convertidos }: Props) {
  const cockpit = useCockpit();
  const convertidoPor = new URLSearchParams(usePage().url.split('?')[1] ?? '').get('convertido_por');
  const quem = conversao?.find((c) => String(c.id) === convertidoPor);
  const ativos = contarFiltros(filtros, ['start_date', 'end_date', 'followup_category_id']);

  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Relatórios" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <CrmFiltros data-contract="crm-filtros" ativos={ativos}>
          {/* Como na Blade, os filtros valem só para a matriz por usuário (charter, Non-Goal C2). */}
          <p className="mb-3 text-xs text-muted-foreground">Os filtros valem para “Acompanhamentos por usuário”.</p>
          <div className="grid gap-3 sm:grid-cols-4">
            <div className="flex flex-col gap-1">
              <Label htmlFor="rel-de">Intervalo de datas — de</Label>
              <Input id="rel-de" type="date" value={filtros.start_date ?? ''} onChange={(e) => filtrar(filtros, { start_date: e.target.value || undefined })} />
            </div>
            <div className="flex flex-col gap-1">
              <Label htmlFor="rel-ate">até</Label>
              <Input id="rel-ate" type="date" value={filtros.end_date ?? ''} onChange={(e) => filtrar(filtros, { end_date: e.target.value || undefined })} />
            </div>
            <div className="flex flex-col gap-1">
              <Label>Categoria de acompanhamento</Label>
              <Select value={filtros.followup_category_id || TODOS} onValueChange={(v) => filtrar(filtros, { followup_category_id: v === TODOS ? undefined : v })}>
                <SelectTrigger aria-label="Categoria de acompanhamento"><SelectValue /></SelectTrigger>
                <SelectContent container={cockpit}>
                  <SelectItem value={TODOS}>Todas</SelectItem>
                  {(categorias ?? []).map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
                </SelectContent>
              </Select>
            </div>
            {ativos ? (
              <div className="flex items-end">
                <Button variant="outline" size="sm" className={CRM_BOTAO}
                  onClick={() => filtrar(filtros, { start_date: undefined, end_date: undefined, followup_category_id: undefined })}>
                  Limpar filtros
                </Button>
              </div>
            ) : null}
          </div>
        </CrmFiltros>

        <CrmCartao data-contract="crm-rel-usuario" titulo="Acompanhamentos por usuário" semPadding>
          <DeferredComErro data="por_usuario" titulo="Não foi possível carregar os acompanhamentos por usuário." fallback={<Skeleton className="m-3 h-40" />}>
            <Matriz primeira="Usuário" status={status} linhas={por_usuario ?? []}
              vazio={ativos ? 'Nenhum acompanhamento com esses filtros. Amplie o intervalo de datas ou tire a categoria.' : 'Nenhum acompanhamento registrado ainda.'} />
          </DeferredComErro>
        </CrmCartao>

        <CrmCartao data-contract="crm-rel-contato" titulo="Acompanhamentos por contatos" nota={por_contato ? `${por_contato.length} contatos` : null} semPadding>
          <DeferredComErro data="por_contato" titulo="Não foi possível carregar os acompanhamentos por contato." fallback={<Skeleton className="m-3 h-40" />}>
            <Matriz primeira="Contato" status={status} linhas={por_contato ?? []} limite={PRIMEIROS}
              rotuloTotal="Total dos listados" vazio="Nenhum contato com acompanhamento ainda." />
          </DeferredComErro>
        </CrmCartao>

        <CrmCartao data-contract="crm-rel-conversao" titulo="Leads convertidos em cliente" semPadding>
          <DeferredComErro data="conversao" titulo="Não foi possível carregar as conversões." fallback={<Skeleton className="m-3 h-24" />}>
            <CrmMini
              cabecalho={['Convertido por', 'Total']}
              vazio="Nenhuma conversão no período"
              linhas={(conversao ?? []).map((c) => [
                <Button key="n" variant="link" className="h-auto p-0 text-[12.5px]" title={`Ver os leads convertidos por ${c.nome}`} onClick={() => verConvertidos(filtros, c.id)}>{c.nome}</Button>,
                c.total,
              ])}
            />
          </DeferredComErro>
        </CrmCartao>
      </div>

      {convertidos ? (
        <CrmGaveta
          onFechar={() => verConvertidos(filtros, null)}
          titulo={quem?.nome ?? 'Conversões'}
          subtitulo={convertidos.length === 1 ? '1 lead convertido em cliente' : `${convertidos.length} leads convertidos em cliente`}
          rodape={<Button variant="outline" onClick={() => verConvertidos(filtros, null)}>Fechar</Button>}
        >
          <CrmSecao titulo="Leads convertidos">
            <CrmMini cabecalho={['Lead', 'Convertido em']} vazio="Nenhuma conversão" linhas={convertidos.map((c) => [c.nome, c.convertido_em ?? '—'])} />
          </CrmSecao>
        </CrmGaveta>
      ) : null}
    </div>
  );
}

const TH = 'whitespace-nowrap border-b px-2.5 py-2 text-[10.5px] font-bold uppercase tracking-[0.06em]';
const TD = 'border-b px-2.5 py-[7px]';
const NUM = `${TD} text-right font-mono text-[12px] tabular-nums`;

function Matriz({ primeira, status, linhas, limite, vazio, rotuloTotal = 'Total' }: {
  primeira: string; status: Opcao[]; linhas: (Contagens & { nome: string })[];
  vazio: string;
  rotuloTotal?: string;
  /** Mostra só as primeiras N linhas até o usuário pedir "Ver todos". */
  limite?: number;
}) {
  const [todas, setTodas] = useState(false);
  const visiveis = limite && !todas ? linhas.slice(0, limite) : linhas;
  const soma = (campo: string) => linhas.reduce((t, l) => t + (Number(l[campo]) || 0), 0);
  const cab = { color: 'var(--text-mute)', background: 'var(--bg-2)', borderBottomColor: 'var(--border)' };
  const borda = { borderBottomColor: 'var(--border-2)' };
  return (
    <div className="overflow-x-auto">
      <table className="w-full border-separate border-spacing-0 text-[12.5px]">
        <thead>
          <tr>
            <th scope="col" className={`${TH} text-left`} style={cab}>{primeira}</th>
            {status.map((s) => <th key={s.value} scope="col" className={`${TH} text-right`} style={cab}>{s.label}</th>)}
            <th scope="col" className={`${TH} text-right`} style={cab}>Outros</th>
            <th scope="col" className={`${TH} text-right`} style={cab}>Acompanhamentos totais</th>
          </tr>
        </thead>
        <tbody>
          {linhas.length === 0 ? (
            <tr><td colSpan={status.length + 3} className={`${TD} text-center`} style={{ ...borda, color: 'var(--text-mute)' }}>
              {vazio}
            </td></tr>
          ) : visiveis.map((l, i) => (
            <tr key={i}>
              <th scope="row" className={`${TD} text-left font-normal`} style={borda}>{l.nome}</th>
              {status.map((s) => <td key={s.value} className={NUM} style={borda}>{l[s.value] ?? 0}</td>)}
              <td className={NUM} style={borda}>{l.outros}</td>
              <td className={`${NUM} font-semibold`} style={borda}>{l.total}</td>
            </tr>
          ))}
        </tbody>
        {linhas.length > 1 ? (
          <tfoot>
            <tr>
              <th scope="row" className={`${TD} text-left font-semibold`} style={{ background: 'var(--bg-2)', borderBottomColor: 'var(--border)' }}>{rotuloTotal}</th>
              {status.map((s) => <td key={s.value} className={`${NUM} font-semibold`} style={{ background: 'var(--bg-2)' }}>{soma(s.value)}</td>)}
              <td className={`${NUM} font-semibold`} style={{ background: 'var(--bg-2)' }}>{soma('outros')}</td>
              <td className={`${NUM} font-semibold`} style={{ background: 'var(--bg-2)' }}>{soma('total')}</td>
            </tr>
          </tfoot>
        ) : null}
      </table>
      {limite && linhas.length > limite ? (
        <div className="flex items-center justify-center gap-2 px-3 py-2 text-xs text-muted-foreground">
          <span>{todas ? `Mostrando os ${linhas.length}` : `Mostrando ${limite} de ${linhas.length}`}</span>
          <Button variant="outline" size="sm" className={CRM_BOTAO} aria-expanded={todas} onClick={() => setTodas((t) => !t)}>
            {todas ? `Mostrar só os ${limite} primeiros` : 'Ver todos'}
          </Button>
        </div>
      ) : null}
    </div>
  );
}

RelatoriosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
