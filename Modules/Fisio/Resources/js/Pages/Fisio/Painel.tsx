// @memcofre
//   tela: /fisio
//   module: Fisio
//   stories: US-FISIO-010 (UC-FPN-02..06), US-FISIO-009 (UC-FPN-09)
//   permissao: fisio.access
//
// Painel do profissional (PT-04 Dashboard). Mostra adesão, dor e quem precisa de atenção, a partir
// do que o paciente registrou. Só sinaliza: não sugere conduta, não muda programa e não fala com o
// paciente (ADR 0437 §5). Os números vêm do servidor (calculadores puros); nada é calculado aqui.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FisioAreaHeader from './_components/FisioAreaHeader';
import { ROTULO_STATUS, type Atendimento } from './Agenda/_components/semana';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';

type Motivo = 'dor_subiu' | 'dor_alta' | 'sem_registro' | 'sinal_de_alerta';

interface Kpis {
  adesao_media_7d: number | null;
  pacientes_ativos: number;
  dor_media: number | null;
  checkins_7d: number;
}
interface ItemAtencao {
  patient_id: number;
  nome: string | null;
  motivos: Motivo[];
  clinico: Motivo[];
  abandono: Motivo[];
  ultima_dor: number | null;
  ultimo_registro: string | null;
}
interface LinhaPaciente {
  id: number;
  nome: string | null;
  sessions_per_week: number;
  programa_ativo: boolean;
  adesao_7d: number | null;
  ultima_dor: number | null;
  ultimo_registro: string | null;
  nivel: number;
  sequencia: number;
  em_pausa: boolean;
}
interface Regras {
  subida_minima_dor: number;
  limiar_dor_padrao: number;
  dias_sem_registro: number;
}
interface EnvioFalho {
  patient_id: number;
  nome: string | null;
  tipo: 'lembrete' | 'programa';
  motivo: 'falhou' | 'nao_saiu' | 'sem_canal';
  detalhe: string | null;
  wa_me: string[];
  sem_link: 'sem_consentimento' | 'sem_permissao' | 'reenviar_pela_ficha' | null;
}
interface Props {
  regras: Regras;
  kpis?: Kpis;
  atencao?: ItemAtencao[];
  pacientes?: LinhaPaciente[];
  envios_falhos?: EnvioFalho[];
  /** Sessões de hoje do profissional logado (protótipo Main.dc.html §agenda). */
  agenda_hoje?: Atendimento[];
}

