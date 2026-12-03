// @memcofre
//   tela: /juridico/escritorio/casos/{id}/dossie
//   module: Juridico
//   stories: US-JURIDICO-019 (UC-ESCDOS-00..05)
//   permissao: pacote juridico_escritorio + juridico.access · só caso do escritório da empresa da sessão
//
// Dossiê da perícia (PT-03 Detalhe · AdvPerícia, ADR 0468 · protótipo advpericia/Dossie.dc.html). A prévia é a MESMA
// montagem do PDF: só prova aceita pelo advogado, nenhum texto lido por IA, nenhum valor. Gerar exige a revisão
// obrigatória; cada geração é uma versão nova, salva no caso, com o hash do PDF.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { fmtDataBr, fmtDataHoraBr } from '@/Lib/datetime-br';

interface Secao {
  chave: string;
  rotulo: string;
  itens: number;
}

interface ProvaDoIndice {
  numero: number;
  id: number;
  titulo: string;
  tipo: string;
  data: string | null;
  origem: string;
  sha256: string | null;
  anexo: string | null;
  tem_arquivo: boolean;
}

interface QuesitoDaMatriz {
  codigo: string;
  texto: string;
  situacao: 'forte' | 'parcial' | 'lacuna';
  provas: { numero: number; titulo: string; forca: string }[];
}

interface ItemDaLinha {
  data: string | null;
  tipo: string;
  titulo: string;
  origem: string;
  marco: boolean;
  prova: number | null;
}

interface Previa {
  caso: { id: number; cliente: string; beneficio: string; situacao: string; advogado: string | null; oab: string | null };
  provas: ProvaDoIndice[];
  matriz: QuesitoDaMatriz[];
  linha_do_tempo: ItemDaLinha[];
  resumo: { provas_aceitas: number; provas_fora: number; quesitos: number; quesitos_fortes: number; completude: number | null; lacunas: string[] };
  secoes: Secao[];
}

interface Versao {
  id: number;
  versao: number;
  paginas: number;
  hash: string;
  gerado_em: string | null;
  gerado_por: string;
}

interface ItemDaRevisao {
  chave: string;
  rotulo: string;
}

interface Props {
  aviso: string;
  caso: { id: number };
  previa?: Previa;
  versoes: Versao[];
  revisao: ItemDaRevisao[];
}

const SITUACAO: Record<QuesitoDaMatriz['situacao'], { rotulo: string; variante: 'success' | 'warning' | 'danger' }> = {
  forte: { rotulo: 'Forte', variante: 'success' },
  parcial: { rotulo: 'Parcial', variante: 'warning' },
  lacuna: { rotulo: 'Lacuna', variante: 'danger' },
};

function descricaoDaSecao(s: Secao): string {
  if (s.chave === 'matriz') return s.itens === 1 ? '1 quesito' : `${s.itens} quesitos`;
  if (s.chave === 'indice' || s.chave === 'anexos') return s.itens === 1 ? '1 prova aceita' : `${s.itens} provas aceitas`;
  if (s.chave === 'tempo') return 'Eventos e provas aceitas, por data';
  return '1 página';
}

