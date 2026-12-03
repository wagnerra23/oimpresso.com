// @memcofre
//   tela: /linha-cuidado/pacientes/{id}
//   module: LinhaCuidado
//   stories: lote N3 da ADR 0466 (UC-DOS-01..05)
//   permissao: linhacuidado.access + estar na equipe de um plano do paciente (ou linhacuidado.carteira)
//
// Dossiê do paciente (ADR 0466 D5 · ADR 0467 D1), no desenho aprovado do canvas "Dossiê do paciente":
// o que fazer agora no topo (padrão MyChart), o paciente como um todo com a origem de cada dado,
// a linha do tempo de documentos, os remédios, o plano de cuidado e os direitos. Só leitura: cada
// item leva à tela do módulo dono para editar. Registro de psicologia não entra aqui (ADR 0461 D4).
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253); cores só por token do DS.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useMemo, useState, type ReactNode } from 'react';
import { ChevronDown, ChevronRight, FileText, Lock, Sparkles } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { SITUACOES_META, SITUACOES_PLANO, VARIANTE_META, VARIANTE_PLANO, dataBR } from './_components/tipos';
import {
  GRUPO_GRANDE,
  ORIGENS,
  mesBR,
  origem,
  rotuloAlerta,
  type AcaoAgora,
  type Categoria,
  type DocumentoDossie,
  type LinhaTodo,
  type PacienteDossie,
  type PedidoDireito,
  type PlanoDossie,
  type RemedioDossie,
} from './_components/dossie';

interface Props {
  paciente: PacienteDossie;
  plano: PlanoDossie | null;
  pode_criar_plano: boolean;
  agora: AcaoAgora[];
  todo: { paciente: LinhaTodo[]; equipe: LinhaTodo[] };
  categorias: Categoria[];
  documentos: DocumentoDossie[];
  remedios: { em_uso: RemedioDossie[]; suspensos: RemedioDossie[]; historico: RemedioDossie[] };
  direitos: { pedidos: PedidoDireito[] } | null;
  ia: { liberada: boolean; motivo: string };
}

// Cartão do canvas premium (mesmo do Plano): rótulo 12px/600 caixa-alta, borda e raio do DS.
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

function Cartao({ id, titulo, meta, contrato, children }: { id: string; titulo: string; meta?: ReactNode; contrato: string; children: ReactNode }) {
  return (
    <Stack gap={3} className={CARTAO} data-contract={contrato} aria-labelledby={id} asChild>
      <section id={contrato}>
        <Inline gap={2} align="baseline" justify="between" wrap>
          <h2 id={id} className="text-base font-semibold">{titulo}</h2>
          {meta ? <span className="text-xs text-muted-foreground">{meta}</span> : null}
        </Inline>
        {children}
      </section>
    </Stack>
  );
}

function Etiqueta({ de }: { de: string }) {
  const o = origem(de);
  return <Badge variant={o.variante}>{o.rotulo}</Badge>;
}

function Linha({ titulo, detalhe, direita }: { titulo: ReactNode; detalhe?: ReactNode; direita?: ReactNode }) {
  return (
    <Inline gap={3} align="center" justify="between" className="py-2" asChild>
      <li>
        <Stack gap={0} className="min-w-0">
          <span className="text-sm font-medium">{titulo}</span>
          {detalhe ? <span className="text-xs text-muted-foreground">{detalhe}</span> : null}
        </Stack>
        {direita}
      </li>
    </Inline>
  );
}

function Lista({ children }: { children: ReactNode }) {
  return (
    <Stack gap={0} divider asChild>
      <ul>{children}</ul>
    </Stack>
  );
}

