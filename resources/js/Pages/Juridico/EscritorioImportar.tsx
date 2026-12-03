// @memcofre
//   tela: /juridico/escritorio/casos/{id}/importar
//   module: Juridico
//   stories: US-JURIDICO-015 (UC-ESIMP-00..07)
//   permissao: pacote juridico_escritorio + juridico.access · aceitar/recusar np.recebimento.decidir · convite np.convite.criar
//
// Importar pacote do paciente (AdvPerícia · ADR 0468/0459). Protótipo: prototipo-ui/cowork/Wagner/prototipos/advpericia/
// Importar.dc.html. O histórico entra no caso só pelo recebimento ACEITO do NucleoPaciente; recusar não grava nada.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { fmtDataBr } from '@/Lib/datetime-br';

interface ItemDoPacote {
  rotulo: string;
  sub: string;
  liberado: boolean;
}

interface Resumo {
  periodo: { de: string; ate: string; meses: number; rotulo: string } | null;
  registros: number;
  documentos: number;
  escalas: number;
  clinicos: number;
  itens: ItemDoPacote[];
}

interface Pacote {
  id: number;
  situacao: 'pendente' | 'aceito';
  de_outro_cliente: boolean;
  titular: string;
  recebido_em: string;
  resumo: Resumo;
}

interface Props {
  caso: { id: number; rotulo: string };
  nucleo_ativo: boolean;
  pode_convidar: boolean;
  pode_decidir: boolean;
  convite: { id: number; codigo: string; expira_em: string } | null;
  importado: { registros: number; documentos: number } | null;
  categorias: string[];
  pacotes?: Pacote[];
}

const plural = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

function Convite({ casoId, podeConvidar, convite }: { casoId: number; podeConvidar: boolean; convite: Props['convite'] }) {
  const [gerando, setGerando] = useState(false);
  const gerar = () => router.post(`/juridico/escritorio/casos/${casoId}/importar/convite`, {}, { preserveScroll: true, onStart: () => setGerando(true), onFinish: () => setGerando(false) });

  return (
    <Stack gap={2} data-contract="convite">
      {convite ? (
        <div className="rounded-lg border bg-muted/40 px-3 py-2 text-sm">
          <span className="block text-xs text-muted-foreground">Código do convite (aparece só agora)</span>
          <span className="font-mono text-lg font-semibold tracking-widest">{convite.codigo}</span>
          <span className="block text-xs text-muted-foreground">Vale até {fmtDataBr(convite.expira_em.slice(0, 10))} e abre uma única vez.</span>
        </div>
      ) : (
        <p className="text-sm text-muted-foreground">O cliente informa o código do convite no app e escolhe o que enviar.</p>
      )}
      {podeConvidar && (
        <Button variant="outline" size="sm" className="self-start" onClick={gerar} disabled={gerando}>
          Gerar convite para o cliente
        </Button>
      )}
    </Stack>
  );
}

function Pacotes({ props, pacotes }: { props: Props; pacotes: Pacote[] }) {
  const erros = (usePage().props.errors ?? {}) as Record<string, string | undefined>;
  const [selecionado, setSelecionado] = useState<number | null>(pacotes[0]?.id ?? null);
  const [enviando, setEnviando] = useState(false);
  const atual = pacotes.find((p) => p.id === selecionado) ?? null;
  const base = `/juridico/escritorio/casos/${props.caso.id}`;
  const acao = (url: string) =>
    router.post(url, { recebimento_id: atual?.id }, { preserveScroll: true, onStart: () => setEnviando(true), onFinish: () => setEnviando(false) });

  if (pacotes.length === 0) {
    return (
      <EmptyState
        title="Nenhum pacote recebido por convite deste caso"
        description="Gere o convite e passe o código ao cliente. Pacotes de convites gerados fora do caso ficam na caixa do NucleoPaciente."
      />
    );
  }

  return (
    <Stack gap={4}>
      <div>
        <Label htmlFor="jr-pacote">Pacote recebido</Label>
        <Select value={selecionado ? String(selecionado) : undefined} onValueChange={(v) => setSelecionado(Number(v))}>
          <SelectTrigger id="jr-pacote" aria-label="Pacote recebido">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {pacotes.map((p) => (
              <SafeSelectItem key={p.id} value={String(p.id)}>
                {(p.titular || 'Pacote') + ' · recebido em ' + fmtDataBr(p.recebido_em.slice(0, 10)) + (p.situacao === 'aceito' ? ' · já aceito' : '')}
              </SafeSelectItem>
            ))}
          </SelectContent>
        </Select>
        {erros.pacote && <p className="mt-1 text-xs text-destructive">{erros.pacote}</p>}
      </div>

      {atual && (
        <>
          <KpiGrid cols={3}>
            <KpiCard
              label="Período coberto"
              value={atual.resumo.periodo ? plural(atual.resumo.periodo.meses, 'mês', 'meses') : '—'}
              description={atual.resumo.periodo?.rotulo ?? 'Sem data nos registros'}
            />
            <KpiCard label="Registros funcionais" value={atual.resumo.registros} description="dor, sono, fadiga, faltas" />
            <KpiCard label="Documentos" value={atual.resumo.documentos} description="laudos e exames" />
          </KpiGrid>

          <Card data-contract="conteudo">
            <CardHeader>
              <CardTitle>2. Conteúdo que o paciente liberou</CardTitle>
              <CardDescription>Só entra o que o paciente marcou no app</CardDescription>
            </CardHeader>
            <CardContent className="px-0">
              {atual.resumo.itens.map((i) => (
                <Inline key={i.rotulo} justify="between" gap={3} className="border-b px-6 py-3 text-sm last:border-b-0">
                  <Stack asChild gap={0} className="gap-0.5"><span>
                    <span>{i.rotulo}</span>
                    <span className="text-xs text-muted-foreground">{i.sub}</span>
                  </span></Stack>
                  <Badge variant={i.liberado ? 'success' : 'secondary'}>{i.liberado ? 'Liberado' : 'Não liberado'}</Badge>
                </Inline>
              ))}
            </CardContent>
          </Card>

          {atual.de_outro_cliente ? (
            <Alert variant="destructive">
              <AlertTitle>Pacote de outro cliente</AlertTitle>
              <AlertDescription>Este pacote foi aceito no NucleoPaciente para outro cliente e não entra neste caso.</AlertDescription>
            </Alert>
          ) : props.pode_decidir ? (
            <Inline gap={2} className="gap-2.5" data-contract="acoes">
              <Button onClick={() => acao(`${base}/importar`)} disabled={enviando}>
                Importar para o caso
              </Button>
              {atual.situacao === 'pendente' && (
                <Button variant="outline" onClick={() => acao(`${base}/importar/recusar`)} disabled={enviando}>
                  Recusar
                </Button>
              )}
              <Button variant="ghost" asChild>
                <Link href={base}>Cancelar</Link>
              </Button>
            </Inline>
          ) : (
            <p className="text-sm text-muted-foreground">Aceitar ou recusar pacotes pede a permissão do NucleoPaciente para decidir recebimentos.</p>
          )}
        </>
      )}
    </Stack>
  );
}

