// @memcofre
//   tela: /juridico/p/{token}
//   module: Juridico
//   stories: US-JURIDICO-011 (UC-JURAPP-00..06)
//   permissao: pública (sem login) — mesmos portões do app do paciente (token, PIN, consentimento) + pacote do Juridico
//
// O associado autoriza e revoga o advogado no app do paciente, sem intermediário (ADR 0485 D4 · LGPD art. 8º §5º e
// art. 18 IX). Mobile-first, fora do AppShellV2 (o associado não tem conta). Os advogados da associação aparecem em
// ordem alfabética, todos com o mesmo peso, só nome e OAB: sem foto, nota, contagem ou destaque (Lei 8.906/94 art. 1º
// II, Provimento 205/2021). O aviso fixo lembra que o dossiê pode ir a qualquer advogado. Nada aparece antes do PIN e
// do consentimento (servidor). Âncora visual: prototipo-ui/cowork/Wagner/prototipos/associacoes/AssocAppAdvogado.dc.html.
import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Info, Scale, ShieldCheck, ShieldOff } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { fmtDataBr } from '@/Lib/datetime-br';
import type { AdvogadoDoCadastro, Opcao } from './_components/tipos';

interface AutorizacaoDoAssociado {
  id: number;
  advogado_id: number;
  advogado: string;
  oab: string;
  escopo: string[];
  concedida_em: string;
}

interface Props {
  token: string;
  portal: string;
  aviso: string;
  erro: 'link_invalido' | 'pin_pendente' | 'consentimento_pendente' | 'indisponivel' | null;
  finalidade?: string;
  escopos?: Opcao[];
  pode_escolher?: boolean;
  advogados?: AdvogadoDoCadastro[];
  autorizacoes?: AutorizacaoDoAssociado[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';

const BLOQUEIO: Record<string, string> = {
  link_invalido: 'Este link expirou ou não é válido. Peça um novo link à sua associação.',
  pin_pendente: 'Abra o seu app e entre com o seu PIN; depois volte aqui pelo cartão "Meu advogado".',
  consentimento_pendente: 'Abra o seu app e confirme as autorizações; depois volte aqui pelo cartão "Meu advogado".',
  indisponivel: 'A escolha de advogado não está disponível para você agora. Fale com a sua associação.',
};

const tokenCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function postar(url: string, corpo: unknown): Promise<{ status: number; json: Record<string, unknown> }> {
  const res = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': tokenCsrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(corpo),
  });
  let json: Record<string, unknown> = {};
  try {
    json = (await res.json()) as Record<string, unknown>;
  } catch {
    json = {};
  }
  return { status: res.status, json };
}

/** Primeira mensagem de cada campo de um 422 do Laravel. */
function errosDoLaravel(json: Record<string, unknown>): Record<string, string> {
  const e = (json.errors ?? {}) as Record<string, string[]>;
  return Object.fromEntries(Object.entries(e).map(([k, v]) => [k.split('.')[0] ?? k, Array.isArray(v) ? (v[0] ?? '') : String(v)]));
}

function Moldura({ portal, children }: { portal: string; children: ReactNode }) {
  return (
    <Inline gap={0} justify="center" align="start" className="min-h-dvh bg-background text-foreground" data-screen-label="Jurídico · Meu advogado (app)">
      <Head title="Meu advogado" />
      <Stack gap={5} className="min-h-dvh w-full max-w-md px-4 pt-6 pb-8" asChild>
        <main>
          <Inline gap={2} align="center" className="min-h-11 text-sm font-medium text-primary" asChild>
            <a href={portal}>
              <ArrowLeft className="size-4" aria-hidden="true" /> Voltar ao início
            </a>
          </Inline>
          {children}
        </main>
      </Stack>
    </Inline>
  );
}

function QuemPodeVer({ token, autorizacoes, onAviso }: { token: string; autorizacoes: AutorizacaoDoAssociado[]; onAviso: (m: string) => void }) {
  const [revogando, setRevogando] = useState<number | null>(null);
  const revogar = async (a: AutorizacaoDoAssociado) => {
    setRevogando(a.id);
    const r = await postar(`/juridico/p/${token}/autorizacoes/${a.id}/revogar`, {});
    setRevogando(null);
    if (r.status === 200) {
      router.reload();
      return;
    }
    onAviso('Não foi possível cancelar agora. Tente de novo.');
  };

  return (
    <Stack gap={3} className={CARTAO} data-contract="jur-app-quem-ve" aria-labelledby="jur-app-quem-ve-titulo" asChild>
      <section>
        <h2 id="jur-app-quem-ve-titulo" className="text-lg font-semibold">Quem pode ver o seu caso</h2>
        {autorizacoes.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhum advogado pode ver o seu caso agora.</p>
        ) : (
          <Stack gap={3} asChild>
            <ul>
              {autorizacoes.map((a) => (
                <Stack key={a.id} gap={2} className="rounded-md border border-border p-3" asChild>
                  <li>
                    <Inline gap={2} align="baseline" wrap>
                      <span className="font-medium">{a.advogado}</span>
                      <span className="text-xs text-muted-foreground">desde {fmtDataBr(a.concedida_em)}</span>
                    </Inline>
                    <span className="text-sm text-muted-foreground">Vê: {a.escopo.join(', ').toLocaleLowerCase('pt-BR')}</span>
                    <Button variant="outline" className="min-h-11" disabled={revogando === a.id} onClick={() => revogar(a)}>
                      <ShieldOff className="size-4" aria-hidden="true" /> Cancelar autorização
                    </Button>
                  </li>
                </Stack>
              ))}
            </ul>
          </Stack>
        )}
      </section>
    </Stack>
  );
}

