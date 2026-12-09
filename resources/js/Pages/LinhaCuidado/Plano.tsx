// @memcofre
//   tela: /linha-cuidado/planos/{id}
//   module: LinhaCuidado
//   stories: US-LC-002, US-LC-003, US-LC-004, US-LC-005, US-LC-006, US-LC-007, US-LC-009 (UC-LCP-01..14)
//   permissao: linhacuidado.access + estar na equipe (ou linhacuidado.carteira) · equipe e plano: linhacuidado.editar ou coordenador
//
// Plano de cuidado compartilhado (PT-03 · FHIR CarePlan/CareTeam/Goal · ADR 0461 D3/D4). Mostra a
// equipe por papel de conselho, as metas com responsável e prazo e o histórico de acesso ao caso.
// Não há conteúdo de prontuário aqui: cada profissão guarda o seu registro no módulo dela (D4).
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Crown, Plus, UserMinus } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { DossieCartao, DossieFaixa, DossieTrilha, type EtapaDossie, type LinhaDossie } from '@/Components/shared/Dossie';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import {
  ACOES_LOG,
  SITUACOES_META,
  SITUACOES_PLANO,
  VARIANTE_META,
  VARIANTE_PLANO,
  dataBR,
  quandoBR,
  type EventoLog,
  type MembroEquipe,
  type MetaPlano,
  type Opcao,
  type Papel,
  type PlanoDetalhe,
} from './_components/tipos';
import Instrumentos, { type InstrumentosPlano } from './_components/Instrumentos';
import Compartilhar, { type CompartilharPlano } from './_components/Compartilhar';
import GraficoEvolucao from './_components/GraficoEvolucao';
import Mural, { type MuralPlano } from './_components/Mural';
import Trilha, { type TrilhaPlano } from './_components/Trilha';

interface Props {
  plano: PlanoDetalhe;
  equipe: MembroEquipe[];
  metas: MetaPlano[];
  papeis: Papel[];
  usuarios: Opcao[];
  permissoes: { gerir_equipe: boolean; editar_plano: boolean; criar_meta: boolean; meu_membro_id: number | null };
  historico: EventoLog[];
  instrumentos: InstrumentosPlano;
  compartilhar: CompartilharPlano;
  mural: MuralPlano;
  trilha: TrilhaPlano;
}

// Cartão do canvas premium do Fisio (EvolucaoPaciente): rótulo 12px/600 caixa-alta, borda e raio do DS.
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      <Erro msg={erro} />
    </Stack>
  );
}

function Gaveta({ titulo, descricao, onClose, children }: { titulo: string; descricao: string; onClose: () => void; children: ReactNode }) {
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>{descricao}</SheetDescription>
        </SheetHeader>
        {children}
      </SheetContent>
    </Sheet>
  );
}

