// @memcofre
//   tela: /terapia-ocupacional/p/{token}
//   module: TerapiaOcupacional
//   stories: US-TO-004, US-TO-005 (UC-TOD-01..05)
//   permissao: pública (sem login) — mesmos portões do portal do Fisio (token, PIN, consentimento) + plano com TO
//
// Tela da terapia ocupacional no app do paciente, aberta pelo cartão do portal do Fisio. Mobile-first, fora do
// AppShellV2 (o paciente não tem conta). Primeiro o termo de telessaúde (Res. COFFITO 619/2025): sem ele aceito,
// o diário não abre. Depois o diário de pacing: energia e dor de 0 a 10 e blocos de atividade por período do dia,
// contra a cota combinada com a TO. Nada clínico aparece antes do PIN e do consentimento (servidor).
import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, BatteryMedium, CheckCircle2, ShieldCheck } from 'lucide-react';
import { Stack, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import { dataBR, quandoBR } from '../_components/tipos';
import {
  ROTULO_MODALIDADE,
  errosDoLaravel,
  postar,
  type LancamentoPacing,
  type PainelPacing,
  type TermoTelessaude,
} from '../_components/pacing';

interface Props {
  token: string;
  portal: string;
  erro: 'link_invalido' | 'pin_pendente' | 'consentimento_pendente' | 'indisponivel' | null;
  hoje?: string;
  termo?: TermoTelessaude | null;
  pacing?: PainelPacing;
  lancamentos?: LancamentoPacing[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';

function Moldura({ titulo, portal, children }: { titulo: string; portal: string; children: ReactNode }) {
  return (
    <Inline gap={0} justify="center" align="start" className="min-h-dvh bg-background text-foreground" data-screen-label="Terapia ocupacional · App do paciente">
      <Head title={titulo} />
      <Stack gap={5} className="min-h-dvh w-full max-w-md px-4 pt-6 pb-8" asChild>
        <main>
          <Inline gap={2} align="center" className="min-h-11 text-sm font-medium text-primary" asChild>
            <a href={portal}>
              <ArrowLeft className="size-4" aria-hidden="true" /> Voltar ao meu programa
            </a>
          </Inline>
          {children}
        </main>
      </Stack>
    </Inline>
  );
}

function Termo({ token, termo }: { token: string; termo: TermoTelessaude }) {
  const [nome, setNome] = useState('');
  const [papel, setPapel] = useState<'paciente' | 'representante'>('paciente');
  const [erros, setErros] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  const acao = termo.situacao === 'aceito' ? 'revogar' : 'aceitar';
  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    setEnviando(true);
    const r = await postar(`/terapia-ocupacional/p/${token}/termo`, { acao, nome, papel });
    setEnviando(false);
    if (r.status === 201) {
      router.reload();
      return;
    }
    setErros(r.status === 422 ? errosDoLaravel(r.json) : { nome: 'Não foi possível registrar agora. Tente de novo.' });
  };
  const ultimo = termo.eventos[termo.eventos.length - 1];

  return (
    <Stack gap={3} className={CARTAO} data-contract="to-app-termo" aria-labelledby="to-app-termo-titulo" asChild>
      <section>
        <h2 id="to-app-termo-titulo" className="text-lg font-semibold">Termo de telessaúde</h2>
        {termo.situacao === 'aceito' && ultimo ? (
          <Inline gap={2} align="center" className="text-sm text-muted-foreground" asChild>
            <p>
              <CheckCircle2 className="size-4 text-success" aria-hidden="true" /> Aceito por {ultimo.nome} em {quandoBR(ultimo.em)}.
            </p>
          </Inline>
        ) : (
          <>
            <p className="text-sm text-muted-foreground">
              Sua terapeuta ocupacional ({termo.crefito}) pede o seu consentimento para acompanhar você a distância:{' '}
              {termo.modalidades.map((m) => ROTULO_MODALIDADE[m] ?? m).join(' e ').toLocaleLowerCase('pt-BR')}.
            </p>
            <p className="whitespace-pre-wrap rounded-md bg-muted p-3 text-sm">{termo.texto}</p>
            <p className="text-xs text-muted-foreground">Versão {termo.versao} · {termo.norma} · código {termo.hash}</p>
          </>
        )}
        <Stack gap={3} asChild>
          <form onSubmit={enviar}>
            <Stack gap={1}>
              <Label htmlFor="to-app-nome">Seu nome completo</Label>
              <Input id="to-app-nome" autoComplete="name" value={nome} onChange={(e) => setNome(e.target.value)} />
              {erros.nome && <p className="text-xs text-destructive">{erros.nome}</p>}
            </Stack>
            <Segmented
              aria-label="Quem está assinando"
              value={papel}
              onValueChange={(v) => setPapel(v === 'representante' ? 'representante' : 'paciente')}
              options={[
                { value: 'paciente', label: 'Sou o paciente' },
                { value: 'representante', label: 'Sou o representante legal' },
              ]}
            />
            <Button type="submit" variant={acao === 'revogar' ? 'outline' : 'default'} className="min-h-11" disabled={enviando || nome.trim().length < 3}>
              {acao === 'aceitar' ? 'Li e aceito' : 'Revogar meu consentimento'}
            </Button>
          </form>
        </Stack>
      </section>
    </Stack>
  );
}

function Escala({ id, rotulo, valor, onChange, baixo, alto }: { id: string; rotulo: string; valor: number; onChange: (v: number) => void; baixo: string; alto: string }) {
  return (
    <Stack gap={1}>
      <Inline justify="between" align="center">
        <Label htmlFor={id}>{rotulo}</Label>
        <span className="font-mono text-lg font-semibold tabular-nums">{valor}</span>
      </Inline>
      <input id={id} type="range" min={0} max={10} step={1} value={valor} onChange={(e) => onChange(Number(e.target.value))} className="h-11 w-full accent-primary" />
      <Inline justify="between" className="text-xs text-muted-foreground">
        <span>{baixo}</span>
        <span>{alto}</span>
      </Inline>
    </Stack>
  );
}
function Lancar({ token, hoje, pacing, lancamentos }: { token: string; hoje: string; pacing: PainelPacing; lancamentos: LancamentoPacing[] }) {
  const ontem = new Date(new Date(`${hoje}T12:00:00`).getTime() - 86400000).toISOString().slice(0, 10);
  const [dia, setDia] = useState(hoje);
  const [periodo, setPeriodo] = useState(pacing.periodos[0]?.periodo ?? 'manha');
  const atual = dia === hoje ? lancamentos.find((l) => l.periodo === periodo) : undefined;
  const [energia, setEnergia] = useState(atual?.energia ?? 5);
  const [dor, setDor] = useState(atual?.dor ?? 5);
  const [blocos, setBlocos] = useState(String(atual?.blocos ?? 0));
  const [nota, setNota] = useState(atual?.nota ?? '');
  const [erros, setErros] = useState<Record<string, string>>({});
  const [aviso, setAviso] = useState<string | null>(null);
  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    const r = await postar(`/terapia-ocupacional/p/${token}/pacing`, { dia, periodo, energia, dor, blocos: Number(blocos), nota: nota.trim() || null });
    if (r.status === 201) {
      setErros({});
      setAviso(r.json.alerta ? 'Anotado. Sua terapeuta ocupacional vai ver que ontem passou da cota e hoje o corpo cobrou.' : 'Anotado.');
      router.reload({ only: ['pacing', 'lancamentos'] });
      return;
    }
    setErros(r.status === 422 ? errosDoLaravel(r.json) : { periodo: 'Não foi possível anotar agora. Tente de novo.' });
  };

  return (
    <Stack gap={4} className={CARTAO} data-contract="to-app-lancar" aria-labelledby="to-app-lancar-titulo" asChild>
      <section>
        <h2 id="to-app-lancar-titulo" className="text-lg font-semibold">Como está o seu dia?</h2>
        {pacing.cota && (
          <p className="text-sm text-muted-foreground">
            Cota combinada: <span className="font-mono font-semibold tabular-nums text-foreground">{pacing.cota.blocos_dia}</span> blocos de {pacing.bloco_minutos} min por dia.
            {pacing.cota.orientacao ? ` ${pacing.cota.orientacao}` : ''}
          </p>
        )}
        <Stack gap={4} asChild>
          <form onSubmit={enviar}>
            <Inline gap={2} role="group" aria-label="Dia">
              {[[hoje, 'Hoje'], [ontem, 'Ontem']].map(([d, r]) => (
                <Button key={d} type="button" className="min-h-11 flex-1" variant={dia === d ? 'default' : 'outline'} onClick={() => setDia(d ?? hoje)}>{r}</Button>
              ))}
            </Inline>
            <Inline gap={2} role="group" aria-label="Período do dia">
              {pacing.periodos.map((p) => (
                <Button key={p.periodo} type="button" className="min-h-11 flex-1" variant={periodo === p.periodo ? 'default' : 'outline'} onClick={() => setPeriodo(p.periodo)}>{p.rotulo}</Button>
              ))}
            </Inline>
            {(erros.dia || erros.periodo) && <p className="text-xs text-destructive">{erros.dia ?? erros.periodo}</p>}
            <Escala id="to-app-energia" rotulo="Energia" valor={energia} onChange={setEnergia} baixo="0 · esgotada" alto="10 · cheia" />
            <Escala id="to-app-dor" rotulo="Dor" valor={dor} onChange={setDor} baixo="0 · sem dor" alto="10 · a pior" />
            <Stack gap={1}>
              <Label htmlFor="to-app-blocos">Blocos de {pacing.bloco_minutos} min de atividade neste período</Label>
              <Input id="to-app-blocos" type="number" inputMode="numeric" min={0} max={24} value={blocos} onChange={(e) => setBlocos(e.target.value)} className="min-h-11" />
              {erros.blocos && <p className="text-xs text-destructive">{erros.blocos}</p>}
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="to-app-nota">Algo a contar? (opcional)</Label>
              <Textarea id="to-app-nota" rows={2} maxLength={280} value={nota} onChange={(e) => setNota(e.target.value)} />
            </Stack>
            <Button type="submit" className="min-h-11">Anotar</Button>
            {aviso && <p className="text-sm text-muted-foreground" role="status">{aviso}</p>}
          </form>
        </Stack>
      </section>
    </Stack>
  );
}

function Semana({ pacing }: { pacing: PainelPacing }) {
  if (pacing.dias.length === 0) return null;

  return (
    <Stack gap={2} className={CARTAO} data-contract="to-app-semana" aria-labelledby="to-app-semana-titulo" asChild>
      <section>
        <h2 id="to-app-semana-titulo" className="text-lg font-semibold">Seus últimos dias</h2>
        <Stack gap={0} divider asChild>
          <ul>
            {[...pacing.dias].reverse().map((d) => (
              <Inline key={d.dia} gap={2} align="center" justify="between" className="py-2 text-sm" asChild>
              <li>
                <span className="font-mono tabular-nums">{dataBR(d.dia)}</span>
                <span className="text-muted-foreground">
                  <span className="font-mono tabular-nums text-foreground">{d.blocos}</span>
                  {pacing.cota ? `/${pacing.cota.blocos_dia}` : ''} blocos · energia <span className="font-mono tabular-nums text-foreground">{d.energia}</span> · dor{' '}
                  <span className="font-mono tabular-nums text-foreground">{d.dor}</span>
                </span>
              </li>
              </Inline>
            ))}
          </ul>
        </Stack>
      </section>
    </Stack>
  );
}

const BLOQUEIO: Record<string, string> = {
  link_invalido: 'Este link expirou ou não é válido. Peça um novo link à sua clínica.',
  pin_pendente: 'Abra o seu programa e entre com o seu PIN; depois volte aqui pelo cartão do diário.',
  consentimento_pendente: 'Abra o seu programa e confirme as autorizações; depois volte aqui pelo cartão do diário.',
  indisponivel: 'O diário da terapia ocupacional não está disponível para você agora. Fale com a sua clínica.',
};

export default function DiarioDoPaciente(props: Props) {
  const { token, portal, erro } = props;

  if (erro !== null) {
    return (
      <Moldura titulo="Diário de energia e dor" portal={portal}>
        <h1 className="text-2xl font-semibold">Diário de energia e dor</h1>
        <p className="text-muted-foreground" data-contract="to-app-bloqueio">{BLOQUEIO[erro] ?? BLOQUEIO.indisponivel}</p>
      </Moldura>
    );
  }

  const termo = props.termo ?? null;
  const pacing = props.pacing;
  const liberado = termo?.situacao === 'aceito' && termo.modalidades.includes('tele_assincrona');

  return (
    <Moldura titulo="Diário de energia e dor" portal={portal}>
      <Stack gap={1}>
        <Inline gap={2} align="center" className="text-2xl font-semibold" asChild>
          <h1><BatteryMedium className="size-6 text-primary" aria-hidden="true" /> Diário de energia e dor</h1>
        </Inline>
        <p className="text-sm text-muted-foreground">O ritmo combinado com a sua terapeuta ocupacional ajuda a evitar o dia bom que vira dia ruim.</p>
      </Stack>
      {termo === null ? (
        <p className={`${CARTAO} text-sm text-muted-foreground`} data-contract="to-app-sem-termo">Sua terapeuta ocupacional ainda não enviou o termo de telessaúde. Assim que ela enviar, ele aparece aqui.</p>
      ) : (
        <Termo token={token} termo={termo} />
      )}
      {liberado && pacing && props.hoje ? (
        <>
          <Lancar token={token} hoje={props.hoje} pacing={pacing} lancamentos={props.lancamentos ?? []} />
          <Semana pacing={pacing} />
        </>
      ) : (
        termo !== null && (
          <Inline gap={2} align="center" className="text-sm text-muted-foreground" asChild>
          <p>
            <ShieldCheck className="size-4" aria-hidden="true" /> O diário abre depois do seu aceite do termo de telessaúde.
          </p>
          </Inline>
        )
      )}
    </Moldura>
  );
}