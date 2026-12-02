// @memcofre
//   tela: /juridico/casos/{id}
//   module: Juridico
//   stories: US-JURIDICO-001, US-JURIDICO-003, US-JURIDICO-004, US-JURIDICO-005 (UC-JURC-01..08)
//   permissao: juridico.access + ser o advogado escolhido pelo associado, com a autorização ativa
//
// O caso (PT-03 · ADR 0461). Só as partes do dossiê que o associado liberou, lidas na hora do módulo dono
// (Direitos, ServicoSocial). CNIS lido do texto do extrato, com tempo sem concomitância e exportação para a
// ferramenta de cálculo do advogado — nenhum valor de benefício é calculado aqui. Procuração e contrato com
// assinatura ICP-Brasil (.p7s) conferida no servidor. Prazos com vencimento calculado no servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Download, FileSignature, Plus } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { fmtDataBr } from '@/Lib/datetime-br';
import {
  ROTULO_PAPEL,
  type CasoJuridico,
  type DocumentoJuridico,
  type ModeloJuridico,
  type Opcao,
  type ParteDoDossie,
  type PrazoJuridico,
  mesesEmAnos,
  type ResumoCnis,
  type SimulacaoLc142,
  type TipoDePrazo,
  type VinculoCnis,
} from './_components/tipos';

