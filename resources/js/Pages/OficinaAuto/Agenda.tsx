// @memcofre tela=/oficina-auto/agenda module=OficinaAuto
// Agenda: os veículos marcados por dia, e a chegada que vira OS.
// Forma: prototipo-ui/cowork/Wagner/oficina-page.jsx §Agenda, aprovado [W] 2026-12-22.
// Contrato em Agenda.charter.md + Agenda.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-agenda.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronsUpDown, Plus } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Box, Grid, Inline, Stack } from '@/Components/layout';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { useNomeNoMenu } from '@/Components/cockpit/menu-por-ramo/menu';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import PlacaVeiculo from './ServiceOrders/_components/board/PlacaVeiculo';
import AcaoDialog from './_components/recursos/AcaoDialog';
import type { Acao } from './_components/recursos/campos';
import { duracao } from './_components/recursos/tipos';
import { ConfirmarAcaoDialog } from './_components/ConfirmarAcaoDialog';

interface Entrada {
  id: number;
  /** AAAA-MM-DD */
  dia: string;
  hora: string;
  vehicle_id: number;
  placa: string | null;
  veiculo: string | null;
  motivo: string | null;
  cliente: string | null;
  confirmado: boolean;
  /** Só com a função `equipe` ligada. */
  box?: string | null;
  mecanico_id?: number | null;
  mecanico?: string | null;
  duracao_min?: number | null;
}

interface VeiculoOpcao { id: number; placa: string; nome: string | null }

interface Props {
  /** AAAA-MM-DD, do servidor */
  hoje: string;
  pode_agir: boolean;
  pode_ver_veiculo: boolean;
  /** Boxes da oficina; null = função `equipe` desligada, sem box, mecânico, remarcar nem falta. */
  boxes?: string[] | null;
  entradas?: Entrada[];
  veiculos?: VeiculoOpcao[];
}

/** Valor do botão que junta as entradas de dias passados. */
const ATRASADAS = 'atrasadas';
const SEMANA = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