/** Coluna central: o que vai sair no PDF, na ordem. */
function PreviaDoDossie({ previa }: { previa: Previa }) {
  return (
    <Card data-contract="previa">
      <CardHeader>
        <CardTitle>Matriz de quesitos</CardTitle>
        <CardDescription>Cada quesito com as provas que o respondem. Prova forte responde o quesito sozinha.</CardDescription>
      </CardHeader>
      <CardContent>
        <Stack gap={4}>
          {previa.matriz.length === 0 ? (
            <p className="text-sm text-muted-foreground">Sem quesitos cadastrados para este benefício.</p>
          ) : (
            <Stack gap={2}>
              {previa.matriz.map((q) => (
                <Inline key={q.codigo} gap={2} className="justify-between border-b border-border pb-2">
                  <span className="text-sm">
                    <b>{q.codigo}</b> {q.texto}
                    {q.provas.length > 0 && (
                      <span className="block text-xs text-muted-foreground">{q.provas.map((p) => `[${p.numero}] ${p.titulo}`).join(' · ')}</span>
                    )}
                  </span>
                  <Badge variant={SITUACAO[q.situacao].variante}>{SITUACAO[q.situacao].rotulo}</Badge>
                </Inline>
              ))}
            </Stack>
          )}
          <Stack gap={1}>
            <span className="text-sm font-semibold">Índice de provas</span>
            {previa.provas.length === 0 ? (
              <p className="text-sm text-muted-foreground">Nenhuma prova aceita pelo advogado. Só prova conferida entra no dossiê.</p>
            ) : (
              previa.provas.map((p) => (
                <span key={p.id} className="text-sm">
                  [{p.numero}] {p.titulo} <span className="text-xs text-muted-foreground">· {p.tipo} · {fmtDataBr(p.data)}</span>
                  <span className="block font-mono text-[10.5px] text-muted-foreground">sha256 {p.sha256 ?? '—'}</span>
                </span>
              ))
            )}
            {previa.resumo.provas_fora > 0 && (
              <p className="text-xs text-muted-foreground">
                {previa.resumo.provas_fora === 1 ? '1 prova fica fora' : `${previa.resumo.provas_fora} provas ficam fora`}: ainda não foram conferidas pelo
                advogado.
              </p>
            )}
          </Stack>
          <p className="text-xs text-muted-foreground">
            Documento elaborado pelo escritório com base em registros do próprio paciente, enviados com o seu consentimento. Análise e conclusões são
            do advogado responsável.
          </p>
        </Stack>
      </CardContent>
    </Card>
  );
}

