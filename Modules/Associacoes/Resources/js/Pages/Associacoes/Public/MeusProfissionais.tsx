// @memcofre
//   tela: /associacoes/m/{token}/profissionais
//   module: Associacoes
//   stories: US-ASSOC-029 (UC-AMPROF-01..06) · PR C4 (C4-01, C4-04, C4-08, C4-11)
//   permissao: pública (sem login) — mesmo link + PIN da área do associado
//
// "Meus profissionais": o associado convida o profissional dele, escolhe o que cada um vê, muda e
// revoga na hora, e vê quem abriu o quê. Celular primeiro, no visual da área do associado. O servidor
// só responde com o PIN aceito; nada de outra empresa entra por aqui.
import { Head } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Copy, Eye, Send, Stethoscope, Users } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { useConfirmar } from '../_components/ConfirmarAcao';

type Permissoes = Record<string, boolean>;
interface Acesso { quando: string; evento: string; secao: string | null }
interface Profissional {
  id: number; nome: string; vigente: boolean; permissoes: Permissoes; aceito_em: string; revogado_em: string | null;
  etapa: 'aceitou' | 'em_atendimento' | 'revogado'; atendimentos: number; ultimo_atendimento: string | null; acessos: Acesso[];
}
interface Convite { id: number; nome: string; canal: 'whatsapp' | 'email'; contato: string; expira_em: string }
interface Fato { id: number; nome: string; profissao: string; titulo: string; ocorrido_em: string }
interface Estado { rotulos: Record<string, string>; padrao: Permissoes; profissionais: Profissional[]; convites: Convite[]; linha_do_tempo: Fato[] }
interface Props extends Estado { token: string }

const ETAPA = { aceitou: 'Aceitou o convite', em_atendimento: 'Em atendimento', revogado: 'Sem acesso (você retirou)' } as const;
const EVENTO: Record<string, string> = {
  leitura_compartilhada: 'abriu', compartilhamento_alterado: 'você mudou o que ele vê', compartilhamento_revogado: 'você retirou o acesso',
  convite_profissional_aceito: 'aceitou o convite', contribuicao: 'escreveu no seu plano',
};
const SECAO: Record<string, string> = { etapas: 'as etapas do laudo', documentos: 'os documentos', evolucao: 'o que a equipe registrou' };
const dataBr = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—');
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function chamar(metodo: 'POST' | 'PATCH' | 'DELETE', url: string, corpo?: unknown) {
  const res = await fetch(url, {
    method: metodo, credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo === undefined ? undefined : JSON.stringify(corpo),
  });
  return { ok: res.ok, json: (await res.json().catch(() => ({}))) as Partial<Estado> & { link?: string; envio?: { enviado: boolean }; errors?: Record<string, string[]> } };
}

function Moldura({ children }: { children: ReactNode }) {
  return (
    <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Associações · Meus profissionais">
      <Head title="Meus profissionais" />
      <main className="flex w-full max-w-md flex-col gap-5 px-4 pt-6 pb-8">
        <div className="flex items-center gap-2 text-base text-muted-foreground">
          <span className="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground"><Users className="size-4" aria-hidden="true" /></span>
          <span className="font-medium">Minha associação</span>
        </div>
        {children}
      </main>
    </div>
  );
}

