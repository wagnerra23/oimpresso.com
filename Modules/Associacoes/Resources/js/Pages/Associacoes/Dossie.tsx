// Associacoes/Dossie — dossiê privado de uma associação ([W] 2026-12-02).
// Leis que valem para ela (Brasil, UF e cidade), verbas possíveis pelo tempo de CNPJ (MROSC),
// documentos e certidões, projetos e emendas da Captação e a parte interna (só a diretoria vê).
import { useState, type ReactNode } from 'react';
import { router, useForm } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import { Grid } from '@/Components/layout';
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

function VisaoGeral({ p, ir }: { p: Props; ir: (aba: string) => void }) {
  const totalLeis = p.leis.federal.length + p.leis.estadual.length + p.leis.municipal.length;
  const podem = p.oportunidades.filter((o) => o.pode).length;
  const vencidas = p.documentos.filter((d) => d.vencido).length;
  const blocos = [
    { aba: 'leis', titulo: 'Leis que valem', valor: totalLeis, nota: `${p.leis.municipal.length} de ${p.associacao.cidade}` },
    { aba: 'verbas', titulo: 'Verbas que já pode pedir', valor: podem, nota: `de ${p.oportunidades.length} oportunidades` },
    { aba: 'documentos', titulo: 'Documentos', valor: p.tem.length, nota: vencidas > 0 ? `${vencidas} certidão(ões) vencida(s)` : 'nenhuma vencida' },
    { aba: 'captacao', titulo: 'Projetos e emendas', valor: p.projetos.length + p.emendas.length, nota: 'ligados pelo CNPJ' },
  ];
  return (
    <div className="flex flex-col gap-6">
      <Grid fit="sm" gap={4}>
        {blocos.map((b) => (
          <button key={b.aba} type="button" onClick={() => ir(b.aba)} className="rounded-lg border border-border p-4 text-left transition-colors hover:bg-muted/50">
            <p className="text-xs uppercase tracking-wide text-muted-foreground">{b.titulo}</p>
            <p className="mt-1 text-3xl font-semibold tabular-nums">{b.valor}</p>
            <p className="text-xs text-muted-foreground">{b.nota}</p>
          </button>
        ))}
      </Grid>
      <Verbas p={p} />
    </div>
  );
}

export default function Dossie(props: Props) {
  const { associacao: a } = props;
  const [aba, setAba] = useState('geral');
  const abas = [
    { value: 'geral', label: 'Visão geral' },
    { value: 'leis', label: 'Leis' },
    { value: 'verbas', label: 'Verbas possíveis' },
    { value: 'documentos', label: 'Documentos e certidões' },
    { value: 'captacao', label: 'Projetos e emendas' },
    ...(props.interno ? [{ value: 'interno', label: 'Interno' }] : []),
  ];
  const sub = [a.sigla, `${a.cidade}/${a.uf}`, a.cnpj ? `CNPJ ${a.cnpj}` : 'sem CNPJ', a.fundada_em ? `desde ${dataBR(a.fundada_em)}` : null].filter(Boolean).join(' · ');

  return (
    <AppShellV2>
      <PageHeader
        title={`Dossiê · ${a.nome}`}
        subtitle={sub}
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
            <Button variant="outline" onClick={() => router.visit(`/associacoes/lista?ver=${a.id}`)}>Ficha</Button>
          </div>
        }
      />
      <div className="flex flex-col gap-6 p-6">
        <div className="overflow-x-auto"><Segmented value={aba} onValueChange={setAba} options={abas} /></div>
        {aba === 'geral' && <VisaoGeral p={props} ir={setAba} />}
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
    </AppShellV2>
  );
}