function OQueFazerAgora({ itens }: { itens: AcaoAgora[] }) {
  return (
    <Cartao id="dos-agora-titulo" titulo="O que fazer agora" meta={itens.length === 0 ? 'nada pendente' : `${itens.length} ${itens.length === 1 ? 'pendência' : 'pendências'}`} contrato="dossie-agora">
      {itens.length === 0 ? (
        <p className="text-sm text-muted-foreground">Nada pendente agora. Receitas, documentos do app e remédios estão conferidos.</p>
      ) : (
        <Lista>
          {itens.map((a) => (
            <Linha
              key={a.chave}
              titulo={<Inline gap={2} align="center"><Badge variant={a.tom}>{a.total}</Badge>{a.titulo}</Inline>}
              detalhe={a.detalhe}
              direita={<Button size="sm" variant="outline" asChild><Link href={a.href}>{a.acao}</Link></Button>}
            />
          ))}
        </Lista>
      )}
    </Cartao>
  );
}

function ComoUmTodo({ todo, ia }: { todo: Props['todo']; ia: Props['ia'] }) {
  return (
    <Cartao id="dos-todo-titulo" titulo="O paciente como um todo" meta="o que cada um lançou · base da sugestão da IA" contrato="dossie-todo">
      <Inline gap={3} align="center" wrap className="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground">
        <span className={ROTULO}>Quem lançou</span>
        {ORIGENS.map((o) => (
          <Inline key={o.chave} gap={1} align="center"><Badge variant={o.variante}>{o.rotulo}</Badge>{o.explica}</Inline>
        ))}
      </Inline>
      <Grid gap={4} className="lg:grid-cols-3">
        <Stack gap={1}>
          <h3 className={ROTULO}>Lançado pela paciente</h3>
          {todo.paciente.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nada lançado pelo app ainda. Mande o link do app pela ficha do Fisio para ela registrar a dor do dia.</p>
          ) : (
            <Lista>{todo.paciente.map((r) => <Linha key={r.titulo} titulo={r.titulo} detalhe={r.detalhe} direita={<Etiqueta de={r.origem} />} />)}</Lista>
          )}
        </Stack>
        <Stack gap={1}>
          <h3 className={ROTULO}>Laudos e registros da equipe</h3>
          {todo.equipe.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhum laudo ou exame anexado. Anexe na aba Documentos do Fisio.</p>
          ) : (
            <Lista>{todo.equipe.map((r, i) => <Linha key={`${r.titulo}-${i}`} titulo={r.titulo} detalhe={r.detalhe} direita={<Etiqueta de={r.origem} />} />)}</Lista>
          )}
        </Stack>
        <Stack gap={2} className="rounded-lg border border-border bg-muted p-4" data-contract="dossie-ia">
          <Inline gap={2} align="center" justify="between">
            <span className={ROTULO}>Apoio ao diagnóstico · IA</span>
            <Badge variant="warning">em pesquisa</Badge>
          </Inline>
          <p className="text-sm text-muted-foreground">
            A IA organiza o caso pelos dados conferidos pelo médico e mostra o autorrelato ao lado, nunca no lugar dele.
          </p>
          <Button disabled aria-describedby="dos-ia-motivo">
            <Sparkles className="size-4" aria-hidden="true" /> Analisar com IA
          </Button>
          <p id="dos-ia-motivo" className="text-xs text-muted-foreground">{ia.motivo}. Sugestão, não diagnóstico: só vale depois que um médico avaliar e assinar.</p>
        </Stack>
      </Grid>
    </Cartao>
  );
}

function GrupoDoMes({ mes, docs }: { mes: string; docs: DocumentoDossie[] }) {
  const [aberto, setAberto] = useState(docs.length < GRUPO_GRANDE);
  const Seta = aberto ? ChevronDown : ChevronRight;
  return (
    <Stack gap={1} asChild>
      <li>
        <Button variant="ghost" size="sm" className="justify-start px-0" aria-expanded={aberto} onClick={() => setAberto(!aberto)}>
          <Seta className="size-4" aria-hidden="true" />
          <span className={ROTULO}>{mesBR(mes)}</span>
          <span className="text-xs text-muted-foreground">· {docs.length} {docs.length === 1 ? 'documento' : 'documentos'}</span>
        </Button>
        {aberto && (
          <Lista>
            {docs.map((d) => (
              <Linha
                key={d.id}
                titulo={
                  <a href={d.url} target="_blank" rel="noreferrer" className="hover:underline">
                    <Inline gap={2} align="center" asChild><span><FileText className="size-4 text-muted-foreground" aria-hidden="true" />{d.tipo}{d.observacao ? ` · ${d.observacao}` : ''}</span></Inline>
                  </a>
                }
                detalhe={`${d.data_do_papel ? dataBR(d.data) : `anexado em ${dataBR(d.data)}`} · ${d.quem}${d.pendente ? ' · aguardando a clínica aceitar' : ''}`}
                direita={<Etiqueta de={d.origem} />}
              />
            ))}
          </Lista>
        )}
      </li>
    </Stack>
  );
}

