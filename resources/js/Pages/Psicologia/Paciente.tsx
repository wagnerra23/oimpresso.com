// @memcofre
//   tela: /psicologia/planos/{id}
//   module: Psicologia
//   stories: US-PSI-001, US-PSI-002, US-PSI-003, US-PSI-004, US-PSI-005 (UC-PSIP-01..08)
//   permissao: psicologia.access + perfil CRP + psicólogo da equipe do plano (ou autorizado pelo autor) · escrever exige estar na equipe
//
// Prontuário psicológico do paciente (PT-03 · ADR 0461 D4). Dois níveis que nunca se misturam:
// o REGISTRO PRIVADO (Res. CFP 001/2009), que o servidor já entrega filtrado ao autor e a quem ele
// autorizou, e a EVOLUÇÃO PARA A EQUIPE, que o psicólogo escreve e publica de propósito. Nada aqui
// copia, resume ou sugere texto do registro para a evolução.
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Download, Lock, Plus, Send, Users } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { DossieCartao, DossieFaixa, DossieQuemVe, DossieTrilha, type EtapaDossie } from '@/Components/shared/Dossie';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import {
  ACOES_PRONTUARIO,
  dataBR,
  quandoBR,
  type AutorizacaoVigente,
  type CasoDetalhe,
  type EventoLog,
  type EvolucaoPublicada,
  type Opcao,
  type RegistroPrivado,
} from './_components/tipos';
import { EscalasPaciente, type EscalaAplicada, type EscalaDef } from './_components/Escalas';
import { DocumentosPaciente, type DocumentoEmitido } from './_components/Documentos';
import { hojeLocal } from '@/Lib/datetime-br';

interface Props {
  caso: CasoDetalhe;
  eu: { id: number; nome: string; inscricao: string };
  tipos: Record<string, string>;
  evolucao_max: number;
  registros: RegistroPrivado[];
  evolucoes: EvolucaoPublicada[];
  autorizacoes: AutorizacaoVigente[];
  psicologos: Opcao[];
  escalas_disponiveis: Record<string, EscalaDef>;
  escalas: EscalaAplicada[];
  tipos_documento: Record<string, string>;
  documentos: DocumentoEmitido[];
  permissoes: { escrever: boolean };
  historico: EventoLog[];
}

// Cartão do canvas premium do Fisio (EvolucaoPaciente): rótulo 12px/600 caixa-alta, borda e raio do DS.
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function Cabecalho({ id, titulo, children }: { id: string; titulo: string; children?: ReactNode }) {
  return (
    <Inline gap={2} align="center" justify="between">
      <h2 id={id} className={ROTULO}>{titulo}</h2>
      {children}
    </Inline>
  );
}

function NovoRegistro({ caso, tipos, meus, onClose }: { caso: CasoDetalhe; tipos: Props['tipos']; meus: RegistroPrivado[]; onClose: () => void }) {
  const form = useForm({ tipo: 'evolucao', atendido_em: hojeLocal(), conteudo: '', retifica_id: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, retifica_id: d.retifica_id === '' ? null : Number(d.retifica_id) }));
    form.post(`/psicologia/planos/${caso.plano_id}/registros`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Stack gap={3} className="rounded-md border border-border bg-muted p-3" asChild>
      <form onSubmit={enviar} aria-label="Novo registro privado">
        <Grid gap={3} className="sm:grid-cols-2">
          <Stack gap={1}>
            <Label htmlFor="psi-tipo">Tipo (Res. CFP 001/2009)</Label>
            <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
              <SelectTrigger id="psi-tipo"><SelectValue /></SelectTrigger>
              <SelectContent>
                {Object.entries(tipos).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}
              </SelectContent>
            </Select>
            <Erro msg={form.errors.tipo} />
          </Stack>
          <Stack gap={1}>
            <Label htmlFor="psi-data">Data do atendimento</Label>
            <Input id="psi-data" type="date" value={form.data.atendido_em} onChange={(e) => form.setData('atendido_em', e.target.value)} />
            <Erro msg={form.errors.atendido_em} />
          </Stack>
        </Grid>
        <Stack gap={1}>
          <Label htmlFor="psi-conteudo">Registro</Label>
          <Textarea id="psi-conteudo" rows={6} value={form.data.conteudo} onChange={(e) => form.setData('conteudo', e.target.value)} />
          <Erro msg={form.errors.conteudo} />
        </Stack>
        {meus.length > 0 && (
          <Stack gap={1}>
            <Label htmlFor="psi-retifica">Corrige um registro anterior? (o original fica)</Label>
            <Select value={form.data.retifica_id} onValueChange={(v) => form.setData('retifica_id', v === 'nenhum' ? '' : v)}>
              <SelectTrigger id="psi-retifica"><SelectValue placeholder="Não, é um registro novo" /></SelectTrigger>
              <SelectContent>
                <SelectItem value="nenhum">Não, é um registro novo</SelectItem>
                {meus.map((r) => <SelectItem key={r.id} value={String(r.id)}>nº {r.id} · {dataBR(r.atendido_em)} · {tipos[r.tipo] ?? r.tipo}</SelectItem>)}
              </SelectContent>
            </Select>
            <Erro msg={form.errors.retifica_id} />
          </Stack>
        )}
        <Inline gap={2} justify="end">
          <Button type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
          <Button type="submit" disabled={form.processing}><Lock className="size-4" aria-hidden="true" /> Gravar registro privado</Button>
        </Inline>
      </form>
    </Stack>
  );
}

