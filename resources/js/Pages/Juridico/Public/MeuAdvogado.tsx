// @memcofre
//   tela: /juridico/p/{token}
//   module: Juridico
//   stories: US-JURIDICO-011, US-JURIDICO-007 (UC-JURP-01..06)
//   permissao: pública (sem login) — mesmos portões do app do paciente (token e PIN) + pacotes e plano de cuidado aberto
//
// "Meu advogado" no app do paciente. O próprio associado escolhe um advogado da associação, marca o que ele pode
// ver e revoga quando quiser, sem intermediário (LGPD art. 7º I, 8º §5º e 18 IX). A lista está em ordem alfabética,
// só com nome e OAB, sem nota, destaque ou preço; a tela lembra que escolher é opcional e que ele pode levar o
// dossiê a quem quiser (Lei 8.906/94 art. 1º II, Provimento 205/2021). Também pede ou cancela o aviso das datas
// (perícia, recurso, audiência) pelo WhatsApp. Mobile-first, fora do AppShellV2. Nada aparece antes do PIN (servidor).
import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, BellRing, Scale, ShieldOff } from 'lucide-react';
import { Stack, Inline } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { fmtDataBr } from '@/Lib/datetime-br';
import { ROTULO_ESCOPO_CURTO, type Opcao } from '../_components/tipos';
import { errosDoServidor, postarNoApp, type AdvogadoDaLista, type MinhaAutorizacao, type PropsMeuAdvogado } from '../_components/portal';

const CARTAO = 'rounded-lg border border-border bg-card p-4';

const BLOQUEIO: Record<string, string> = {
  link_invalido: 'Este link não vale mais. Peça um link novo à sua associação.',
  pin_pendente: 'Abra o seu programa e digite o código de acesso antes de continuar.',
  indisponivel: 'Esta parte do app não está disponível para você agora.',
};

