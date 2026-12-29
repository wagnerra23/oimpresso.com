// @memcofre
//   tela: /producao/ordens
//   module: Producao
//   stories: UC-PCOS-01..07 (Index.casos.md) · decisão [W] 2026-12-21
//   permissao: gate de cada fonte (OrdensController::fontes)
//
// Ordens de Serviço: a lista geral, para qualquer ramo. Âncora visual: `OsListPage` de
// prototipo-ui/cowork/Wagner/os-page.jsx (classes `os-*` do bundle `cowork-os-bundle.css`, copiado inteiro).
// Diferenças do protótipo, todas por decisão ou por não-objetivo do charter:
//  - as etapas não são fixas: o stepper de cada linha mostra os passos do processo DAQUELA OS (vêm do backend);
//    por isso as abas por etapa fixa do protótipo saem e ficam Abertas · Atrasadas · Todas;
//  - entra o filtro de tipo de OS, só quando a pessoa vê mais de uma fonte;
//  - sem Nova OS, aprovação de arte nem ações em lote nesta onda; a linha abre a ficha do módulo dono.
import '../../../../../../../resources/css/cowork-os-bundle.css';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred } from '@inertiajs/react';
import { useMemo, useState, type CSSProperties, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import EmptyState from '@/Components/shared/EmptyState';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useFalhaDoDeferido } from '../_lib/falhaDoDeferido';

export interface Ordem {
  tipo: string; id: number; numero: string; href: string;
  cliente: string | null; contato: string | null; descricao: string | null;
  etapa: string | null; passos: string[]; atual: number | null; situacao: string | null;
  aberta: boolean; cancelada: boolean; atrasada: boolean;
  responsavel_id: number | null; responsavel: string | null; prazo: string | null; valor: number | null;
}
interface Tipo { chave: string; rotulo: string }
interface Props { hoje: string; tipos: Tipo[]; podeVerValor: boolean; ordens?: Ordem[] }

type Aba = 'abertas' | 'atrasadas' | 'todas';

