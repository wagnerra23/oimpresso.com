// @memcofre
//   tela: /juridico/escritorio/casos/{id}/provas/{prova}
//   module: Juridico
//   stories: US-JURIDICO-016 (UC-ESPROV-01..05)
//   permissao: pacote juridico_escritorio + juridico.access · só prova de caso do escritório da empresa da sessão
//
// Prova aberta (PT-03 Detalhe · AdvPerícia, ADR 0468 D5). Desenho: prototipo-ui/cowork/Wagner/prototipos/advpericia/
// ProvaAberta.dc.html. O que a IA leu é RASCUNHO até o advogado marcar como conferida; só o texto conferido vai para o
// dossiê. A tela não interpreta o documento nem diz se a prova basta — isso é do advogado.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Download, RefreshCw } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import EmptyState from '@/Components/shared/EmptyState';
import { fmtDataBr } from '@/Lib/datetime-br';

interface Trecho {
  n: number;
  rotulo: string;
  citacao: string;
}

interface Sugestao {
  tipo: string | null;
  tipo_rotulo: string | null;
  data: string | null;
  especialidade: string | null;
  cid: string | null;
  paginas: number | null;
  erro: string | null;
  trechos: Trecho[];
}

interface ProvaAberta {
  id: number;
  titulo: string;
  tipo: string;
  tipo_rotulo: string;
  origem: string;
  data: string | null;
  leitura: 'pendente' | 'lida' | 'conferida' | 'falhou';
  tem_arquivo: boolean;
  sha256: string | null;
  texto: string | null;
  sugestao: Sugestao | null;
  conferida_em: string | null;
}

interface Props {
  aviso: string;
  caso: { id: number; cliente: string };
  prova: ProvaAberta;
  tipos: { valor: string; rotulo: string }[];
  ocr_ligado: boolean;
}

const LEITURA: Record<ProvaAberta['leitura'], { rotulo: string; variante: 'secondary' | 'success' | 'warning' | 'destructive' }> = {
  pendente: { rotulo: 'Leitura pendente', variante: 'secondary' },
  lida: { rotulo: 'Lida pela IA · conferir', variante: 'warning' },
  conferida: { rotulo: 'Conferida', variante: 'success' },
  falhou: { rotulo: 'Leitura falhou', variante: 'destructive' },
};

const ERRO: Record<string, string> = {
  paginas_demais: 'O documento passa do limite de páginas da leitura automática. Confira pelo original.',
  provedor_fora_da_lista: 'A leitura automática não está liberada para este provedor. Confira pelo original.',
  arquivo_ausente: 'O arquivo não foi encontrado para leitura.',
  erro_na_leitura: 'A leitura automática não terminou. Peça de novo ou confira pelo original.',
};

/** Texto lido com os trechos citados marcados e numerados (cada citação na 1ª ocorrência; sobreposição é ignorada). */
function TextoMarcado({ texto, trechos }: { texto: string; trechos: Trecho[] }) {
  const partes = useMemo(() => {
    const faixas = trechos
      .map((t) => ({ t, ini: texto.indexOf(t.citacao) }))
      .filter((f) => f.ini >= 0)
      .sort((a, b) => a.ini - b.ini);
    const out: ReactNode[] = [];
    let pos = 0;
    for (const { t, ini } of faixas) {
      if (ini < pos) continue;
      if (ini > pos) out.push(texto.slice(pos, ini));
      out.push(
        <mark key={t.n} className="rounded bg-warning/20 px-0.5 text-foreground">
          {t.citacao}
          <sup className="ml-0.5 font-mono text-[10px] font-semibold">{t.n}</sup>
        </mark>,
      );
      pos = ini + t.citacao.length;
    }
    out.push(texto.slice(pos));
    return out;
  }, [texto, trechos]);

  return <p className="whitespace-pre-wrap text-sm leading-relaxed">{partes}</p>;
}

