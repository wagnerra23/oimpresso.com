// @memcofre
//   tela: /associacoes/inicio
//   module: Associacoes
//   stories: PR U1 (U1-02 Início da associação · U1-03 primeiro uso guiado) · US-ASSOC-008 (UC-INICIO-10/11)
//   permissao: associacoes.access
//
// Início da associação — a primeira tela da diretoria, no lugar da visão geral de vendas (ADR 0475).
// Celular primeiro: uma coluna em 390 px, alvos de 44 px. Cinco blocos (associados ativos, laudos por
// etapa, prazos de direitos da semana, pendências da diretoria, próximos encontros); cada número é um
// link para a lista JÁ filtrada. Os 4 primeiros passos marcam sozinhos: o servidor confere no banco.
import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { CalendarDays, Check, ChevronRight, ClipboardList, FileWarning, Scale, Users } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import { Stack, Text } from '@/Components/layout';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import PlanoDaAssociacao, { type PlanoEstado } from './_components/PlanoDaAssociacao';

interface Passo { chave: string; titulo: string; detalhe: string; feito: boolean; href: string; acao: string }
interface Etapa { n: number; titulo: string; total: number; href: string }
interface Prazo { quando: string; o_que: string; tipo: string; associado_id: number | null; nome: string | null; href: string }
interface Pendencia { chave: string; titulo: string; detalhe: string; tom: 'danger' | 'warning' | 'info'; href: string }
interface Encontro { id: number; titulo: string; quando: string; local: string; href: string }
export interface Blocos {
  associados: { ativos: number; total: number; aceite_pendente: number; href: string };
  laudos: { em_andamento: number; etapas: Etapa[]; href: string };
  prazos: { liberado: boolean; total: number; itens: Prazo[]; href: string | null };
  pendencias: { total: number; itens: Pendencia[] };
  encontros: { total: number; itens: Encontro[]; href: string };
}
interface Props {
  associacao: { nome: string; sigla: string | null; cidade: string } | null;
  usuario: string;
  pode_editar: boolean;
  passos?: Passo[];
  blocos?: Blocos;
  /** US-ASSOC-046: Plano da associação (só a associação vê; nunca oferta ao associado). */
  plano?: PlanoEstado | null;
  /** US-ASSOC-008: etapas atrasadas dos processos abertos. Aviso; nada trava. */
  processos_atrasados?: ProcessoAtrasado[];
}
interface ProcessoAtrasado { id: number; titulo: string; etapa: string; dias: number; href: string }

/** Etapas atrasadas (US-ASSOC-008): aparece no Início e não bloqueia o resto do trabalho. */
function ProcessosAtrasados({ itens }: { itens: ProcessoAtrasado[] }) {
  if (itens.length === 0) return null;
  return (
    <Card data-contract="processos-atrasados" role="status">
      <CardHeader><CardTitle className="text-base">Etapas atrasadas</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={0} divider>
          {itens.map((p) => (
            <Link key={p.id} href={p.href} className="min-h-11 py-2 outline-offset-2" aria-label={`${p.titulo}: ${p.etapa}, ${p.dias} dias de atraso`}>
              <Stack gap={0}>
                <Text size="base" weight="medium">{p.titulo}</Text>
                <Text size="sm" tone="muted">{p.etapa} · {p.dias} {p.dias === 1 ? 'dia' : 'dias'} de atraso</Text>
              </Stack>
            </Link>
          ))}
        </Stack>
      </CardContent>
    </Card>
  );
}

const dia = (iso: string) => {
  const [a, m, d] = iso.slice(0, 10).split('-');
  return d && m && a ? `${d}/${m}` : iso;
};
const diaHora = (iso: string) => {
  const hora = iso.length > 10 ? iso.slice(11, 16) : '';
  return hora && hora !== '00:00' ? `${dia(iso)} às ${hora}` : dia(iso);
};
const saudacao = () => {
  const h = new Date().getHours();
  return h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite';
};

/** Número grande que leva à lista filtrada (U1-02). */
function Numero({ valor, rotulo, href }: { valor: number; rotulo: string; href: string }) {
  return (
    <Link href={href} className="group flex min-h-11 items-baseline gap-2 rounded-md outline-offset-2" aria-label={`${valor} ${rotulo} — abrir a lista`}>
      <span className="text-3xl font-semibold tabular-nums tracking-tight">{valor}</span>
      <span className="text-sm text-muted-foreground group-hover:text-foreground">{rotulo}</span>
      <ChevronRight className="size-4 self-center text-muted-foreground" aria-hidden="true" />
    </Link>
  );
}

function Bloco({ titulo, icone, children, contrato }: { titulo: string; icone: ReactNode; children: ReactNode; contrato: string }) {
  return (
    <Card data-contract={contrato} className="h-full">
      <CardHeader className="pb-2">
        <CardTitle className="flex items-center gap-2 text-base">
          <span className="flex size-8 items-center justify-center rounded-full bg-primary/10 text-primary" aria-hidden="true">{icone}</span>
          {titulo}
        </CardTitle>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">{children}</CardContent>
    </Card>
  );
}

