// @memcofre
//   tela: /associacoes/{id}/dossie
//   module: Associacoes
//   stories: US-ASSOC-032 (UC-ASSOCX-00..04, retrato no visual aprovado + dados do Gerente de Associações)
//   permissao: associacoes.access · administrador do sistema ou associação Premium (só a dela)
//
// Associacoes/Dossie — dossiê de uma associação ([W] 2026-12-02 · canvas AssocDossie, US-ASSOC-032).
// Aba "Retrato": cabeçalho com etiquetas, faixa "Para que serve" e seis blocos que dizem de onde
// veio o dado (Prontidão, Documentos e diretoria, Projetos e emendas, Finanças, Assembleias e Leis),
// montados com as peças do dossiê comum (`@/Components/shared/Dossie`, US-ASSOC-023) — nada paralelo.
// As demais abas detalham leis, verbas possíveis (MROSC), documentos, Captação e a parte interna.
// "Do Gerente de Associações": blocos da linha do mapeamento da plataforma ligada a esta ficha
// (GerenteNoDossie). O servidor já filtra: a associação recebe só liderança, oportunidades e pesquisa;
// contatos e anotações internas chegam só para o superadmin. A tela só pinta o que veio.
import { useState, type ReactNode } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { DossieCabecalho, DossieCartao, DossieFaixa, type EtiquetaDossie, type LinhaDossie } from '@/Components/shared/Dossie';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { dataBR } from './_components/tipos';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { primeiroErro } from './_components/ConfirmarAcao';