function Conferir({ caso, prova, tipos }: { caso: Props['caso']; prova: ProvaAberta; tipos: Props['tipos'] }) {
  const [corrigindoTexto, setCorrigindoTexto] = useState(false);
  const form = useForm<{ tipo: string; data_documento: string; texto?: string }>({
    tipo: prova.sugestao?.tipo ?? prova.tipo,
    data_documento: prova.data ?? prova.sugestao?.data ?? '',
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, data_documento: d.data_documento || null, ...(corrigindoTexto ? {} : { texto: undefined }) }));
    form.post(`/juridico/escritorio/casos/${caso.id}/provas/${prova.id}/conferir`, { preserveScroll: true });
  };

  return (
    <Stack gap={3} asChild>
      <form onSubmit={enviar} aria-label="Conferência da prova">
        <div>
          <Label htmlFor="conf-tipo">Tipo</Label>
          <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
            <SelectTrigger id="conf-tipo" aria-label="Tipo da prova">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {tipos.map((t) => (
                <SafeSelectItem key={t.valor} value={t.valor}>
                  {t.rotulo}
                </SafeSelectItem>
              ))}
            </SelectContent>
          </Select>
          {form.errors.tipo && <p className="mt-1 text-xs text-destructive">{form.errors.tipo}</p>}
        </div>
        <div>
          <Label htmlFor="conf-data">Data</Label>
          <Input id="conf-data" type="date" value={form.data.data_documento} onChange={(e) => form.setData('data_documento', e.target.value)} />
          {form.errors.data_documento && <p className="mt-1 text-xs text-destructive">{form.errors.data_documento}</p>}
        </div>
        {prova.texto !== null &&
          (corrigindoTexto ? (
            <div>
              <Label htmlFor="conf-texto">Texto conferido</Label>
              <Textarea id="conf-texto" rows={8} value={form.data.texto ?? ''} onChange={(e) => form.setData('texto', e.target.value)} />
            </div>
          ) : (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              className="self-start"
              onClick={() => {
                form.setData('texto', prova.texto ?? '');
                setCorrigindoTexto(true);
              }}
            >
              Corrigir o texto lido
            </Button>
          ))}
        <Button type="submit" disabled={form.processing}>
          Marcar como conferida
        </Button>
      </form>
    </Stack>
  );
}

