// @memcofre
//   tela: /seguranca
//   module: User
//   stories: segurança da empresa (regras de acesso, conexões, histórico de entradas, nota)
//   permissao: só administrador da empresa
//
// Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Serve a SegurancaController. Tudo nasce desligado; nada muda para a empresa até salvar uma regra.

import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { useCallback, useMemo, useState, type ReactNode } from 'react';
import { Deferred, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import SubNav from '@/Components/shared/SubNav';
import { Inline, Stack } from '@/Components/layout';
import { Cadastros } from './_components/Cadastros';
import { CopiasDosDados } from './_components/CopiasDosDados';
import { DonoEFuncoes } from './_components/DonoEFuncoes';
import { OQueVe, type Alcances } from './_components/OQueVe';
import { QuemPodeOQue } from './_components/QuemPodeOQue';
import { RegrasForm } from './_components/RegrasForm';
import { Revisao } from './_components/Revisao';
import { Substitutos } from './_components/Substitutos';
import { SuporteDaEmpresa } from './_components/SuporteDaEmpresa';
import { enviar, type Alerta, type Conexao, type Conferencia, type Copia, type Entrada, type Excluido, type Funcao, type Governanca, type Leitura, type Permissao, type Pessoa, type PessoaPode, type QuemPode, type Regras, type Resposta, type Substituto, type Suporte } from './_components/tipos';

interface Props {
  regras: Regras;
  funcoes: Funcao[];
  campos_sensiveis?: Record<string, string>;
  pessoas: Pessoa[];
  meu_ip: string;
  filtros: { user_id: number | null; resultado: string | null; de: string | null; ate: string | null };
  resultados: Record<string, string>;
  aparelhos?: Conexao[];
  entradas?: PaginatorShape<Entrada>;
  alertas?: Alerta[];
  conferencia?: Conferencia;
  suporte?: Suporte;
  avisos_proprios: boolean;
  documentacao_da_api?: boolean;
  copia_ligada: boolean;
  copias?: Copia[];
  permissoes?: Permissao[];
  pode?: PessoaPode;
  quem?: QuemPode[];
  governanca?: Governanca;
  substitutos?: Substituto[];
  alcances?: Alcances;
  dono: { id: number; nome: string } | null;
  sou_dono: boolean;
  excluidos?: Excluido[];
  leituras?: Leitura[];
}

const ABAS = [['regras', 'Regras'], ['pessoas', 'Pessoas'], ['permissoes', 'Quem pode o quê'], ['revisao', 'Revisão'], ['conexoes', 'Conectados'], ['entradas', 'Entradas'], ['cadastros', 'Cadastros'], ['suporte', 'Suporte'], ['dados', 'Meus dados'], ['nota', 'Nota']] as const;
type Aba = (typeof ABAS)[number][0];
function Escolha({ rotulo, todos, valor, opcoes, aoMudar }: { rotulo: string; todos: string; valor: string | null; opcoes: [string, string][]; aoMudar: (v: string | null) => void }) {
  return (
    <Select value={valor ?? 'todos'} onValueChange={(v) => aoMudar(v === 'todos' ? null : v)}>
      <SelectTrigger aria-label={rotulo} className="w-48"><SelectValue /></SelectTrigger>
      <SelectContent>
        <SelectItem value="todos">{todos}</SelectItem>
        {opcoes.map(([k, t]) => <SelectItem key={k} value={k}>{t}</SelectItem>)}
      </SelectContent>
    </Select>
  );
}

export default function SegurancaIndex(p: Props) {
  const [aba, setAba] = useState<Aba>(() => {
    const pedida = new URLSearchParams(window.location.search).get('aba');
    return ABAS.find(([v]) => v === pedida)?.[0] ?? (Object.values(p.filtros).some(Boolean) ? 'entradas' : 'regras');
  });
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [f, setF] = useState(p.filtros);

  const agir = useCallback(async (url: string, metodo: 'POST' | 'PUT' | 'DELETE', corpo: unknown, so: string[]) => {
    const r = await enviar<Resposta>(url, metodo, corpo);
    setAviso({ ok: !!r.success, texto: r.msg ?? '' });
    router.reload({ only: so });
  }, []);
  const parametros = Object.fromEntries(Object.entries(f).filter(([, v]) => v)) as Record<string, string>;

  // Colunas estáveis: coluna nova a cada desenho recria a célula e apaga a data que a pessoa está digitando.
  const colunasPessoas: ColumnDef<Pessoa>[] = useMemo(() => [
    { id: 'pessoa', header: 'Pessoa', cell: ({ row: { original: x } }) => <><span className="font-medium">{x.nome || x.usuario}</span>{x.ativo ? null : <Badge variant="outline" className="ml-2">Inativo</Badge>}{x.parada ? <Badge variant="outline" className="ml-2">Bloqueada por falta de uso</Badge> : null}<div className="text-xs text-muted-foreground">{x.usuario}</div></> },
    { id: 'fator', header: 'Segundo fator', cell: ({ row: { original: x } }) => x.segundo_fator ? 'Ligado' : 'Desligado' },
    {
      id: 'ate', header: 'Acesso até',
      cell: ({ row: { original: x } }) => (
        <Input type="date" className="w-40" aria-label={`Acesso de ${x.nome} até`} defaultValue={x.valido_ate ?? ''}
          onBlur={(e) => { if ((e.target.value || null) !== x.valido_ate) void agir(`/seguranca/pessoas/${x.id}`, 'PUT', { valido_ate: e.target.value || null }, ['pessoas']); }} />
      ),
    },
    {
      id: 'acoes', header: () => <span className="sr-only">Ações</span>, meta: { align: 'right' },
      cell: ({ row: { original: x } }) => (
        <Inline gap={2} className="justify-end">
          {x.parada ? <Button size="sm" variant="outline" onClick={() => void agir(`/seguranca/pessoas/${x.id}`, 'PUT', { liberar: true }, ['pessoas'])}>Liberar</Button> : null}
          {x.segundo_fator ? <Button size="sm" variant="outline" onClick={() => { if (window.confirm(`Desligar o segundo fator de ${x.nome}? Use quando a pessoa perdeu o celular e os códigos.`)) void agir(`/seguranca/pessoas/${x.id}`, 'PUT', { desligar_fator: true }, ['pessoas']); }}>Desligar fator</Button> : null}
          <Button size="sm" variant="outline" onClick={() => { if (window.confirm(`Encerrar todas as conexões de ${x.nome}?`)) void agir(`/seguranca/pessoas/${x.id}/conexoes`, 'DELETE', undefined, ['aparelhos']); }}>Encerrar conexões</Button>
        </Inline>
      ),
    },
  ], [agir]);
  const colunasConexoes: ColumnDef<Conexao>[] = [
    { id: 'pessoa', header: 'Pessoa', cell: ({ row: { original: x } }) => <span className="font-medium">{x.pessoa}</span> },
    { id: 'onde', header: 'Onde', cell: ({ row: { original: x } }) => <>{x.nome}<div className="text-xs text-muted-foreground">{x.canal}</div></> },
    { id: 'rede', header: 'Rede', cell: ({ row: { original: x } }) => x.ip },
    { id: 'visto', header: 'Visto por último', cell: ({ row: { original: x } }) => fmtDataHoraBr(x.visto_em ?? x.entrou_em) },
    { id: 'acoes', header: () => <span className="sr-only">Ações</span>, meta: { align: 'right' }, cell: ({ row: { original: x } }) => <>{x.atual ? <Badge variant="secondary">Você está aqui</Badge> : <Button size="sm" variant="outline" onClick={() => void agir(`/seguranca/conexoes/${x.id}`, 'DELETE', undefined, ['aparelhos'])}>Encerrar</Button>}</> },
  ];
  const colunasEntradas: ColumnDef<Entrada>[] = [
    { id: 'quando', header: 'Quando', cell: ({ row: { original: x } }) => fmtDataHoraBr(x.created_at) },
    { id: 'pessoa', header: 'Pessoa', cell: ({ row: { original: x } }) => [x.first_name, x.last_name].filter(Boolean).join(' ') || x.usuario },
    { id: 'resultado', header: 'Resultado', cell: ({ row: { original: x } }) => <span className={x.resultado === 'entrou' ? undefined : 'text-destructive'}>{p.resultados[x.resultado] ?? x.resultado}</span> },
    { id: 'onde', header: 'Onde', cell: ({ row: { original: x } }) => <>{x.aparelho}{x.canal === 'app' ? ' (aplicativo)' : ''}</> },
    { id: 'rede', header: 'Rede', cell: ({ row: { original: x } }) => x.ip },
  ];

  return (
    <Stack gap={4}>
      <PageHeader title="Segurança" subtitle="Quem entra, de onde e com que regra"
        actions={<>
          {p.avisos_proprios ? <Button asChild size="sm" variant="outline"><Link href="/connector/avisos">Avisos a outros sistemas</Link></Button> : null}
          {p.documentacao_da_api ? <Button asChild size="sm" variant="outline"><Link href="/connector/documentacao">Documentação da API</Link></Button> : null}
        </>} />

      <SubNav items={ABAS.map(([value, label]) => ({ value, label }))} value={aba} onChange={(v) => { setAba(v as Aba); setAviso(null); }} ariaLabel="Segurança da empresa" />
      {aviso ? <p role="status" className={aviso.ok ? 'text-sm text-muted-foreground' : 'text-sm text-destructive'}>{aviso.texto}</p> : null}

      <Card data-contract="seguranca"><CardContent className="p-5">
        {aba === 'regras' ? <RegrasForm regras={p.regras} funcoes={p.funcoes} meuIp={p.meu_ip} campos={p.campos_sensiveis} /> : null}

        {aba === 'pessoas' ? (
          <Stack gap={5}>
            <DataTable columns={colunasPessoas} data={p.pessoas} caption="Pessoas da empresa" rowKey={(x) => x.id} showSearch={false} />
            <Deferred data="substitutos" fallback={<Skeleton className="h-20 w-full" />}><Substitutos pessoas={p.pessoas} substitutos={p.substitutos ?? []} agir={agir} /></Deferred>
            <Deferred data="alcances" fallback={<Skeleton className="h-20 w-full" />}><OQueVe pessoas={p.pessoas} alcances={p.alcances ?? { equipe: {}, centro: {}, centros: [] }} agir={agir} /></Deferred>
          </Stack>
        ) : null}

        {aba === 'permissoes' ? <QuemPodeOQue pessoas={p.pessoas} permissoes={p.permissoes} pode={p.pode} quem={p.quem} /> : null}

        {aba === 'revisao' ? (
          <Deferred data="governanca" fallback={<Skeleton className="h-40 w-full" />}>{p.governanca ? <Revisao dados={p.governanca} agir={agir} /> : null}</Deferred>
        ) : null}

        {aba === 'cadastros' ? (
          <Deferred data={['excluidos', 'leituras']} fallback={<Skeleton className="h-40 w-full" />}>
            <Cadastros excluidos={p.excluidos ?? []} leituras={p.leituras ?? []} auditando={p.regras.auditar_leitura} agir={agir} />
          </Deferred>
        ) : null}

        {aba === 'conexoes' ? (
          <Deferred data="aparelhos" fallback={<Skeleton className="h-40 w-full" />}>
            {p.aparelhos?.length ? (
              <DataTable columns={colunasConexoes} data={p.aparelhos} caption="Conexões abertas" rowKey={(x) => x.id} showSearch={false} />
            ) : <EmptyState title="Ninguém conectado" description="As conexões aparecem aqui assim que alguém usa o sistema." />}
          </Deferred>
        ) : null}

        {aba === 'entradas' ? (
          <Stack gap={4}>
            <Deferred data="alertas" fallback={<Skeleton className="h-10 w-full" />}>
              {p.alertas?.length ? <ul className="space-y-1 rounded-md bg-warning/10 p-3 text-sm" aria-label="Fora do comum nos últimos 7 dias">{p.alertas.slice(0, 5).map((a, i) => <li key={i}>{a.texto} <span className="text-muted-foreground">({fmtDataHoraBr(a.quando)})</span></li>)}</ul> : <p className="text-sm text-muted-foreground">Nada fora do comum nos últimos 7 dias.</p>}
            </Deferred>
            <Inline asChild wrap gap={2}>
              <form onSubmit={(e) => { e.preventDefault(); router.get('/seguranca', parametros, { preserveState: true, preserveScroll: true }); }}>
                <Escolha rotulo="Pessoa" todos="Todas as pessoas" valor={f.user_id ? String(f.user_id) : null} opcoes={p.pessoas.map((x) => [String(x.id), x.nome || x.usuario || ''])} aoMudar={(v) => setF({ ...f, user_id: v ? Number(v) : null })} />
                <Escolha rotulo="Resultado" todos="Todos os resultados" valor={f.resultado} opcoes={Object.entries(p.resultados)} aoMudar={(v) => setF({ ...f, resultado: v })} />
                <Input type="date" aria-label="De" className="w-40" value={f.de ?? ''} onChange={(e) => setF({ ...f, de: e.target.value || null })} />
                <Input type="date" aria-label="Até" className="w-40" value={f.ate ?? ''} onChange={(e) => setF({ ...f, ate: e.target.value || null })} />
                <Button type="submit" size="sm">Filtrar</Button>
                <Button asChild size="sm" variant="outline"><a href={`/seguranca/entradas.csv?${new URLSearchParams(parametros)}`}>Baixar planilha</a></Button>
              </form>
            </Inline>
            <Deferred data="entradas" fallback={<Skeleton className="h-40 w-full" />}>
              {p.entradas?.data.length ? (
                <DataTable columns={colunasEntradas} data={p.entradas.data} pagination={p.entradas} caption="Entradas no sistema" rowKey={(x) => x.id} showSearch={false} />
              ) : <EmptyState title="Nenhuma entrada" description="Nada encontrado com este filtro." />}
            </Deferred>
          </Stack>
        ) : null}

        {aba === 'suporte' ? (
          <Deferred data="suporte" fallback={<Skeleton className="h-40 w-full" />}>
            {p.suporte ? <SuporteDaEmpresa regras={p.regras} suporte={p.suporte} agir={agir} /> : null}
          </Deferred>
        ) : null}

        {aba === 'dados' ? (
          <Deferred data="copias" fallback={<Skeleton className="h-40 w-full" />}>
            <CopiasDosDados ligada={p.copia_ligada} copias={p.copias ?? []} agir={agir} />
          </Deferred>
        ) : null}
        {aba === 'dados' ? <DonoEFuncoes dono={p.dono} souDono={p.sou_dono} pessoas={p.pessoas} /> : null}

        {aba === 'nota' ? (
          <Deferred data="conferencia" fallback={<Skeleton className="h-40 w-full" />}>
            {p.conferencia ? (
              <Stack gap={4}>
                <p className="text-sm text-muted-foreground"><span className="mr-2 text-3xl font-bold tabular-nums text-foreground">{p.conferencia.nota.toLocaleString('pt-BR')}</span>de 10</p>
                <ul className="divide-y divide-border">
                  {p.conferencia.itens.map((i) => (
                    <Inline asChild key={i.chave} wrap className="gap-x-3 gap-y-1 py-2.5 text-sm"><li>
                      <Badge variant={i.ok ? 'secondary' : 'outline'}>{i.ok ? 'Certo' : 'Melhorar'}</Badge>
                      <span className="font-medium">{i.titulo}</span><span className="text-muted-foreground">{i.detalhe}</span>
                    </li></Inline>
                  ))}
                </ul>
              </Stack>
            ) : null}
          </Deferred>
        ) : null}
      </CardContent></Card>
    </Stack>
  );
}

SegurancaIndex.layout = (page: ReactNode) => <AppShellV2 title="Segurança">{page}</AppShellV2>;
