// Ponto/Mobile — REP-P (celular): o colaborador bate o ponto pelo próprio aparelho.
// Forma: prototipo-ui/cowork/Wagner/ponto-mobile.jsx (BaterPonto). A moldura de Android e o
// "Simular condição de campo" do protótipo são andaime da demonstração — aqui o aparelho É o
// celular do colaborador, e o GPS é o real (navigator.geolocation). RUNBOOK-mobile.md §4.
//
// SEM BIOMETRIA (ADR 0383): nenhuma câmera, nenhuma imagem. Anti-fraude no servidor
// (MobileMarcacaoService): GPS acima do limite RECUSA, relógio fora do limite RECUSA, geofence
// SINALIZA. A tela nunca gera NSR — ele vem na resposta.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { CalendarCheck, Clock, FileText, Info, RefreshCw, UserPlus } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { FormGrid, FormSection } from '@/Components/ui/form-section';
import { Segmented } from '@/Components/ui/segmented';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import MeuEspelho, { type LinhaEspelho, type TotaisEspelho } from './_components/MeuEspelho';
import Justificar from './_components/Justificar';
import CienciaEspelho, { type CienciaEstado } from './_components/CienciaEspelho';

interface MarcacaoHoje { id: string; nsr: number; tipo: string; hora: string | null; revisar: boolean }

interface Props {
  colaborador: { nome: string; matricula: string | null } | null;
  marcacoes_hoje: MarcacaoHoje[];
  hoje: string;
  mes: string;
  totais?: TotaisEspelho | null; // Inertia::defer
  linhas?: LinhaEspelho[]; // Inertia::defer
  /** US-PONTO-020: último mês fechado e a ciência do colaborador. Inertia::defer. */
  ciencia_espelho?: CienciaEstado | null;
  tipos: Array<{ value: string; label: string }>;
  /** `ponto.access` (ou papel admin/rh/gestor): mostra o cabeçalho do módulo. */
  pode_ver_modulo: boolean;
  limites: { accuracy_max: number; drift_max: number; aceita_offline?: boolean };
}

const TELAS = [
  { value: 'bater', label: 'Bater ponto', titulo: 'Ponto' },
  { value: 'espelho', label: 'Meu espelho', titulo: 'Meu espelho' },
  { value: 'justificar', label: 'Justificar', titulo: 'Justificar' },
] as const;

const TIPOS = [
  { id: 'ENTRADA', label: 'Entrada', hint: 'início da jornada' },
  { id: 'ALMOCO_INICIO', label: 'Saída almoço', hint: 'intervalo' },
  { id: 'ALMOCO_FIM', label: 'Retorno almoço', hint: 'volta do intervalo' },
  { id: 'SAIDA', label: 'Saída', hint: 'fim da jornada' },
] as const;

type Gps =
  | { estado: 'buscando' }
  | { estado: 'indisponivel'; motivo: string }
  | { estado: 'ok'; lat: number; lng: number; accuracy: number };

function getCsrfToken(): string {
  return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

/** Identifica o APARELHO (não a pessoa): uuid local → `dispositivo_id = mobile:{uuid}` no servidor. */
function deviceUuid(): string {
  try {
    const k = 'ponto.device_uuid';
    const v = window.localStorage.getItem(k) ?? crypto.randomUUID();
    window.localStorage.setItem(k, v);
    return v;
  } catch {
    return crypto.randomUUID();
  }
}

/** Batida guardada no aparelho enquanto não há internet. A hora é a do aparelho; o gestor confere. */
interface Guardada { tipo: string; lat: number; lng: number; accuracy: number; device_uuid: string; timestamp_device: string; offline: true }
const FILA = 'ponto.fila_offline';
const lerFila = (): Guardada[] => { try { return JSON.parse(window.localStorage.getItem(FILA) ?? '[]') as Guardada[]; } catch { return []; } };
const gravarFila = (f: Guardada[]) => window.localStorage.setItem(FILA, JSON.stringify(f));
const enviarBatida = (corpo: object) => fetch('/ponto/mobile/marcar', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
  body: JSON.stringify(corpo),
});

const rotulo = (tipo: string) => TIPOS.find((t) => t.id === tipo)?.label ?? tipo;
const tipoSeguinte = (n: number): string => (TIPOS[Math.min(n, 3)] ?? TIPOS[0]).id;

