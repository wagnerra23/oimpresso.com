// @memcofre
//   tela: /associacoes/entrar/{codigo}
//   module: Associacoes
//   stories: US-ASSOC-034 (UC-ACAD-01..06) · E1-01, E1-02
//   permissao: pública (sem login) — o código é da associação; a empresa vem da linha do código
//
// Cadastro em 30 segundos pelo link ou QR da associação (PR E1 · ADR 0478). Celular primeiro, fora
// do AppShellV2 (a pessoa não tem conta), no visual do portal. Uma tela: nome, celular, cidade e os
// aceites, cada um com o texto da versão vigente. Depois de enviar, a resposta é SEMPRE a mesma
// ("Recebemos… o acesso chega no WhatsApp deste número"): sem PIN, sem link, sem dizer se o celular
// já estava na associação (LGPD — UC-ACAD-05). O link + PIN vão pelo WhatsApp do número da ficha.
//
// Tema: os tokens do DS só existem sob `.cockpit` (mesmo idioma de Fisio/Public/Confirmacao).
import '../../../../../../../resources/css/cockpit.css';
import { Head, useForm } from '@inertiajs/react';
import { Check, HeartHandshake } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { useTheme } from '@/Hooks/useTheme';

export interface Aceite { finalidade: string; versao: string; titulo: string; texto: string; obrigatorio: boolean }

export interface Props {
  associacao: { nome: string; sigla: string | null; cidade: string } | null;
  aceites: Aceite[];
  enviar: string | null;
  /** `confirmar`: a ficha que já existia confirma pelo link do WhatsApp + PIN (E1-02). */
  modo?: 'cadastro' | 'confirmar';
  resultado: { situacao: 'recebido' | 'confirmado'; primeiro_nome: string } | null;
}

function Moldura({ children, titulo }: { children: ReactNode; titulo: string }) {
  const { effective } = useTheme();
  return (
    <div className="cockpit" data-theme={effective} style={{ display: 'contents' }}>
      <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Associação · Cadastro pelo link">
        <Head title={titulo} />
        <main className="flex w-full max-w-md flex-col gap-5 px-4 pt-6 pb-8">{children}</main>
      </div>
    </div>
  );
}

function Marca({ nome }: { nome: string }) {
  return (
    <div className="flex items-center gap-2 text-sm text-muted-foreground">
      <span className="flex size-9 items-center justify-center rounded-full bg-primary text-primary-foreground">
        <HeartHandshake className="size-5" aria-hidden="true" />
      </span>
      <span className="font-medium text-foreground">{nome}</span>
    </div>
  );
}

// A mesma resposta para todo mundo (celular novo, ficha que já existe ou associada antiga).
function Resultado({ r, associacao }: { r: NonNullable<Props['resultado']>; associacao: string }) {
  if (r.situacao === 'confirmado') {
    return (
      <section className="flex flex-col gap-4 rounded-lg border bg-card p-5" data-contract="cadastro-confirmado">
        <span className="flex size-11 items-center justify-center rounded-full bg-success-soft text-success">
          <Check className="size-6" aria-hidden="true" />
        </span>
        <h1 className="text-2xl font-semibold">Pronto! Você faz parte da {associacao}.</h1>
        <p className="text-base text-muted-foreground">O acesso à sua área chega no WhatsApp deste número.</p>
      </section>
    );
  }
  return (
    <section className="flex flex-col gap-4 rounded-lg border bg-card p-5" data-contract="cadastro-recebido">
      <span className="flex size-11 items-center justify-center rounded-full bg-success-soft text-success">
        <Check className="size-6" aria-hidden="true" />
      </span>
      <h1 className="text-2xl font-semibold">Recebemos, {r.primeiro_nome}!</h1>
      <p className="text-base text-muted-foreground">
        Você vai receber uma mensagem no WhatsApp deste número para continuar. Se não chegar, peça à {associacao}.
      </p>
      <p className="text-sm text-muted-foreground">Depois de confirmar, na sua área você vê a carteirinha, o andamento do laudo e as suas autorizações.</p>
    </section>
  );
}