function Documentos({ pacienteId, categorias, documentos }: { pacienteId: number; categorias: Categoria[]; documentos: DocumentoDossie[] }) {
  const [filtro, setFiltro] = useState<string>('todos');
  const meses = useMemo(() => {
    const grupos = new Map<string, DocumentoDossie[]>();
    documentos.filter((d) => filtro === 'todos' || d.categoria === filtro).forEach((d) => {
      grupos.set(d.mes, [...(grupos.get(d.mes) ?? []), d]);
    });
    return [...grupos.entries()];
  }, [documentos, filtro]);

  return (
    <Cartao id="dos-docs-titulo" titulo="Linha do tempo de documentos" meta={`${documentos.length} no prontuário e do app`} contrato="dossie-documentos">
      {documentos.length === 0 ? (
        <EmptyState icon="file-text" title="Nenhum documento ainda" description="Anexe exames, laudos e receitas na aba Documentos do Fisio, ou peça para a paciente enviar a foto pelo app."
          action={<Button variant="outline" asChild><Link href={`/fisio/pacientes/${pacienteId}/documentos`}>Abrir Documentos do Fisio</Link></Button>} />
      ) : (
        <>
          <Inline gap={2} wrap role="group" aria-label="Filtrar por categoria">
            <Button size="sm" variant={filtro === 'todos' ? 'default' : 'outline'} aria-pressed={filtro === 'todos'} onClick={() => setFiltro('todos')}>Todos · {documentos.length}</Button>
            {categorias.map((c) => (
              <Button key={c.chave} size="sm" variant={filtro === c.chave ? 'default' : 'outline'} aria-pressed={filtro === c.chave} disabled={c.total === 0} onClick={() => setFiltro(c.chave)}>
                {c.rotulo} · {c.total}
              </Button>
            ))}
          </Inline>
          <Stack gap={2} asChild>
            <ol>{meses.map(([mes, docs]) => <GrupoDoMes key={`${filtro}-${mes}`} mes={mes} docs={docs} />)}</ol>
          </Stack>
        </>
      )}
    </Cartao>
  );
}

function GrupoRemedios({ titulo, itens, vazio, historico }: { titulo: string; itens: RemedioDossie[]; vazio: string; historico?: boolean }) {
  return (
    <Stack gap={1}>
      <h3 className={ROTULO}>{titulo} · {itens.length}</h3>
      {itens.length === 0 ? (
        <p className="text-sm text-muted-foreground">{vazio}</p>
      ) : (
        <Lista>
          {itens.map((m) => (
            <Linha
              key={m.id}
              titulo={[m.nome, m.dose].filter(Boolean).join(' ')}
              detalhe={historico
                ? `Tirado da lista em ${dataBR(m.removido_em)}${m.motivo ? ` · ${m.motivo}` : ''}`
                : [m.frequencia, m.desde ? `desde ${dataBR(m.desde)}` : null, m.ate ? `até ${dataBR(m.ate)}` : null, m.quem].filter(Boolean).join(' · ')}
              direita={<Etiqueta de={m.origem} />}
            />
          ))}
        </Lista>
      )}
    </Stack>
  );
}