function comoData(iso: string): Date {
  const [a = 0, m = 1, d = 1] = iso.split('-').map(Number);
  return new Date(a, m - 1, d);
}
function somaDias(iso: string, n: number): string {
  const d = comoData(iso);
  d.setDate(d.getDate() + n);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
const curta = (iso: string) => iso.slice(5).split('-').reverse().join('/');
const quantos = (n: number) => (n === 0 ? 'livre' : n === 1 ? '1 veículo' : `${n} veículos`);
const rotulo = (v: VeiculoOpcao) => (v.nome ? `${v.placa} · ${v.nome}` : v.placa);

function BotaoDoDia({ ativo, em, titulo, nota, onClick }: { ativo: boolean; em: string; titulo: string; nota: string; onClick: () => void }) {
  return (
    <Stack asChild className={cn('flex-[1_0_104px] gap-0.5 rounded-lg border px-3 py-2.5 text-left text-foreground', ativo ? 'border-primary bg-primary/10' : 'border-border hover:bg-muted')}>
      <button type="button" aria-pressed={ativo} onClick={onClick}>
        <span className="text-xs text-muted-foreground">{em}</span>
        <b className="whitespace-nowrap text-base font-semibold tabular-nums">{titulo}</b>
        <span className="text-xs text-muted-foreground">{nota}</span>
      </button>
    </Stack>
  );
}

function MarcarEntrada({ hoje, diaInicial, veiculos, onFechar, onMarcada }: {
  hoje: string; diaInicial: string; veiculos: VeiculoOpcao[] | undefined; onFechar: () => void; onMarcada: (dia: string) => void;
}) {
  const [veiculo, setVeiculo] = useState<VeiculoOpcao | null>(null);
  const [dia, setDia] = useState(diaInicial);
  const [hora, setHora] = useState('08:00');
  const [motivo, setMotivo] = useState('');
  const [aberto, setAberto] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});

  const marcar = (e: FormEvent) => {
    e.preventDefault();
    if (!veiculo || enviando) return;
    setEnviando(true);
    router.post('/oficina-auto/agenda', { vehicle_id: veiculo.id, inicio: `${dia}T${hora}`, motivo }, {
      preserveScroll: true,
      preserveState: true,
      only: ['entradas', 'flash', 'errors'],
      onSuccess: () => onMarcada(dia),
      onError: (x) => setErros(x),
      onFinish: () => setEnviando(false),
    });
  };
  const erro = Object.values(erros)[0];

  return (
    <Inline asChild wrap align="end" gap={3} className="mb-3 rounded-lg border border-border bg-muted/40 p-3">
      <form onSubmit={marcar} aria-label="Marcar entrada">
        <Stack className="flex-[1_1_220px] gap-1">
          <Label htmlFor="agenda-veiculo">Veículo</Label>
          <Popover open={aberto} onOpenChange={setAberto}>
            <PopoverTrigger asChild>
              <Button id="agenda-veiculo" type="button" size="sm" variant="outline" role="combobox" aria-expanded={aberto} aria-invalid={!!erros.vehicle_id} disabled={!veiculos} className="w-full justify-between font-normal">
                <span className="min-w-0 overflow-hidden text-ellipsis">{veiculo ? rotulo(veiculo) : veiculos ? 'Escolha' : 'Carregando…'}</span>
                <ChevronsUpDown className="size-4 shrink-0 opacity-50" />
              </Button>
            </PopoverTrigger>
            <PopoverContent className="w-[var(--radix-popover-trigger-width)] min-w-64 p-0" align="start">
              <Command>
                <CommandInput placeholder="Buscar por placa ou modelo" />
                <CommandList>
                  <CommandEmpty>
                    Nenhum veículo encontrado. <Link href="/oficina-auto/veiculos/create" className="underline">Cadastrar veículo</Link>
                  </CommandEmpty>
                  <CommandGroup>
                    {(veiculos ?? []).map((v) => (
                      <CommandItem key={v.id} value={`${rotulo(v)} ${v.id}`} onSelect={() => { setVeiculo(v); setAberto(false); }}>{rotulo(v)}</CommandItem>
                    ))}
                  </CommandGroup>
                </CommandList>
              </Command>
            </PopoverContent>
          </Popover>
        </Stack>
        <Stack className="flex-[0_0_150px] gap-1">
          <Label htmlFor="agenda-dia">Dia</Label>
          <Input id="agenda-dia" type="date" required min={hoje} value={dia} aria-invalid={!!erros.inicio} onChange={(e) => setDia(e.target.value)} />
        </Stack>
        <Stack className="flex-[0_0_110px] gap-1">
          <Label htmlFor="agenda-hora">Hora</Label>
          <Input id="agenda-hora" type="time" required value={hora} aria-invalid={!!erros.inicio} onChange={(e) => setHora(e.target.value)} />
        </Stack>
        <Stack className="flex-[1_1_220px] gap-1">
          <Label htmlFor="agenda-motivo">Motivo</Label>
          <Input id="agenda-motivo" maxLength={500} value={motivo} aria-invalid={!!erros.motivo} onChange={(e) => setMotivo(e.target.value)} placeholder="Revisão, barulho, troca de peça" />
        </Stack>
        <Inline gap={2}>
          <Button type="submit" disabled={!veiculo || enviando}>Marcar</Button>
          <Button type="button" variant="ghost" onClick={onFechar}>Fechar</Button>
        </Inline>
        {erro ? <p role="alert" className="basis-full text-sm text-destructive-fg">{erro}</p> : null}
      </form>
    </Inline>
  );
}

const CORPO = 'w-full min-w-0 flex-1 grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-1.5 rounded-md p-3 text-left text-[13px] text-foreground md:grid-cols-[48px_92px_minmax(0,1.6fr)_minmax(0,1fr)_160px] md:gap-x-3.5';

function Linha({ e, comDia, verVeiculo, acoes }: { e: Entrada; comDia: boolean; verVeiculo: boolean; acoes: ReactNode }) {
  const corpo = (
    <>
      <span className="font-mono text-sm font-semibold tabular-nums">
        {comDia ? <span className="block text-xs font-normal text-muted-foreground">{curta(e.dia)}</span> : null}
        {e.hora}
      </span>
      <span className="justify-self-start">{e.placa ? <PlacaVeiculo placa={e.placa} /> : null}</span>
      <span className="min-w-0 break-words max-md:col-span-2">
        <b className="font-semibold underline-offset-[3px] group-hover:underline">{e.veiculo ?? (e.placa ? 'Veículo' : 'Sem veículo')}</b>
        {e.motivo ? <span className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{e.motivo}</span> : null}
        {e.box || e.mecanico ? <span className="mt-0.5 block text-xs text-foreground">{[e.box, e.mecanico, e.duracao_min ? duracao(e.duracao_min) : null].filter(Boolean).join(' · ')}</span> : null}
      </span>
      <span className="min-w-0 break-words max-md:col-span-2">{e.cliente ?? 'Sem cliente'}</span>
      <span className={cn('max-md:col-span-2', e.confirmado ? 'text-success-fg' : 'text-muted-foreground')}>{e.confirmado ? 'Confirmado' : 'Esperando confirmação'}</span>
    </>
  );
  return (
    <Inline asChild gap={3} className="border-b border-border/60 last:border-b-0 max-lg:flex-col max-lg:items-stretch max-lg:gap-0 lg:pr-3">
      <li data-testid={`entrada-${e.id}`}>
        {verVeiculo && e.placa
          ? <Grid asChild className={cn('group', CORPO)}><Link href={`/oficina-auto/veiculos/${e.vehicle_id}`}>{corpo}</Link></Grid>
          : <Grid className={CORPO}>{corpo}</Grid>}
        {acoes ? <Inline gap={2} className="flex-none max-lg:flex-wrap justify-end max-lg:justify-start max-lg:px-3 max-lg:pb-3 lg:min-w-[236px]">{acoes}</Inline> : null}
      </li>
    </Inline>
  );
}

