// Entrada do app do paciente (ADR 0485 D4 · US-FISIO-007a/007b · US-NP-015): PIN em teclado numérico
// grande, "lembrar este aparelho" e as autorizações separadas. O servidor decide a etapa; aqui só
// coleta e recarrega. Usada pelo app do núcleo e pelo portal do Fisio: `base` diz para onde vão os
// POSTs, e os textos que citam a profissão vêm por prop (o padrão é o do Fisio, sem mudança de copy).
import { router } from '@inertiajs/react';
import { Check, Delete, Phone } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Grid, Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';

/** Uma finalidade de consentimento e a versão vigente do termo (o servidor manda). */
export interface Termo { purpose: string; version: string | null }

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function enviar(url: string, corpo: unknown): Promise<{ status: number; json: Record<string, unknown> }> {
  const res = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(corpo),
  });
  const json = (await res.json().catch(() => ({}))) as Record<string, unknown>;
  return { status: res.status, json };
}

const TECLAS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', 'apagar'] as const;

export function EtapaPin({ base, restantes, lembrarDias, quemPassou = 'a sua fisio', pecaNovo = 'à sua fisio', dica }: {
  base: string; restantes: number; lembrarDias: number; quemPassou?: string; pecaNovo?: string;
  /** Texto de baixo do título, no lugar do padrão ("…que {quemPassou} passou na consulta"). */
  dica?: string;
}) {
  const TRAVADO = `Acesso travado por 30 minutos depois de 5 tentativas. Se esqueceu o PIN, peça um novo ${pecaNovo}.`;
  const [pin, setPin] = useState('');
  const [lembrar, setLembrar] = useState(true);
  const [msg, setMsg] = useState<string | null>(restantes === 0 ? TRAVADO : null);
  const [enviando, setEnviando] = useState(false);
  const completo = pin.length === 4;

  const tecla = (t: (typeof TECLAS)[number]) => {
    if (t === 'apagar') return setPin((p) => p.slice(0, -1));
    if (t !== '') setPin((p) => (p.length < 4 ? p + t : p));
  };

  const entrar = async () => {
    if (!completo || enviando) return;
    setEnviando(true);
    const r = await enviar(`${base}/pin`, { pin, lembrar });
    setEnviando(false);
    setPin('');
    if (r.status === 200) return router.reload();
    if (r.status === 423) return setMsg(TRAVADO);
    if (r.status === 422) return setMsg(`PIN incorreto. Restam ${String(r.json.tentativas_restantes ?? 0)} tentativa(s).`);
    router.reload();
  };

  return (
    <Stack gap={5} className="flex-1" asChild>
    <form
      data-contract="fisio-portal-pin"
      onSubmit={(e) => { e.preventDefault(); void entrar(); }}
    >
      <Stack gap={2}>
        <h1 className="text-2xl font-semibold leading-tight">Digite seu PIN</h1>
        <p className="text-muted-foreground">{dica ?? `São os 4 números que ${quemPassou} passou na consulta. Sem app para instalar e sem senha para lembrar.`}</p>
      </Stack>

      <Inline gap={3} justify="center" className="py-1" role="status" aria-label={`${pin.length} de 4 números digitados`}>
        {[0, 1, 2, 3].map((i) => (
          <span key={i} className={cn('size-4 rounded-full border-2 border-primary', i < pin.length ? 'bg-primary' : 'bg-transparent')} />
        ))}
      </Inline>

      {/* Campo real para teclado físico e leitor de tela; o teclado grande é atalho de toque. */}
      <Label htmlFor="portal-pin" className="sr-only">PIN</Label>
      <input
        id="portal-pin"
        inputMode="numeric"
        autoComplete="one-time-code"
        maxLength={4}
        value={pin}
        onChange={(e) => setPin(e.target.value.replace(/\D/g, '').slice(0, 4))}
        className="sr-only"
        aria-describedby="portal-pin-msg"
      />
      <Grid cols={3} className="gap-2.5" aria-hidden="false">
        {TECLAS.map((t, i) => (
          t === ''
            ? <span key={i} />
            : (
              <button
                key={i}
                type="button"
                onClick={() => tecla(t)}
                aria-label={t === 'apagar' ? 'Apagar' : `Número ${t}`}
                className={cn(
                  'flex h-14 items-center justify-center rounded-lg font-mono text-2xl outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                  t === 'apagar' ? 'text-muted-foreground' : 'border border-border bg-card active:bg-muted',
                )}
              >
                {t === 'apagar' ? <Delete className="size-6" aria-hidden="true" /> : t}
              </button>
            )
        ))}
      </Grid>

      <Inline gap={3} align="start" className="rounded-lg border border-border bg-card p-3">
        <Checkbox id="portal-lembrar" checked={lembrar} onCheckedChange={(v) => setLembrar(v === true)} className="mt-0.5" />
        <Stack gap={0} align="start" className="gap-0.5" asChild><Label variant="shadcn" htmlFor="portal-lembrar" className="text-base font-normal leading-snug">
          <span className="font-medium">Lembrar este aparelho por {lembrarDias} dias</span>
          <span className="text-base text-muted-foreground">Não marque em celular emprestado ou compartilhado.</span>
        </Label></Stack>
      </Inline>

      {msg && <p id="portal-pin-msg" className="text-base text-destructive" role="alert">{msg}</p>}

      <Button type="submit" size="lg" className="mt-auto h-14 rounded-lg text-base" disabled={!completo || enviando}>Entrar</Button>
      <p className="text-center text-base text-muted-foreground">Depois de 5 tentativas erradas o acesso fica travado por 30 minutos.</p>
    </form>
    </Stack>
  );
}