interface Props {
  caso: CasoJuridico;
  aviso: string;
  tipos: Opcao[];
  situacoes: Opcao[];
  dossie: Record<string, ParteDoDossie>;
  pode_importar_cnis: boolean;
  simulacao: SimulacaoLc142 | null;
  destinos: Opcao[];
  modelos: ModeloJuridico[];
  poderes_padrao: string;
  documentos: DocumentoJuridico[];
  tipos_prazo: TipoDePrazo[];
  prazos: PrazoJuridico[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };
const hoje = () => new Date().toISOString().slice(0, 10);

function ErroJuridico({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function CampoJuridico({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      <ErroJuridico msg={erro} />
    </Stack>
  );
}

function SecaoJuridica({ titulo, id, acao, children }: { titulo: string; id: string; acao?: ReactNode; children: ReactNode }) {
  return (
    <section aria-labelledby={id} data-contract={id} className={CARTAO}>
      <Stack gap={3}>
        <Inline gap={2} align="center" justify="between">
          <h2 id={id} className={ROTULO}>{titulo}</h2>
          {acao}
        </Inline>
        {children}
      </Stack>
    </section>
  );
}

function SituacaoDoCaso({ caso, tipos, situacoes }: { caso: CasoJuridico; tipos: Opcao[]; situacoes: Opcao[] }) {
  const form = useForm({ tipo: caso.tipo, situacao: caso.situacao });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/casos/${caso.id}/situacao`, OPCOES);
  };
  return (
    <Grid gap={3} className="grid-cols-1 md:grid-cols-3 items-end" asChild>
      <form onSubmit={enviar}>
        <CampoJuridico id="jr-tipo" rotulo="Tipo do caso" erro={form.errors.tipo}>
          <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
            <SelectTrigger id="jr-tipo"><SelectValue /></SelectTrigger>
            <SelectContent>{tipos.map((t) => <SelectItem key={t.valor} value={t.valor}>{t.rotulo}</SelectItem>)}</SelectContent>
          </Select>
        </CampoJuridico>
        <CampoJuridico id="jr-situacao" rotulo="Situação" erro={form.errors.situacao}>
          <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
            <SelectTrigger id="jr-situacao"><SelectValue /></SelectTrigger>
            <SelectContent>{situacoes.map((s) => <SelectItem key={s.valor} value={s.valor}>{s.rotulo}</SelectItem>)}</SelectContent>
          </Select>
        </CampoJuridico>
        <Inline justify="end">
          <Button type="submit" variant="outline" disabled={form.processing || !form.isDirty}>Salvar</Button>
        </Inline>
      </form>
    </Grid>
  );
}

function ParteDossie({ chave, parte, casoId }: { chave: string; parte: ParteDoDossie; casoId: number }) {
  if (!parte.disponivel) {
    return <p className="text-sm text-muted-foreground">{parte.rotulo}: módulo não instalado nesta associação.</p>;
  }
  if (parte.itens.length === 0) {
    return <p className="text-sm text-muted-foreground">{parte.rotulo}: nada registrado ainda.</p>;
  }
  return (
    <Stack gap={1}>
      <h3 className="text-sm font-medium">{parte.rotulo}</h3>
      <ul className="text-sm">
        {parte.itens.map((item) => {
          const id = Number(item.id);
          if (chave === 'dossie') {
            return (
              <li key={id}>
                {String(item.tipo)} · {String(item.situacao)}
                {item.resultado ? ` · ${String(item.resultado)}` : ''}
                {item.protocolado_em ? ` · protocolado em ${fmtDataBr(String(item.protocolado_em))}` : ''}
              </li>
            );
          }
          if (chave === 'documentos') {
            return (
              <li key={id}>
                <a className="underline" href={`/juridico/casos/${casoId}/dossie/documentos/${id}`} target="_blank" rel="noreferrer">
                  {String(item.modelo)}
                </a>{' '}
                · {fmtDataBr(String(item.criado_em ?? ''))}
              </li>
            );
          }
          if (chave === 'laudo_conjunto') {
            return (
              <li key={id}>
                Laudo conjunto concluído em {fmtDataBr(String(item.concluido_em ?? ''))}: {String(item.conclusao)}
              </li>
            );
          }
          return <li key={id}>Lido em {fmtDataBr(String(item.lido_em ?? ''))} (veja a seção CNIS)</li>;
        })}
      </ul>
    </Stack>
  );
}

const COLUNAS_VINCULO: ColumnDef<VinculoCnis, unknown>[] = [
  { id: 'seq', accessorFn: (v) => v.seq, header: 'Seq.', meta: { align: 'right' } },
  {
    id: 'origem',
    accessorFn: (v) => v.origem,
    header: 'Origem do vínculo',
    cell: ({ row: { original: v } }) => (
      <>
        <span className="block">{v.origem}</span>
        <span className="block text-xs text-muted-foreground">{v.tipo}</span>
      </>
    ),
  },
  { id: 'inicio', accessorFn: (v) => v.inicio, header: 'Início', cell: ({ row: { original: v } }) => <span className="font-mono tabular-nums">{fmtDataBr(v.inicio)}</span> },
  {
    id: 'fim',
    accessorFn: (v) => v.fim ?? '',
    header: 'Fim',
    cell: ({ row: { original: v } }) => (v.fim ? <span className="font-mono tabular-nums">{fmtDataBr(v.fim)}</span> : <Badge variant="warning">sem data de fim</Badge>),
  },
  { id: 'dias', accessorFn: (v) => v.dias, header: 'Dias', meta: { align: 'right' } },
  {
    id: 'situacao',
    accessorFn: (v) => (v.pendente ? 1 : 0),
    header: 'Conferir',
    cell: ({ row: { original: v } }) =>
      v.beneficio ? <Badge variant="info">benefício (fora da soma)</Badge> : v.pendente ? <Badge variant="warning">{v.indicadores.join(' ')}</Badge> : <span className="text-muted-foreground">—</span>,
  },
];

function SecaoCnis({ casoId, parte, pode, destinos, simulacao }: { casoId: number; parte: ParteDoDossie | undefined; pode: boolean; destinos: Opcao[]; simulacao: SimulacaoLc142 | null }) {
  const form = useForm<{ texto: string; pdf: File | null }>({ texto: '', pdf: null });
  const leitura = parte?.itens[0] as { resumo: ResumoCnis; vinculos: VinculoCnis[]; tem_pdf: boolean; lido_em: string } | undefined;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/casos/${casoId}/cnis`, { ...OPCOES, forceFormData: true, onSuccess: () => form.reset() });
  };

  if (!pode) {
    return (
      <SecaoJuridica titulo="CNIS" id="cnis">
        <p className="text-sm text-muted-foreground">O associado não liberou o CNIS para este caso.</p>
      </SecaoJuridica>
    );
  }

  return (
    <SecaoJuridica
      titulo="CNIS — vínculos e tempo"
      id="cnis"
      acao={
        leitura ? (
          <Inline gap={2}>
            {destinos.map((d) => (
              <Button key={d.valor} variant="outline" size="sm" asChild>
                <a href={`/juridico/casos/${casoId}/exportar/${d.valor}`}>
                  <Download className="size-4" aria-hidden /> Exportar para {d.rotulo}
                </a>
              </Button>
            ))}
          </Inline>
        ) : undefined
      }
    >
      {leitura ? (
        <Stack gap={3}>
          <KpiGrid>
            <KpiCard label="Tempo sem concomitância" value={`${leitura.resumo.anos}a ${leitura.resumo.meses}m ${leitura.resumo.dias_resto}d`} description={`${leitura.resumo.dias} dias até ${fmtDataBr(leitura.resumo.referencia)} · aproximado (365/30)`} />
            <KpiCard label="Vínculos" value={String(leitura.resumo.vinculos)} description={`${leitura.resumo.beneficios} benefício(s) fora da soma`} />
            <KpiCard label="Pendências no CNIS" value={String(leitura.resumo.pendencias)} description={`${leitura.resumo.sem_data_fim} sem data de fim`} />
            <KpiCard label="Concomitância" value={`${leitura.resumo.concomitancia_dias} dias`} description={leitura.resumo.nao_lidas > 0 ? `${leitura.resumo.nao_lidas} linha(s) não lida(s): confira no PDF` : 'contada uma vez só'} />
          </KpiGrid>
          <DataTable<VinculoCnis> columns={COLUNAS_VINCULO} data={leitura.vinculos} caption="Vínculos lidos do CNIS" rowKey={(v) => `${v.seq}-${v.inicio}`} />
          <SimuladorDoCaso casoId={casoId} vinculos={leitura.vinculos} simulacao={simulacao} />
          <p className="text-xs text-muted-foreground">
            Valor do benefício, salários de contribuição e regras de transição são calculados na ferramenta de cálculo: exporte o pacote e importe lá.
          </p>
        </Stack>
      ) : (
        <EmptyState title="Nenhuma leitura do CNIS" description="Cole o texto do extrato do CNIS (Meu INSS) e, se tiver, anexe o PDF para exportar." />
      )}
      <Stack gap={3} asChild>
        <form onSubmit={enviar}>
          <CampoJuridico id="jr-cnis-texto" rotulo="Texto do extrato do CNIS" erro={form.errors.texto}>
            <Textarea id="jr-cnis-texto" rows={6} value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} placeholder="Abra o PDF do CNIS, selecione tudo, copie e cole aqui." />
          </CampoJuridico>
          <CampoJuridico id="jr-cnis-pdf" rotulo="PDF do CNIS (opcional, vai no pacote de exportação)" erro={form.errors.pdf}>
            <Input id="jr-cnis-pdf" type="file" accept="application/pdf" onChange={(e) => form.setData('pdf', e.target.files?.[0] ?? null)} />
          </CampoJuridico>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.texto.trim() === ''}>Ler o CNIS</Button>
          </Inline>
        </form>
      </Stack>
    </SecaoJuridica>
  );
}