export default function Cadastro({ associacao, aceites, enviar, resultado, modo = 'cadastro' }: Props) {
  const confirmando = modo === 'confirmar';
  const form = useForm({
    nome: '',
    celular: '',
    cidade: '',
    pin: '',
    aceites: Object.fromEntries(aceites.map((a) => [a.finalidade, false])) as Record<string, boolean>,
  });

  if (associacao === null) {
    return (
      <Moldura titulo="Este link não abre">
        <section className="flex flex-col gap-3 rounded-lg border bg-card p-5" data-contract="cadastro-vazio">
          <h1 className="text-xl font-semibold">Este link não abre</h1>
          <p className="text-base text-muted-foreground">Peça à sua associação o link ou o QR novo. Se o cartaz é antigo, ele pode ter sido trocado.</p>
        </section>
      </Moldura>
    );
  }

  const nome = associacao.sigla ? `${associacao.nome} (${associacao.sigla})` : associacao.nome;
  if (resultado) {
    return (
      <Moldura titulo={resultado.situacao === 'confirmado' ? 'Pronto' : 'Recebemos'}>
        <Marca nome={nome} />
        <Resultado r={resultado} associacao={associacao.sigla ?? associacao.nome} />
      </Moldura>
    );
  }

  const obrigatorioOk = aceites.filter((a) => a.obrigatorio).every((a) => form.data.aceites[a.finalidade]);
  const enviarForm = (e: FormEvent) => {
    e.preventDefault();
    if (enviar) form.post(enviar, { preserveScroll: true });
  };

  return (
    <Moldura titulo={`Entrar na ${associacao.sigla ?? associacao.nome}`}>
      <Marca nome={nome} />
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold leading-tight">{confirmando ? 'Confirme a sua entrada' : 'Faça parte da associação'}</h1>
        <p className="text-base text-muted-foreground">
          {confirmando ? 'Marque o que você autoriza e digite o PIN que chegou no WhatsApp.' : 'Leva menos de um minuto. Não pedimos CPF nem informação de saúde.'}
        </p>
      </header>

      <form onSubmit={enviarForm} className="flex flex-col gap-4" data-contract="cadastro-form" noValidate>
        {!confirmando && (<>
        <div className="flex flex-col gap-1.5">
          <Label variant="shadcn" htmlFor="cad-nome" className="text-base">Seu nome e sobrenome</Label>
          <Input id="cad-nome" autoComplete="name" className="h-12 text-base" value={form.data.nome}
            onChange={(e) => form.setData('nome', e.target.value)} aria-invalid={!!form.errors.nome} aria-describedby={form.errors.nome ? 'cad-nome-erro' : undefined} />
          {form.errors.nome && <p id="cad-nome-erro" role="alert" className="text-sm text-destructive">{form.errors.nome}</p>}
        </div>
        <div className="flex flex-col gap-1.5">
          <Label variant="shadcn" htmlFor="cad-celular" className="text-base">Celular com DDD</Label>
          <Input id="cad-celular" type="tel" inputMode="tel" autoComplete="tel-national" placeholder="48 99999-0000" className="h-12 text-base"
            value={form.data.celular} onChange={(e) => form.setData('celular', e.target.value)} aria-invalid={!!form.errors.celular}
            aria-describedby={form.errors.celular ? 'cad-celular-erro' : undefined} />
          {form.errors.celular && <p id="cad-celular-erro" role="alert" className="text-sm text-destructive">{form.errors.celular}</p>}
        </div>
        <div className="flex flex-col gap-1.5">
          <Label variant="shadcn" htmlFor="cad-cidade" className="text-base">Cidade <span className="font-normal text-muted-foreground">(se quiser)</span></Label>
          <Input id="cad-cidade" autoComplete="address-level2" className="h-12 text-base" value={form.data.cidade} onChange={(e) => form.setData('cidade', e.target.value)} />
        </div>
        </>)}

        <fieldset className="flex flex-col gap-2" data-contract="cadastro-aceites">
          <legend className="mb-1 text-base font-medium">O que você autoriza</legend>
          {aceites.map((a) => (
            <label key={a.finalidade} htmlFor={`cad-aceite-${a.finalidade}`}
              className="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-border bg-card p-3 has-[button[data-state=checked]]:border-primary">
              <Checkbox id={`cad-aceite-${a.finalidade}`} className="mt-0.5 size-5" checked={form.data.aceites[a.finalidade]}
                onCheckedChange={(v) => form.setData('aceites', { ...form.data.aceites, [a.finalidade]: v === true })} />
              <span className="flex flex-col gap-0.5">
                <span className="text-base font-medium">{a.titulo}{a.obrigatorio ? <span className="font-normal text-muted-foreground"> · necessário</span> : <span className="font-normal text-muted-foreground"> · opcional</span>}</span>
                <span className="text-sm text-muted-foreground">{a.texto}</span>
              </span>
            </label>
          ))}
          {(form.errors as Record<string, string | undefined>).aceites && <p role="alert" className="text-sm text-destructive">{(form.errors as Record<string, string>).aceites}</p>}
        </fieldset>

        {confirmando && (
          <div className="flex flex-col gap-1.5">
            <Label variant="shadcn" htmlFor="cad-pin" className="text-base">PIN que chegou no WhatsApp <span className="font-normal text-muted-foreground">(4 números)</span></Label>
            <Input id="cad-pin" inputMode="numeric" autoComplete="one-time-code" maxLength={4} className="h-12 font-mono text-base tracking-[0.3em]"
              value={form.data.pin} onChange={(e) => form.setData('pin', e.target.value.replace(/\D/g, '').slice(0, 4))}
              aria-invalid={!!form.errors.pin} aria-describedby={form.errors.pin ? 'cad-pin-erro' : undefined} />
            {form.errors.pin && <p id="cad-pin-erro" role="alert" className="text-sm text-destructive">{form.errors.pin}</p>}
          </div>
        )}
        <Button type="submit" size="lg" className="min-h-12 text-base" disabled={form.processing || !obrigatorioOk}>
          {form.processing ? 'Entrando…' : confirmando ? 'Confirmar' : 'Entrar na associação'}
        </Button>
        {!obrigatorioOk && <p className="text-sm text-muted-foreground">Marque o primeiro aceite para entrar.</p>}
        <p className="text-xs text-muted-foreground">Você pode mudar cada autorização depois, na sua área. Seus dados ficam com a {associacao.sigla ?? associacao.nome}.</p>
      </form>
    </Moldura>
  );
}