export default function AgendaDaOficina({ hoje, pode_agir, pode_ver_veiculo, entradas, veiculos, boxes = null }: Props) {
  const [dia, setDia] = useState(hoje);
  const [marcando, setMarcando] = useState(false);
  const [ocupada, setOcupada] = useState<number | null>(null);
  const [cancelando, setCancelando] = useState<Entrada | null>(null);
  const [acao, setAcao] = useState<Acao | null>(null);

  const todas = entradas ?? [];
  const porDia = (d: string) => todas.filter((e) => e.dia === d);
  const atrasadas = todas.filter((e) => e.dia < hoje);
  const semana = Array.from({ length: 7 }, (_, i) => somaDias(hoje, i));
  // Depois da semana, só os dias que têm entrada (e o escolhido no formulário).
  const adiante = [...new Set([...todas.map((e) => e.dia), dia])].filter((d) => d !== ATRASADAS && d > (semana[6] ?? hoje)).sort();
  // A última atrasada foi resolvida: o botão dela some, e a tela volta para hoje.
  const escolhido = dia === ATRASADAS && entradas && atrasadas.length === 0 ? hoje : dia;
  const lista = escolhido === ATRASADAS ? atrasadas : porDia(escolhido);
  const chegaAgora = escolhido === ATRASADAS || escolhido === hoje;

  const pedir = (e: Entrada, acao: 'confirmar' | 'cancelar') => {
    setOcupada(e.id);
    router.post(`/oficina-auto/agenda/${e.id}/${acao}`, {}, {
      preserveScroll: true,
      preserveState: true,
      only: ['entradas', 'flash', 'errors'],
      onFinish: () => setOcupada(null),
    });
  };

  const reservar = (e: Entrada): Acao => ({
    titulo: 'Box e mecânico', descricao: `${e.placa ?? 'Veículo'}, ${curta(e.dia)} às ${e.hora}. Dois carros não ficam no mesmo box ou mecânico na mesma hora.`,
    confirmar: 'Reservar', url: `agenda/${e.id}/reservar`,
    campos: [
      (boxes ?? []).length > 0
        ? { nome: 'box_label', rotulo: 'Box', tipo: 'lista', meia: true, inicial: e.box ?? '', opcoes: (boxes ?? []).map((b) => ({ valor: b, nome: b })) }
        : { nome: 'box_label', rotulo: 'Box', tipo: 'texto', max: 50, meia: true, inicial: e.box ?? '' },
      { nome: 'duracao_min', rotulo: 'Tempo, em minutos', tipo: 'inteiro', max: 1440, meia: true, inicial: String(e.duracao_min ?? 60) },
      { nome: 'mecanico_id', rotulo: 'Mecânico', tipo: 'busca', busca: 'usuario', inicial: e.mecanico_id ? { id: e.mecanico_id, nome: e.mecanico ?? '' } : null },
    ],
  });
  const remarcar = (e: Entrada): Acao => ({
    titulo: 'Remarcar', descricao: `${e.placa ?? 'Veículo'} estava em ${curta(e.dia)} às ${e.hora}. O cliente não é avisado.`, confirmar: 'Remarcar', url: `agenda/${e.id}/remarcar`,
    campos: [{ nome: 'dia', rotulo: 'Novo dia', tipo: 'data', obrigatorio: true, meia: true, inicial: e.dia < hoje ? hoje : e.dia }, { nome: 'hora', rotulo: 'Hora', tipo: 'hora', obrigatorio: true, meia: true, inicial: e.hora }],
    corpo: (v) => ({ inicio: `${String(v.dia)}T${String(v.hora)}` }),
    aoTerminar: () => { if (escolhido === ATRASADAS) setDia(hoje); },
  });
  const naoVeio = (e: Entrada): Acao => ({ titulo: 'O cliente não veio?', descricao: `${e.placa ?? 'O veículo'} sai da agenda e a falta fica registrada.`, confirmar: 'Registrar falta', url: `agenda/${e.id}/falta` });

  return (
    <>
      <Head title="Agenda · Oficina Auto" />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader
          title={useNomeNoMenu('Oficina Auto')}
          actions={<PageHeaderPrimary label="Nova OS" href="/oficina-auto/ordens-servico/create" />}
          below={<ModuleTabs modulo="Oficina Auto" />}
        />
        <Box className="min-h-0 flex-1 overflow-y-auto px-6 pb-6 pt-4 max-md:px-4">
          <DeferredComErro data="entradas" fallback={<Skeleton className="h-80 w-full" />} titulo="Não foi possível carregar a agenda.">
            <Inline role="group" aria-label="Dias" gap={2} className="items-stretch overflow-x-auto p-0.5 pb-1.5 [scrollbar-width:thin]">
              {atrasadas.length > 0 ? (
                <BotaoDoDia ativo={escolhido === ATRASADAS} em="Dias passados" titulo="Não vieram" nota={quantos(atrasadas.length)} onClick={() => setDia(ATRASADAS)} />
              ) : null}
              {[...semana, ...adiante].map((d) => (
                <BotaoDoDia key={d} ativo={escolhido === d} em={d === hoje ? 'Hoje' : SEMANA[comoData(d).getDay()] ?? ''} titulo={curta(d)} nota={quantos(porDia(d).length)} onClick={() => setDia(d)} />
              ))}
            </Inline>

            <Inline justify="between" gap={3} className="mb-2.5 mt-7">
              <h2 className="text-base font-semibold tracking-tight text-foreground">
                {escolhido === ATRASADAS ? 'Marcados que não chegaram' : escolhido === hoje ? 'Chegam hoje' : `Chegam em ${curta(escolhido)}`}
              </h2>
              {pode_agir ? <Button size="sm" variant="outline" onClick={() => setMarcando(true)}><Plus className="size-3.5" />Marcar entrada</Button> : null}
            </Inline>

            {marcando ? (
              <MarcarEntrada
                hoje={hoje}
                diaInicial={escolhido === ATRASADAS ? hoje : escolhido}
                veiculos={veiculos}
                onFechar={() => setMarcando(false)}
                onMarcada={(d) => { setMarcando(false); setDia(d); }}
              />
            ) : null}

            {lista.length > 0 ? (
              <ul className="rounded-lg border border-border bg-card" aria-label="Entradas marcadas">
                {lista.map((e) => (
                  <Linha
                    key={e.id}
                    e={e}
                    comDia={escolhido === ATRASADAS}
                    verVeiculo={pode_ver_veiculo}
                    acoes={!pode_agir ? null : (
                      <>
                        {chegaAgora ? (
                          <Button size="sm" variant="outline" asChild><Link href={`/oficina-auto/ordens-servico/create?agendamento=${e.id}`}>Chegou, abrir OS</Link></Button>
                        ) : (
                          <Button size="sm" variant="outline" disabled={e.confirmado || ocupada !== null} onClick={() => pedir(e, 'confirmar')}>Confirmar</Button>
                        )}
                        {boxes === null ? null : (
                          <>
                            <Button size="sm" variant="ghost" onClick={() => setAcao(reservar(e))}>Box</Button>
                            <Button size="sm" variant="ghost" onClick={() => setAcao(remarcar(e))}>Remarcar</Button>
                            {escolhido === ATRASADAS ? <Button size="sm" variant="ghost" onClick={() => setAcao(naoVeio(e))}>Não veio</Button> : null}
                          </>
                        )}
                        <Button size="sm" variant="ghost" disabled={ocupada !== null} onClick={() => setCancelando(e)}>Cancelar</Button>
                      </>
                    )}
                  />
                ))}
              </ul>
            ) : (
              <Box className="mx-auto my-6 max-w-sm text-center text-sm text-muted-foreground">
                <b className="text-base font-semibold text-foreground">Dia livre</b>
                <p className="mt-1.5">Nenhum veículo marcado para {escolhido === hoje ? 'hoje' : curta(escolhido)}.</p>
              </Box>
            )}
          </DeferredComErro>
        </Box>
      </Stack>

      <AcaoDialog acao={acao} onFechar={() => setAcao(null)} onFeito={() => router.reload({ only: ['entradas'] })} />
      <ConfirmarAcaoDialog
        aberto={cancelando !== null}
        titulo="Cancelar esta entrada?"
        descricao={cancelando ? `${cancelando.placa ?? 'O veículo'} sai da agenda de ${curta(cancelando.dia)} às ${cancelando.hora}. O cliente não é avisado.` : ''}
        confirmar="Cancelar entrada"
        destrutivo
        largo
        onConfirmar={() => { if (cancelando) pedir(cancelando, 'cancelar'); setCancelando(null); }}
        onFechar={() => setCancelando(null)}
      />
    </>
  );
}

AgendaDaOficina.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