function Linha({ href, children }: { href: string; children: ReactNode }) {
  return (
    <Link href={href} className="flex min-h-11 items-center justify-between gap-3 rounded-md px-2 text-sm hover:bg-muted/60">
      <span className="min-w-0 flex-1">{children}</span>
      <ChevronRight className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
    </Link>
  );
}

function Vazio({ texto, acao, href }: { texto: string; acao?: string; href?: string }) {
  return (
    <div className="flex flex-col items-start gap-2">
      <p className="text-sm text-muted-foreground">{texto}</p>
      {acao && href && <Button variant="outline" asChild className="min-h-11"><Link href={href}>{acao}</Link></Button>}
    </div>
  );
}

/** Primeiro uso guiado (U1-03): some quando os 4 passos estão feitos. */
function PrimeirosPassos({ passos }: { passos: Passo[] }) {
  const feitos = passos.filter((p) => p.feito).length;
  if (feitos === passos.length) return null;
  const proximo = passos.find((p) => !p.feito);
  return (
    <Card data-contract="primeiros-passos" className="border-primary/30">
      <CardHeader className="gap-2 pb-2">
        <CardTitle className="text-base">Primeiros passos · {feitos} de {passos.length}</CardTitle>
        <div className="h-2 w-full overflow-hidden rounded-full bg-muted" role="progressbar" aria-label="Primeiros passos" aria-valuemin={0} aria-valuemax={passos.length} aria-valuenow={feitos}>
          <div className="h-full rounded-full bg-primary transition-all" style={{ width: `${(feitos / passos.length) * 100}%` }} />
        </div>
      </CardHeader>
      <CardContent>
        <ol className="flex flex-col divide-y divide-border">
          {passos.map((p, i) => (
            <li key={p.chave} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between" data-passo={p.chave} data-feito={p.feito ? 'sim' : 'nao'}>
              <div className="flex items-start gap-3">
                <span className={cn('mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold', p.feito ? 'bg-success text-success-foreground' : 'border-2 border-primary text-primary')} aria-hidden="true">
                  {p.feito ? <Check className="size-4" /> : i + 1}
                </span>
                <div>
                  <p className={cn('text-sm font-medium', p.feito && 'text-muted-foreground line-through')}>{p.titulo}</p>
                  <p className="text-sm text-muted-foreground">{p.feito ? 'Feito.' : p.detalhe}</p>
                </div>
              </div>
              {!p.feito && (
                <Button asChild variant={p === proximo ? 'default' : 'outline'} className="min-h-11 sm:shrink-0">
                  <Link href={p.href}>{p.acao}</Link>
                </Button>
              )}
            </li>
          ))}
        </ol>
      </CardContent>
    </Card>
  );
}