/** Revisão obrigatória: as quatro confirmações antes de gerar. */
function Revisao({ casoId, revisao, lacunas }: { casoId: number; revisao: ItemDaRevisao[]; lacunas: string[] }) {
  const form = useForm<Record<string, boolean>>(Object.fromEntries(revisao.map((r) => [r.chave, false])));
  const faltam = revisao.filter((r) => !form.data[r.chave]).length;

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/escritorio/casos/${casoId}/dossie`, { preserveScroll: true, onSuccess: () => form.reset() });
  };

  return (
    <Stack gap={3}>
      <Card data-contract="revisao">
        <CardHeader>
          <CardTitle>Revisão obrigatória</CardTitle>
          <CardDescription>A peça é sua: confira antes de gerar</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={enviar}>
            <Stack gap={3}>
              {revisao.map((r) => (
                <Inline asChild key={r.chave} align="start" gap={2} className="text-sm"><label>
                  <Checkbox checked={form.data[r.chave]} onCheckedChange={(c) => form.setData(r.chave, c === true)} aria-label={r.rotulo} />
                  <span>
                    {r.rotulo}
                    {form.errors[r.chave] && <span className="block text-xs text-destructive">{form.errors[r.chave]}</span>}
                  </span>
                </label></Inline>
              ))}
              <Button type="submit" disabled={form.processing || faltam > 0}>
                {faltam > 0 ? `Gerar PDF · ${faltam === 1 ? 'falta 1 item' : `faltam ${faltam} itens`}` : form.processing ? 'Gerando…' : 'Gerar PDF'}
              </Button>
              <p className="text-xs text-muted-foreground">O PDF sai com sumário, índice de provas e numeração. Fica salvo no caso.</p>
            </Stack>
          </form>
        </CardContent>
      </Card>
      {lacunas.length > 0 && (
        <Alert>
          <AlertTitle>{lacunas.length === 1 ? '1 lacuna aberta' : `${lacunas.length} lacunas abertas`}</AlertTitle>
          <AlertDescription>
            {lacunas.join(' e ')} {lacunas.length === 1 ? 'sai marcada' : 'saem marcadas'} como “sem prova”. Você pode gerar assim ou fechar antes.
          </AlertDescription>
        </Alert>
      )}
    </Stack>
  );
}

export default function JuridicoEscritorioDossie({ aviso, caso, previa, versoes, revisao }: Props) {
  const ultima = versoes[0];
  const colunas: ColumnDef<Versao, unknown>[] = [
    { id: 'versao', accessorFn: (v) => v.versao, header: 'Versão', cell: ({ row: { original: v } }) => `Versão ${v.versao}` },
    { id: 'gerado_em', accessorFn: (v) => v.gerado_em ?? '', header: 'Gerado em', cell: ({ row: { original: v } }) => fmtDataHoraBr(v.gerado_em) },
    { id: 'gerado_por', accessorFn: (v) => v.gerado_por, header: 'Por' },
    { id: 'paginas', accessorFn: (v) => v.paginas, header: 'Páginas' },
    { id: 'hash', accessorFn: (v) => v.hash, header: 'Hash do PDF', cell: ({ row: { original: v } }) => <span className="font-mono text-[11px]">{v.hash.slice(0, 16)}…</span> },
    {
      id: 'baixar',
      header: '',
      cell: ({ row: { original: v } }) => (
        <a className="text-sm text-primary underline-offset-4 hover:underline" href={`/juridico/escritorio/casos/${caso.id}/dossie/${v.id}/pdf`}>
          Baixar PDF
        </a>
      ),
    },
  ];

  return (
    <div data-screen-label="Dossiê do caso">
      <div data-contract="cabecalho">
        <PageHeader
          title={`Dossiê funcional · ${previa?.caso.cliente ?? '…'}`}
          subtitle={ultima ? `Prévia em A4 · versão ${ultima.versao} · última geração em ${fmtDataHoraBr(ultima.gerado_em)}` : 'Prévia em A4 · ainda não gerado'}
        />
      </div>
      <Stack gap={4} className="p-4">
        <Inline gap={3} data-contract="atalhos">
          <Link href={`/juridico/escritorio/casos/${caso.id}`} className="text-sm text-primary">
            ← Voltar ao caso
          </Link>
          <Link href={`/juridico/escritorio/casos/${caso.id}?aba=lacunas`} className="text-sm text-primary">
            Ver lacunas
          </Link>
          {previa?.resumo.completude !== null && previa?.resumo.completude !== undefined && (
            <Badge variant="secondary">{previa.resumo.completude}% completo</Badge>
          )}
        </Inline>
        <p className="text-xs text-muted-foreground">{aviso}</p>
        <Deferred data="previa" fallback={<p className="text-sm text-muted-foreground">Montando a prévia do dossiê…</p>}>
          {previa ? (
            <Grid cols={3} gap={4} className="items-start">
              <Card data-contract="secoes">
                <CardHeader>
                  <CardTitle>Seções</CardTitle>
                  <CardDescription>Na ordem em que saem no PDF</CardDescription>
                </CardHeader>
                <CardContent>
                  <Stack gap={2}>
                    {previa.secoes.map((s, i) => (
                      <span key={s.chave} className="text-sm">
                        {i + 1}. {s.rotulo}
                        <span className="block text-xs text-muted-foreground">{descricaoDaSecao(s)}</span>
                      </span>
                    ))}
                  </Stack>
                </CardContent>
              </Card>
              <PreviaDoDossie previa={previa} />
              <Revisao casoId={caso.id} revisao={revisao} lacunas={previa.resumo.lacunas} />
            </Grid>
          ) : (
            <></>
          )}
        </Deferred>
        <div data-contract="versoes">
          {versoes.length === 0 ? (
            <EmptyState title="Nenhum dossiê gerado" description="O dossiê em PDF é gerado depois da revisão do advogado." />
          ) : (
            <DataTable<Versao> columns={colunas} data={versoes} caption="Versões geradas do dossiê" rowKey={(v) => v.id} />
          )}
        </div>
      </Stack>
    </div>
  );
}

JuridicoEscritorioDossie.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