function Remedios({ pacienteId, remedios }: { pacienteId: number; remedios: Props['remedios'] }) {
  return (
    <Cartao id="dos-remedios-titulo" titulo="Remédios" meta="só leitura" contrato="dossie-remedios">
      <Grid gap={4} className="lg:grid-cols-3">
        <GrupoRemedios titulo="Em uso" itens={remedios.em_uso} vazio="Nenhum remédio em uso lançado." />
        <GrupoRemedios titulo="Suspensos ou encerrados" itens={remedios.suspensos} vazio="Nenhum suspenso ou encerrado." />
        <GrupoRemedios titulo="Histórico" itens={remedios.historico} vazio="Nada foi tirado da lista." historico />
      </Grid>
      <Inline justify="end">
        <Button size="sm" variant="outline" asChild><Link href={`/fisio/pacientes/${pacienteId}/documentos`}>Editar na aba Documentos do Fisio</Link></Button>
      </Inline>
    </Cartao>
  );
}

function PlanoDeCuidado({ plano, podeCriar }: { plano: PlanoDossie | null; podeCriar: boolean }) {
  if (plano === null) {
    return (
      <Cartao id="dos-plano-titulo" titulo="Plano de cuidado" contrato="dossie-plano">
        <EmptyState icon="heart-pulse" title="Sem plano de cuidado" description="Crie o plano da linha de cuidado para montar a equipe e as metas."
          action={podeCriar ? <Button variant="outline" asChild><Link href="/linha-cuidado">Novo plano de cuidado</Link></Button> : undefined} />
      </Cartao>
    );
  }
  return (
    <Cartao id="dos-plano-titulo" titulo="Plano de cuidado" meta={<Badge variant={VARIANTE_PLANO[plano.situacao] ?? 'neutral'}>{SITUACOES_PLANO[plano.situacao] ?? plano.situacao}</Badge>} contrato="dossie-plano">
      <span className="text-sm text-muted-foreground">{plano.titulo}{plano.linha ? ` · ${plano.linha}` : ''} · desde <span className="font-mono tabular-nums">{dataBR(plano.inicio)}</span></span>
      <Stack gap={1}>
        <h3 className={ROTULO}>Equipe · {plano.equipe.length}</h3>
        {plano.equipe.length === 0 ? (
          <p className="text-sm text-muted-foreground">Inclua o primeiro profissional da equipe.</p>
        ) : (
          <Lista>
            {plano.equipe.map((m) => (
              <Linha key={m.id} titulo={m.nome}
                detalhe={<>{m.papel}{m.conselho ? <span className="font-mono tabular-nums"> · {m.conselho} {m.registro}/{m.uf}</span> : null}</>}
                direita={m.coordenador ? <Badge variant="info">coordenação</Badge> : undefined} />
            ))}
          </Lista>
        )}
      </Stack>
      <Stack gap={1}>
        <h3 className={ROTULO}>Metas · {plano.metas.length}</h3>
        {plano.metas.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhuma meta ainda. Cada profissional inclui as dele, com prazo.</p>
        ) : (
          <Lista>
            {plano.metas.map((m) => (
              <Linha key={m.id} titulo={m.descricao}
                detalhe={<>{m.responsavel ?? 'responsável fora da equipe'} · prazo <span className="font-mono tabular-nums">{dataBR(m.prazo)}</span></>}
                direita={<Badge variant={VARIANTE_META[m.situacao] ?? 'neutral'}>{SITUACOES_META[m.situacao] ?? m.situacao}</Badge>} />
            ))}
          </Lista>
        )}
      </Stack>
      <Button variant="outline" asChild><Link href={`/linha-cuidado/planos/${plano.id}`}>Abrir o plano de cuidado</Link></Button>
    </Cartao>
  );
}

function Direitos({ direitos, plano }: { direitos: NonNullable<Props['direitos']>; plano: PlanoDossie | null }) {
  return (
    <Cartao id="dos-direitos-titulo" titulo="Direitos" meta="pedidos e situação" contrato="dossie-direitos">
      {direitos.pedidos.length === 0 ? (
        <p className="text-sm text-muted-foreground">Nenhum pedido de direitos acompanhado ainda.</p>
      ) : (
        <Lista>
          {direitos.pedidos.map((p) => (
            <Linha key={p.id} titulo={<Link href={p.url} className="hover:underline">{p.tipo}</Link>}
              detalhe={[p.orgao, p.pericia_em ? `perícia em ${dataBR(p.pericia_em)}` : null].filter(Boolean).join(' · ') || undefined}
              direita={<Badge variant={p.situacao === 'preparando' ? 'warning' : 'info'}>{p.situacao_rotulo}</Badge>} />
          ))}
        </Lista>
      )}
      {plano !== null && <Button variant="outline" asChild><Link href={`/meus-direitos/planos/${plano.id}`}>Abrir o dossiê de direitos</Link></Button>}
    </Cartao>
  );
}