function IncluirMembro({ plano, papeis, usuarios, onClose }: { plano: PlanoDetalhe; papeis: Papel[]; usuarios: Opcao[]; onClose: () => void }) {
  const form = useForm({ papel: '', user_id: '', registro: '', uf: '', nome: '' });
  const escolhido = papeis.find((p) => p.papel === form.data.papel);
  const cuidador = form.data.papel === 'cuidador';
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/linha-cuidado/planos/${plano.id}/equipe`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta titulo="Incluir na equipe" descricao="O conselho sai do papel. Cada profissional registra o prontuário no módulo da profissão dele." onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="lc-papel" rotulo="Papel" erro={form.errors.papel}>
            <Select value={form.data.papel} onValueChange={(v) => form.setData('papel', v)}>
              <SelectTrigger id="lc-papel"><SelectValue placeholder="Escolha o papel" /></SelectTrigger>
              <SelectContent>
                {papeis.filter((p) => p.papel !== 'paciente').map((p) => (
                  <SelectItem key={p.papel} value={p.papel}>{p.conselho ? `${p.rotulo} · ${p.conselho}` : p.rotulo}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Campo>
          {cuidador ? (
            <Campo id="lc-nome" rotulo="Nome do cuidador" erro={form.errors.nome}>
              <Input id="lc-nome" value={form.data.nome} onChange={(e) => form.setData('nome', e.target.value)} />
            </Campo>
          ) : (
            <>
              <Campo id="lc-user" rotulo="Profissional (usuário do sistema)" erro={form.errors.user_id}>
                <Select value={form.data.user_id} onValueChange={(v) => form.setData('user_id', v)}>
                  <SelectTrigger id="lc-user"><SelectValue placeholder="Escolha o usuário" /></SelectTrigger>
                  <SelectContent>
                    {usuarios.map((u) => <SelectItem key={u.id} value={String(u.id)}>{u.nome}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Campo>
              <Grid gap={3} className="grid-cols-[1fr_96px]">
                <Campo id="lc-registro" rotulo={`Registro no ${escolhido?.conselho ?? 'conselho'}`} erro={form.errors.registro}>
                  <Input id="lc-registro" value={form.data.registro} onChange={(e) => form.setData('registro', e.target.value)} />
                </Campo>
                <Campo id="lc-uf" rotulo="UF" erro={form.errors.uf}>
                  <Input id="lc-uf" maxLength={2} value={form.data.uf} onChange={(e) => form.setData('uf', e.target.value.toUpperCase())} />
                </Campo>
              </Grid>
            </>
          )}
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.papel === ''}>Incluir</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function NovaMeta({ plano, responsaveis, fixo, onClose }: { plano: PlanoDetalhe; responsaveis: MembroEquipe[]; fixo: number | null; onClose: () => void }) {
  const form = useForm({ descricao: '', prazo: '', responsavel_id: fixo ? String(fixo) : '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/linha-cuidado/planos/${plano.id}/metas`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta titulo="Nova meta" descricao="Toda meta tem um profissional responsável e um prazo. A equipe inteira vê." onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="lc-meta-desc" rotulo="Meta" erro={form.errors.descricao}>
            <Input id="lc-meta-desc" placeholder="Ex.: caminhar 20 minutos, 3 vezes por semana" value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
          </Campo>
          <Campo id="lc-meta-resp" rotulo="Responsável" erro={form.errors.responsavel_id}>
            <Select value={form.data.responsavel_id} onValueChange={(v) => form.setData('responsavel_id', v)} disabled={fixo !== null}>
              <SelectTrigger id="lc-meta-resp"><SelectValue placeholder="Escolha o profissional" /></SelectTrigger>
              <SelectContent>
                {responsaveis.map((m) => <SelectItem key={m.id} value={String(m.id)}>{`${m.nome} · ${m.papel_rotulo}`}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="lc-meta-prazo" rotulo="Prazo" erro={form.errors.prazo}>
            <Input id="lc-meta-prazo" type="date" value={form.data.prazo} onChange={(e) => form.setData('prazo', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing}>Incluir meta</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function SituacaoPlano({ plano }: { plano: PlanoDetalhe }) {
  const mudar = (situacao: string) => router.put(`/linha-cuidado/planos/${plano.id}`, { titulo: plano.titulo, situacao, fim: plano.fim ?? '' }, OPCOES);

  return (
    <Select value={plano.situacao} onValueChange={mudar}>
      <SelectTrigger aria-label="Situação do plano" className="w-44"><SelectValue /></SelectTrigger>
      <SelectContent>
        {Object.entries(SITUACOES_PLANO).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}
      </SelectContent>
    </Select>
  );
}

/**
 * Etapas do plano derivadas só do que o plano já registra (equipe, metas e situação) — nada inferido de
 * prontuário. Protótipo: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html (perfil paciente).
 */
function etapasDoPlano(situacao: string, profissionais: number, metas: number, abertas: number): EtapaDossie[] {
  const concluido = situacao === 'concluido';
  const passos = [
    { titulo: 'Acolhimento', feito: true },
    { titulo: 'Equipe montada', feito: profissionais > 0 },
    { titulo: 'Metas combinadas', feito: metas > 0 },
    { titulo: 'Tratamento da equipe', feito: concluido || (metas > 0 && abertas === 0) },
    { titulo: 'Reavaliação', feito: concluido },
  ];
  const primeiraAberta = passos.findIndex((p) => !p.feito);
  return passos.map((p, i): EtapaDossie => ({ titulo: p.titulo, estado: p.feito ? 'feito' : i === primeiraAberta ? 'agora' : 'depois' }));
}

function Cabecalho({ titulo, id, children }: { titulo: string; id: string; children?: ReactNode }) {
  return (
    <Inline gap={2} align="center" justify="between">
      <h2 id={id} className={ROTULO}>{titulo}</h2>
      {children}
    </Inline>
  );
}

export default function Plano({ plano, equipe, metas, papeis, usuarios, permissoes, historico, instrumentos, compartilhar, mural, trilha }: Props) {
  const [aberto, setAberto] = useState<'membro' | 'meta' | null>(null);
  const ativos = equipe.filter((m) => m.saiu_em === null);
  const profissionais = ativos.filter((m) => m.tipo === 'profissional');
  const coordenador = profissionais.find((m) => m.coordenador) ?? null;
  const abertas = metas.filter((m) => m.situacao === 'proposta' || m.situacao === 'em_andamento');
  const membro = (id: number) => equipe.find((m) => m.id === id);
  const papeisNaMeta = new Set(metas.map((m) => membro(m.responsavel_id)?.papel).filter(Boolean));
  const soAsMinhas = !permissoes.gerir_equipe;
  const etapas = etapasDoPlano(plano.situacao, profissionais.length, metas.length, abertas.length);
  const agora = etapas.findIndex((e) => e.estado === 'agora');
  const porProfissao = new Map<string, MembroEquipe[]>();
  profissionais.forEach((m) => porProfissao.set(m.papel_rotulo, [...(porProfissao.get(m.papel_rotulo) ?? []), m]));
  const cadaProfissao: LinhaDossie[] = [...porProfissao.entries()].map(([rotulo, membros]): LinhaDossie => {
    const ids = new Set(membros.map((m) => m.id));
    const n = abertas.filter((m) => ids.has(m.responsavel_id)).length;
    return {
      titulo: rotulo,
      sub: membros.map((m) => (m.conselho ? `${m.nome} · ${m.conselho} ${m.registro ?? ''}`.trim() : m.nome)).join(' · '),
      selo: n === 0 ? 'sem meta aberta' : n === 1 ? '1 meta aberta' : `${n} metas abertas`,
      variante: n === 0 ? 'warning' : 'info',
    };
  });

  return (
    <div data-screen-label="Plano de cuidado">
      <PageHeader
        title={plano.paciente}
        subtitle={`${plano.titulo} · ${plano.linha} · basal em ${dataBR(plano.inicio)}`}
        actions={
          <Inline gap={2} align="center">
            <Button variant="outline" asChild><Link href="/linha-cuidado"><ArrowLeft className="size-4" aria-hidden="true" /> Planos</Link></Button>
            {permissoes.editar_plano ? <SituacaoPlano plano={plano} /> : <Badge variant={VARIANTE_PLANO[plano.situacao] ?? 'neutral'}>{SITUACOES_PLANO[plano.situacao] ?? plano.situacao}</Badge>}
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_320px]">
        <Stack gap={4} data-contract="detalhe">
          <DossieFaixa titulo="O que é este dossiê:">
            tudo o que a equipe combinou para o paciente num lugar só. O registro de cada profissão fica no módulo dela; aqui ficam a equipe, as metas e quem abriu o caso.
          </DossieFaixa>

          <KpiGrid cols={4}>
            <KpiCard label="Profissionais" value={profissionais.length} icon="users" />
            <KpiCard label="Profissões com meta" value={papeisNaMeta.size} icon="target" description="o MVP pede metas de 3 profissionais" />
            <KpiCard label="Metas abertas" value={abertas.length} icon="list-checks" />
            <KpiCard label="Coordenador" value={coordenador?.nome ?? '—'} icon="crown" />
          </KpiGrid>

          <DossieTrilha
            titulo="Etapas do plano"
            meta={agora === -1 ? 'todas as etapas feitas' : `etapa ${agora + 1} de ${etapas.length} · próximo passo: ${etapas[agora]?.titulo.toLowerCase() ?? ''}`}
            etapas={etapas}
          />

          <DossieCartao
            id="lc-cada-profissao"
            titulo="Cada profissão"
            meta="quem cuida e quantas metas cada uma tem abertas"
            linhas={cadaProfissao}
            vazio="Nenhum profissional na equipe ainda."
          />

          <GraficoEvolucao marcos={instrumentos.agenda.map((a) => a.marco)} serie={instrumentos.serie} />

          <Instrumentos planoId={plano.id} dados={instrumentos} />

          <Compartilhar planoId={plano.id} dados={compartilhar} />

          <Mural planoId={plano.id} dados={mural} />

          <Trilha planoId={plano.id} dados={trilha} />

          <Stack gap={3} className={CARTAO} data-contract="lc-equipe" aria-labelledby="lc-equipe-titulo" asChild>
            <section>
              <Cabecalho titulo="Equipe de cuidado" id="lc-equipe-titulo">
                {permissoes.gerir_equipe && <Button size="sm" variant="outline" onClick={() => setAberto('membro')}><Plus className="size-4" aria-hidden="true" /> Incluir</Button>}
              </Cabecalho>
              <Stack gap={0} divider asChild>
                <ul>
                  {ativos.map((m) => (
                    <Inline key={m.id} gap={2} align="center" justify="between" wrap className="py-2" asChild>
                      <li>
                        <Stack gap={0}>
                          <Inline gap={2} align="center" className="text-sm font-medium">
                            {m.nome}
                            {m.coordenador && <Badge variant="info">coordenador do caso</Badge>}
                          </Inline>
                          <span className="text-xs text-muted-foreground">
                            {m.papel_rotulo}
                            {m.conselho ? <span className="font-mono tabular-nums"> · {m.conselho} {m.registro}/{m.uf}</span> : null}
                          </span>
                        </Stack>
                        {permissoes.gerir_equipe && m.tipo !== 'paciente' && (
                          <Inline gap={1}>
                            {m.tipo === 'profissional' && !m.coordenador && (
                              <Button size="sm" variant="ghost" onClick={() => router.post(`/linha-cuidado/planos/${plano.id}/equipe/${m.id}/coordenador`, {}, OPCOES)}>
                                <Crown className="size-4" aria-hidden="true" /> Coordenar
                              </Button>
                            )}
                            <Button size="sm" variant="ghost" onClick={() => router.post(`/linha-cuidado/planos/${plano.id}/equipe/${m.id}/saida`, {}, OPCOES)}>
                              <UserMinus className="size-4" aria-hidden="true" /> Tirar
                            </Button>
                          </Inline>
                        )}
                      </li>
                    </Inline>
                  ))}
                </ul>
              </Stack>
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="lc-metas" aria-labelledby="lc-metas-titulo" asChild>
            <section>
              <Cabecalho titulo="Metas do plano" id="lc-metas-titulo">
                {permissoes.criar_meta && profissionais.length > 0 && <Button size="sm" variant="outline" onClick={() => setAberto('meta')}><Plus className="size-4" aria-hidden="true" /> Nova meta</Button>}
              </Cabecalho>
              {metas.length === 0 ? (
                <EmptyState icon="target" title="Nenhuma meta ainda" description="Cada profissional da equipe inclui as metas dele, com prazo." />
              ) : (
                <Stack gap={0} divider asChild>
                  <ul>
                    {metas.map((m) => {
                      const resp = membro(m.responsavel_id);
                      return (
                        <Inline key={m.id} gap={2} align="center" justify="between" wrap className="py-2" asChild>
                          <li>
                            <Stack gap={0}>
                              <span className="text-sm font-medium">{m.descricao}</span>
                              <span className="text-xs text-muted-foreground">
                                {resp ? `${resp.nome} · ${resp.papel_rotulo}` : 'responsável fora da equipe'} · prazo <span className="font-mono tabular-nums">{dataBR(m.prazo)}</span>
                              </span>
                            </Stack>
                            {m.pode_alterar ? (
                              <Select value={m.situacao} onValueChange={(v) => router.put(`/linha-cuidado/planos/${plano.id}/metas/${m.id}`, { situacao: v }, OPCOES)}>
                                <SelectTrigger aria-label={`Situação da meta ${m.descricao}`} className="w-40"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                  {Object.entries(SITUACOES_META).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}
                                </SelectContent>
                              </Select>
                            ) : (
                              <Badge variant={VARIANTE_META[m.situacao] ?? 'neutral'}>{SITUACOES_META[m.situacao] ?? m.situacao}</Badge>
                            )}
                          </li>
                        </Inline>
                      );
                    })}
                  </ul>
                </Stack>
              )}
            </section>
          </Stack>
        </Stack>

        <Stack gap={3} className={CARTAO} data-contract="acoes-fsm" aria-labelledby="lc-historico-titulo" asChild>
          <aside>
            <h2 id="lc-historico-titulo" className={ROTULO}>Histórico de acesso</h2>
            <p className="text-xs text-muted-foreground">Todo acesso a este caso fica registrado.</p>
            <Stack gap={2} asChild>
              <ol>
                {historico.map((h) => (
                  <Stack key={h.id} gap={0} className="text-sm" asChild>
                    <li>
                      <span>{h.quem} {ACOES_LOG[h.acao] ?? h.acao}</span>
                      <span className="font-mono text-xs tabular-nums text-muted-foreground">{quandoBR(h.quando)}</span>
                    </li>
                  </Stack>
                ))}
              </ol>
            </Stack>
          </aside>
        </Stack>
      </Grid>

      {aberto === 'membro' && <IncluirMembro plano={plano} papeis={papeis} usuarios={usuarios} onClose={() => setAberto(null)} />}
      {aberto === 'meta' && (
        <NovaMeta
          plano={plano}
          responsaveis={soAsMinhas ? profissionais.filter((m) => m.id === permissoes.meu_membro_id) : profissionais}
          fixo={soAsMinhas ? permissoes.meu_membro_id : null}
          onClose={() => setAberto(null)}
        />
      )}
    </div>
  );
}

Plano.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
