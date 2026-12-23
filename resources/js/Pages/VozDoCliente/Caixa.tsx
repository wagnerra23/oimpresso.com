// @memcofre
//   tela: /voz-do-cliente
//   module: VozDoCliente
//   stories: thread modulos-faltantes/playbook/03 (executa também telas-soltas/playbook/05)
//   permissao: vozdocliente.triar ou superadmin (decisão PERM-VOZ) — checada no servidor antes da flag
//
// Chamados: o que as pessoas relataram de dentro do sistema, com a tela em que aconteceu. Fila à
// esquerda, chamado aberto à direita — o texto do cliente é o conteúdo principal ([W] 2026-12-22).
// Charter: ./Caixa.charter.md · Casos: ./Caixa.casos.md · RUNBOOK: memory/requisitos/VozDoCliente/RUNBOOK-caixa.md
// Âncora de design: prototipo-ui/cowork/Wagner/voz-do-cliente-page.jsx → VozDoClientePage()
//
// Aba "Entrada" do módulo Chamados (ADR 0507): as abas vêm do menu, iguais às das telas da equipe.
// Ações do chamado (aceitar, fechar, reabrir): ./_components/AcoesDoChamado.tsx.

import { useState, type ReactNode } from 'react';
import { Deferred, Head, router, usePage } from '@inertiajs/react';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import type { PaginatorShape } from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import SubNav from '@/Components/shared/SubNav';
import { Grid, Inline } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { MODULO_CHAMADOS, TELAS_DA_ABA, temAba } from '@/Lib/abas-chamados';
import { cn } from '@/Lib/utils';
import AcoesDoChamado, { type Situacao } from './_components/AcoesDoChamado';

const TIPO_ROTULO: Record<string, string> = { problema: 'Problema', sugestao: 'Sugestão', elogio: 'Elogio' };
const CANAL_ROTULO: Record<string, string> = { sistema: 'Botão no sistema', whatsapp: 'WhatsApp', web_form: 'Formulário por link' };

/** Uma ação feita no chamado, da mais nova para a mais antiga. */
interface Movimento {
  id: number;
  acao: string;
  motivo: string | null;
  tarefa: string | null;
  quem: string | null;
  quando: string | null;
}

interface Sinal {
  id: number;
  /** Nome da empresa do chamado — só aparece na caixa de todas as empresas (UC-VOZ-15). */
  empresa?: string | null;
  quando: string | null;
  autor: string | null;
  texto: string;
  onde: string | null;
  /** `data-screen-label` da tela, enviado pelo botão "Reclamar ou sugerir" (UC-VOZ-14). */
  tela?: string | null;
  /** problema | sugestao | elogio — nulo nos relatos anteriores ao botão. */
  tipo?: string | null;
  /** sistema | whatsapp | web_form — por onde o chamado entrou (ADR 0495). */
  canal?: string | null;
  severidade: number | null;
  status: Situacao;
  us: string | null;
  /** Aceito que ainda espera decisão na aba Aprovar. */
  espera_aprovacao?: boolean;
  historico?: Movimento[];
}

interface Props {
  filtro: Situacao | null;
  /** Superadmin: a caixa junta os relatos de todas as empresas (decisão [W] 2026-12-11). */
  todas_empresas?: boolean;
  limiar_alta: number;
  contagem: { total: number; pending: number; triaged: number; closed: number; alta: number };
  /** Data do chamado pendente mais antigo — quanto tempo o cliente está esperando. */
  mais_antigo?: string | null;
  sinais?: PaginatorShape<Sinal>;
}

const FILTROS: Array<{ id: Situacao | null; label: string }> = [
  { id: null, label: 'Todos' },
  { id: 'pending', label: 'Pendentes' },
  { id: 'triaged', label: 'Aceitos' },
  { id: 'closed', label: 'Fechados' },
];

const fmtQuando = (iso: string | null) =>
  iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—';