interface Lei {
  id: number; nivel: string; uf: string | null; cidade: string | null; numero: string; data: string | null;
  titulo: string; resumo: string | null; como_usar: string | null; situacao: string; confianca: string | null;
  oficial: string | null; publicar_site: boolean;
}
interface Mrosc { ente: string; anos: number; a_partir_de: string | null; pode: boolean }
interface Oportunidade { chave: string; titulo: string; pode: boolean; falta: string[]; a_partir_de: string | null; com_quem: string; base: string }
interface Documento { id: number; tipo: string; descricao: string | null; validade: string | null; vencido: boolean; enviado_em: string; url: string }
interface ItemCaptacao { id: number; titulo: string; situacao: string; valor: number | null }
interface BlocoGerente { chave: string; titulo: string; meta: string; origem: string; linhas: LinhaDossie[]; vazio: string; nota: string | null }
interface Props {
  associacao: { id: number; nome: string; sigla: string | null; cidade: string; uf: string; regiao: string | null; cnpj: string | null; fundada_em: string | null; cnpj_desde: string | null; cnpj_desde_origem: 'mapa' | 'ficha' | null; situacao: string; plano: string | null };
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
    trial_dias: number;
    meses_anual: number;
    faixa_ultima: number;
    precos: Record<'associacao' | 'premium', { mensal: number | null; anual: number | null }>;
    assinatura: { id: number; status: string; vence: string | null; plano: string } | null;
  } | null;
  podeEditar: boolean;
  gestao: {
    ativas: number;
    diretoria: { cargo: string; nome: string }[];
    diretoria_atualizada_em: string | null;
    financas: { mes: string; previsto: number; recebido: number; em_aberto: number; inadimplentes: number; regra_valor: number | null; conta: string | null } | null;
    assembleias: { id: number; tipo: string; data: string; situacao: string; edital_publicado_em: string | null }[];
    assembleias_no_ano: number;
    proxima_assembleia: string | null;
    atualizado_em: string;
  };
  gerente: { entidade_id: number | null; origem: string; completo: boolean; blocos: BlocoGerente[] } | null;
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
          {!a.cnpj_desde ? (
            <Vazio>Sem data de abertura do CNPJ: informe na ficha para o sistema calcular os prazos.</Vazio>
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
          <p className="text-xs text-muted-foreground">
            Lei 13.019/2014, art. 33, V, a: conta da abertura do CNPJ.
            {a.cnpj_desde && (a.cnpj_desde_origem === 'mapa' ? ` CNPJ aberto em ${dataBR(a.cnpj_desde)} (levantamento da plataforma).` : ` Data da ficha: ${dataBR(a.cnpj_desde)}.`)}
            {a.fundada_em && a.fundada_em !== a.cnpj_desde ? ` Fundada em ${dataBR(a.fundada_em)}.` : ''}
          </p>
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
  trialing: { rotulo: 'Teste grátis', variante: 'info' },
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
  const s0 = c.assinatura ? STATUS_ASSINATURA[c.assinatura.status] ?? { rotulo: c.assinatura.status, variante: 'neutral' as const } : null;
  const s = s0 && c.assinatura?.status === 'trialing' ? { ...s0, rotulo: `${c.trial_dias} dias grátis` } : s0;
  return (
    <Card>
      <CardHeader><CardTitle>Plano e cobrança</CardTitle></CardHeader>
      <CardContent className="flex flex-col gap-4 text-sm">
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <span className="text-muted-foreground">{c.ativos === 0 ? 'Nenhum associado ativo' : c.ativos === 1 ? '1 associado ativo' : `${c.ativos} associados ativos`} · {c.faixa ? `faixa até ${c.faixa}` : `acima de ${c.faixa_ultima}: sob consulta`}</span>
          {c.assinatura && s && <Badge variant={s.variante}>{s.rotulo}</Badge>}
        </div>
        {c.assinatura && (
          <p className="text-muted-foreground">{c.assinatura.plano} · assinatura #{c.assinatura.id}{c.assinatura.vence ? ` · próximo vencimento ${dataBR(c.assinatura.vence)}` : ''}</p>
        )}
        <div className="flex flex-wrap gap-2">
          <Segmented value={plano} onValueChange={(v) => setPlano(v as 'associacao' | 'premium')} options={[{ value: 'associacao', label: 'Associação' }, { value: 'premium', label: 'Premium' }]} />
          <Segmented value={ciclo} onValueChange={(v) => setCiclo(v as 'mensal' | 'anual')} options={[{ value: 'mensal', label: 'Mensal' }, { value: 'anual', label: `Anual (${c.meses_anual} meses)` }]} />
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-4">
          <div>
            <p className="text-2xl font-semibold tabular-nums">{valor === null ? 'Sob consulta' : real(valor)}<span className="text-sm font-normal text-muted-foreground">{valor === null ? '' : ciclo === 'anual' ? '/ano' : '/mês'}</span></p>
            <p className="text-xs text-muted-foreground">{c.trial_dias} dias grátis · sem fidelidade · cobrança por Pix</p>
          </div>
          <Button disabled={valor === null || enviando} onClick={() => { setEnviando(true); router.post(`/associacoes/${p.associacao.id}/assinatura`, { plano, ciclo }, { preserveScroll: true, onFinish: () => setEnviando(false) }); }}>
            {c.assinatura ? 'Trocar assinatura' : 'Gerar assinatura'}
          </Button>
        </div>
        {erros.cobranca && <p role="alert" className="text-sm text-destructive">{erros.cobranca}</p>}
      </CardContent>
    </Card>
  );
}

// ── Retrato (canvas AssocDossie) ─────────────────────────────────────────────

const DIA_MS = 86400000;
const diasAte = (iso: string) => Math.round((new Date(`${iso.slice(0, 10)}T00:00:00`).getTime() - new Date(new Date().toDateString()).getTime()) / DIA_MS);
const ddmm = (iso: string) => iso.slice(0, 10).split('-').reverse().slice(0, 2).join('/');
const rotuloMes = (m: string) => new Date(`${m}-01T12:00:00`).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' }).replace(' de ', '/');
const SITUACAO_PROJETO: Record<string, string> = {
  ideia: 'ideia', elaboracao: 'em elaboração', inscrito: 'inscrito', aprovado: 'aprovado', captando: 'captando',
  execucao: 'em execução', prestacao_contas: 'prestação', encerrado: 'encerrado', reprovado: 'reprovado',
};
const TOM_PROJETO: Record<string, LinhaDossie['variante']> = {
  inscrito: 'info', aprovado: 'success', captando: 'info', execucao: 'warning', prestacao_contas: 'warning', encerrado: 'neutral', reprovado: 'neutral',
};

/** Documentos que faltam e certidões vencidas ou a vencer (30 dias), lidos dos documentos da ficha. */
function situacaoDocumentos(p: Props) {
  const faltam = Object.keys(p.catalogoDocumentos).filter((k) => k !== 'fundada_em' && !p.tem.includes(k));
  const vencidas = p.documentos.filter((d) => d.validade && d.vencido);
  const aVencer = p.documentos.filter((d) => d.validade && !d.vencido && diasAte(d.validade) <= 30);
  return { faltam, vencidas, aVencer };
}

function etiquetasDoRetrato(p: Props): EtiquetaDossie[] {
  const a = p.associacao;
  const { faltam, vencidas, aVencer } = situacaoDocumentos(p);
  const e: EtiquetaDossie[] = [
    a.situacao === 'ativa' ? { texto: 'Ativa', variante: 'success' } : a.situacao === 'em_adesao' ? { texto: 'Em adesão', variante: 'info' } : { texto: 'Desligada', variante: 'neutral' },
  ];
  // Abertura do CNPJ (a do mapeamento, quando existe), não a fundação: é o que conta no MROSC.
  if (a.cnpj_desde) e.push({ texto: `CNPJ desde ${a.cnpj_desde.slice(5, 7)}/${a.cnpj_desde.slice(0, 4)}`, variante: 'info' });
  if (faltam.length) e.push({ texto: `${faltam.length} documento${faltam.length === 1 ? '' : 's'} faltando`, variante: 'danger' });
  if (vencidas.length) e.push({ texto: `${vencidas.length} certid${vencidas.length === 1 ? 'ão vencida' : 'ões vencidas'}`, variante: 'danger' });
  if (aVencer.length) e.push({ texto: `${aVencer.length} certid${aVencer.length === 1 ? 'ão' : 'ões'} a vencer`, variante: 'warning' });
  return e;
}

function linhasDoRetrato(p: Props, irPara: (aba: string) => void) {
  const g = p.gestao;
  const f = g.financas;

  const ordenadas = [...p.oportunidades].sort((x, y) => Number(y.pode) - Number(x.pode));
  const pront: LinhaDossie[] = ordenadas.slice(0, 4).map((o) => ({
    titulo: o.titulo,
    sub: o.pode ? 'Tudo pronto' : o.falta.length ? `Falta: ${o.falta.map((k) => p.catalogoDocumentos[k] ?? k).join('; ')}` : `A partir de ${dataBR(o.a_partir_de)}`,
    selo: o.pode ? 'pronta' : o.falta.length ? `falta ${o.falta.length}` : 'aguarda prazo',
    variante: o.pode ? 'success' : 'warning',
  }));

  const { faltam, vencidas, aVencer } = situacaoDocumentos(p);
  const emDia = p.documentos.length - vencidas.length - aVencer.length;
  const docs: LinhaDossie[] = [
    ...faltam.map((k) => ({ titulo: p.catalogoDocumentos[k] ?? k, sub: 'Não enviado', selo: 'falta', variante: 'danger' as const })),
    ...vencidas.map((d) => ({ titulo: d.descricao || p.catalogoDocumentos[d.tipo] || d.tipo, sub: `Venceu em ${dataBR(d.validade)}`, selo: 'vencida', variante: 'danger' as const })),
    ...aVencer.map((d) => ({ titulo: d.descricao || p.catalogoDocumentos[d.tipo] || d.tipo, sub: `Vence em ${dataBR(d.validade)}`, selo: 'a vencer', variante: 'warning' as const })),
  ].slice(0, 3);
  if (docs.length < 3 && emDia > 0) docs.push({ titulo: 'Demais documentos', sub: `${emDia} em dia`, selo: 'ok', variante: 'success' });
  docs.push(g.diretoria.length
    ? { titulo: 'Diretoria', sub: g.diretoria.map((m) => `${m.nome} (${m.cargo})`).join(' · '), selo: `${g.diretoria.length} cargo${g.diretoria.length === 1 ? '' : 's'}`, variante: 'info' }
    : { titulo: 'Diretoria', sub: 'Os nomes entram pela ata, em Documentos e diretoria', selo: 'falta', variante: 'warning' });

  const proj: LinhaDossie[] = [
    ...p.projetos.map((x) => ({ titulo: x.titulo, sub: real(x.valor), selo: SITUACAO_PROJETO[x.situacao] ?? x.situacao, variante: TOM_PROJETO[x.situacao] ?? 'warning' })),
    ...p.emendas.map((x) => ({ titulo: `Emenda ${x.titulo}`, sub: `${x.situacao} · ${real(x.valor)}`, selo: 'emenda', variante: 'info' as const })),
  ].slice(0, 4);

  const pct = f && f.previsto > 0 ? Math.round((f.recebido / f.previsto) * 100) : null;
  const fin: LinhaDossie[] = f === null ? [] : [
    f.regra_valor === null
      ? { titulo: 'Mensalidades', sub: 'Sem valor definido no Painel', selo: 'definir', variante: 'warning' }
      : { titulo: 'Mensalidades recebidas', sub: `${real(f.recebido)} de ${real(f.previsto)} previstos`, selo: pct === null ? 'sem títulos' : `${pct}%`, variante: pct === null ? 'neutral' : pct >= 80 ? 'success' : 'warning' },
    f.inadimplentes > 0
      ? { titulo: 'Em aberto', sub: `${f.inadimplentes} associada${f.inadimplentes === 1 ? '' : 's'} · ${real(f.em_aberto)}`, selo: 'cobrar', variante: 'warning' }
      : { titulo: 'Em aberto', sub: 'Nenhuma mensalidade vencida', selo: 'em dia', variante: 'success' },
    f.conta
      ? { titulo: 'Conta bancária', sub: `Recebe em ${f.conta}`, selo: 'ok', variante: 'success' }
      : { titulo: 'Conta bancária', sub: 'Não cadastrada no Financeiro', selo: 'falta', variante: 'danger' },
  ];

  const ass: LinhaDossie[] = g.assembleias.map((x) => ({
    titulo: `${x.tipo === 'extraordinaria' ? 'AGE' : 'AGO'} · ${dataBR(x.data.slice(0, 10))}`,
    sub: x.situacao === 'convocada' ? (x.edital_publicado_em ? `Convocada · edital publicado em ${dataBR(x.edital_publicado_em)}` : 'Convocada')
      : x.situacao === 'sem_ata' ? 'Ata não enviada' : x.situacao === 'realizada' ? 'Ata registrada' : 'Cancelada',
    selo: x.situacao === 'convocada' ? 'convocada' : x.situacao === 'sem_ata' ? 'sem ata' : x.situacao === 'realizada' ? 'ata ok' : 'cancelada',
    variante: x.situacao === 'convocada' ? 'info' : x.situacao === 'sem_ata' ? 'warning' : x.situacao === 'realizada' ? 'success' : 'neutral',
  }));

  const totalLeis = p.leis.federal.length + p.leis.estadual.length + p.leis.municipal.length;
  const amostra: [Lei | undefined, string][] = [[p.leis.federal[0], 'federal'], [p.leis.estadual[0], 'estadual'], [p.leis.municipal[0], 'municipal']];
  const leis: LinhaDossie[] = amostra.flatMap(([l, nivel]) => (l ? [{ titulo: l.numero, sub: l.titulo !== l.numero ? l.titulo : l.resumo, selo: nivel, variante: 'info' as const }] : []));
  const restantes = totalLeis - leis.length;
  if (restantes > 0) leis.push({ titulo: `+${restantes} lei${restantes === 1 ? '' : 's'}`, sub: 'Ver a lista completa', acao: <Button size="sm" variant="ghost" onClick={() => irPara('leis')} aria-label="Ver a lista completa de leis">ver</Button> });

  return { pront, docs, proj, fin, ass, leis, totalLeis };
}

function Retrato({ p, irPara }: { p: Props; irPara: (aba: string) => void }) {
  const g = p.gestao;
  const l = linhasDoRetrato(p, irPara);
  const prontas = p.oportunidades.filter((o) => o.pode).length;
  const somaProjetos = p.projetos.reduce((s, x) => s + (x.valor ?? 0), 0);
  const somaEmendas = p.emendas.reduce((s, x) => s + (x.valor ?? 0), 0);
  const assMeta = `${g.assembleias_no_ano} em ${new Date().getFullYear()}${g.proxima_assembleia ? ` · próxima ${ddmm(g.proxima_assembleia)}` : ''}`;
  return (
    <Stack gap={4}>
      <div className="grid items-start gap-4 lg:grid-cols-2" data-contract="retrato">
        <DossieCartao id="dossie-prontidao" titulo="Prontidão" origem="Documentos" meta={`${prontas} de ${p.oportunidades.length} oportunidades prontas`} linhas={l.pront}
          vazio="O catálogo de oportunidades está vazio." cabecalho={p.oportunidades.length > 4 ? <Button size="sm" variant="ghost" onClick={() => irPara('verbas')} aria-label="Ver todas as oportunidades de verba">ver todas</Button> : undefined} />
        <DossieCartao id="dossie-documentos" titulo="Documentos e diretoria" origem="Documentos e diretoria" meta={g.diretoria_atualizada_em ? `diretoria de ${dataBR(g.diretoria_atualizada_em)}` : undefined} linhas={l.docs} />
        <DossieCartao id="dossie-captacao" titulo="Projetos e emendas" origem="Captação" meta={l.proj.length ? `${real(somaProjetos)} em projetos · ${real(somaEmendas)} em emendas` : undefined} linhas={l.proj}
          vazio="Nenhum projeto nem emenda com o CNPJ ou o nome desta associação. Comece pela ideia, na Captação." />
        {g.financas && <DossieCartao id="dossie-financas" titulo="Finanças da associação" origem="Financeiro · mensalidades" meta={rotuloMes(g.financas.mes)} linhas={l.fin} />}
        <DossieCartao id="dossie-assembleias" titulo="Assembleias" origem="Assembleias" meta={assMeta} linhas={l.ass}
          vazio="Nenhuma assembleia registrada. Convoque a primeira em Assembleias: o edital sai dos campos." />
        <DossieCartao id="dossie-leis" titulo="Leis que se aplicam" origem="Biblioteca de leis" meta={`${l.totalLeis} lei${l.totalLeis === 1 ? '' : 's'} · ${p.associacao.cidade} e ${p.associacao.uf}`} linhas={l.leis}
          vazio={`Nenhuma lei na biblioteca para ${p.associacao.cidade}/${p.associacao.uf}.`} />
      </div>
      <DoGerente p={p} />
      {p.podeEditar && (
        <div className="grid items-start gap-4 lg:grid-cols-2">
          <PlanoECobranca p={p} />
          <ResumoInterno p={p} />
        </div>
      )}
    </Stack>
  );
}

/** Blocos do Gerente de Associações (plataforma), já filtrados pelo servidor conforme quem abre. */
function DoGerente({ p }: { p: Props }) {
  const g = p.gerente;
  if (!g) return null;
  return (
    // print:hidden: o "Baixar PDF (A4)" vai para financiadores; o levantamento interno da plataforma não sai no papel.
    <Stack gap={3} data-contract="dossie-gerente" className="print:hidden">
      <p className="text-sm font-semibold">
        Do {g.origem}
        {g.entidade_id !== null && (
          <a href={`/associacoes/mapa/${g.entidade_id}`} className="ml-2 text-xs font-normal text-primary hover:underline">abrir a ficha da entidade</a>
        )}
      </p>
      <Grid gap={4} className="items-start lg:grid-cols-2">
        {g.blocos.map((b) => (
          <DossieCartao key={b.chave} id={`dossie-gerente-${b.chave}`} titulo={b.titulo} meta={b.meta} origem={b.origem.replace(/^origem:\s*/, '')} linhas={b.linhas} vazio={b.vazio}>
            {b.nota && <p className="mt-2 text-xs text-muted-foreground">{b.nota}</p>}
          </DossieCartao>
        ))}
      </Grid>
      <p className="text-xs text-muted-foreground">
        {g.completo
          ? 'Você vê também os contatos e as anotações internas; a associação vê só liderança, oportunidades e pesquisa. As leis estão no bloco Leis que se aplicam.'
          : 'Levantado pela equipe VivaFibro. As leis estão no bloco Leis que se aplicam.'}
      </p>
    </Stack>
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
      <Input id={`emp-${id}`} type={tipo} autoComplete="off" value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} aria-invalid={form.errors[id] ? true : undefined} aria-describedby={form.errors[id] || dica ? `emp-${id}-nota` : undefined} />
      {form.errors[id] ? <p id={`emp-${id}-nota`} role="alert" className="text-xs text-destructive">{form.errors[id]}</p> : dica ? <p id={`emp-${id}-nota`} className="text-xs text-muted-foreground">{dica}</p> : null}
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
  // Trocar o plano grava na hora: o resultado aparece na tela (antes, falha do servidor ficava muda).
  const [planoAviso, setPlanoAviso] = useState<string | null>(null);
  const [planoErro, setPlanoErro] = useState<string | null>(null);
  const trocarPlano = (v: string) => {
    setPlanoAviso(null);
    setPlanoErro(null);
    router.post(`/associacoes/${a.id}/plano`, { plano: v === 'sem' ? null : v }, {
      preserveScroll: true,
      onSuccess: () => setPlanoAviso('Plano da associação salvo.'),
      onError: (erros) => setPlanoErro(primeiroErro(erros)),
    });
  };
  const abas = [
    { value: 'geral', label: 'Retrato' },
    { value: 'leis', label: `Leis (${props.leis.federal.length + props.leis.estadual.length + props.leis.municipal.length})` },
    { value: 'verbas', label: `Verbas possíveis (${props.oportunidades.filter((o) => o.pode).length})` },
    { value: 'documentos', label: 'Documentos e certidões' },
    { value: 'captacao', label: 'Projetos e emendas' },
    ...(props.interno ? [{ value: 'interno', label: 'Interno' }] : []),
  ];
  const linha = [a.sigla, `${a.cidade}/${a.uf}`, a.cnpj ? `CNPJ ${a.cnpj}` : 'sem CNPJ', `${props.gestao.ativas} associada${props.gestao.ativas === 1 ? '' : 's'} ativa${props.gestao.ativas === 1 ? '' : 's'}`].filter(Boolean).join(' · ');

  return (
    <>
      <div data-screen-label="Associação · Dossiê">
        {/* ADR 0470 D6: a aba "Dossiê" da Associação — as mesmas abas do módulo, da lista do menu. */}
        <div className="px-3 pt-3 sm:px-6 print:hidden"><ModuleTabs modulo={['Associação', 'Associações']} active="dossie" /></div>
        <Stack gap={6} className="p-3 sm:p-6">
          <DossieCabecalho
            nome={a.nome}
            trilha="Associação › Dossiê"
            linha={linha}
            etiquetas={etiquetasDoRetrato(props)}
            responsavel={`Atualizado a partir do sistema em ${dataBR(props.gestao.atualizado_em)}`}
            acoes={
              <>
                {props.podeEditar ? (
                  <Segmented
                    aria-label="Plano da associação"
                    value={a.plano ?? 'sem'}
                    onValueChange={trocarPlano}
                    options={[{ value: 'sem', label: 'Sem plano' }, { value: 'associacao', label: 'Associação' }, { value: 'premium', label: 'Premium' }]}
                  />
                ) : (
                  a.plano === 'premium' && <Badge variant="info">Plano Premium</Badge>
                )}
                {props.podeEditar && (props.empresa
                  ? <Badge variant="success" title={props.empresa.nome}>Empresa própria #{props.empresa.id}</Badge>
                  : <Button variant="outline" onClick={() => setCriando(true)}>Criar empresa</Button>)}
                {props.podeEditar && <Button variant="outline" aria-label={`Abrir a ficha de ${a.nome}`} onClick={() => router.visit(`/associacoes/lista?ver=${a.id}`)}>Ficha</Button>}
                {/* PDF A4 pela impressão do navegador ("Salvar como PDF"): os mesmos blocos da tela. */}
                <Button className="print:hidden" onClick={() => { setAba('geral'); window.setTimeout(() => window.print(), 50); }}>
                  <Printer className="size-4" aria-hidden="true" /> Baixar PDF (A4)
                </Button>
              </>
            }
          />
          <DossieFaixa titulo="Para que serve.">
            É o retrato da associação para quem vai financiar: tudo sai do sistema, cada bloco diz de onde veio o dado, e o PDF tem os mesmos blocos.
          </DossieFaixa>
          <ErroDaAcao mensagem={planoErro} onFechar={() => setPlanoErro(null)} />
          <p role="status" aria-live="polite" className={planoAviso ? 'text-sm text-muted-foreground print:hidden' : 'sr-only'}>{planoAviso ?? ''}</p>
          <div className="overflow-x-auto print:hidden"><Segmented aria-label="Seções do dossiê" value={aba} onValueChange={setAba} options={abas} /></div>
          <div role="region" aria-label={abas.find((x) => x.value === aba)?.label ?? 'Dossiê'}>
          {aba === 'geral' && <Retrato p={props} irPara={setAba} />}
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
        </Stack>
      </div>
      {criando && <CriarEmpresa p={props} onClose={() => setCriando(false)} />}
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Dossie.layout = (page: ReactNode) => (
  <AppShellV2 breadcrumbItems={[{ label: 'Associação', href: '/associacoes' }, { label: 'Dossiê' }]}>{page}</AppShellV2>
);