function BlocosDoInicio({ b, podeEditar }: { b: Blocos; podeEditar: boolean }) {
  return (
    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <Bloco titulo="Associados" icone={<Users className="size-4" />} contrato="bloco-associados">
        {b.associados.total === 0 ? (
          <Vazio texto="Ninguém cadastrado ainda. Traga a lista da associação em poucos minutos." acao={podeEditar ? 'Importar associados' : undefined} href="/associacoes/associados/importar" />
        ) : (
          <>
            <Numero valor={b.associados.ativos} rotulo={b.associados.ativos === 1 ? 'associado ativo' : 'associados ativos'} href={b.associados.href} />
            {b.associados.aceite_pendente > 0 && (
              <Linha href="/associacoes/associadas?aceite=pendente">
                <Badge variant="warning" className="mr-2 tabular-nums">{b.associados.aceite_pendente}</Badge>
                ainda sem o aceite
              </Linha>
            )}
          </>
        )}
      </Bloco>

      <Bloco titulo="Laudos em andamento" icone={<ClipboardList className="size-4" />} contrato="bloco-laudos">
        <Numero valor={b.laudos.em_andamento} rotulo={b.laudos.em_andamento === 1 ? 'pedido de carteirinha' : 'pedidos de carteirinha'} href={b.laudos.href} />
        <ul className="flex flex-col">
          {b.laudos.etapas.map((e) => (
            <li key={e.n}>
              <Linha href={e.href}>
                <span className="flex items-center justify-between gap-2">
                  <span><span className="mr-2 tabular-nums text-muted-foreground">{e.n}</span>{e.titulo}</span>
                  <span className={cn('tabular-nums font-medium', e.total === 0 && 'text-muted-foreground')}>{e.total}</span>
                </span>
              </Linha>
            </li>
          ))}
        </ul>
      </Bloco>

      <Bloco titulo="Prazos de direitos da semana" icone={<Scale className="size-4" />} contrato="bloco-prazos">
        {!b.prazos.liberado ? (
          <Vazio texto="Perícias e prazos de recurso aparecem aqui quando a associação acompanha os pedidos de direitos." />
        ) : b.prazos.total === 0 ? (
          <Vazio texto="Nenhuma perícia nem prazo de recurso nos próximos 7 dias." acao="Ver os pedidos de direitos" href="/meus-direitos" />
        ) : (
          <>
            <Numero valor={b.prazos.total} rotulo={b.prazos.total === 1 ? 'prazo nesta semana' : 'prazos nesta semana'} href={b.prazos.href ?? '/meus-direitos'} />
            <ul className="flex flex-col">
              {b.prazos.itens.map((p, i) => (
                <li key={`${p.href}-${i}`}>
                  <Linha href={p.href}>
                    <span className="font-medium tabular-nums">{dia(p.quando)}</span> · {p.o_que}
                    <span className="block truncate text-muted-foreground">{[p.nome, p.tipo].filter(Boolean).join(' · ')}</span>
                  </Linha>
                </li>
              ))}
            </ul>
          </>
        )}
      </Bloco>

      <Bloco titulo="Pendências da diretoria" icone={<FileWarning className="size-4" />} contrato="bloco-pendencias">
        {b.pendencias.total === 0 ? (
          <Vazio texto="Tudo em dia. Documentos e diretoria sem pendência." acao="Ver documentos" href="/associacoes/documentos" />
        ) : (
          <ul className="flex flex-col gap-1">
            {b.pendencias.itens.map((p) => (
              <li key={p.chave}>
                <Linha href={p.href}>
                  <span className="flex items-center gap-2">
                    <span className={cn('size-2 shrink-0 rounded-full', p.tom === 'danger' ? 'bg-destructive' : p.tom === 'warning' ? 'bg-warning' : 'bg-info')} aria-hidden="true" />
                    <span className="font-medium">{p.titulo}</span>
                  </span>
                  {p.detalhe && <span className="block text-muted-foreground">{p.detalhe}</span>}
                </Linha>
              </li>
            ))}
          </ul>
        )}
      </Bloco>

      <Bloco titulo="Próximos encontros" icone={<CalendarDays className="size-4" />} contrato="bloco-encontros">
        {b.encontros.total === 0 ? (
          <Vazio texto="Nenhum encontro marcado." acao={podeEditar ? 'Marcar um encontro' : 'Ver encontros'} href={b.encontros.href} />
        ) : (
          <>
            <Numero valor={b.encontros.total} rotulo={b.encontros.total === 1 ? 'encontro marcado' : 'encontros marcados'} href={b.encontros.href} />
            <ul className="flex flex-col">
              {b.encontros.itens.map((e) => (
                <li key={e.id}>
                  <Linha href={e.href}>
                    <span className="font-medium tabular-nums">{diaHora(e.quando)}</span> · {e.titulo}
                    {e.local && <span className="block truncate text-muted-foreground">{e.local}</span>}
                  </Linha>
                </li>
              ))}
            </ul>
          </>
        )}
      </Bloco>
    </div>
  );
}

export default function Inicio({ associacao, usuario, pode_editar, passos, blocos, processos_atrasados, plano }: Props) {
  const titulo = usuario ? `${saudacao()}, ${usuario}` : saudacao();
  return (
    <div data-screen-label="Associação · Início">
      <div data-contract="cabecalho">
        <PageHeader title={titulo} subtitle={associacao ? associacao.nome : 'Cadastre a associação para começar.'} />
      </div>
      <div className="flex flex-col gap-4 p-4">
        {associacao === null && (
          <Card>
            <CardContent className="flex flex-col items-start gap-3 pt-6">
              <p className="text-sm">Ainda falta a ficha da associação: nome, cidade, diretoria e estatuto.</p>
              <Button asChild className="min-h-11"><Link href="/associacoes/documentos">Cadastrar a associação</Link></Button>
            </CardContent>
          </Card>
        )}
        <DeferredComErro data="passos" titulo="Não foi possível carregar os primeiros passos." fallback={<Skeleton className="h-40 w-full rounded-lg" />}>
          <PrimeirosPassos passos={passos ?? []} />
        </DeferredComErro>
        <DeferredComErro data="blocos" titulo="Não foi possível carregar os números do dia." fallback={<div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-48 rounded-lg" />)}</div>}>
          {blocos ? <BlocosDoInicio b={blocos} podeEditar={pode_editar} /> : <span />}
        </DeferredComErro>
        <DeferredComErro data="processos_atrasados" titulo="Não foi possível carregar as etapas atrasadas." fallback={<span />}>
          <ProcessosAtrasados itens={processos_atrasados ?? []} />
        </DeferredComErro>
        <DeferredComErro data="plano" titulo="Não foi possível carregar o plano." fallback={<Skeleton className="h-48 w-full rounded-lg" />}>
          {plano ? <PlanoDaAssociacao plano={plano} /> : <span />}
        </DeferredComErro>
      </div>
    </div>
  );
}

Inicio.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={[{ label: 'Início' }]}>{page}</AppShellV2>;