function Moldura({ portal, children }: { portal: string; children: ReactNode }) {
  return (
    <Inline gap={0} justify="center" align="start" className="min-h-dvh bg-background text-foreground" data-screen-label="Jurídico · Meu advogado · App do paciente">
      <Head title="Meu advogado" />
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

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function Escolher({ token, advogados, escopos, tipos, finalidade }: { token: string; advogados: AdvogadoDaLista[]; escopos: Opcao[]; tipos: Opcao[]; finalidade: string }) {
  const [advogado, setAdvogado] = useState('');
  const [escopo, setEscopo] = useState<string[]>([]);
  const [tipo, setTipo] = useState('outro');
  const [confirmo, setConfirmo] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  const alternar = (valor: string, marcado: boolean) => setEscopo((atual) => (marcado ? [...atual, valor] : atual.filter((e) => e !== valor)));
  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    setEnviando(true);
    const r = await postarNoApp(`/juridico/p/${token}/autorizacoes`, { advogado_id: Number(advogado), escopo, tipo, confirmo });
    setEnviando(false);
    if (r.status === 201) {
      router.reload();
      return;
    }
    setErros(r.status === 422 ? errosDoServidor(r.json) : { advogado_id: 'Não foi possível registrar agora. Tente de novo.' });
  };

  if (advogados.length === 0) {
    return <p className={`${CARTAO} text-sm text-muted-foreground`} data-contract="jr-app-sem-advogado">A associação ainda não tem advogado cadastrado.</p>;
  }

  return (
    <Stack gap={4} className={CARTAO} data-contract="jr-app-escolher" aria-labelledby="jr-app-escolher-titulo" asChild>
      <form onSubmit={enviar}>
        <h2 id="jr-app-escolher-titulo" className="text-lg font-semibold">Escolher um advogado</h2>
        <Stack gap={1}>
          <Label htmlFor="jr-app-advogado">Advogado</Label>
          <Select value={advogado} onValueChange={setAdvogado}>
            <SelectTrigger id="jr-app-advogado" className="min-h-11"><SelectValue placeholder="Escolha da lista" /></SelectTrigger>
            <SelectContent>
              {advogados.map((a) => <SelectItem key={a.id} value={String(a.id)}>{a.nome} · {a.oab}</SelectItem>)}
            </SelectContent>
          </Select>
          <Erro msg={erros.advogado_id} />
        </Stack>
        <Stack gap={2} asChild>
          <fieldset>
            <legend className="text-sm font-medium">O que ele pode ver</legend>
            {escopos.map((o) => (
              <Inline key={o.valor} gap={2} align="center" className="min-h-11">
                <Checkbox id={`jr-app-escopo-${o.valor}`} checked={escopo.includes(o.valor)} onCheckedChange={(v) => alternar(o.valor, v === true)} />
                <Label htmlFor={`jr-app-escopo-${o.valor}`} className="font-normal">{o.rotulo}</Label>
              </Inline>
            ))}
            <Erro msg={erros.escopo ?? erros['escopo.0']} />
          </fieldset>
        </Stack>
        <Stack gap={1}>
          <Label htmlFor="jr-app-tipo">Para quê</Label>
          <Select value={tipo} onValueChange={setTipo}>
            <SelectTrigger id="jr-app-tipo" className="min-h-11"><SelectValue /></SelectTrigger>
            <SelectContent>{tipos.map((t) => <SelectItem key={t.valor} value={t.valor}>{t.rotulo}</SelectItem>)}</SelectContent>
          </Select>
          <Erro msg={erros.tipo} />
        </Stack>
        <p className="text-xs text-muted-foreground">Finalidade: {finalidade}</p>
        <Stack gap={1}>
          <Inline gap={2} align="start">
            <Checkbox id="jr-app-confirmo" checked={confirmo} onCheckedChange={(v) => setConfirmo(v === true)} />
            <Label htmlFor="jr-app-confirmo" className="font-normal">A escolha é minha. Sei que posso revogar quando quiser e que o advogado deixa de ver na hora.</Label>
          </Inline>
          <Erro msg={erros.confirmo} />
        </Stack>
        <Button type="submit" className="min-h-11" disabled={enviando || advogado === '' || escopo.length === 0 || !confirmo}>
          Autorizar
        </Button>
      </form>
    </Stack>
  );
}

function Autorizacao({ token, a }: { token: string; a: MinhaAutorizacao }) {
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState('');
  const acao = async (url: string, corpo: unknown) => {
    setEnviando(true);
    const r = await postarNoApp(url, corpo);
    setEnviando(false);
    if (r.status >= 200 && r.status < 300) {
      router.reload();
      return;
    }
    setErro('Não foi possível agora. Tente de novo.');
  };
  const ativa = a.revogada_em === null;

  return (
    <Stack gap={2} className="border-t border-border pt-3" data-contract="jr-app-autorizacao">
      <Inline gap={2} align="center" justify="between" wrap>
        <span className="font-medium">{a.advogado}</span>
        {ativa ? <Badge variant="success">ativa</Badge> : <Badge variant="neutral">revogada em {fmtDataBr(a.revogada_em ?? '')}</Badge>}
      </Inline>
      <p className="text-sm text-muted-foreground">
        {a.oab} · desde {fmtDataBr(a.concedida_em)} · pode ver: {a.escopo.map((e) => ROTULO_ESCOPO_CURTO[e] ?? e).join(', ')}
      </p>
      {ativa && (
        <Stack gap={2}>
          <Inline gap={2} align="start" className="min-h-11">
            <Checkbox
              id={`jr-app-aviso-${a.id}`}
              checked={a.aviso_pedido}
              disabled={enviando}
              onCheckedChange={(v) => acao(`/juridico/p/${token}/autorizacoes/${a.id}/aviso`, { quero: v === true })}
            />
            <Label htmlFor={`jr-app-aviso-${a.id}`} className="font-normal">
              <BellRing className="mr-1 inline size-4" aria-hidden="true" />
              Quero aviso pelo WhatsApp de perícia, recurso e audiência (só a data e o que levar).
            </Label>
          </Inline>
          <Button type="button" variant="outline" className="min-h-11" disabled={enviando} onClick={() => acao(`/juridico/p/${token}/autorizacoes/${a.id}/revogar`, {})}>
            <ShieldOff className="size-4" aria-hidden="true" /> Revogar: ele deixa de ver na hora
          </Button>
        </Stack>
      )}
      <Erro msg={erro} />
    </Stack>
  );
}

export default function MeuAdvogado(props: PropsMeuAdvogado) {
  const { token, portal, erro } = props;

  if (erro !== null) {
    return (
      <Moldura portal={portal}>
        <h1 className="text-2xl font-semibold">Meu advogado</h1>
        <p className="text-muted-foreground" data-contract="jr-app-bloqueio">{BLOQUEIO[erro] ?? BLOQUEIO.indisponivel}</p>
      </Moldura>
    );
  }

  const autorizacoes = props.autorizacoes ?? [];
  const ativas = autorizacoes.filter((a) => a.revogada_em === null);

  return (
    <Moldura portal={portal}>
      <Stack gap={1}>
        <Inline gap={2} align="center" className="text-2xl font-semibold" asChild>
          <h1><Scale className="size-6 text-primary" aria-hidden="true" /> Meu advogado</h1>
        </Inline>
        <p className="text-sm text-muted-foreground" data-contract="jr-app-aviso">{props.aviso}</p>
      </Stack>

      <Stack gap={2} className={CARTAO} data-contract="jr-app-minhas" aria-labelledby="jr-app-minhas-titulo">
        <h2 id="jr-app-minhas-titulo" className="text-lg font-semibold">Quem pode ver o meu caso</h2>
        {autorizacoes.length === 0 ? (
          <p className="text-sm text-muted-foreground">Ninguém. Você ainda não autorizou advogado.</p>
        ) : (
          autorizacoes.map((a) => <Autorizacao key={a.id} token={token} a={a} />)
        )}
      </Stack>

      <Escolher token={token} advogados={props.advogados ?? []} escopos={props.escopos ?? []} tipos={props.tipos ?? []} finalidade={props.finalidade ?? ''} />

      {ativas.length > 0 && <p className="text-xs text-muted-foreground">Para mudar o que um advogado vê, revogue e autorize de novo.</p>}
      <p className="text-xs text-muted-foreground">{props.aviso_oab}</p>
    </Moldura>
  );
}