const dataCurta = (d: string | null) =>
  d ? new Date(`${d}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) : '—';

function rotuloMotivo(m: Motivo, r: Regras): string {
  switch (m) {
    case 'dor_subiu': return `Dor subiu ${r.subida_minima_dor}+ pontos`;
    case 'dor_alta': return 'Dor alta no último registro';
    case 'sem_registro': return `${r.dias_sem_registro}+ dias sem registro`;
    case 'sinal_de_alerta': return 'Sinal de alerta marcado';
  }
}

function PainelKpis({ kpis }: { kpis: Kpis }) {
  return (
    <KpiGrid cols={4}>
      <KpiCard
        label="Adesão média 7 dias"
        value={kpis.adesao_media_7d === null ? '—' : `${kpis.adesao_media_7d}%`}
        icon="activity"
        description="Dias com exercício feito ÷ meta semanal"
      />
      <KpiCard label="Pacientes ativos" value={kpis.pacientes_ativos} icon="users" description="Sem os bloqueados" />
      <KpiCard
        label="Dor média 7 dias"
        value={kpis.dor_media === null ? '—' : kpis.dor_media.toLocaleString('pt-BR', { minimumFractionDigits: 1 })}
        icon="thermometer"
        description="Último registro de cada paciente (0 a 10)"
      />
      <KpiCard label="Registros em 7 dias" value={kpis.checkins_7d} icon="clipboard-check" description="Check-ins enviados pelo portal" />
    </KpiGrid>
  );
}

// Iniciais do avatar da fila (canvas Prescreve Pro · Main): "Rafael C." → "RC".
const iniciais = (nome: string | null) =>
  (nome ?? '?').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]!.toUpperCase()).join('');

function FilaItem({ item, regras, motivos, tom }: { item: ItemAtencao; regras: Regras; motivos: Motivo[]; tom: 'danger' | 'warning' }) {
  return (
    <li className="flex flex-wrap items-center gap-2 py-3">
      <span aria-hidden="true" className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-muted font-mono text-[10px] font-medium text-muted-foreground">
        {iniciais(item.nome)}
      </span>
      <Link href={`/fisio/pacientes/${item.patient_id}`} className="min-w-0 flex-1 text-sm font-medium hover:underline">
        {item.nome ?? 'Contato sem nome'}
      </Link>
      {motivos.map((m) => (
        <Badge key={m} variant={tom}>{rotuloMotivo(m, regras)}</Badge>
      ))}
      <span className="font-mono text-xs text-muted-foreground tabular-nums">
        último registro {dataCurta(item.ultimo_registro)}{item.ultima_dor !== null ? ` · dor ${item.ultima_dor}` : ''}
      </span>
    </li>
  );
}

function Fila({ titulo, descricao, itens, regras, eixo, vazio }: {
  titulo: string; descricao: string; itens: ItemAtencao[]; regras: Regras; eixo: 'clinico' | 'abandono'; vazio: string;
}) {
  const daFila = itens.filter((i) => i[eixo].length > 0);
  return (
    <Card>
      <CardContent className="flex flex-col gap-2 p-4">
        <div>
          <h2 className="text-base font-semibold">{titulo}</h2>
          <p className="text-xs text-muted-foreground">{descricao}</p>
        </div>
        {daFila.length === 0 ? (
          <EmptyState icon="check-circle" title={vazio} className="py-6" />
        ) : (
          <ul className="divide-y divide-border" data-contract={`fisio-painel-fila-${eixo}`}>
            {daFila.map((i) => (
              <FilaItem key={i.patient_id} item={i} regras={regras} motivos={i[eixo]} tom={eixo === 'clinico' ? 'danger' : 'warning'} />
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

const ROTULO_MOTIVO_ENVIO: Record<EnvioFalho['motivo'], string> = {
  falhou: 'Falhou no envio',
  nao_saiu: 'Não saiu da fila',
  sem_canal: 'WhatsApp da clínica desconectado',
};
const ROTULO_SEM_LINK: Record<NonNullable<EnvioFalho['sem_link']>, string> = {
  sem_consentimento: 'Sem consentimento de WhatsApp',
  sem_permissao: 'Peça a quem edita programas',
  reenviar_pela_ficha: 'Reenvie pela ficha do paciente',
};

// T-09e · fallback humano: só aparece quando algum envio de hoje não chegou (UC-FPN-09).
function EnviosFalhos({ itens }: { itens: EnvioFalho[] }) {
  if (itens.length === 0) return null;
  return (
    <Card>
      <CardContent className="flex flex-col gap-2 p-4">
        <div>
          <h2 className="text-base font-semibold">WhatsApp que não chegou hoje</h2>
          <p className="text-xs text-muted-foreground">Mande à mão pelo seu WhatsApp: o texto já vai preenchido.</p>
        </div>
        <ul className="divide-y divide-border" data-contract="fisio-painel-envios-falhos">
          {itens.map((i) => (
            <li key={`${i.tipo}-${i.patient_id}`} className="flex flex-wrap items-center gap-2 py-3">
              <Link href={`/fisio/pacientes/${i.patient_id}`} className="min-w-0 flex-1 text-sm font-medium hover:underline">
                {i.nome ?? 'Contato sem nome'}
              </Link>
              <Badge variant="outline">{i.tipo === 'lembrete' ? 'Lembrete' : 'Programa'}</Badge>
              <span className="text-xs text-muted-foreground" title={i.detalhe ?? undefined}>{ROTULO_MOTIVO_ENVIO[i.motivo]}</span>
              {i.sem_link !== null ? (
                <span className="text-xs text-muted-foreground">{ROTULO_SEM_LINK[i.sem_link]}</span>
              ) : (
                i.wa_me.map((href, n) => (
                  <Button key={href} asChild size="sm" variant="outline">
                    <a href={href} target="_blank" rel="noopener noreferrer">
                      {i.wa_me.length > 1 ? (n === 0 ? 'Enviar link' : 'Enviar código') : 'Enviar pelo WhatsApp'}
                    </a>
                  </Button>
                ))
              )}
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}

function Tabela({ pacientes }: { pacientes: LinhaPaciente[] }) {
  if (pacientes.length === 0) {
    return (
      <EmptyState
        icon="users"
        title="Nenhum paciente ativo"
        description="Cadastre um paciente a partir de um contato para ele aparecer aqui."
        action={<Button asChild variant="outline"><Link href="/fisio/pacientes">Ir para Pacientes</Link></Button>}
      />
    );
  }
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm" data-contract="fisio-painel-tabela">
        <thead>
          <tr className="border-b border-border text-left text-[11px] uppercase tracking-wider text-muted-foreground">
            <th scope="col" className="py-2 pr-3 font-medium">Paciente</th>
            <th scope="col" className="py-2 pr-3 font-medium">Adesão 7d</th>
            <th scope="col" className="py-2 pr-3 font-medium">Última dor</th>
            <th scope="col" className="py-2 pr-3 font-medium">Último registro</th>
            <th scope="col" className="py-2 pr-3 font-medium">Nível</th>
            <th scope="col" className="py-2 font-medium">Sequência</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {pacientes.map((p) => (
            <tr key={p.id}>
              <td className="py-2 pr-3">
                <Link href={`/fisio/pacientes/${p.id}`} className="font-medium hover:underline">{p.nome ?? 'Contato sem nome'}</Link>
                <span className="block text-xs text-muted-foreground">
                  {p.programa_ativo ? `meta ${p.sessions_per_week}× por semana` : 'sem programa ativo'}
                </span>
              </td>
              <td className="py-2 pr-3">
                {p.adesao_7d === null ? (
                  <span className="font-mono text-muted-foreground">—</span>
                ) : (
                  <span className="flex items-center gap-2">
                    <span aria-hidden="true" className="h-1.5 w-16 overflow-hidden rounded-full bg-muted">
                      <span className="block h-full rounded-full bg-success" style={{ width: `${Math.min(100, Math.max(0, p.adesao_7d))}%` }} />
                    </span>
                    <span className="font-mono tabular-nums">{p.adesao_7d}%</span>
                  </span>
                )}
              </td>
              <td className="py-2 pr-3 font-mono tabular-nums">{p.ultima_dor ?? '—'}</td>
              <td className="py-2 pr-3 font-mono tabular-nums">{dataCurta(p.ultimo_registro)}</td>
              <td className="py-2 pr-3 font-mono tabular-nums">{p.nivel}</td>
              <td className="py-2 font-mono tabular-nums">
                {p.sequencia} {p.sequencia === 1 ? 'dia' : 'dias'}
                {p.em_pausa && <Badge variant="outline" className="ml-2">em pausa</Badge>}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

const horaCurta = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

/** "Agenda de hoje" do protótipo (`Main.dc.html` §agenda): as sessões do profissional logado. */
function AgendaDeHoje({ itens }: { itens: Atendimento[] }) {
  return (
    <Card data-contract="fisio-painel-agenda-hoje">
      <CardContent className="flex flex-col gap-3 p-4">
        <div className="flex items-center justify-between gap-2">
          <h2 className="text-base font-semibold">Agenda de hoje</h2>
          <Button variant="ghost" size="sm" asChild><Link href="/fisio/agenda">Abrir agenda</Link></Button>
        </div>
        {itens.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhuma sessão marcada para você hoje.</p>
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {itens.map((a) => (
              <li key={a.id} className="flex flex-wrap items-center gap-3 py-2 text-sm">
                <span className="w-12 font-mono tabular-nums">{horaCurta(a.inicio)}</span>
                <Link href={`/fisio/pacientes/${a.patient_id}`} className="min-w-0 flex-1 truncate font-medium hover:underline">{a.paciente}</Link>
                {a.tipo && <span className="text-muted-foreground">{a.tipo}</span>}
                <Badge variant="outline">{ROTULO_STATUS[a.status] ?? a.status}</Badge>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

export default function FisioPainel({ regras, kpis, atencao, pacientes, envios_falhos, agenda_hoje }: Props) {
  const semRegistro = kpis !== undefined && kpis.checkins_7d === 0 && (pacientes?.length ?? 0) > 0;
  return (
    <>
      <FisioAreaHeader active="painel"
        title="Painel da fisioterapia"
        subtitle="Agenda do dia, adesão, dor e quem precisa de atenção."
        actions={<Button variant="outline" asChild><Link href="/fisio/pacientes?novo=1">Novo paciente</Link></Button>}
      />
      <div data-screen-label="Fisio · Painel" className="mx-auto flex w-full max-w-7xl flex-col gap-4 p-4">
        <Deferred data="kpis" fallback={<Skeleton className="h-28 w-full" />}>
          {kpis ? <PainelKpis kpis={kpis} /> : <span />}
        </Deferred>

        {semRegistro && (
          <p className="rounded-lg border border-border bg-muted/40 p-3 text-sm text-muted-foreground" data-contract="fisio-painel-sem-registro">
            Nenhum paciente registrou o dia nos últimos 7 dias. Os números de adesão e dor aparecem quando os check-ins do portal chegarem.
          </p>
        )}

        <Deferred data="agenda_hoje" fallback={<Skeleton className="h-24 w-full" />}>
          <AgendaDeHoje itens={agenda_hoje ?? []} />
        </Deferred>

        <Deferred data="envios_falhos" fallback={null}>
          <EnviosFalhos itens={envios_falhos ?? []} />
        </Deferred>

        <Deferred data="atencao" fallback={<Skeleton className="h-40 w-full" />}>
          <div className="grid gap-4 lg:grid-cols-2">
            <Fila
              titulo="Alerta"
              descricao={`Sinal de alerta, dor ≥ ${regras.limiar_dor_padrao} (ou o limiar do programa) ou dor que subiu ${regras.subida_minima_dor}+ pontos.`}
              itens={atencao ?? []}
              regras={regras}
              eixo="clinico"
              vazio="Nenhum alerta no momento"
            />
            <Fila
              titulo="Risco de abandono"
              descricao={`Programa ativo e ${regras.dias_sem_registro} dias ou mais sem registro.`}
              itens={atencao ?? []}
              regras={regras}
              eixo="abandono"
              vazio="Todos registraram nos últimos dias"
            />
          </div>
        </Deferred>

        <Card>
          <CardContent className="flex flex-col gap-3 p-4">
            <h2 className="text-base font-semibold">Pacientes</h2>
            <Deferred data="pacientes" fallback={<Skeleton className="h-40 w-full" />}>
              <Tabela pacientes={pacientes ?? []} />
            </Deferred>
          </CardContent>
        </Card>
      </div>
    </>
  );
}

FisioPainel.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