export default function Dossie({ paciente, plano, pode_criar_plano, agora, todo, categorias, documentos, remedios, direitos, ia }: Props) {
  const quem = [paciente.idade !== null ? `${paciente.idade} anos` : null, paciente.cidade, plano ? `linha de cuidado desde ${dataBR(plano.inicio)}` : 'sem linha de cuidado'].filter(Boolean).join(' · ');
  const responsavel = [plano?.coordenador ? `Coordenação: ${plano.coordenador}` : null, paciente.responsavel_fisio ? `Fisio: ${paciente.responsavel_fisio}` : null].filter(Boolean).join(' · ');

  return (
    <div data-screen-label="Dossiê do paciente">
      <nav aria-label="Caminho" className="-mb-5 px-6 pt-4 text-xs text-muted-foreground">
        <Link href="/fisio/pacientes" className="hover:text-foreground hover:underline">Pacientes</Link>
        <span aria-hidden> › </span>
        <span aria-current="page">Dossiê do paciente</span>
      </nav>
      <PageHeader
        title={paciente.nome}
        subtitle={quem}
        actions={
          <Inline gap={2} align="center" wrap>
            <Button variant="outline" asChild><Link href={`/fisio/pacientes/${paciente.id}`}>Ficha no Fisio</Link></Button>
            {plano ? (
              <Button asChild><Link href={`/linha-cuidado/planos/${plano.id}`}>Plano de cuidado</Link></Button>
            ) : pode_criar_plano ? (
              <Button asChild><Link href="/linha-cuidado">Novo plano de cuidado</Link></Button>
            ) : null}
          </Inline>
        }
      />
      <Stack gap={4} className="p-4">
        <Inline gap={3} align="center" justify="between" wrap>
          <Inline gap={2} wrap aria-label="Alertas do paciente">
            {plano && <Badge variant="success">linha de cuidado {SITUACOES_PLANO[plano.situacao]?.toLowerCase() ?? plano.situacao}</Badge>}
            {paciente.bloqueado && <Badge variant="neutral">bloqueado · prontuário guardado</Badge>}
            {paciente.alertas.map((a) => <Badge key={a} variant="warning">{rotuloAlerta(a)}</Badge>)}
          </Inline>
          <Inline gap={3} align="center" wrap className="text-xs text-muted-foreground">
            {responsavel && <span>{responsavel}</span>}
            <Inline gap={1} align="center" className="rounded-md border border-dashed border-border px-2 py-1">
              <Lock className="size-3" aria-hidden="true" /> Dossiê da equipe · o que é sigiloso fica na aba de quem escreveu
            </Inline>
          </Inline>
        </Inline>

        <p className="rounded-md bg-muted px-4 py-3 text-sm">
          <strong>O que é este dossiê:</strong> tudo o que a equipe sabe da paciente num lugar só, com quem lançou cada dado.
          Aqui só se lê: cada item leva à tela onde se corrige.
        </p>

        <Grid gap={4} className="lg:grid-cols-[1fr_360px]">
          <Stack gap={4} data-contract="detalhe">
            <OQueFazerAgora itens={agora} />
            <ComoUmTodo todo={todo} ia={ia} />
            <Documentos pacienteId={paciente.id} categorias={categorias} documentos={documentos} />
            <Remedios pacienteId={paciente.id} remedios={remedios} />
          </Stack>
          <Stack gap={4} data-contract="acoes-fsm" asChild>
            <aside aria-label="Plano e direitos">
              <PlanoDeCuidado plano={plano} podeCriar={pode_criar_plano} />
              {direitos !== null && <Direitos direitos={direitos} plano={plano} />}
            </aside>
          </Stack>
        </Grid>
      </Stack>
    </div>
  );
}

Dossie.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
