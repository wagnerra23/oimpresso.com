// Associacoes/Dossie — dossiê privado de uma associação ([W] 2026-12-02).
// Leis que valem para ela (Brasil, UF e cidade), verbas possíveis pelo tempo de CNPJ (MROSC),
// documentos e certidões, projetos e emendas da Captação e a parte interna (só a diretoria vê).
import { useState, type ReactNode } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import { Grid } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { dataBR } from './_components/tipos';

interface Lei {
  id: number; nivel: string; uf: string | null; cidade: string | null; numero: string; data: string | null;
  titulo: string; resumo: string | null; como_usar: string | null; situacao: string; confianca: string | null;
  oficial: string | null; publicar_site: boolean;
}
interface Mrosc { ente: string; anos: number; a_partir_de: string | null; pode: boolean }
interface Oportunidade { chave: string; titulo: string; pode: boolean; falta: string[]; a_partir_de: string | null; com_quem: string; base: string }
interface Documento { id: number; tipo: string; descricao: string | null; validade: string | null; vencido: boolean; enviado_em: string; url: string }
interface ItemCaptacao { id: number; titulo: string; situacao: string; valor: number | null }
interface Props {
  associacao: { id: number; nome: string; sigla: string | null; cidade: string; uf: string; regiao: string | null; cnpj: string | null; fundada_em: string | null; situacao: string; plano: string | null };
  leis: { federal: Lei[]; estadual: Lei[]; municipal: Lei[] };
  mrosc: Mrosc[];
  oportunidades: Oportunidade[];
  tem: string[];
  catalogoDocumentos: Record<string, string>;
  documentos: Documento[];
  projetos: ItemCaptacao[];
  emendas: ItemCaptacao[];
  interno: { notas: string; mapa: Record<string, string> | null } | null;
  empresa: { id: number; nome: string } | null;
  cobranca: {
    ativos: number;
    faixa: number | null;
    precos: Record<'associacao' | 'premium', { mensal: number | null; anual: number | null }>;
    assinatura: { id: number; status: string; vence: string | null; plano: string } | null;
  } | null;
  podeEditar: boolean;
}

const SITUACAO_LEI: Record<string, { rotulo: string; variante: 'success' | 'warning' | 'info' }> = {
  vigor: { rotulo: 'Em vigor', variante: 'success' },
  verificacao: { rotulo: 'Conferir', variante: 'warning' },
  proposta: { rotulo: 'Projeto de lei', variante: 'info' },
};

const SEM_SITUACAO = { rotulo: 'Conferir', variante: 'warning' as const };

const ROTULO_INTERNO: Record<string, string> = {
  lider: 'Liderança', abertura: 'Abertura do CNPJ', contato: 'Situação do contato', canal: 'Canal',
  dataContato: 'Último contato', obsContato: 'Histórico do contato', obs: 'Observações', proxPasso: 'Próximo passo',
  temHomens: 'Homens na associação', utilPublica: 'Utilidade pública', insta: 'Instagram', fb: 'Facebook', fonte: 'Fonte',
};

const real = (v: number | null) => v === null ? '—' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function Vazio({ children }: { children: ReactNode }) {
  return <p className="text-sm text-muted-foreground">{children}</p>;
}