const brl = (v: number) => v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const data = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}` : '—');
const iniciais = (nome: string) => nome.split(' ').filter(Boolean).map((p) => p[0]).slice(0, 2).join('').toUpperCase();

export default function OrdensIndex(props: Props) {
  const { falhou, tentarDeNovo } = useFalhaDoDeferido('ordens', props.ordens === undefined);
  const carregando = <div className="os-table-wrap" style={{ padding: 24 }}><Skeleton className="h-64 w-full" /></div>;
  const erro = (
    <div style={{ padding: 24 }}>
      <EmptyState variant="error" title="Não foi possível carregar as Ordens de Serviço"
        description="Nada foi alterado. Tente de novo."
        action={<Button className="min-h-11" onClick={tentarDeNovo}>Tentar de novo</Button>} />
    </div>
  );
  return (
    <div className="os-page" data-screen-label="Ordens de Serviço">
      <Deferred data="ordens" fallback={(
        <>
          <div data-contract="cabecalho"><PageHeader title="Ordens de Serviço" /></div>
          {falhou ? erro : carregando}
        </>
      )}>
        {props.ordens ? <Lista ordens={props.ordens} tipos={props.tipos} podeVerValor={props.podeVerValor} /> : <div />}
      </Deferred>
    </div>
  );
}

export function Lista({ ordens, tipos, podeVerValor }: { ordens: Ordem[]; tipos: Tipo[]; podeVerValor: boolean }) {
  const [aba, setAba] = useState<Aba>('abertas');
  const [tipo, setTipo] = useState('todos');
  const [responsavel, setResponsavel] = useState('todos');
  const [busca, setBusca] = useState('');

  const abertas = ordens.filter((o) => o.aberta);
  const atrasadas = abertas.filter((o) => o.atrasada);
  const soma = (l: Ordem[]) => l.reduce((t, o) => t + (o.valor ?? 0), 0);
  const responsaveis = useMemo(() => {
    const m = new Map<number, string>();
    ordens.forEach((o) => { if (o.responsavel_id !== null && o.responsavel) m.set(o.responsavel_id, o.responsavel); });
    return [...m.entries()].sort((a, b) => a[1].localeCompare(b[1], 'pt-BR'));
  }, [ordens]);

  const filtradas = useMemo(() => {
    let l = aba === 'abertas' ? abertas : aba === 'atrasadas' ? atrasadas : ordens;
    if (tipo !== 'todos') l = l.filter((o) => o.tipo === tipo);
    if (responsavel !== 'todos') l = l.filter((o) => String(o.responsavel_id) === responsavel);
    const q = busca.trim().toLowerCase();
    if (q) {
      l = l.filter((o) => [o.numero, o.cliente, o.contato, o.descricao].some((c) => (c ?? '').toLowerCase().includes(q)));
    }
    return l;
  }, [ordens, abertas, atrasadas, aba, tipo, responsavel, busca]);

  const subtitulo = (
    <>
      <strong>{abertas.length}</strong> {abertas.length === 1 ? 'aberta' : 'abertas'}
      {atrasadas.length > 0 && <> · <strong data-tone="danger">{atrasadas.length}</strong> {atrasadas.length === 1 ? 'atrasada' : 'atrasadas'}</>}
      {podeVerValor && <> · <strong>R$ {brl(soma(abertas))}</strong> em aberto</>}
    </>
  );
  const abas = [
    { key: 'abertas', label: 'Abertas', badge: abertas.length },
    { key: 'atrasadas', label: 'Atrasadas', badge: atrasadas.length },
    { key: 'todas', label: 'Todas', badge: ordens.length },
  ];
  const colunas = podeVerValor ? 7 : 6;

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Ordens de Serviço" subtitle={subtitulo}
          below={<PageHeaderTabs group="producao-ordens" activeGhostKey={aba} maxVisible={abas.length}
            ghosts={abas.map((a) => ({ ...a, href: '#' }))} onGhostChange={(k) => setAba(k as Aba)} />} />
      </div>

      <div className="os-toolbar" data-contract="filtros">
        <div className="os-toolbar-l">
          <div className="os-search">
            <input aria-label="Buscar" placeholder="Buscar por cliente, descrição, OS..." value={busca} onChange={(e) => setBusca(e.target.value)} />
          </div>
          {tipos.length > 1 && (
            <Select value={tipo} onValueChange={setTipo}>
              <SelectTrigger className="os-select" aria-label="Tipo de OS"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="todos">Todos os tipos</SelectItem>
                {tipos.map((t) => <SelectItem key={t.chave} value={t.chave}>{t.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          )}
          <Select value={responsavel} onValueChange={setResponsavel}>
            <SelectTrigger className="os-select" aria-label="Responsável"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="todos">Todos os responsáveis</SelectItem>
              {responsaveis.map(([id, nome]) => <SelectItem key={id} value={String(id)}>{nome}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        <div className="os-toolbar-r">
          <span className="os-toolbar-total mono">
            {filtradas.length} OS{podeVerValor && <> · R$ {brl(soma(filtradas))}</>}
          </span>
        </div>
      </div>

      <div className="os-table-wrap" data-contract="lista">
        <table className="os-table">
          <thead>
            <tr>
              <th className="os-th-num">OS</th>
              <th>Cliente</th>
              <th>Descrição</th>
              <th className="os-th-pipeline">Pipeline</th>
              <th>Responsável</th>
              <th>Prazo</th>
              {podeVerValor && <th className="os-th-val">Valor</th>}
            </tr>
          </thead>
          <tbody>
            {filtradas.map((o) => <Linha key={`${o.tipo}:${o.id}`} o={o} podeVerValor={podeVerValor} mostrarTipo={tipos.length > 1} rotuloTipo={tipos.find((t) => t.chave === o.tipo)?.rotulo} />)}
            {filtradas.length === 0 && (
              <tr><td colSpan={colunas} className="os-empty-row"><Vazio aba={aba} filtrando={busca.trim() !== '' || tipo !== 'todos' || responsavel !== 'todos'} /></td></tr>
            )}
          </tbody>
          {filtradas.length > 0 && podeVerValor && (
            <tfoot>
              <tr>
                <td colSpan={colunas - 2} />
                <td className="os-foot-l">Total · {filtradas.length} OS</td>
                <td className="mono os-foot-v">R$ {brl(soma(filtradas))}</td>
              </tr>
            </tfoot>
          )}
        </table>
      </div>
    </>
  );
}

function Linha({ o, podeVerValor, mostrarTipo, rotuloTipo }: { o: Ordem; podeVerValor: boolean; mostrarTipo: boolean; rotuloTipo?: string }) {
  // A ficha mora no módulo dono e pode ainda ser Blade: navegação com recarga, não `<Link>` do Inertia.
  const abrir = () => window.location.assign(o.href);
  return (
    <tr className={`os-row ${o.atrasada ? 'urgent' : ''}`} onClick={abrir} tabIndex={0} role="link" aria-label={`Abrir ${o.numero}`}
      onKeyDown={(e) => { if (e.key === 'Enter') abrir(); }}>
      <td className="os-cell-num">
        <span className="mono">{o.numero}</span>
        {o.atrasada && <span className="os-urgent-dot" title="Atrasada" />}
      </td>
      <td className="os-cell-client">
        <b>{o.cliente ?? '—'}</b>
        <small>{mostrarTipo && rotuloTipo ? (o.contato ? `${rotuloTipo} · ${o.contato}` : rotuloTipo) : o.contato}</small>
      </td>
      <td className="os-cell-product">{o.descricao ?? '—'}</td>
      <td className="os-cell-stage"><Stepper o={o} /></td>
      <td className="os-cell-resp">
        {o.responsavel ? <><span className="os-resp-av">{iniciais(o.responsavel)}</span><span className="os-resp-name">{o.responsavel}</span></> : '—'}
      </td>
      <td className={`os-cell-deadline ${o.atrasada ? 'urgent' : ''}`}>{data(o.prazo)}</td>
      {podeVerValor && <td className="os-cell-value mono">{o.valor === null ? '—' : `R$ ${brl(o.valor)}`}</td>}
    </tr>
  );
}

/** `OiFsmStepper` variante `dots-inline`, com os passos do processo da própria OS (nunca uma lista fixa). */
export function Stepper({ o }: { o: Ordem }) {
  const atual = o.atual ?? -1;
  const titulo = o.situacao ? `${o.etapa ?? ''} · ${o.situacao}` : (o.etapa ?? '');
  const estilo = { '--fsm-hue': o.cancelada ? 240 : 220 } as CSSProperties;
  return (
    <span className={`fsm-stepper fsm-inline ${o.cancelada ? 'fsm-terminal' : ''}`} style={estilo}
      title={o.passos.length && atual >= 0 ? `${titulo} — fase ${atual + 1} de ${o.passos.length}` : titulo}>
      {o.passos.map((p, i) => {
        const cls = o.cancelada ? 'term' : i < atual || (!o.aberta && atual < 0) ? 'done' : i === atual ? 'current' : '';
        return <span key={`${i}-${p}`} className={`fsm-dot ${cls}`} />;
      })}
      <span className="fsm-lbl">{o.cancelada ? `⊘ ${o.etapa ?? 'cancelada'}` : o.etapa}</span>
    </span>
  );
}

function Vazio({ aba, filtrando }: { aba: Aba; filtrando: boolean }) {
  const [titulo, texto]: [string, string] = filtrando
    ? ['Nenhuma OS bate com esses filtros.', 'Ajuste a busca ou troque o filtro.']
    : aba === 'atrasadas'
      ? ['Tudo no prazo!', 'Nenhuma OS atrasada hoje.']
      : aba === 'abertas'
        ? ['Nenhuma OS aberta.', 'As OS nascem no módulo de cada ramo e aparecem aqui.']
        : ['Nenhuma OS aqui ainda.', 'As OS nascem no módulo de cada ramo e aparecem aqui.'];
  return <EmptyState variant={filtrando ? 'search' : 'default'} title={titulo} description={texto} />;
}

OrdensIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