/** Idade do relato — o de 4 dias não é o de 2 h (charter §Goals, frescor visível). */
function idade(iso: string | null): string {
  if (!iso) return '';
  const h = Math.round((Date.now() - new Date(iso).getTime()) / 36e5);
  if (h < 1) return 'agora';
  if (h < 24) return `há ${h} h`;
  const d = Math.round(h / 24);
  return d === 1 ? 'há 1 dia' : `há ${d} dias`;
}

/** Gravidade auto-declarada 0–4 → Alta/Média/Baixa, a partir do limiar de triagem do módulo. */
function Gravidade({ valor, limiar }: { valor: number | null; limiar: number }) {
  if (valor === null) return <span className="text-muted-foreground">—</span>;
  if (valor >= limiar) return <Badge variant="danger">Alta</Badge>;
  if (valor === limiar - 1) return <Badge variant="warning">Média</Badge>;
  return <Badge variant="neutral">Baixa</Badge>;
}

function SeloSituacao({ sinal }: { sinal: Sinal }) {
  if (sinal.status === 'pending') return <Badge variant="warning">Pendente</Badge>;
  if (sinal.status === 'triaged') return <Badge variant="info">{sinal.espera_aprovacao ? 'Espera aprovação' : 'Em andamento'}</Badge>;
  return <Badge variant="neutral">Fechado</Badge>;
}

/** Só caminho deste site vira link: `onde` vem do navegador de quem relatou. */
const caminhoInterno = (onde: string | null) => (onde && /^\/(?![/\\])/.test(onde) ? onde : null);

const juntar = (partes: Array<string | null | undefined>) => partes.filter(Boolean).join(' · ');

const textoDoMovimento = (m: Movimento) =>
  ({
    aceito: 'Aceito',
    recusado: `Voltou para a Entrada${m.motivo ? `: ${m.motivo}` : ''}`,
    concluido: 'Concluído',
    retomado: 'Voltou a andar',
    fechado: `Fechado${m.motivo ? `: ${m.motivo}` : ''}`,
    reaberto: 'Reaberto',
  })[m.acao] ?? m.acao;

function Dado({ rotulo, children }: { rotulo: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-muted-foreground">{rotulo}</dt>
      <dd className="mt-0.5 break-words text-sm">{children}</dd>
    </div>
  );
}

function ChamadoAberto({ sinal, limiar, todasEmpresas }: { sinal: Sinal; limiar: number; todasEmpresas: boolean }) {
  const link = caminhoInterno(sinal.onde);
  return (
    <article aria-label={`Chamado ${sinal.id}`} className="space-y-6 p-6">
      <Inline gap={2} align="center" wrap>
        <h2 className="mr-1 text-sm font-semibold">Chamado {sinal.id}</h2>
        <SeloSituacao sinal={sinal} />
      </Inline>

      <p className="max-w-prose whitespace-pre-line break-words text-lg leading-relaxed">{sinal.texto}</p>

      <AcoesDoChamado key={sinal.id} id={sinal.id} status={sinal.status} tarefa={sinal.us} esperaAprovacao={!!sinal.espera_aprovacao} decideDireto={todasEmpresas} />

      {!!sinal.historico?.length && (
        <ol aria-label="Histórico" className="space-y-2 border-t pt-5">
          {sinal.historico.map((m) => (
            <li key={m.id} className="text-sm">
              <span className="break-words">{textoDoMovimento(m)}</span>
              <span className="block text-xs text-muted-foreground">{juntar([m.quem, fmtQuando(m.quando)])}</span>
            </li>
          ))}
        </ol>
      )}

      <Grid asChild gap={4} className="gap-x-6 border-t pt-5 sm:grid-cols-2">
        <dl>
          {todasEmpresas && <Dado rotulo="Empresa">{sinal.empresa || '—'}</Dado>}
          <Dado rotulo="Quem relatou">{sinal.autor || '—'}</Dado>
          <Dado rotulo="Quando">
            <span className="tabular-nums">{fmtQuando(sinal.quando)}</span>
            <span className="text-muted-foreground"> · {idade(sinal.quando)}</span>
          </Dado>
          <Dado rotulo="Tipo">{sinal.tipo ? (TIPO_ROTULO[sinal.tipo] ?? sinal.tipo) : '—'}</Dado>
          <Dado rotulo="Gravidade"><Gravidade valor={sinal.severidade} limiar={limiar} /></Dado>
          <Dado rotulo="Entrou por">{sinal.canal ? (CANAL_ROTULO[sinal.canal] ?? sinal.canal) : '—'}</Dado>
          <Dado rotulo="Tela em que aconteceu">
            {sinal.tela && <span className="block">{sinal.tela}</span>}
            {sinal.onde && <code className="break-all text-xs text-muted-foreground">{sinal.onde}</code>}
            {!sinal.tela && !sinal.onde && '—'}
          </Dado>
        </dl>
      </Grid>

      {link && (
        <div>
          <Button asChild variant="outline" size="sm">
            <a href={link} target="_blank" rel="noopener noreferrer">
              Abrir esta tela <ExternalLink aria-hidden="true" />
            </a>
          </Button>
          {todasEmpresas && <p className="mt-2 text-xs text-muted-foreground">Abre na empresa em que você está, não na do cliente.</p>}
        </div>
      )}
    </article>
  );
}