function ListaLeis({ titulo, leis, vazio }: { titulo: string; leis: Lei[]; vazio: string }) {
  return (
    <Card>
      <CardHeader><CardTitle>{titulo} <span className="text-sm font-normal text-muted-foreground">· {leis.length}</span></CardTitle></CardHeader>
      <CardContent>
        {leis.length === 0 ? <Vazio>{vazio}</Vazio> : (
          <ul className="divide-y divide-border">
            {leis.map((l) => {
              const s = SITUACAO_LEI[l.situacao] ?? SEM_SITUACAO;
              return (
                <li key={l.id} className="flex flex-col gap-1.5 py-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{l.numero}</span>
                    {l.data && <span className="text-xs text-muted-foreground">{l.data}</span>}
                    <Badge variant={s.variante}>{s.rotulo}</Badge>
                    {l.publicar_site && <Badge variant="neutral">No site</Badge>}
                  </div>
                  {l.titulo !== l.numero && <p className="text-sm font-medium">{l.titulo}</p>}
                  {l.resumo && <p className="text-sm text-muted-foreground">{l.resumo}</p>}
                  {l.como_usar && <p className="text-sm"><span className="font-medium">Como usar: </span>{l.como_usar}</p>}
                  {l.oficial && <a href={l.oficial} target="_blank" rel="noopener noreferrer" className="text-sm text-primary hover:underline">Texto oficial / fonte</a>}
                </li>
              );
            })}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

function Leis({ p }: { p: Props }) {
  const { associacao: a, leis } = p;
  return (
    <div className="flex flex-col gap-6">
      <p className="text-sm text-muted-foreground">
        {p.podeEditar ? <>Vêm da <a href="/associacoes/leis" className="text-primary hover:underline">Biblioteca de leis</a>: cadastrou lá, aparece aqui para toda associação de {a.cidade}/{a.uf}.</> : <>Leis que valem em {a.cidade}/{a.uf}, mantidas pela equipe VivaFibro.</>}
      </p>
      <ListaLeis titulo="Federais" leis={leis.federal} vazio="Nenhuma lei federal na biblioteca." />
      <ListaLeis titulo={`Estaduais · ${a.uf}`} leis={leis.estadual} vazio={`Nenhuma lei de ${a.uf} na biblioteca.`} />
      <ListaLeis titulo={`Municipais · ${a.cidade}`} leis={leis.municipal} vazio={`Nada achado em ${a.cidade}. Oportunidade: propor uma lei municipal.`} />
    </div>
  );
}

function Verbas({ p }: { p: Props }) {
  const { associacao: a, mrosc, oportunidades, catalogoDocumentos } = p;
  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader><CardTitle>Tempo de CNPJ (MROSC)</CardTitle></CardHeader>
        <CardContent className="flex flex-col gap-3">
          {!a.fundada_em ? (
            <Vazio>Sem data de fundação na ficha: informe para o sistema calcular os prazos.</Vazio>
          ) : (
            <Grid fit="sm" gap={4}>
              {mrosc.map((m) => (
                <div key={m.ente} className="rounded-lg border border-border p-4">
                  <p className="text-xs uppercase tracking-wide text-muted-foreground">{m.ente} · {m.anos} ano{m.anos > 1 ? 's' : ''}</p>
                  <p className="mt-1 text-lg font-semibold">{m.pode ? 'Já pode' : `A partir de ${dataBR(m.a_partir_de)}`}</p>
                  <Badge variant={m.pode ? 'success' : 'warning'} className="mt-2">{m.pode ? 'Liberado' : 'Ainda não'}</Badge>
                </div>
              ))}
            </Grid>
          )}
          <p className="text-xs text-muted-foreground">Lei 13.019/2014, art. 33, V, a. Fundada em {dataBR(a.fundada_em)}.</p>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>Oportunidades</CardTitle></CardHeader>
        <CardContent>
          <ul className="divide-y divide-border">
            {oportunidades.map((o) => (
              <li key={o.chave} className="flex flex-col gap-1 py-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="font-medium">{o.titulo}</span>
                  <Badge variant={o.pode ? 'success' : o.a_partir_de ? 'warning' : 'neutral'}>
                    {o.pode ? 'Pode pedir' : o.a_partir_de ? `A partir de ${dataBR(o.a_partir_de)}` : 'Falta documento'}
                  </Badge>
                </div>
                {o.com_quem && <p className="text-xs text-muted-foreground">Com quem: {o.com_quem} · {o.base}</p>}
                {o.falta.length > 0 && (
                  <p className="text-sm text-muted-foreground">Falta: {o.falta.map((f) => catalogoDocumentos[f] ?? f).join('; ')}</p>
                )}
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>
    </div>
  );
}

function Documentos({ p }: { p: Props }) {
  const { documentos, tem, catalogoDocumentos, associacao } = p;
  const chaves = Object.keys(catalogoDocumentos).filter((k) => k !== 'fundada_em');
  return (
    <Grid fit="lg" gap={6}>
      <Card>
        <CardHeader><CardTitle>Checklist do MROSC</CardTitle></CardHeader>
        <CardContent>
          <ul className="flex flex-col gap-2">
            {chaves.map((k) => (
              <li key={k} className="flex items-start justify-between gap-3 text-sm">
                <span>{catalogoDocumentos[k]}</span>
                <Badge variant={tem.includes(k) ? 'success' : 'neutral'}>{tem.includes(k) ? 'Tem' : 'Falta'}</Badge>
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>Arquivos enviados</CardTitle></CardHeader>
        <CardContent className="flex flex-col gap-3">
          {documentos.length === 0 ? <Vazio>Nenhum documento enviado ainda.</Vazio> : (
            <ul className="divide-y divide-border">
              {documentos.map((d) => (
                <li key={d.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                  <a href={d.url} target="_blank" rel="noopener noreferrer" className="font-medium hover:underline">{d.descricao || catalogoDocumentos[d.tipo] || d.tipo}</a>
                  {d.validade ? <Badge variant={d.vencido ? 'danger' : 'success'}>{d.vencido ? 'Vencida' : 'Vale até'} {dataBR(d.validade)}</Badge> : <span className="text-xs text-muted-foreground">enviado {dataBR(d.enviado_em)}</span>}
                </li>
              ))}
            </ul>
          )}
          <a href={`/associacoes/lista?ver=${associacao.id}`} className="text-sm text-primary hover:underline">Anexar documento na ficha</a>
        </CardContent>
      </Card>
    </Grid>
  );
}

function ListaCaptacao({ titulo, itens, vazio, href }: { titulo: string; itens: ItemCaptacao[]; vazio: string; href: string }) {
  return (
    <Card>
      <CardHeader><CardTitle>{titulo}</CardTitle></CardHeader>
      <CardContent className="flex flex-col gap-3">
        {itens.length === 0 ? <Vazio>{vazio}</Vazio> : (
          <ul className="divide-y divide-border">
            {itens.map((i) => (
              <li key={i.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                <span className="font-medium">{i.titulo}</span>
                <span className="flex items-center gap-2"><Badge variant="neutral">{i.situacao}</Badge><span className="tabular-nums">{real(i.valor)}</span></span>
              </li>
            ))}
          </ul>
        )}
        <a href={href} className="text-sm text-primary hover:underline">Abrir na Captação</a>
      </CardContent>
    </Card>
  );
}

function Interno({ p }: { p: Props }) {
  const interno = p.interno!;
  const form = useForm({ notas: interno.notas });
  const mapa = interno.mapa ?? {};
  return (
    <Grid fit="lg" gap={6}>
      <Card>
        <CardHeader><CardTitle>Notas da diretoria</CardTitle></CardHeader>
        <CardContent>
          <form className="flex flex-col gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/associacoes/${p.associacao.id}/dossie/notas`, { preserveScroll: true }); }}>
            <Textarea rows={10} value={form.data.notas} disabled={!p.podeEditar} onChange={(e) => form.setData('notas', e.target.value)}
              placeholder="Presidente, combinados, recursos em andamento, o que não pode sair…" />
            {p.podeEditar && <div><Button type="submit" disabled={form.processing || !form.isDirty}>Salvar notas</Button></div>}
          </form>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>Do mapeamento</CardTitle></CardHeader>
        <CardContent>
          {Object.keys(mapa).length === 0 ? <Vazio>Esta associação não foi achada no mapeamento (pelo CNPJ).</Vazio> : (
            <dl className="flex flex-col gap-2 text-sm">
              {Object.entries(mapa).map(([k, v]) => (
                <div key={k}>
                  <dt className="text-xs uppercase tracking-wide text-muted-foreground">{ROTULO_INTERNO[k] ?? k}</dt>
                  <dd>{String(v).startsWith('http') ? <a href={String(v)} target="_blank" rel="noopener noreferrer" className="text-primary hover:underline">{String(v)}</a> : String(v)}</dd>
                </div>
              ))}
            </dl>
          )}
        </CardContent>
      </Card>
    </Grid>
  );
}

function Checklist({ p }: { p: Props }) {
  const chaves = Object.keys(p.catalogoDocumentos).filter((k) => k !== 'fundada_em');
  return (
    <Card>
      <CardHeader><CardTitle>Documentos e certidões</CardTitle></CardHeader>
      <CardContent>
        <ul className="divide-y divide-border">
          {chaves.map((k) => (
            <li key={k} className="flex items-center justify-between gap-3 py-2 text-sm">
              <span>{p.catalogoDocumentos[k]}</span>
              <Badge variant={p.tem.includes(k) ? 'success' : 'warning'}>{p.tem.includes(k) ? 'ok' : 'falta'}</Badge>
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}

function ResumoInterno({ p }: { p: Props }) {
  const i = p.interno;
  if (!i) return null;
  const mapa = i.mapa ?? {};
  const linhas: [string, string][] = [
    ['Liderança', mapa.lider ?? ''],
    ['Próximo passo', mapa.proxPasso ?? ''],
    ['Recursos', mapa.recursos ?? ''],
    ['SIGEF', mapa.sigef ?? ''],
  ].filter(([, v]) => v !== '') as [string, string][];
  return (
    <Card>
      <CardHeader><CardTitle>Interno <span className="text-xs font-normal text-muted-foreground">· só você vê</span></CardTitle></CardHeader>
      <CardContent className="flex flex-col gap-2 text-sm">
        {linhas.length === 0 && !i.notas ? <Vazio>Sem anotações. Escreva na aba Interno.</Vazio> : null}
        {linhas.map(([k, v]) => (
          <div key={k} className="grid grid-cols-[8rem_1fr] gap-3">
            <span className="text-muted-foreground">{k}</span><span>{v}</span>
          </div>
        ))}
        {i.notas && <p className="mt-1 whitespace-pre-line border-t border-border pt-2">{i.notas.length > 280 ? `${i.notas.slice(0, 280)}…` : i.notas}</p>}
      </CardContent>
    </Card>
  );
}

const STATUS_ASSINATURA: Record<string, { rotulo: string; variante: 'success' | 'warning' | 'danger' | 'info' | 'neutral' }> = {
  trialing: { rotulo: '30 dias grátis', variante: 'info' },
  active: { rotulo: 'Em dia', variante: 'success' },
  past_due: { rotulo: 'Vencida', variante: 'danger' },
  paused: { rotulo: 'Pausada', variante: 'neutral' },
  canceled: { rotulo: 'Cancelada', variante: 'neutral' },
};

function PlanoECobranca({ p }: { p: Props }) {
  const c = p.cobranca;
  const [plano, setPlano] = useState<'associacao' | 'premium'>(p.associacao.plano === 'premium' ? 'premium' : 'associacao');
  const [ciclo, setCiclo] = useState<'mensal' | 'anual'>('mensal');
  const [enviando, setEnviando] = useState(false);
  const erros = usePage().props.errors as Record<string, string | undefined>;
  if (!c) return null;
  const valor = c.precos[plano][ciclo];
  const s = c.assinatura ? STATUS_ASSINATURA[c.assinatura.status] ?? { rotulo: c.assinatura.status, variante: 'neutral' as const } : null;
  return (
    <Card>
      <CardHeader><CardTitle>Plano e cobrança</CardTitle></CardHeader>
      <CardContent className="flex flex-col gap-4 text-sm">
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <span className="text-muted-foreground">{c.ativos === 0 ? 'Nenhum associado ativo' : c.ativos === 1 ? '1 associado ativo' : `${c.ativos} associados ativos`} · {c.faixa ? `faixa até ${c.faixa}` : 'acima de 500: sob consulta'}</span>
          {c.assinatura && s && <Badge variant={s.variante}>{s.rotulo}</Badge>}
        </div>
        {c.assinatura && (
          <p className="text-muted-foreground">{c.assinatura.plano} · assinatura #{c.assinatura.id}{c.assinatura.vence ? ` · próximo vencimento ${dataBR(c.assinatura.vence)}` : ''}</p>
        )}
        <div className="flex flex-wrap gap-2">
          <Segmented value={plano} onValueChange={(v) => setPlano(v as 'associacao' | 'premium')} options={[{ value: 'associacao', label: 'Associação' }, { value: 'premium', label: 'Premium' }]} />
          <Segmented value={ciclo} onValueChange={(v) => setCiclo(v as 'mensal' | 'anual')} options={[{ value: 'mensal', label: 'Mensal' }, { value: 'anual', label: 'Anual (10 meses)' }]} />
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-4">
          <div>
            <p className="text-2xl font-semibold tabular-nums">{valor === null ? 'Sob consulta' : real(valor)}<span className="text-sm font-normal text-muted-foreground">{valor === null ? '' : ciclo === 'anual' ? '/ano' : '/mês'}</span></p>
            <p className="text-xs text-muted-foreground">30 dias grátis · sem fidelidade · cobrança por Pix</p>
          </div>
          <Button disabled={valor === null || enviando} onClick={() => { setEnviando(true); router.post(`/associacoes/${p.associacao.id}/assinatura`, { plano, ciclo }, { preserveScroll: true, onFinish: () => setEnviando(false) }); }}>
            {c.assinatura ? 'Trocar assinatura' : 'Gerar assinatura'}
          </Button>
        </div>
        {erros.cobranca && <p className="text-sm text-destructive">{erros.cobranca}</p>}
      </CardContent>
    </Card>
  );
}

function VisaoGeral({ p }: { p: Props }) {
  return (
    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
      <Leis p={p} />
      <div className="flex flex-col gap-6">
        <PlanoECobranca p={p} />
        <Verbas p={p} />
        <Checklist p={p} />
        <ResumoInterno p={p} />
      </div>
    </div>
  );
}

function CriarEmpresa({ p, onClose }: { p: Props; onClose: () => void }) {
  const a = p.associacao;
  const sugestao = (a.sigla ?? a.nome).toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, '').slice(0, 20);
  const form = useForm({ nome: '', email: '', usuario: sugestao, senha: '' });
  const erros = usePage().props.errors as Record<string, string | undefined>;
  const campo = (id: 'nome' | 'email' | 'usuario' | 'senha', rotulo: string, tipo = 'text', dica?: string) => (
    <div className="flex flex-col gap-1.5">
      <Label htmlFor={`emp-${id}`}>{rotulo}</Label>
      <Input id={`emp-${id}`} type={tipo} autoComplete="off" value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} />
      {form.errors[id] ? <p className="text-xs text-destructive">{form.errors[id]}</p> : dica ? <p className="text-xs text-muted-foreground">{dica}</p> : null}
    </div>
  );
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>Empresa própria da {a.sigla ?? a.nome}</SheetTitle>
          <SheetDescription>
            A associação passa a ter o sistema dela: associados, documentos e projetos ficam só com ela. Você continua vendo o dossiê daqui.
          </SheetDescription>
        </SheetHeader>
        <form className="flex flex-col gap-4 px-4 pb-6" onSubmit={(e) => { e.preventDefault(); form.post(`/associacoes/${a.id}/empresa`, { preserveScroll: true, onSuccess: onClose }); }}>
          {campo('nome', 'Responsável', 'text', 'Quem vai administrar o sistema da associação.')}
          {campo('email', 'E-mail do responsável', 'email')}
          {campo('usuario', 'Usuário de acesso', 'text', 'Letras e números, sem espaço.')}
          {campo('senha', 'Senha inicial', 'password', 'Mínimo de 8 caracteres. Peça para trocar no primeiro acesso.')}
          {erros.empresa && <p className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">{erros.empresa}</p>}
          <div className="flex gap-2 pt-2">
            <Button type="submit" disabled={form.processing}>Criar empresa</Button>
            <Button type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
          </div>
        </form>
      </SheetContent>
    </Sheet>
  );
}

export default function Dossie(props: Props) {
  const { associacao: a } = props;
  const [aba, setAba] = useState('geral');
  const [criando, setCriando] = useState(false);
  const abas = [
    { value: 'geral', label: 'Visão geral' },
    { value: 'leis', label: `Leis (${props.leis.federal.length + props.leis.estadual.length + props.leis.municipal.length})` },
    { value: 'verbas', label: `Verbas possíveis (${props.oportunidades.filter((o) => o.pode).length})` },
    { value: 'documentos', label: 'Documentos e certidões' },
    { value: 'captacao', label: 'Projetos e emendas' },
    ...(props.interno ? [{ value: 'interno', label: 'Interno' }] : []),
  ];
  const sub = [a.sigla, `${a.cidade}/${a.uf}`, a.cnpj ? `CNPJ ${a.cnpj}` : 'sem CNPJ', a.fundada_em ? `desde ${dataBR(a.fundada_em)}` : null].filter(Boolean).join(' · ');

  return (
    <AppShellV2 breadcrumbItems={[{ label: 'Associação', href: '/associacoes' }, { label: 'Dossiê' }]}>
      <PageHeader
        title={`Dossiê · ${a.nome}`}
        subtitle={sub}
        // ADR 0470 D6: a aba "Dossiê" da Associação — as mesmas abas do módulo, da lista do menu.
        below={<div className="px-6 pt-3"><ModuleTabs modulo={['Associação', 'Associações']} active="dossie" /></div>}
        actions={
          <div className="flex items-center gap-2">
            {props.podeEditar ? (
              <Segmented
                value={a.plano ?? 'sem'}
                onValueChange={(v) => router.post(`/associacoes/${a.id}/plano`, { plano: v === 'sem' ? null : v }, { preserveScroll: true })}
                options={[{ value: 'sem', label: 'Sem plano' }, { value: 'associacao', label: 'Associação' }, { value: 'premium', label: 'Premium' }]}
              />
            ) : (
              a.plano === 'premium' && <Badge variant="info">Plano Premium</Badge>
            )}
            {props.podeEditar && (props.empresa
              ? <Badge variant="success" title={props.empresa.nome}>Empresa própria #{props.empresa.id}</Badge>
              : <Button variant="outline" onClick={() => setCriando(true)}>Criar empresa</Button>)}
            <Button variant="outline" onClick={() => router.visit(`/associacoes/lista?ver=${a.id}`)}>Ficha</Button>
          </div>
        }
      />
      <div className="flex flex-col gap-6 p-6">
        <div className="overflow-x-auto"><Segmented value={aba} onValueChange={setAba} options={abas} /></div>
        {aba === 'geral' && <VisaoGeral p={props} />}
        {aba === 'leis' && <Leis p={props} />}
        {aba === 'verbas' && <Verbas p={props} />}
        {aba === 'documentos' && <Documentos p={props} />}
        {aba === 'captacao' && (
          <Grid fit="lg" gap={6}>
            <ListaCaptacao titulo="Projetos" itens={props.projetos} vazio="Nenhum projeto com o CNPJ desta associação." href="/captacao/projetos" />
            <ListaCaptacao titulo="Emendas" itens={props.emendas} vazio="Nenhuma emenda com o CNPJ desta associação." href="/captacao/emendas" />
          </Grid>
        )}
        {aba === 'interno' && props.interno && <Interno p={props} />}
      </div>
      {criando && <CriarEmpresa p={props} onClose={() => setCriando(false)} />}
    </AppShellV2>
  );
}