export default function JuridicoEscritorioImportar(props: Props) {
  const { caso, nucleo_ativo, importado } = props;
  const base = `/juridico/escritorio/casos/${caso.id}`;

  return (
    <div data-screen-label="Importar pacote do paciente">
      <div data-contract="cabecalho">
        <PageHeader title="Importar pacote do paciente" subtitle="O paciente gera o envio na VivaFibro e manda ao advogado que escolheu" />
      </div>
      <Grid cols={1} gap={4} className="items-start p-4 lg:grid-cols-3">
        <Stack gap={4} className="lg:col-span-2">
          <Card data-contract="link">
            <CardHeader>
              <CardTitle>1. Pacote recebido do paciente</CardTitle>
            </CardHeader>
            <CardContent>
              <Stack gap={4}>
                <div>
                  <Label htmlFor="jr-caso">Importar para o caso</Label>
                  <Select value={String(caso.id)} disabled>
                    <SelectTrigger id="jr-caso" aria-label="Importar para o caso">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SafeSelectItem value={String(caso.id)}>{caso.rotulo}</SafeSelectItem>
                    </SelectContent>
                  </Select>
                </div>
                {nucleo_ativo && <Convite casoId={caso.id} podeConvidar={props.pode_convidar} convite={props.convite} />}
              </Stack>
            </CardContent>
          </Card>

          {importado ? (
            <Stack gap={3} data-contract="importado">
              <Alert>
                <AlertTitle>Pacote importado</AlertTitle>
                <AlertDescription>
                  {plural(importado.registros, 'registro', 'registros')} e {plural(importado.documentos, 'documento', 'documentos')} entraram no caso. O acesso
                  ficou no log de auditoria.
                </AlertDescription>
              </Alert>
              <Button asChild className="self-start">
                <Link href={`${base}?aba=provas`}>Abrir o dossiê do caso</Link>
              </Button>
            </Stack>
          ) : !nucleo_ativo ? (
            <EmptyState title="NucleoPaciente não contratado" description="O histórico do cliente chega pelo NucleoPaciente. Sem ele, envie os documentos na aba Provas do caso." />
          ) : (
            <Deferred data="pacotes" fallback={<p className="text-sm text-muted-foreground">Carregando os pacotes recebidos…</p>}>
              <Pacotes props={props} pacotes={props.pacotes ?? []} />
            </Deferred>
          )}
        </Stack>

        <Stack gap={4}>
          <Card data-contract="consentimento">
            <CardHeader>
              <CardTitle>Consentimento</CardTitle>
            </CardHeader>
            <CardContent className="text-sm leading-relaxed"><Stack gap={2} className="gap-2.5">
              <div className="text-muted-foreground">
                Depois de importado, o escritório é o controlador destes dados. Se o paciente revogar, novos envios param, e o que já entrou segue sob a
                responsabilidade do escritório.
              </div>
            </Stack></CardContent>
          </Card>
          <Card data-contract="depois">
            <CardHeader>
              <CardTitle>Depois da importação</CardTitle>
            </CardHeader>
            <CardContent className="text-sm leading-normal"><Stack gap={2} className="gap-2.5">
              <div>1. O convite é de uso único e não abre de novo.</div>
              <div>2. Os registros entram no caso como provas e na linha do tempo, para ligar aos quesitos do CNJ.</div>
              <div>3. O acesso fica no log de auditoria do escritório.</div>
              <div>4. O paciente vê no app que o envio foi recebido.</div>
            </Stack></CardContent>
          </Card>
        </Stack>
      </Grid>
    </div>
  );
}

JuridicoEscritorioImportar.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