const TEXTO_OPCIONAL: Record<string, { titulo: string; detalhe: string }> = {
  whatsapp: { titulo: 'Lembretes no WhatsApp', detalhe: 'Um lembrete por dia com o link dos exercícios.' },
  camera: { titulo: 'Câmera para contar repetições', detalhe: 'Liga só quando você escolher. A imagem fica no seu celular; só a contagem sobe.' },
};

function LinhaAutorizacao({ id, titulo, detalhe, ligado, onChange }: { id: string; titulo: string; detalhe: string; ligado: boolean; onChange: (v: boolean) => void }) {
  return (
    <Inline gap={3} align="start" className="rounded-lg border border-border bg-card p-3">
      <Stack gap={0} align="start" className="flex-1 gap-0.5" asChild><Label variant="shadcn" htmlFor={id} className="text-base font-normal leading-snug">
        <span className="font-semibold">{titulo}</span>
        <span className="text-base text-muted-foreground">{detalhe}</span>
      </Label></Stack>
      <Switch id={id} checked={ligado} onCheckedChange={onChange} className="mt-1" />
    </Inline>
  );
}

/** Quem não autoriza fica com o que não usa dado de saúde: o contato da clínica e o que cada escolha muda. */
function SemAutorizacao({ clinica, telefone, voltar }: { clinica: string | null; telefone: string | null; voltar: () => void }) {
  return (
    <Stack gap={4} className="flex-1" data-contract="app-sem-autorizacao">
      <Stack gap={2}>
        <h1 className="text-2xl font-semibold leading-tight">Tudo bem, nada foi autorizado</h1>
        <p className="text-base text-muted-foreground">O seu atendimento com {clinica ?? 'a clínica'} continua igual. Só o acompanhamento por aqui fica desligado.</p>
      </Stack>
      <Stack gap={2} className="rounded-lg border border-border bg-card p-3 text-base">
        <p><span className="font-semibold">Fica desligado: </span>exercícios, consultas, registro de dor e recados neste aplicativo, porque são dados de saúde.</p>
        <p><span className="font-semibold">Continua valendo: </span>falar com {clinica ?? 'a clínica'} e pedir para ver ou corrigir os seus dados.</p>
      </Stack>
      {telefone && (
        <Button asChild variant="outline" size="lg" className="h-14 rounded-lg text-base">
          <a href={`tel:${telefone.replace(/[^\d+]/g, '')}`}><Phone aria-hidden="true" />Ligar para {telefone}</a>
        </Button>
      )}
      <Button type="button" size="lg" className="mt-auto h-14 rounded-lg text-base" onClick={voltar}>Ver as autorizações</Button>
      <p className="text-center text-base text-muted-foreground">Você pode autorizar quando quiser, por este mesmo link.</p>
    </Stack>
  );
}