function NovaEvolucao({ caso, max }: { caso: CasoDetalhe; max: number }) {
  const form = useForm({ texto: '', publicar: false });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/psicologia/planos/${caso.plano_id}/evolucoes`, { ...OPCOES, onSuccess: () => form.reset() });
  };

  return (
    <Stack gap={3} asChild>
      <form onSubmit={enviar} aria-label="Publicar evolução para a equipe">
        <Stack gap={1}>
          <Label htmlFor="psi-evolucao">Evolução para a equipe</Label>
          <Textarea id="psi-evolucao" rows={3} maxLength={max} placeholder="O que a equipe precisa saber para cuidar — sem o conteúdo da sessão." value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} />
          <span className="font-mono text-xs tabular-nums text-muted-foreground">{form.data.texto.length}/{max}</span>
          <Erro msg={form.errors.texto} />
        </Stack>
        <Inline gap={2} align="center" asChild>
          <label htmlFor="psi-publicar" className="text-sm">
            <Checkbox id="psi-publicar" checked={form.data.publicar} onCheckedChange={(v) => form.setData('publicar', v === true)} />
            Este texto pode ser lido por toda a equipe do plano.
          </label>
        </Inline>
        <Erro msg={form.errors.publicar} />
        <Inline justify="end">
          <Button type="submit" disabled={form.processing || !form.data.publicar}><Send className="size-4" aria-hidden="true" /> Publicar</Button>
        </Inline>
      </form>
    </Stack>
  );
}

function Autorizar({ caso, psicologos }: { caso: CasoDetalhe; psicologos: Opcao[] }) {
  const form = useForm({ psicologo_id: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/psicologia/planos/${caso.plano_id}/autorizacoes`, { ...OPCOES, onSuccess: () => form.reset() });
  };
  if (psicologos.length === 0) {
    return <p className="text-xs text-muted-foreground">Nenhum outro psicólogo com perfil CRP nesta empresa.</p>;
  }

  return (
    <Stack gap={2} asChild>
      <form onSubmit={enviar} aria-label="Autorizar psicólogo">
        <Select value={form.data.psicologo_id} onValueChange={(v) => form.setData('psicologo_id', v)}>
          <SelectTrigger aria-label="Psicólogo a autorizar"><SelectValue placeholder="Escolha o psicólogo" /></SelectTrigger>
          <SelectContent>
            {psicologos.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.nome}</SelectItem>)}
          </SelectContent>
        </Select>
        <Erro msg={form.errors.psicologo_id} />
        <Button type="submit" size="sm" variant="outline" disabled={form.processing || form.data.psicologo_id === ''}>Autorizar leitura</Button>
      </form>
    </Stack>
  );
}
export default function PsicologiaPaciente({ caso, eu, tipos, evolucao_max, registros, evolucoes, autorizacoes, psicologos, escalas_disponiveis, escalas, tipos_documento, documentos, permissoes, historico }: Props) {
  const [novo, setNovo] = useState(false);
  const meus = registros.filter((r) => r.meu);
  // Etapas do acompanhamento (perfil `psicologia` do protótipo saude/Dossie.dc.html), pelos tipos de
  // registro da Res. CFP 001/2009 e pelo resumo publicado para a equipe.
  const tem = (tipo: string) => registros.some((r) => r.tipo === tipo);
  const passos = [
    { titulo: 'Demanda', feito: tem('demanda') },
    { titulo: 'Acompanhamento', feito: tem('evolucao') },
    { titulo: 'Resumo para a equipe', feito: evolucoes.length > 0 },
    { titulo: 'Encerramento ou encaminhamento', feito: tem('encerramento') || tem('encaminhamento') },
  ];
  const proxima = passos.findIndex((p) => !p.feito);
  const etapas = passos.map((p, i): EtapaDossie => ({ titulo: p.titulo, estado: p.feito ? 'feito' : i === proxima ? 'agora' : 'depois' }));

  return (
    <div data-screen-label="Prontuário psicológico">
      <PageHeader
        title={caso.paciente}
        subtitle={`${caso.titulo} · ${eu.nome} · ${eu.inscricao}`}
        actions={
          <Inline gap={2} align="center">
            <DossieQuemVe texto="Sigiloso · só o autor e psicólogos autorizados" />
            <Button variant="outline" asChild><Link href="/psicologia"><ArrowLeft className="size-4" aria-hidden="true" /> Pacientes</Link></Button>
            <Button variant="outline" asChild>
              <a href={`/psicologia/planos/${caso.plano_id}/exportar`}><Download className="size-4" aria-hidden="true" /> Exportar para o paciente</a>
            </Button>
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_320px]">
        <Stack gap={4} data-contract="detalhe">
          <KpiGrid cols={4}>
            <KpiCard label="Registros que você lê" value={registros.length} icon="lock" />
            <KpiCard label="Seus registros" value={meus.length} icon="file-text" />
            <KpiCard label="Evoluções publicadas" value={evolucoes.length} icon="users" />
            <KpiCard label="Psicólogos autorizados" value={autorizacoes.length} icon="key-round" />
          </KpiGrid>

          <DossieFaixa titulo="Sigilo:">
            só você e quem você autorizar leem os registros. A equipe vê apenas que existe acompanhamento e o resumo que você publicar — nunca o conteúdo das sessões.
          </DossieFaixa>

          <DossieTrilha
            titulo="Acompanhamento psicológico"
            meta={proxima === -1 ? 'todas as etapas feitas' : `etapa ${proxima + 1} de ${etapas.length} · próximo passo: ${etapas[proxima]?.titulo.toLowerCase() ?? ''}`}
            etapas={etapas}
          />

          <Stack gap={3} className={CARTAO} data-contract="psi-registro-privado" aria-labelledby="psi-privado-titulo" asChild>
            <section>
              <Cabecalho id="psi-privado-titulo" titulo="Registro privado">
                {permissoes.escrever && !novo && <Button size="sm" variant="outline" onClick={() => setNovo(true)}><Plus className="size-4" aria-hidden="true" /> Novo registro</Button>}
              </Cabecalho>
              <Inline gap={2} align="center" className="text-xs text-muted-foreground">
                <Lock className="size-4" aria-hidden="true" /> Só você e os psicólogos que você autorizar leem. Nem a equipe nem o administrador. Sem exclusão; guarda de 5 anos.
              </Inline>
              {novo && <NovoRegistro caso={caso} tipos={tipos} meus={meus} onClose={() => setNovo(false)} />}
              {registros.length === 0 ? (
                <EmptyState icon="lock" title="Nenhum registro" description="Os registros que você gravar aparecem aqui, só para você." />
              ) : (
                <Stack gap={0} divider asChild>
                  <ol>
                    {registros.map((r) => (
                      <Stack key={r.id} gap={1} className="py-3" asChild>
                        <li>
                          <Inline gap={2} align="center" wrap className="text-xs text-muted-foreground">
                            <span className="font-mono tabular-nums">{dataBR(r.atendido_em)}</span>
                            <Badge variant="neutral">{tipos[r.tipo] ?? r.tipo}</Badge>
                            <span>nº {r.id}</span>
                            {r.retifica_id && <Badge variant="warning">retifica o nº {r.retifica_id}</Badge>}
                            {r.retificado && <Badge variant="neutral">retificado</Badge>}
                            {!r.meu && <span>{r.autor} · {r.inscricao}</span>}
                          </Inline>
                          <p className="whitespace-pre-wrap text-sm">{r.conteudo}</p>
                          <span className="font-mono text-xs tabular-nums text-muted-foreground">guardar até {dataBR(r.guardar_ate)}</span>
                        </li>
                      </Stack>
                    ))}
                  </ol>
                </Stack>
              )}
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="psi-escalas" aria-labelledby="psi-escalas-titulo" asChild>
            <section>
              <Cabecalho id="psi-escalas-titulo" titulo="Escalas" />
              <EscalasPaciente planoId={caso.plano_id} defs={escalas_disponiveis} aplicadas={escalas} escrever={permissoes.escrever} />
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="psi-documentos" aria-labelledby="psi-documentos-titulo" asChild>
            <section>
              <Cabecalho id="psi-documentos-titulo" titulo="Documentos (Res. CFP 06/2019)" />
              <DocumentosPaciente planoId={caso.plano_id} tipos={tipos_documento} documentos={documentos} escrever={permissoes.escrever} />
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="psi-evolucao-equipe" aria-labelledby="psi-evolucao-titulo" asChild>
            <section>
              <Cabecalho id="psi-evolucao-titulo" titulo="Evolução para a equipe" />
              <Inline gap={2} align="center" className="text-xs text-muted-foreground">
                <Users className="size-4" aria-hidden="true" /> A equipe da Linha de cuidado vê só o que você publicar aqui.
              </Inline>
              {permissoes.escrever && <NovaEvolucao caso={caso} max={evolucao_max} />}
              {evolucoes.length === 0 ? (
                <EmptyState icon="users" title="Nada publicado" description="Nenhuma evolução foi publicada para a equipe deste plano." />
              ) : (
                <Stack gap={0} divider asChild>
                  <ol>
                    {evolucoes.map((e) => (
                      <Stack key={e.id} gap={1} className="py-2" asChild>
                        <li>
                          <p className="text-sm">{e.texto}</p>
                          <span className="text-xs text-muted-foreground">
                            {e.autor} · {e.inscricao} · <span className="font-mono tabular-nums">{quandoBR(e.publicada_em)}</span>
                          </span>
                        </li>
                      </Stack>
                    ))}
                  </ol>
                </Stack>
              )}
            </section>
          </Stack>
        </Stack>

        <Stack gap={4} data-contract="acoes-fsm">
          <DossieCartao
            id="psi-regras"
            titulo="O que este dossiê guarda"
            meta="regras"
            linhas={[
              { titulo: 'Demanda, evolução e encerramento', sub: 'Registro documental do psicólogo', selo: 'CFP 001/2009', variante: 'neutral' },
              { titulo: 'Correção', sub: 'Cria um registro novo; o original fica', selo: 'versão', variante: 'neutral' },
              { titulo: 'Guarda', sub: 'Mínimo de 5 anos a partir do atendimento', selo: '5 anos', variante: 'neutral' },
            ]}
          />
          <Stack gap={3} className={CARTAO} aria-labelledby="psi-autorizacoes-titulo" asChild>
            <aside>
              <h2 id="psi-autorizacoes-titulo" className={ROTULO}>Quem lê os seus registros</h2>
              {autorizacoes.length === 0 ? (
                <p className="text-sm text-muted-foreground">Só você.</p>
              ) : (
                <Stack gap={2} asChild>
                  <ul>
                    {autorizacoes.map((a) => (
                      <Inline key={a.id} gap={2} align="center" justify="between" asChild>
                        <li>
                          <span className="text-sm">{a.psicologo} <span className="text-xs text-muted-foreground">· {a.inscricao}</span></span>
                          <Button size="sm" variant="ghost" onClick={() => router.post(`/psicologia/autorizacoes/${a.id}/revogar`, {}, OPCOES)}>Revogar</Button>
                        </li>
                      </Inline>
                    ))}
                  </ul>
                </Stack>
              )}
              <Autorizar caso={caso} psicologos={psicologos} />
            </aside>
          </Stack>

          <Stack gap={3} className={CARTAO} aria-labelledby="psi-historico-titulo" asChild>
            <aside>
              <h2 id="psi-historico-titulo" className={ROTULO}>Histórico de acesso</h2>
              <p className="text-xs text-muted-foreground">Todo acesso a este prontuário fica registrado, inclusive tentativa negada.</p>
              <Stack gap={2} asChild>
                <ol>
                  {historico.map((h) => (
                    <Stack key={h.id} gap={0} className="text-sm" asChild>
                      <li>
                        <span>{h.quem} {ACOES_PRONTUARIO[h.acao] ?? h.acao}</span>
                        <span className="font-mono text-xs tabular-nums text-muted-foreground">{quandoBR(h.quando)}</span>
                      </li>
                    </Stack>
                  ))}
                </ol>
              </Stack>
            </aside>
          </Stack>
        </Stack>
      </Grid>
    </div>
  );
}

PsicologiaPaciente.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;