function Fila({ pagina, limiar, todasEmpresas, mostrarSituacao }: {
  pagina: PaginatorShape<Sinal>;
  limiar: number;
  todasEmpresas: boolean;
  mostrarSituacao: boolean;
}) {
  // Sem escolha, a tela larga já abre o primeiro da fila; a estreita mostra só a fila.
  const [escolhido, setEscolhido] = useState<number | null>(null);
  const marcado = pagina.data.find((s) => s.id === escolhido);
  const aberto = marcado ?? pagina.data[0];
  const irPara = (page: number) => router.reload({ data: { page }, only: ['sinais'] });

  return (
    <Grid gap={0} className="overflow-hidden rounded-lg border bg-card lg:grid-cols-[minmax(320px,2fr)_3fr]">
      <div className={cn('min-w-0 lg:border-r', marcado && 'hidden lg:block')}>
        <ul aria-label="Fila de chamados" className="divide-y">
          {pagina.data.map((s) => (
            <li key={s.id}>
              <button
                type="button"
                aria-current={s.id === aberto?.id ? 'true' : undefined}
                onClick={() => setEscolhido(s.id)}
                className={cn(
                  'block w-full px-4 py-3 text-left hover:bg-muted/50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                  s.id === aberto?.id && 'lg:bg-muted',
                )}
              >
                <span className={cn('line-clamp-2 break-words text-sm', s.status === 'closed' ? 'text-muted-foreground' : 'font-medium')}>{s.texto}</span>
                <span className="mt-1 block text-xs text-muted-foreground">
                  {juntar([todasEmpresas ? s.empresa : null, s.autor, idade(s.quando)])}
                </span>
                <Inline gap={1} wrap className="mt-2 empty:hidden" asChild>
                  <span>
                    {mostrarSituacao && <SeloSituacao sinal={s} />}
                    {s.severidade !== null && s.severidade >= limiar && <Badge variant="danger">Gravidade alta</Badge>}
                    {s.tipo && s.tipo !== 'problema' && <Badge variant="outline">{TIPO_ROTULO[s.tipo] ?? s.tipo}</Badge>}
                  </span>
                </Inline>
              </button>
            </li>
          ))}
        </ul>
        {pagina.last_page > 1 && (
          <Inline asChild justify="between" className="border-t px-4 py-2">
            <nav aria-label="Páginas da fila">
              <Button size="sm" variant="ghost" disabled={pagina.current_page <= 1} onClick={() => irPara(pagina.current_page - 1)}>Anterior</Button>
              <span className="text-xs tabular-nums text-muted-foreground">{pagina.current_page} de {pagina.last_page}</span>
              <Button size="sm" variant="ghost" disabled={pagina.current_page >= pagina.last_page} onClick={() => irPara(pagina.current_page + 1)}>Próxima</Button>
            </nav>
          </Inline>
        )}
      </div>

      <div className={cn('min-w-0', !marcado && 'hidden lg:block')}>
        <Button variant="ghost" size="sm" className="ml-3 mt-3 lg:hidden" onClick={() => setEscolhido(null)}>
          <ArrowLeft aria-hidden="true" /> Voltar para a fila
        </Button>
        {aberto && <ChamadoAberto sinal={aberto} limiar={limiar} todasEmpresas={todasEmpresas} />}
      </div>
    </Grid>
  );
}