export function EtapaConsentimento({
  base, clinica, versao, opcionais,
  notaOpcionais = 'Lembretes e câmera são opcionais.',
  quemAcompanha = 'a sua fisio',
  telefone = null,
}: { base: string; clinica: string | null; versao: string | null; opcionais: Termo[]; notaOpcionais?: string; quemAcompanha?: string; telefone?: string | null }) {
  // Dado de saúde pede consentimento específico e destacado (LGPD, art. 11, I): quem marca é a pessoa.
  const [aceito, setAceito] = useState(false);
  const [semAutorizar, setSemAutorizar] = useState(false);
  const [extras, setExtras] = useState<Record<string, boolean>>({});
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const confirmar = async () => {
    if (!aceito || enviando) return;
    setEnviando(true);
    setErro(null);
    const r = await enviar(`${base}/consentimentos`, { purpose: 'teleatendimento', aceito: true });
    if (r.status !== 200 && r.status !== 201) {
      setEnviando(false);
      return setErro('Não deu para registrar agora. Confira a internet e tente de novo.');
    }
    for (const t of opcionais) {
      if (extras[t.purpose]) await enviar(`${base}/consentimentos`, { purpose: t.purpose, aceito: true });
    }
    setEnviando(false);
    router.reload();
  };

  if (semAutorizar) {
    return <SemAutorizacao clinica={clinica} telefone={telefone} voltar={() => setSemAutorizar(false)} />;
  }

  return (
    <Stack gap={4} className="flex-1" asChild>
    <form data-contract="fisio-portal-consentimento" onSubmit={(e) => { e.preventDefault(); void confirmar(); }}>
      <Stack gap={2}>
        <h1 className="text-2xl font-semibold leading-tight">Antes de começar</h1>
        <p className="text-muted-foreground">Cada autorização é separada. Você pode mudar qualquer uma depois.</p>
      </Stack>
      <LinhaAutorizacao
        id="consent-teleatendimento"
        titulo="Meu tratamento"
        detalhe={`Usar meus dados de saúde (dor, exercícios, recados) para ${clinica ?? 'a clínica'} acompanhar meu tratamento à distância.`}
        ligado={aceito}
        onChange={setAceito}
      />
      {opcionais.map((t) => (
        <LinhaAutorizacao
          key={t.purpose}
          id={`consent-${t.purpose}`}
          titulo={`${TEXTO_OPCIONAL[t.purpose]?.titulo ?? t.purpose} (opcional)`}
          detalhe={TEXTO_OPCIONAL[t.purpose]?.detalhe ?? ''}
          ligado={!!extras[t.purpose]}
          onChange={(v) => setExtras({ ...extras, [t.purpose]: v })}
        />
      ))}
      <p className="text-base text-muted-foreground">
        Termo versão {versao ?? '—'} · seus dados ficam com {clinica ?? 'a clínica'} e não são vendidos nem usados para propaganda.
      </p>
      {erro && <p className="text-base text-destructive" role="alert">{erro}</p>}
      <Button type="submit" size="lg" className="mt-auto h-14 rounded-lg text-base" disabled={!aceito || enviando}>
        <Check aria-hidden="true" />Concordo e começar
      </Button>
      <p className="text-center text-base text-muted-foreground">
        {aceito ? notaOpcionais : `Ligue "Meu tratamento" para ${quemAcompanha} ver a sua dor, os seus exercícios e os seus recados. É você quem decide.`}
      </p>
      {!aceito && <Button type="button" variant="ghost" size="lg" className="h-14 rounded-lg text-base" onClick={() => setSemAutorizar(true)}>Continuar sem autorizar</Button>}
    </form>
    </Stack>
  );
}