function Autorizar({ token, props }: { token: string; props: Props }) {
  const [advogado, setAdvogado] = useState('');
  const [escopo, setEscopo] = useState<string[]>([]);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  const jaAutorizados = new Set((props.autorizacoes ?? []).map((a) => a.advogado_id));
  const disponiveis = (props.advogados ?? []).filter((a) => !jaAutorizados.has(a.id));
  const alternar = (valor: string, marcado: boolean) => setEscopo((atual) => (marcado ? [...atual, valor] : atual.filter((e) => e !== valor)));
  const bloqueado = enviando || advogado === '' || escopo.length === 0;

  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    if (bloqueado) return;
    setEnviando(true);
    const r = await postar(`/juridico/p/${token}/autorizacoes`, { advogado_id: Number(advogado), escopo });
    setEnviando(false);
    if (r.status === 201) {
      router.reload();
      return;
    }
    setErros(r.status === 422 ? errosDoLaravel(r.json) : { advogado_id: 'Não foi possível autorizar agora. Tente de novo.' });
  };

  if (disponiveis.length === 0) {
    return null;
  }

  return (
    <Stack gap={4} className={CARTAO} data-contract="jur-app-autorizar" aria-labelledby="jur-app-autorizar-titulo" asChild>
      <section>
        <h2 id="jur-app-autorizar-titulo" className="text-lg font-semibold">Autorizar um advogado</h2>
        <Stack gap={4} asChild>
          <form onSubmit={enviar}>
            <Stack gap={2}>
              <span className="text-sm text-muted-foreground" id="jur-app-adv-rotulo">Advogados que atendem pela associação, em ordem alfabética</span>
              <RadioGroup aria-labelledby="jur-app-adv-rotulo" value={advogado} onValueChange={setAdvogado} data-contract="jur-app-advogados">
                {disponiveis.map((a) => (
                  <Inline key={a.id} gap={3} align="center" className="min-h-11 rounded-md border border-border px-3">
                    <RadioGroupItem id={`jur-app-adv-${a.id}`} value={String(a.id)} />
                    <Label htmlFor={`jur-app-adv-${a.id}`} className="flex-1 py-2">
                      {a.nome} <span className="text-muted-foreground">{a.oab}</span>
                    </Label>
                  </Inline>
                ))}
              </RadioGroup>
              {erros.advogado_id && <p className="text-xs text-destructive">{erros.advogado_id}</p>}
            </Stack>
            <Stack gap={2} role="group" aria-label="O que ele pode ver">
              <span className="text-sm font-medium">O que ele pode ver</span>
              {(props.escopos ?? []).map((o) => (
                <Inline key={o.valor} gap={2} align="center" className="min-h-11">
                  <Checkbox id={`jur-app-esc-${o.valor}`} checked={escopo.includes(o.valor)} onCheckedChange={(v) => alternar(o.valor, v === true)} />
                  <Label htmlFor={`jur-app-esc-${o.valor}`}>{o.rotulo}</Label>
                </Inline>
              ))}
              {erros.escopo && <p className="text-xs text-destructive">{erros.escopo}</p>}
            </Stack>
            <p className="text-xs text-muted-foreground">Finalidade: {props.finalidade}</p>
            <Button type="submit" className="min-h-11" disabled={bloqueado}>
              <ShieldCheck className="size-4" aria-hidden="true" /> Autorizar
            </Button>
          </form>
        </Stack>
      </section>
    </Stack>
  );
}

export default function AppAutorizar(props: Props) {
  const { token, portal, erro, aviso } = props;
  const [mensagem, setMensagem] = useState<string | null>(null);

  return (
    <Moldura portal={portal}>
      <Inline gap={2} align="center" className="text-2xl font-semibold" asChild>
        <h1><Scale className="size-6 text-primary" aria-hidden="true" /> Meu advogado</h1>
      </Inline>
      <Inline gap={2} align="start" className="rounded-md bg-muted p-3 text-sm" data-contract="jur-app-aviso" asChild>
        <p>
          <Info className="mt-0.5 size-4 shrink-0" aria-hidden="true" /> {aviso}
        </p>
      </Inline>
      {erro !== null ? (
        <p className="text-muted-foreground" data-contract="jur-app-bloqueio">{BLOQUEIO[erro] ?? BLOQUEIO.indisponivel}</p>
      ) : (
        <>
          <QuemPodeVer token={token} autorizacoes={props.autorizacoes ?? []} onAviso={setMensagem} />
          {mensagem && <p className="text-sm text-destructive" role="status">{mensagem}</p>}
          {props.pode_escolher && <Autorizar token={token} props={props} />}
          <p className="text-xs text-muted-foreground" data-contract="jur-app-rodape">
            Você pode cancelar quando quiser. O advogado perde o acesso na hora, e o registro de quem viu o quê continua guardado.
          </p>
        </>
      )}
    </Moldura>
  );
}