function BaterPonto({ marcacoesIniciais, limites }: { marcacoesIniciais: MarcacaoHoje[]; limites: Props['limites'] }) {
  const [marcacoes, setMarcacoes] = useState(marcacoesIniciais);
  const [agora, setAgora] = useState(() => new Date());
  const [gps, setGps] = useState<Gps>({ estado: 'buscando' });
  const [enviando, setEnviando] = useState(false);
  const form = useForm({ tipo: tipoSeguinte(marcacoesIniciais.length) });

  useEffect(() => {
    const t = setInterval(() => setAgora(new Date()), 1000);
    return () => clearInterval(t);
  }, []);

  const localizar = () => {
    if (!('geolocation' in navigator)) {
      setGps({ estado: 'indisponivel', motivo: 'Este aparelho não informa a localização.' });
      return;
    }
    setGps({ estado: 'buscando' });
    navigator.geolocation.getCurrentPosition(
      (p) => setGps({ estado: 'ok', lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }),
      () => setGps({ estado: 'indisponivel', motivo: 'Localização negada — libere o GPS para este site e tente de novo.' }),
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    );
  };
  useEffect(localizar, []);

  const [fila, setFila] = useState<Guardada[]>(lerFila);
  const entrou = (m: { id: string; nsr: number; tipo: string; momento: string; revisar: boolean }) =>
    setMarcacoes((ms) => (ms.some((x) => x.id === m.id) ? ms : [...ms, { id: m.id, nsr: m.nsr, tipo: m.tipo, hora: new Date(m.momento).toTimeString().slice(0, 5), revisar: m.revisar }]));
  // Sobe na ordem em que foram batidas; sem internet ainda, para e tenta na próxima conexão.
  const subirFila = async () => {
    for (const b of lerFila()) {
      let r: Response;
      try { r = await enviarBatida(b); } catch { return; }
      if (r.status >= 500 || r.status === 419 || r.status === 401) return;
      const j = await r.json().catch(() => ({}));
      if (r.status === 201) entrou(j.marcacao);
      else toast.error(j.mensagem ?? 'Uma marcação guardada não foi aceita. Peça o ajuste ao gestor.');
      const resto = lerFila().filter((x) => x.timestamp_device !== b.timestamp_device);
      gravarFila(resto);
      setFila(resto);
    }
  };
  useEffect(() => {
    void subirFila();
    window.addEventListener('online', subirFila);
    return () => window.removeEventListener('online', subirFila);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Espelha a regra do servidor para não deixar tentar — quem decide continua sendo o servidor (422).
  const bloqueio =
    gps.estado === 'buscando' ? 'Buscando sua localização…'
      : gps.estado === 'indisponivel' ? gps.motivo
      : gps.accuracy > limites.accuracy_max ? 'Sinal de GPS fraco — aproxime-se de área aberta'
      : null;

  async function bater(e: FormEvent) {
    e.preventDefault();
    if (gps.estado !== 'ok' || bloqueio || enviando) return;
    setEnviando(true);
    try {
      const batida = {
        tipo: form.data.tipo, lat: gps.lat, lng: gps.lng, accuracy: gps.accuracy,
        device_uuid: deviceUuid(), timestamp_device: new Date().toISOString(),
      };
      let r: Response;
      try {
        r = await enviarBatida(batida);
      } catch {
        if (!limites.aceita_offline) { toast.error('Sem internet. A marcação não foi registrada.'); return; }
        const f = [...lerFila(), { ...batida, offline: true as const }];
        gravarFila(f);
        setFila(f);
        form.setData('tipo', tipoSeguinte(marcacoes.length + f.length));
        toast.success('Sem internet: marcação guardada no aparelho. Ela sobe sozinha e o gestor confere.');
        return;
      }
      const j = await r.json().catch(() => ({}));
      if (r.status !== 201) {
        toast.error(j.mensagem ?? 'Não foi possível registrar a marcação.');
        return;
      }
      const m = j.marcacao;
      entrou(m);
      form.setData('tipo', tipoSeguinte(marcacoes.length + 1));
      toast.success(`Marcação registrada · NSR ${m.nsr} · hash ${String(m.hash_trunc).slice(0, 8)}${m.revisar ? ' · foi para revisão' : ''}`);
    } finally {
      setEnviando(false);
    }
  }

  return (
    <Stack asChild gap={4} className="mx-auto w-full max-w-md">
    <form onSubmit={bater}>
      <div className="text-center" data-contract="repp-relogio">
        <p className="text-xs text-muted-foreground">agora</p>
        <p className="font-mono text-4xl font-semibold tabular-nums">{agora.toLocaleTimeString('pt-BR')}</p>
        <p className="text-xs text-muted-foreground">{agora.toLocaleDateString('pt-BR', { dateStyle: 'full' })}</p>
      </div>

      <Inline data-contract="repp-gps" justify="between" gap={3} className="rounded-md border p-3 text-sm">
        <span aria-live="polite">{gps.estado === 'ok' ? `GPS ±${gps.accuracy}m` : gps.estado === 'buscando' ? 'Buscando GPS…' : 'GPS indisponível'}</span>
        <Button type="button" variant="ghost" size="sm" className="min-h-11" onClick={localizar}>Atualizar local</Button>
      </Inline>

      <FormSection title="Tipo de marcação">
        <FormGrid>
          <Grid data-contract="repp-tipos" cols={2} gap={2}>
            {TIPOS.map((t) => (
              <Button key={t.id} type="button" variant={form.data.tipo === t.id ? 'default' : 'outline'}
                className="h-auto min-h-11 flex-col items-start py-2" aria-pressed={form.data.tipo === t.id}
                onClick={() => form.setData('tipo', t.id)}>
                <span>{t.label}</span>
                <small className="font-normal opacity-80">{t.hint}</small>
              </Button>
            ))}
          </Grid>
        </FormGrid>
      </FormSection>

      <Button type="submit" className="min-h-11" disabled={!!bloqueio || enviando} aria-busy={enviando} title={bloqueio ?? ''}>
        {enviando ? 'Registrando…' : `Bater ponto — ${rotulo(form.data.tipo)}`}
      </Button>
      {bloqueio && <p role="status" className="text-sm text-warning">{bloqueio}</p>}
      {fila.length > 0 && <p role="status" className="text-sm">{fila.length === 1 ? '1 marcação guardada' : `${fila.length} marcações guardadas`} neste aparelho, esperando internet. Não limpe os dados do navegador.</p>}

      <section data-contract="repp-hoje" aria-label="Hoje">
        <h3 className="mb-2 text-sm font-medium">Hoje</h3>
        {marcacoes.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma marcação registrada hoje.</p>}
        <ul className="divide-y">
          {marcacoes.map((m) => (
            <Inline asChild key={m.id} align="baseline" gap={3} className="py-2 text-sm">
              <li>
                <b className="font-mono tabular-nums">{m.hora}</b>
                <span>{rotulo(m.tipo)}</span>
                <small className="ml-auto text-muted-foreground">NSR {m.nsr}{m.revisar ? ' · fora da área' : ''}</small>
              </li>
            </Inline>
          ))}
        </ul>
      </section>
      <p className="text-xs text-muted-foreground">Marcação imutável (Portaria MTP 671/2021). Correção só por intercorrência.</p>
    </form>
    </Stack>
  );
}

/**
 * Estado vazio de quem abre o REP-P sem cadastro de ponto (UC-REPP-04). A regra não muda — sem
 * cadastro não se bate ponto (o servidor devolve 403) —; o que muda é que a tela diz POR QUÊ, o
 * que ela faz quando há cadastro, e oferece o próximo passo de cada perfil. Antes era um ícone e
 * duas frases, e o smoke de produção (usuário gestor, sem cadastro) lia isso como tela quebrada.
 */
function SemCadastro({ podeVerModulo }: { podeVerModulo: boolean }) {
  return (
    <Card data-contract="repp-sem-cadastro">
      <CardContent className="p-4">
        <EmptyState
          icon="UserX"
          title="Você ainda não está cadastrado no controle de ponto"
          description={podeVerModulo
            ? 'Esta é a tela em que o colaborador bate o próprio ponto pelo celular. Seu usuário não tem cadastro de ponto nesta empresa, por isso não há o que bater aqui. Para usá-la, cadastre o usuário em Colaboradores; para acompanhar a equipe, use o Painel do Ponto.'
            : 'Esta é a tela em que você bate o seu ponto pelo celular. Seu usuário ainda não tem cadastro de ponto nesta empresa. Peça ao RH para cadastrar você e depois recarregue esta página.'}
          action={
            <Inline gap={2} justify="center" wrap>
              {podeVerModulo ? (
                <>
                  <Button asChild className="min-h-11">
                    <Link href="/ponto/colaboradores"><UserPlus aria-hidden /> Cadastrar em Colaboradores</Link>
                  </Button>
                  <Button asChild variant="outline" className="min-h-11">
                    <Link href="/ponto">Ir ao Painel do Ponto</Link>
                  </Button>
                </>
              ) : (
                <>
                  <Button type="button" className="min-h-11" onClick={() => router.reload()}>
                    <RefreshCw aria-hidden /> Já fui cadastrado — recarregar
                  </Button>
                  <Button asChild variant="outline" className="min-h-11">
                    <Link href="/home">Voltar ao início</Link>
                  </Button>
                </>
              )}
            </Inline>
          }
        />
        <section aria-label="O que esta tela faz" className="mx-auto max-w-md border-t pt-4">
          <p className="mb-2 text-xs font-medium text-muted-foreground">Com o cadastro feito, aqui você:</p>
          <ul className="space-y-2 text-sm">
            <Inline asChild align="start" gap={2}><li><Clock size={16} aria-hidden className="mt-0.5 shrink-0 text-muted-foreground" /> bate entrada, almoço e saída com a localização do celular;</li></Inline>
            <Inline asChild align="start" gap={2}><li><CalendarCheck size={16} aria-hidden className="mt-0.5 shrink-0 text-muted-foreground" /> confere o seu espelho do mês e dá ciência do mês fechado;</li></Inline>
            <Inline asChild align="start" gap={2}><li><FileText size={16} aria-hidden className="mt-0.5 shrink-0 text-muted-foreground" /> justifica uma falta ou esquecimento para o gestor aprovar.</li></Inline>
          </ul>
        </section>
      </CardContent>
    </Card>
  );
}

export default function Mobile({ colaborador, marcacoes_hoje, hoje, mes, totais, linhas, ciencia_espelho, tipos, limites, pode_ver_modulo }: Props) {
  const [tela, setTela] = useState<string>('bater');
  const titulo = TELAS.find((t) => t.value === tela)?.titulo ?? 'Ponto';
  const nota = (
    <Alert role="note" className="border-info/25 bg-info/5" data-contract="repp-nota-regras">
      <Info aria-hidden />
      <AlertTitle>REP-P — o aparelho do colaborador</AlertTitle>
      {/* Texto dentro de <p>: o AlertDescription é GRID, e texto solto nele faz de cada filho
          uma linha — em produção cada <b> (GPS, relógio, geofence) quebrava sozinho. */}
      <AlertDescription>
        <p>
          Mesma regra do balcão: a marcação nasce imutável, com NSR e hash. O que muda é o contexto — <b>GPS</b> com
          precisão máxima de {limites.accuracy_max}m, <b>relógio</b> do aparelho conferido contra o servidor
          ({limites.drift_max}s) e <b>geofence</b> que sinaliza em vez de recusar.
        </p>
      </AlertDescription>
    </Alert>
  );

  return (
    <>
      {/* Mesmo container das outras telas do Ponto (Escalas, Aprovações, Painel…): sem ele o
          header e o conteúdo ocupavam a largura inteira da janela. */}
      <Stack gap={4} className="ponto-root mx-auto w-full max-w-7xl p-6">
        {pode_ver_modulo && <PontoAreaHeader active="mobile" />}

        {colaborador !== null && nota}

        {colaborador === null ? (
          <SemCadastro podeVerModulo={pode_ver_modulo} />
        ) : (
          <Card>
            <CardContent className="p-4">
              <Stack gap={4}>
              <Inline align="start" justify="between" gap={3}>
                <div>
                  <p className="font-semibold">{titulo}</p>
                  <p className="text-xs text-muted-foreground">
                    {colaborador.nome}{colaborador.matricula ? ` · matrícula ${colaborador.matricula}` : ''}
                  </p>
                </div>
                <Badge variant="secondary">REP-P</Badge>
              </Inline>
              <Segmented aria-label="Tela do app" value={tela} onValueChange={setTela}
                options={TELAS.map((t) => ({ value: t.value, label: t.label }))} />
              {/* As 3 ficam montadas: trocar de tela não pode perder a batida recém-feita nem o GPS. */}
              <div className={tela === 'bater' ? undefined : 'hidden'}><BaterPonto marcacoesIniciais={marcacoes_hoje} limites={limites} /></div>
              <div className={tela === 'espelho' ? undefined : 'hidden'}><Stack gap={3}><CienciaEspelho estado={ciencia_espelho} /><MeuEspelho totais={totais} linhas={linhas} mes={mes} hoje={hoje} /></Stack></div>
              <div className={tela === 'justificar' ? undefined : 'hidden'}><Justificar tipos={tipos} hoje={hoje} /></div>
              </Stack>
            </CardContent>
          </Card>
        )}
        {/* Sem cadastro, a nota técnica vem DEPOIS do estado vazio: quem chega aqui sem cadastro
            precisa primeiro saber por que não há o que bater. */}
        {colaborador === null && nota}
      </Stack>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Mobile.layout = (page: ReactNode) => (
  <AppShellV2 title="REP-P (celular) · Ponto WR2" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'REP-P (celular)' }]}>{page}</AppShellV2>
);
