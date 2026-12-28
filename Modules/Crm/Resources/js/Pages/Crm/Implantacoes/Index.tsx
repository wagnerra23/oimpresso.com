// @memcofre
//   tela: /crm/implantacoes
//   module: Crm
//   stories: US-CRM-109 (ImplantacaoController@index/store)
//   permissao: crm.implantacao.ver (ver) · crm.implantacao.editar (criar)
//
// Todas as implantações, de quem é a vez e o que atrasou (PT-01 Lista). Charter: ./Index.charter.md · Casos: ./Index.casos.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useMemo, useState, type ReactNode } from 'react';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { PageHeaderPrimary } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CrmCartao, CrmGaveta, CrmPilula } from '../_components/CrmBlocos';
import { Campo, CrmCorpo, Escolha } from '../_components/vendas';
import { inteiro, opcoesDe, useEnviar, type Opcao } from '../_components/vendasUtil';

import { SITUACAO_DA_IMPLANTACAO } from './_components/situacao';

interface Implantacao {
  id: number; titulo: string; cliente: string; ramo: string; situacao: string; responsavel: string | null; rede_de_id: number | null; inicio: string; prazo: string | null; feitas: number; total: number;
  vez_de: string | null; proxima: string | null; dias_de_atraso: number; cliente_atrasado: boolean; pausa_motivo: string | null; entrou_em_uso: string | null;
}
interface Contato { id: number; tipo: string; titulo: string; texto: string | null; data: string; atrasado: boolean; implantacao_id: number; implantacao: string; responsavel: string | null }
interface Props {
  implantacoes?: Implantacao[]; capacidade: { limite: number; no_mes: number; cabem: number | null }; contatos_do_dia?: Contato[]; modelos: Array<{ id: number | null; nome: string; ramo: string; tarefas: number }>;
  ramos: Record<string, string>; equipe: Opcao[]; pode_editar: boolean; eu: string;
}

const FILTROS: Opcao[] = [{ value: 'abertas', label: 'Abertas' }, { value: 'equipe', label: 'Esperando a equipe' }, { value: 'cliente', label: 'Esperando o cliente' }, { value: 'atrasadas', label: 'Atrasadas' }, { value: 'pausada', label: 'Pausadas' }, { value: 'concluida', label: 'Concluídas' }, { value: 'todas', label: 'Todas' }];

function passa(i: Implantacao, f: string): boolean {
  switch (f) {
    case 'todas': return true;
    case 'abertas': return i.situacao === 'andamento' || i.situacao === 'pausada';
    case 'equipe': case 'cliente': return i.vez_de === f;
    case 'atrasadas': return i.dias_de_atraso > 0 || i.cliente_atrasado;
    default: return i.situacao === f;
  }
}