export default function MeusProfissionais({ token, ...inicial }: Props) {
  const [e, setE] = useState<Estado>(inicial);
  const [form, setForm] = useState({ nome: '', canal: 'whatsapp' as 'whatsapp' | 'email', contato: '', permissoes: inicial.padrao });
  const [msg, setMsg] = useState<string | null>(null);
  // Erro separado do aviso de sucesso: o erro é anunciado na hora (role=alert), o aviso não interrompe.
  const [erro, setErro] = useState<string | null>(null);
  const [link, setLink] = useState<string | null>(null);
  const [copiado, setCopiado] = useState<string | null>(null);
  const [pedir, dialogo] = useConfirmar();
  const falhou = 'Não deu certo agora. Confira a internet e tente de novo; nada foi mudado.';
  const base = `/associacoes/m/${token}/profissionais`;

  const aplicar = (j: Partial<Estado>) => setE((o) => ({ ...o, ...j }));
  const convidar = async (ev: FormEvent) => {
    ev.preventDefault();
    setErro(null);
    const r = await chamar('POST', `${base}/convites`, form);
    if (!r.ok) return setErro((r.json.errors ? Object.values(r.json.errors)[0]?.[0] : undefined) ?? 'Não deu para enviar agora. Tente de novo.');
    aplicar(r.json);
    setLink(r.json.link ?? null);
    setMsg(r.json.envio?.enviado ? `Convite enviado para ${form.nome}.` : 'O convite está pronto, mas não saiu sozinho: copie o link abaixo e mande você mesmo.');
    setForm({ nome: '', canal: 'whatsapp', contato: '', permissoes: e.padrao });
  };
  const mudar = async (id: number, p: string, v: boolean) => {
    setErro(null);
    const r = await chamar('PATCH', `${base}/${id}`, { permissoes: { [p]: v } });
    if (r.ok) aplicar(r.json); else setErro(falhou);
  };
  const revogar = async (id: number) => {
    setErro(null);
    const r = await chamar('DELETE', `${base}/${id}`);
    if (r.ok) { aplicar(r.json); setMsg('Pronto: esse profissional não vê mais nada seu a partir de agora.'); } else setErro(falhou);
  };
  // Retirar o acesso corta o profissional na hora: pede confirmação antes (antes era um toque só).
  const pedirRevogar = (p: Profissional) => pedir({
    titulo: `Retirar o acesso de ${p.nome}?`,
    descricao: 'A partir de agora ele não vê mais nada seu. Para voltar, você manda um convite novo.',
    rotulo: 'Retirar o acesso',
    destrutiva: true,
    aoConfirmar: () => void revogar(p.id),
  });
  const cancelar = async (id: number) => {
    setErro(null);
    const r = await chamar('DELETE', `${base}/convites/${id}`);
    if (r.ok) aplicar(r.json); else setErro(falhou);
  };
  const copiar = async (texto: string) => {
    try {
      await navigator.clipboard.writeText(texto);
      setCopiado('Link copiado. Cole na conversa com o profissional.');
    } catch {
      setCopiado('Não deu para copiar sozinho. Toque e segure no link para copiar.');
    }
  };

  return (
    <Moldura>
      <header>
        <h1 className="text-xl font-semibold">Meus profissionais</h1>
        <p className="text-base text-muted-foreground">Convide quem cuida de você. Você escolhe o que cada um vê e pode mudar ou retirar quando quiser.</p>
        <a href={`/associacoes/m/${token}`} className="mt-1 inline-flex min-h-11 items-center text-base underline underline-offset-4">Voltar para a minha área</a>
      </header>
      {erro && <p role="alert" className="rounded-lg border border-destructive bg-card p-3 text-base text-destructive">{erro}</p>}
      {msg && <p role="status" className="rounded-lg border bg-card p-3 text-base">{msg}</p>}
      {link && (
        <div className="flex items-center gap-2 rounded-lg border bg-card p-3" data-contract="link-convite">
          <code className="min-w-0 flex-1 truncate text-base select-all">{link}</code>
          <Button type="button" variant="outline" className="h-11" aria-label="Copiar o link do convite" onClick={() => void copiar(link)}><Copy className="size-4" aria-hidden="true" /> Copiar</Button>
        </div>
      )}
      {link && <p role="status" aria-live="polite" className="text-base text-muted-foreground">{copiado ?? ''}</p>}

      <section aria-labelledby="mp-lista" className="flex flex-col gap-3" data-contract="profissionais">
        <h2 id="mp-lista" className="flex items-center gap-2 text-lg font-semibold"><Stethoscope className="size-5" aria-hidden="true" /> Quem já aceitou</h2>
        {e.profissionais.length === 0 && <p className="text-base text-muted-foreground">Ninguém ainda. Convide o seu profissional abaixo.</p>}
        {e.profissionais.map((p) => (
          <article key={p.id} className="flex flex-col gap-3 rounded-lg border bg-card p-4" data-profissional={p.id} aria-label={p.nome}>
            <div>
              <p className="font-medium">{p.nome}</p>
              <p className="text-base text-muted-foreground" data-contract="etapa">
                {ETAPA[p.etapa]}{p.ultimo_atendimento ? ` · último atendimento em ${dataBr(p.ultimo_atendimento)}` : ''}
              </p>
            </div>
            {p.vigente && (
              <ul className="flex flex-col gap-2" aria-label={`O que ${p.nome} vê`}>
                {Object.entries(e.rotulos).map(([k, r]) => (
                  <li key={k} className="flex min-h-11 items-center justify-between gap-3">
                    <Label htmlFor={`mp-${p.id}-${k}`} className="text-base font-normal">{r}<span className="sr-only"> ({p.nome})</span></Label>
                    <Switch id={`mp-${p.id}-${k}`} checked={p.permissoes[k]} onCheckedChange={(v) => void mudar(p.id, k, v)} />
                  </li>
                ))}
              </ul>
            )}
            {p.acessos.length > 0 && (
              <details>
                <summary className="flex min-h-11 cursor-pointer items-center gap-1 text-base"><Eye className="size-4" aria-hidden="true" /> Quem abriu o quê</summary>
                <ul className="mt-1 flex flex-col gap-1 text-base text-muted-foreground">
                  {p.acessos.map((a, i) => <li key={i}>{dataBr(a.quando)} · {EVENTO[a.evento] ?? a.evento}{a.secao ? ` ${SECAO[a.secao] ?? a.secao}` : ''}</li>)}
                </ul>
              </details>
            )}
            {p.vigente && <Button type="button" variant="outline" className="h-11 self-start" aria-label={`Retirar o acesso de ${p.nome}`} onClick={() => pedirRevogar(p)}>Retirar o acesso</Button>}
          </article>
        ))}
        {e.convites.map((c) => (
          <div key={c.id} className="flex items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-base">
            <span>{c.nome} · convite por {c.canal === 'email' ? 'e-mail' : 'WhatsApp'} ({c.contato}) · vale até {dataBr(c.expira_em)}</span>
            <Button type="button" variant="ghost" className="h-11" aria-label={`Cancelar o convite de ${c.nome}`} onClick={() => void cancelar(c.id)}>Cancelar</Button>
          </div>
        ))}
      </section>

      {e.linha_do_tempo.length > 0 && (
        <section aria-labelledby="mp-plano" data-contract="plano">
          <h2 id="mp-plano" className="text-lg font-semibold">No meu plano</h2>
          <ul className="mt-2 flex flex-col gap-1 text-base">
            {e.linha_do_tempo.map((f) => <li key={f.id}>{dataBr(f.ocorrido_em)} · {f.titulo} · {f.nome}</li>)}
          </ul>
        </section>
      )}

      <form onSubmit={convidar} className="flex flex-col gap-3 rounded-lg border bg-card p-4" data-contract="convidar" aria-labelledby="mp-convidar">
        <h2 id="mp-convidar" className="text-lg font-semibold">Convidar meu profissional</h2>
        <div>
          <Label htmlFor="mp-nome">Nome do profissional</Label>
          <Input id="mp-nome" className="h-12 text-base" value={form.nome} onChange={(ev) => setForm({ ...form, nome: ev.target.value })} />
        </div>
        <div className="flex gap-2" role="radiogroup" aria-label="Enviar por">
          {(['whatsapp', 'email'] as const).map((c) => (
            <Button key={c} type="button" role="radio" aria-checked={form.canal === c} variant={form.canal === c ? 'default' : 'outline'} className="h-11 flex-1" onClick={() => setForm({ ...form, canal: c })}>
              {c === 'whatsapp' ? 'WhatsApp' : 'E-mail'}
            </Button>
          ))}
        </div>
        <div>
          <Label htmlFor="mp-contato">{form.canal === 'whatsapp' ? 'Celular com DDD' : 'E-mail'}</Label>
          <Input id="mp-contato" className="h-12 text-base" inputMode={form.canal === 'whatsapp' ? 'tel' : 'email'} value={form.contato} onChange={(ev) => setForm({ ...form, contato: ev.target.value })} />
        </div>
        <fieldset className="flex flex-col gap-2">
          <legend className="text-base font-medium">O que ele vai ver</legend>
          {Object.entries(e.rotulos).map(([k, r]) => (
            <div key={k} className="flex min-h-11 items-center justify-between gap-3">
              <Label htmlFor={`mp-novo-${k}`} className="text-base font-normal">{r}</Label>
              <Switch id={`mp-novo-${k}`} checked={form.permissoes[k]} onCheckedChange={(v) => setForm({ ...form, permissoes: { ...form.permissoes, [k]: v } })} />
            </div>
          ))}
        </fieldset>
        <p className="text-base text-muted-foreground">O link funciona uma vez e vence em 7 dias. O profissional cria a conta grátis e o registro dele no conselho é conferido.</p>
        <Button type="submit" className="h-12" disabled={!form.nome || !form.contato} aria-describedby={!form.nome || !form.contato ? 'mp-falta' : undefined}><Send className="size-4" aria-hidden="true" /> Enviar convite</Button>
        {(!form.nome || !form.contato) && (
          <p id="mp-falta" className="text-base text-muted-foreground">Preencha o nome e o {form.canal === 'whatsapp' ? 'celular' : 'e-mail'} para enviar.</p>
        )}
      </form>
      {dialogo}
    </Moldura>
  );
}