function SimuladorDoCaso({ casoId, vinculos, simulacao }: { casoId: number; vinculos: VinculoCnis[]; simulacao: SimulacaoLc142 | null }) {
  const [sexo, setSexo] = useState(simulacao?.sexo ?? '');
  const [idade, setIdade] = useState('');
  const [marcados, setMarcados] = useState<number[]>(simulacao?.deficiencia ?? []);
  const contaveis = vinculos.filter((v) => !v.beneficio);
  const alternar = (seq: number, sim: boolean) => setMarcados((m) => (sim ? [...m, seq] : m.filter((s) => s !== seq)));
  const simular = (e: FormEvent) => {
    e.preventDefault();
    router.get(`/juridico/casos/${casoId}`, { sexo, idade, deficiencia: marcados }, { preserveState: true, preserveScroll: true, only: ['simulacao'] });
  };
  return (
    <Stack gap={3} data-contract="simulador-lc142">
      <h3 className="text-sm font-medium">Simulador LC 142 (do Direitos) sobre este CNIS</h3>
      <p className="text-xs text-muted-foreground">Marque os vínculos em que o associado já tinha a deficiência. O grau é definido pela avaliação do INSS: o simulador mostra os três. Só tempo, sem valor de benefício.</p>
      <Stack gap={3} asChild>
        <form onSubmit={simular}>
          <Stack gap={1} role="group" aria-label="Vínculos com deficiência">
            {contaveis.map((v) => (
              <Inline key={`${v.seq}-${v.inicio}`} gap={2} align="center">
                <Checkbox id={`jr-def-${v.seq}`} checked={marcados.includes(v.seq)} onCheckedChange={(s) => alternar(v.seq, s === true)} />
                <Label htmlFor={`jr-def-${v.seq}`} className="text-sm">{v.seq} · {v.origem} · {fmtDataBr(v.inicio)} a {v.fim ? fmtDataBr(v.fim) : 'hoje'}</Label>
              </Inline>
            ))}
          </Stack>
          <Grid gap={3} className="grid-cols-1 md:grid-cols-3 items-end">
            <CampoJuridico id="jr-sim-sexo" rotulo="Sexo (a LC 142 tem tempos diferentes)">
              <Select value={sexo} onValueChange={setSexo}>
                <SelectTrigger id="jr-sim-sexo"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="F">Feminino</SelectItem>
                  <SelectItem value="M">Masculino</SelectItem>
                </SelectContent>
              </Select>
            </CampoJuridico>
            <CampoJuridico id="jr-sim-idade" rotulo="Idade (opcional)">
              <Input id="jr-sim-idade" type="number" min={0} max={120} value={idade} onChange={(e) => setIdade(e.target.value)} />
            </CampoJuridico>
            <Inline justify="end">
              <Button type="submit" variant="outline" disabled={sexo === ''}>Simular</Button>
            </Inline>
          </Grid>
        </form>
      </Stack>
      {simulacao?.erro && <p className="text-sm text-destructive">{simulacao.erro}</p>}
      {simulacao?.graus && (
        <Stack gap={2}>
          <table className="w-full text-sm">
            <caption className="sr-only">Tempo por grau de deficiência</caption>
            <thead>
              <tr className="text-left text-xs text-muted-foreground">
                <th scope="col">Grau</th>
                <th scope="col">Exigido</th>
                <th scope="col">Apurado</th>
                <th scope="col">Falta</th>
              </tr>
            </thead>
            <tbody>
              {simulacao.graus.map((g) => (
                <tr key={g.grau}>
                  <td className="capitalize">{g.grau}</td>
                  <td className="font-mono tabular-nums">{mesesEmAnos(g.requisito_meses)}</td>
                  <td className="font-mono tabular-nums">{mesesEmAnos(g.apurado_meses)}</td>
                  <td>{g.atingido ? <Badge variant="success">requisito de tempo atingido</Badge> : <span className="font-mono tabular-nums">{mesesEmAnos(g.falta_meses)}</span>}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {simulacao.aviso && <p className="text-xs text-muted-foreground">{simulacao.aviso}</p>}
        </Stack>
      )}
    </Stack>
  );
}

function GerarDocumento({ casoId, modelos, poderesPadrao, onClose }: { casoId: number; modelos: ModeloJuridico[]; poderesPadrao: string; onClose: () => void }) {
  const form = useForm<{ modelo: string; campos: Record<string, string> }>({ modelo: modelos[0]?.valor ?? '', campos: { poderes: poderesPadrao } });
  const erros = form.errors as Record<string, string | undefined>;
  const atual = modelos.find((m) => m.valor === form.data.modelo);
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/casos/${casoId}/documentos`, { ...OPCOES, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Gerar documento</SheetTitle>
          <SheetDescription>O texto sai do modelo e é gravado como está. Cada parte assina esse texto no assinador ICP-Brasil dela e você envia o arquivo .p7s.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4 pb-4" asChild>
          <form onSubmit={enviar}>
            <CampoJuridico id="jr-modelo" rotulo="Modelo" erro={erros.modelo}>
              <Select value={form.data.modelo} onValueChange={(v) => form.setData('modelo', v)}>
                <SelectTrigger id="jr-modelo"><SelectValue /></SelectTrigger>
                <SelectContent>{modelos.map((m) => <SelectItem key={m.valor} value={m.valor}>{m.rotulo}</SelectItem>)}</SelectContent>
              </Select>
            </CampoJuridico>
            {(atual?.campos ?? []).map((c) => (
              <CampoJuridico key={c.campo} id={`jr-campo-${c.campo}`} rotulo={c.rotulo} erro={erros[`campos.${c.campo}`]}>
                <Textarea
                  id={`jr-campo-${c.campo}`}
                  rows={c.campo === 'poderes' || c.campo === 'honorarios' ? 4 : 2}
                  value={form.data.campos[c.campo] ?? ''}
                  onChange={(e) => form.setData('campos', { ...form.data.campos, [c.campo]: e.target.value })}
                />
              </CampoJuridico>
            ))}
            <Inline justify="end">
              <Button type="submit" disabled={form.processing}>Gerar</Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

function EnviarAssinatura({ casoId, documento, papel }: { casoId: number; documento: DocumentoJuridico; papel: string }) {
  const form = useForm<{ papel: string; arquivo: File | null }>({ papel, arquivo: null });
  const erros = form.errors as Record<string, string | undefined>;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/casos/${casoId}/documentos/${documento.id}/assinaturas`, { ...OPCOES, forceFormData: true });
  };
  return (
    <Inline gap={2} align="center" wrap asChild>
      <form onSubmit={enviar}>
        <Label htmlFor={`jr-p7s-${documento.id}-${papel}`} className="text-xs">{ROTULO_PAPEL[papel] ?? papel}: .p7s</Label>
        <Input id={`jr-p7s-${documento.id}-${papel}`} type="file" accept=".p7s" className="max-w-xs" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
        <Button type="submit" size="sm" variant="outline" disabled={form.processing || form.data.arquivo === null}>
          <FileSignature className="size-4" aria-hidden /> Conferir assinatura
        </Button>
        <ErroJuridico msg={erros.assinatura ?? erros.arquivo ?? erros.papel} />
      </form>
    </Inline>
  );
}

function NovoPrazo({ casoId, tipos }: { casoId: number; tipos: TipoDePrazo[] }) {
  const form = useForm({ tipo: tipos[0]?.valor ?? '', descricao: '', inicio: hoje(), dias: '30' });
  const contagem = tipos.find((t) => t.valor === form.data.tipo)?.contagem;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/casos/${casoId}/prazos`, { ...OPCOES, onSuccess: () => form.reset('descricao') });
  };
  return (
    <Grid gap={3} className="grid-cols-1 md:grid-cols-5 items-end" asChild>
      <form onSubmit={enviar}>
        <CampoJuridico id="jr-prazo-tipo" rotulo="Tipo" erro={form.errors.tipo}>
          <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
            <SelectTrigger id="jr-prazo-tipo"><SelectValue /></SelectTrigger>
            <SelectContent>{tipos.map((t) => <SelectItem key={t.valor} value={t.valor}>{t.rotulo}</SelectItem>)}</SelectContent>
          </Select>
        </CampoJuridico>
        <CampoJuridico id="jr-prazo-desc" rotulo="O que vence" erro={form.errors.descricao}>
          <Input id="jr-prazo-desc" placeholder="Recurso ao CRPS, contestação…" value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
        </CampoJuridico>
        <CampoJuridico id="jr-prazo-inicio" rotulo="Intimação / ciência" erro={form.errors.inicio}>
          <Input id="jr-prazo-inicio" type="date" value={form.data.inicio} onChange={(e) => form.setData('inicio', e.target.value)} />
        </CampoJuridico>
        <CampoJuridico id="jr-prazo-dias" rotulo={contagem === 'uteis' ? 'Dias úteis' : 'Dias corridos'} erro={form.errors.dias}>
          <Input id="jr-prazo-dias" type="number" min={1} value={form.data.dias} onChange={(e) => form.setData('dias', e.target.value)} />
        </CampoJuridico>
        <Inline justify="end">
          <Button type="submit" disabled={form.processing || form.data.descricao.trim() === ''}>
            <Plus className="size-4" aria-hidden /> Incluir prazo
          </Button>
        </Inline>
      </form>
    </Grid>
  );
}

export default function JuridicoCaso(props: Props) {
  const { caso, aviso, dossie, documentos, prazos } = props;
  const [gerando, setGerando] = useState(false);
  const partesDossie = Object.entries(dossie).filter(([k]) => k !== 'cnis');

  const colunasPrazo: ColumnDef<PrazoJuridico, unknown>[] = [
    { id: 'descricao', accessorFn: (p) => p.descricao, header: 'Prazo' },
    { id: 'contagem', accessorFn: (p) => p.contagem, header: 'Contagem', cell: ({ row: { original: p } }) => `${p.dias} ${p.contagem === 'uteis' ? 'dias úteis' : 'dias corridos'} desde ${fmtDataBr(p.inicio)}` },
    { id: 'vence', accessorFn: (p) => p.vence_em, header: 'Vence em', cell: ({ row: { original: p } }) => <span className="font-mono tabular-nums">{fmtDataBr(p.vence_em)}</span> },
    {
      id: 'acao',
      accessorFn: (p) => p.cumprido_em ?? '',
      header: 'Situação',
      cell: ({ row: { original: p } }) =>
        p.cumprido_em ? (
          <Badge variant="success">cumprido em {fmtDataBr(p.cumprido_em)}</Badge>
        ) : (
          <Button size="sm" variant="outline" onClick={() => router.post(`/juridico/casos/${caso.id}/prazos/${p.id}/cumprir`, {}, OPCOES)}>Marcar cumprido</Button>
        ),
    },
  ];

  return (
    <div data-screen-label="Jurídico · caso">
      <div data-contract="cabecalho">
        <PageHeader title={caso.associado} subtitle={`Autorizado em ${fmtDataBr(caso.autorizado_em)} · ${caso.meio}`} />
      </div>
      <Stack gap={4} className="p-4">
        <Inline gap={2}>
          <Link href="/juridico" className="inline-flex items-center gap-1 text-sm underline">
            <ArrowLeft className="size-4" aria-hidden /> Caixa de casos
          </Link>
        </Inline>
        <p data-contract="aviso-oab" className="text-xs text-muted-foreground">{aviso}</p>

        <SecaoJuridica titulo="Autorização do associado" id="autorizacao">
          <p className="text-sm">{caso.finalidade}</p>
          <SituacaoDoCaso caso={caso} tipos={props.tipos} situacoes={props.situacoes} />
        </SecaoJuridica>

        <SecaoJuridica titulo="Dossiê liberado" id="dossie">
          {partesDossie.length === 0 ? (
            <p className="text-sm text-muted-foreground">O associado liberou só o CNIS.</p>
          ) : (
            partesDossie.map(([chave, parte]) => <ParteDossie key={chave} chave={chave} parte={parte} casoId={caso.id} />)
          )}
        </SecaoJuridica>

        <SecaoCnis casoId={caso.id} parte={dossie.cnis} pode={props.pode_importar_cnis} destinos={props.destinos} simulacao={props.simulacao} />

        <SecaoJuridica
          titulo="Procuração e contrato"
          id="documentos"
          acao={
            <Button size="sm" onClick={() => setGerando(true)}>
              <Plus className="size-4" aria-hidden /> Gerar documento
            </Button>
          }
        >
          {documentos.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhum documento gerado.</p>
          ) : (
            <Stack gap={3}>
              {documentos.map((d) => (
                <Stack key={d.id} gap={2} className="border-t border-border pt-3">
                  <Inline gap={2} align="center" justify="between" wrap>
                    <span className="font-medium">{d.modelo} · {fmtDataBr(d.criado_em ?? '')}</span>
                    <a className="text-sm underline" href={`/juridico/casos/${caso.id}/documentos/${d.id}/texto`}>Baixar o texto para assinar</a>
                  </Inline>
                  {d.assinantes.map((a) =>
                    a.assinado ? (
                      <p key={a.papel} className="text-sm">
                        <Badge variant="success">assinado</Badge> {ROTULO_PAPEL[a.papel] ?? a.papel}: {a.titular} em {fmtDataBr(a.em ?? '')}
                        {a.cadeia_verificada ? '' : ' (cadeia ICP-Brasil não conferida neste servidor)'}
                      </p>
                    ) : (
                      <EnviarAssinatura key={a.papel} casoId={caso.id} documento={d} papel={a.papel} />
                    ),
                  )}
                </Stack>
              ))}
            </Stack>
          )}
        </SecaoJuridica>

        <SecaoJuridica titulo="Prazos" id="prazos">
          <NovoPrazo casoId={caso.id} tipos={props.tipos_prazo} />
          <p className="text-xs text-muted-foreground">
            Processual: dias úteis, sem o recesso de 20/12 a 20/01. Administrativo: dias corridos. Confira feriado local e suspensões no tribunal ou no órgão.
          </p>
          <DataTable<PrazoJuridico> columns={colunasPrazo} data={prazos} caption="Prazos do caso" rowKey={(p) => p.id} emptyMessage="Nenhum prazo." />
        </SecaoJuridica>
      </Stack>
      {gerando && <GerarDocumento casoId={caso.id} modelos={props.modelos} poderesPadrao={props.poderes_padrao} onClose={() => setGerando(false)} />}
    </div>
  );
}

JuridicoCaso.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