export default function ImplantacoesIndex({ implantacoes, capacidade, contatos_do_dia, modelos, ramos, equipe, pode_editar, eu }: Props) {
  const [nova, setNova] = useState(false);
  const [filtro, setFiltro] = useState('abertas');
  const [busca, setBusca] = useState('');
  const lista = useMemo(() => implantacoes ?? [], [implantacoes]);
  const vistas = lista.filter((i) => passa(i, filtro) && `${i.titulo} ${i.cliente} ${i.responsavel ?? ''}`.toLowerCase().includes(busca.trim().toLowerCase()));
  const conta = (f: string) => lista.filter((i) => passa(i, f)).length;

  return (
    <Stack gap={0}>
      <CrmCabecalho aba="Implantações" acoes={pode_editar ? <PageHeaderPrimary label="Nova implantação" onClick={() => setNova(true)} /> : undefined} />
      <CrmCorpo>
      <DeferredComErro data="implantacoes" titulo="Não foi possível carregar as implantações." fallback={<Skeleton className="h-96 w-full" />}>
        <Stack gap={4}>
          <Grid cols={2} gap={3} className="lg:grid-cols-4" data-contract="implantacoes-numeros">
            <KpiCard label="Abertas" value={inteiro(conta('abertas'))} description={capacidade.limite > 0 ? `${capacidade.no_mes} das ${capacidade.limite} vagas do mês` : capacidade.no_mes === 1 ? '1 começa neste mês' : `${capacidade.no_mes} começam neste mês`} onClick={() => setFiltro('abertas')} selected={filtro === 'abertas'} />
            <KpiCard label="Esperando a equipe" value={inteiro(conta('equipe'))} description="a próxima tarefa é nossa" onClick={() => setFiltro('equipe')} selected={filtro === 'equipe'} />
            <KpiCard label="Esperando o cliente" value={inteiro(conta('cliente'))} description="a próxima tarefa é dele" onClick={() => setFiltro('cliente')} selected={filtro === 'cliente'} />
            <KpiCard label="Atrasadas" value={inteiro(conta('atrasadas'))} description="passaram do prazo" onClick={() => setFiltro('atrasadas')} selected={filtro === 'atrasadas'} />
          </Grid>

          <DeferredComErro data="contatos_do_dia" titulo="Não foi possível carregar os contatos da semana." fallback={<Skeleton className="h-24 w-full" />}>
            {(contatos_do_dia ?? []).length > 0 && (
              <CrmCartao data-contract="implantacoes-contatos" titulo="Falar esta semana" nota={String(contatos_do_dia!.length)}>
                <ul className="m-0 grid list-none gap-x-6 p-0 sm:grid-cols-2">
                  {contatos_do_dia!.map((c) => (
                    <li key={c.id} className="border-b py-2.5">
                      <Link href={`/crm/implantacoes/${c.implantacao_id}`} className="block rounded-sm outline-none hover:text-primary focus-visible:ring-2 focus-visible:ring-ring">
                        <Inline justify="between" align="start" gap={2}><span className="text-sm font-medium">{c.titulo}</span><CrmPilula tom={c.atrasado ? 'neg' : 'mute'}>{c.data.slice(0, 5)}</CrmPilula></Inline>
                        <span className="block text-xs text-muted-foreground">{c.implantacao}{c.responsavel ? ` · ${c.responsavel}` : ''}</span>
                      </Link>
                    </li>
                  ))}
                </ul>
              </CrmCartao>
            )}
          </DeferredComErro>

          <Inline gap={2} wrap data-contract="implantacoes-filtros">
            <div className="w-full sm:w-[280px]"><Input type="search" aria-label="Buscar implantação" placeholder="Buscar cliente, título ou responsável" className="h-8" value={busca} onChange={(e) => setBusca(e.target.value)} /></div>
            <Escolha rotulo="Situação" className="h-8 w-[200px]" valor={filtro} opcoes={FILTROS} aoMudar={setFiltro} />
          </Inline>

          <section data-contract="implantacoes-lista" aria-label="Implantações">
            {vistas.length === 0 ? (
              <div className="rounded-lg border bg-card"><EmptyState icon="inbox" title={lista.length === 0 ? 'Nenhuma implantação ainda' : 'Nada neste filtro'} description={lista.length === 0 ? 'Quando um negócio é ganho com contrato, a implantação nasce sozinha. Você também pode criar uma aqui.' : 'Troque o filtro ou a busca.'} /></div>
            ) : (
              <Grid cols={1} gap={3} className="sm:grid-cols-2 xl:grid-cols-3">{vistas.map((i) => <Cartao key={i.id} i={i} />)}</Grid>
            )}
          </section>
        </Stack>
      </DeferredComErro>
      {nova && <NovaImplantacao modelos={modelos} ramos={ramos} equipe={equipe} eu={eu} redes={lista.filter((i) => i.rede_de_id === null && i.situacao !== 'cancelada')} onFechar={() => setNova(false)} />}
      </CrmCorpo>
    </Stack>
  );
}

function Cartao({ i }: { i: Implantacao }) {
  const [rotulo, tom] = SITUACAO_DA_IMPLANTACAO[i.situacao] ?? [i.situacao, 'mute' as const];
  return (
    <Link href={`/crm/implantacoes/${i.id}`} className="flex flex-col gap-2 rounded-lg border bg-card p-4 text-sm shadow-sm outline-none transition-shadow hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring">
      <Inline justify="between" align="start" gap={2}><span className="min-w-0 font-medium leading-snug">{i.titulo}</span><CrmPilula tom={tom}>{rotulo}</CrmPilula></Inline>
      <span className="truncate text-xs text-muted-foreground">{[i.cliente, i.ramo, i.responsavel].filter(Boolean).join(' · ')}</span>
      <div role="progressbar" aria-label="Tarefas feitas" aria-valuemin={0} aria-valuemax={i.total} aria-valuenow={i.feitas} className="h-1.5 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${i.total ? (i.feitas * 100) / i.total : 0}%` }} /></div>
      <span className="text-xs text-muted-foreground tabular-nums">{i.feitas} de {i.total} tarefas{i.prazo ? ` · termina em ${i.prazo}` : ''}</span>
      {i.proxima && <span className="text-xs"><span className="text-muted-foreground">{i.vez_de === 'cliente' ? 'Vez do cliente: ' : 'Nossa vez: '}</span>{i.proxima}</span>}
      {i.pausa_motivo && i.situacao === 'pausada' && <span className="text-xs text-muted-foreground">Pausada: {i.pausa_motivo}</span>}
      {(i.dias_de_atraso > 0 || i.cliente_atrasado) && (
        <Inline gap={1} wrap>{i.dias_de_atraso > 0 && <CrmPilula tom="neg">{i.dias_de_atraso} dias úteis de atraso</CrmPilula>}{i.cliente_atrasado && <CrmPilula tom="warn">cliente atrasado</CrmPilula>}</Inline>
      )}
    </Link>
  );
}