export default function VozDoClienteCaixa({ filtro, todas_empresas = false, limiar_alta, contagem, mais_antigo = null, sinais }: Props) {
  const daEquipe = temAba(usePage().props, 'aprovar');
  const contadorDe = (id: Situacao | null) => (id === null ? contagem.total : contagem[id]);

  // Volta para a página 1: a página 3 de "Todos" pode não existir em "Fechados".
  const filtrar = (id: Situacao | null) =>
    router.get('/voz-do-cliente', id ? { situacao: id } : {}, {
      only: ['sinais', 'filtro'],
      preserveScroll: true,
      preserveState: true,
      replace: true,
    });

  const sub = contagem.total === 0
    ? 'Nenhum chamado ainda'
    : contagem.pending === 0
      ? 'Nenhum chamado pendente'
      : juntar([
          `${contagem.pending} ${contagem.pending === 1 ? 'pendente' : 'pendentes'}`,
          mais_antigo && `o mais antigo ${idade(mais_antigo)}`,
          contagem.alta > 0 && `${contagem.alta} de gravidade alta`,
        ].map((x) => x || null));

  return (
    <AppShellV2 title="Chamados" breadcrumbItems={[{ label: todas_empresas ? 'Plataforma' : 'Sistema' }, { label: 'Chamados' }, { label: 'Entrada' }]}>
      <Head title="Chamados" />

      <div className="pb-8" data-screen-label="Chamados · Entrada">
        <div data-contract="cabecalho">
          <PageHeader title="Chamados" subtitle={sub} below={<ModuleTabs modulo={MODULO_CHAMADOS} active="entrada" />} />
        </div>

        <div className="space-y-4 px-6 pt-4">
          {daEquipe && <SubNav variant="segmented" ariaLabel="Telas desta aba" items={TELAS_DA_ABA.entrada ?? []} />}
          {contagem.total > 0 && (
            <nav data-contract="filtros" aria-label="Situação">
              <Inline gap={2} wrap>
                {FILTROS.map((f) => (
                  <Button
                    key={f.label}
                    size="sm"
                    variant={filtro === f.id ? 'default' : 'outline'}
                    aria-pressed={filtro === f.id}
                    onClick={() => filtrar(f.id)}
                  >
                    {f.label}
                    <span className="ml-1 tabular-nums">{contadorDe(f.id)}</span>
                  </Button>
                ))}
              </Inline>
            </nav>
          )}

          <div data-contract="lista">
            {contagem.total === 0 ? (
              <EmptyState
                title="Nenhum chamado ainda."
                description="Quando alguém usar o botão “Reclamar ou sugerir”, o chamado aparece aqui, com a tela em que aconteceu."
              />
            ) : (
              <Deferred data="sinais" fallback={<Skeleton className="h-64 w-full" />}>
                {!sinais || sinais.data.length === 0 ? (
                  <EmptyState title="Nada nesta situação." description="Troque o filtro acima para ver os outros chamados." />
                ) : (
                  <Fila pagina={sinais} limiar={limiar_alta} todasEmpresas={todas_empresas} mostrarSituacao={filtro === null} />
                )}
              </Deferred>
            )}
          </div>

          <p className="text-xs text-muted-foreground">
            Quem abriu o chamado ainda não recebe resposta por aqui.
          </p>
        </div>
      </div>
    </AppShellV2>
  );
}