export default function JuridicoEscritorioProva({ aviso, caso, prova, tipos, ocr_ligado }: Props) {
  const voltar = `/juridico/escritorio/casos/${caso.id}?aba=provas`;
  const sug = prova.sugestao;
  const rascunho = prova.leitura === 'lida';
  const podeLerDeNovo = ocr_ligado && prova.tem_arquivo && prova.leitura !== 'conferida';

  return (
    <div data-screen-label="Prova aberta">
      <div data-contract="cabecalho">
        <PageHeader
          title={prova.titulo}
          subtitle={`${caso.cliente} · ${prova.tipo_rotulo}${prova.data ? ` · ${fmtDataBr(prova.data)}` : ''}`}
          actions={
            <Inline gap={2} align="center">
              <Badge variant={LEITURA[prova.leitura].variante}>{LEITURA[prova.leitura].rotulo}</Badge>
              {prova.tem_arquivo && (
                <Button variant="outline" size="sm" asChild>
                  <a href={`/juridico/escritorio/casos/${caso.id}/provas/${prova.id}/arquivo`}>
                    <Download className="size-4" aria-hidden /> Abrir original
                  </a>
                </Button>
              )}
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <Inline justify="between" align="center" wrap>
          <Button variant="ghost" size="sm" asChild>
            <Link href={voltar}>
              <ArrowLeft className="size-4" aria-hidden /> Voltar às provas
            </Link>
          </Button>
          <p className="text-xs text-muted-foreground">{aviso}</p>
        </Inline>

        {rascunho && (
          <div data-contract="rascunho" role="status" className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm">
            <strong>Lida pela IA · conferir.</strong> Os campos e trechos abaixo são rascunho até você conferir. Nada vai para o dossiê sem a sua revisão.
          </div>
        )}
        {prova.leitura === 'falhou' && (
          <div role="status" className="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm">
            {ERRO[sug?.erro ?? ''] ?? 'A leitura automática não terminou. Confira pelo original.'}
          </div>
        )}

        <Grid gap={4} className="lg:grid-cols-[minmax(0,1fr)_22rem]">
          <section data-contract="documento" aria-label="Texto do documento" className="rounded-lg border border-border bg-card p-4">
            {prova.texto ? (
              <TextoMarcado texto={prova.texto} trechos={rascunho || prova.leitura === 'conferida' ? (sug?.trechos ?? []) : []} />
            ) : (
              <EmptyState
                title={prova.leitura === 'pendente' && ocr_ligado ? 'Leitura na fila' : 'Sem texto lido'}
                description={
                  ocr_ligado
                    ? 'O texto aparece aqui quando a leitura automática terminar. Você pode conferir pelo original agora mesmo.'
                    : 'A leitura automática está desligada. Abra o original e marque como conferida depois de revisar.'
                }
              />
            )}
          </section>

          <Stack gap={4} asChild>
            <aside data-contract="conferencia" aria-label="Conferência">
              {sug && !sug.erro && (
                <div className="rounded-lg border border-border bg-card p-4">
                  <p className="text-sm font-semibold">{prova.leitura === 'conferida' ? 'O que a IA leu' : 'Lido pela IA · confira antes de usar'}</p>
                  <p className="text-xs text-muted-foreground">
                    {sug.trechos.length} {sug.trechos.length === 1 ? 'trecho marcado' : 'trechos marcados'}
                    {sug.paginas ? ` · ${sug.paginas} ${sug.paginas === 1 ? 'página' : 'páginas'}` : ''}
                  </p>
                  <Grid asChild cols={2} gap={2} className="mt-3 gap-x-3 text-sm"><dl>
                    <dt className="text-muted-foreground">Tipo</dt>
                    <dd>{sug.tipo_rotulo ?? '—'}</dd>
                    <dt className="text-muted-foreground">Data</dt>
                    <dd>{sug.data ? fmtDataBr(sug.data) : '—'}</dd>
                    <dt className="text-muted-foreground">Especialidade</dt>
                    <dd>{sug.especialidade ?? '—'}</dd>
                    <dt className="text-muted-foreground">CID</dt>
                    <dd className="font-mono">{sug.cid ?? '—'}</dd>
                  </dl></Grid>
                  {sug.trechos.length > 0 && (
                    <ol className="mt-3 space-y-2" aria-label="Trechos marcados">
                      {sug.trechos.map((t) => (
                        <li key={t.n} className="text-sm">
                          <span className="font-mono text-xs font-semibold">{t.n}</span> <span className="font-medium">{t.rotulo}</span>
                          <span className="block text-muted-foreground">“{t.citacao}”</span>
                        </li>
                      ))}
                    </ol>
                  )}
                </div>
              )}

              <div className="rounded-lg border border-border bg-card p-4">
                {prova.leitura === 'conferida' ? (
                  <p className="text-sm">
                    Conferida{prova.conferida_em ? ` em ${fmtDataBr(prova.conferida_em.slice(0, 10))}` : ''}. O texto já pode entrar no dossiê.
                  </p>
                ) : (
                  <Conferir caso={caso} prova={prova} tipos={tipos} />
                )}
              </div>

              <Inline gap={2} wrap>
                {podeLerDeNovo && (
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.post(`/juridico/escritorio/casos/${caso.id}/provas/${prova.id}/ler`, {}, { preserveScroll: true })}
                  >
                    <RefreshCw className="size-4" aria-hidden /> Ler de novo
                  </Button>
                )}
                <Button variant="ghost" size="sm" asChild>
                  <Link href={`/juridico/escritorio/casos/${caso.id}?aba=lacunas`}>Ver lacunas do caso</Link>
                </Button>
              </Inline>
              {prova.sha256 && <p className="break-all font-mono text-[11px] text-muted-foreground">sha256 {prova.sha256}</p>}
            </aside>
          </Stack>
        </Grid>
        <p className="text-xs text-muted-foreground">Sugestões automáticas são rascunho até a revisão do advogado.</p>
      </Stack>
    </div>
  );
}

JuridicoEscritorioProva.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