function NovaImplantacao({ modelos, ramos, equipe, eu, redes, onFechar }: { modelos: Props['modelos']; ramos: Record<string, string>; equipe: Opcao[]; eu: string; redes: Implantacao[]; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const hoje = new Date();
  const [f, setF] = useState({ contact_id: null as number | null, titulo: '', ramo: 'geral', modelo_id: '', inicio: `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`, responsavel_id: eu, rede_de_id: '', prometido: '', acima_da_capacidade: false });
  const falta = f.contact_id === null ? 'Escolha o cliente.' : !f.titulo.trim() ? 'Dê um título.' : null;
  const criar = () => enviar('post', '/crm/implantacoes', { ...f, modelo_id: f.modelo_id ? Number(f.modelo_id) : null, rede_de_id: f.rede_de_id ? Number(f.rede_de_id) : null, responsavel_id: Number(f.responsavel_id), prometido: f.prometido.trim() || null });
  return (
    <CrmGaveta titulo="Nova implantação" onFechar={onFechar} rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || falta !== null} aria-describedby={falta ? 'ni-falta' : undefined} onClick={criar}>{ocupado ? 'Criando…' : 'Criar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Campo id="ni-cliente" rotulo="Cliente" erro={erros.contact_id}><CustomerSearchAutocomplete defaultName="" onSelect={(c) => setF((a) => ({ ...a, contact_id: c.id, titulo: a.titulo || c.text }))} onClear={() => setF((a) => ({ ...a, contact_id: null }))} /></Campo>
        <Campo id="ni-titulo" rotulo="Título" erro={erros.titulo}><Input id="ni-titulo" maxLength={191} value={f.titulo} onChange={(e) => setF({ ...f, titulo: e.target.value })} /></Campo>
        <Grid cols={2} gap={3}>
          <Campo id="ni-ramo" rotulo="Ramo"><Escolha id="ni-ramo" valor={f.ramo} opcoes={opcoesDe(ramos)} aoMudar={(v) => setF({ ...f, ramo: v })} /></Campo>
          <Campo id="ni-inicio" rotulo="Começa em" erro={erros.inicio}><Input id="ni-inicio" type="date" value={f.inicio} onChange={(e) => setF({ ...f, inicio: e.target.value })} /></Campo>
        </Grid>
        <Campo id="ni-modelo" rotulo="Lista de tarefas"><Escolha id="ni-modelo" valor={f.modelo_id} vazio="Padrão do ramo" opcoes={modelos.filter((m) => m.id !== null).map((m) => ({ value: String(m.id), label: `${m.nome} (${m.tarefas} tarefas)` }))} aoMudar={(v) => setF({ ...f, modelo_id: v })} /></Campo>
        <Campo id="ni-quem" rotulo="Responsável"><Escolha id="ni-quem" valor={f.responsavel_id} opcoes={equipe} aoMudar={(v) => setF({ ...f, responsavel_id: v })} /></Campo>
        {redes.length > 0 && <Campo id="ni-rede" rotulo="Faz parte da rede (opcional)" ajuda="Para cliente com várias lojas: escolha a implantação principal."><Escolha id="ni-rede" valor={f.rede_de_id} vazio="Não faz parte" opcoes={redes.map((r) => ({ value: String(r.id), label: r.titulo }))} aoMudar={(v) => setF({ ...f, rede_de_id: v })} /></Campo>}
        <Campo id="ni-prometido" rotulo="O que foi prometido (opcional)"><Textarea id="ni-prometido" rows={3} maxLength={5000} value={f.prometido} onChange={(e) => setF({ ...f, prometido: e.target.value })} /></Campo>
        {erros.capacidade && (
          <Stack gap={2} role="alert" className="rounded-md border border-warning/40 bg-warning/10 p-3 text-sm">{erros.capacidade}
            <Inline gap={2}><Checkbox id="ni-acima" checked={f.acima_da_capacidade} onCheckedChange={(v) => setF({ ...f, acima_da_capacidade: v === true })} /><Label htmlFor="ni-acima">Criar assim mesmo</Label></Inline></Stack>
        )}
        {falta && <p id="ni-falta" className="m-0 text-xs text-muted-foreground">{falta}</p>}
      </Stack>
    </CrmGaveta>
  );
}

ImplantacoesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
