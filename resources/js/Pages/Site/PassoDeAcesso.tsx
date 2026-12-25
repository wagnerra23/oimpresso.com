// @memcofre
//   tela: /acesso/confirmar
//   module: User
//   stories: passo entre a senha e o sistema (segundo fator, primeira configuração, senha vencida, senha de novo)
//
// Charter: ./PassoDeAcesso.charter.md · Casos: ./PassoDeAcesso.casos.md
// Só abre para quem já digitou a senha certa. Serve a PassoDeAcessoController@ver.

import { type FormEvent, type ReactNode } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import QRCode from 'react-qr-code';
import SiteLayout from '@/Layouts/SiteLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Stack } from '@/Components/layout';

interface Props {
  passo: 'codigo' | 'configurar' | 'senha' | 'convite' | 'confirmar';
  segredo: string | null;
  endereco: string | null;
  minimo: number;
  usuario?: string;
  enviar_para?: string;
}

const TEXTO: Record<Props['passo'], { titulo: string; sub: string; url: string; botao: string }> = {
  codigo: { titulo: 'Digite o código', sub: 'Abra o aplicativo autenticador no celular. Sem o celular, use um código de reserva.', url: '/acesso/confirmar/codigo', botao: 'Entrar' },
  configurar: { titulo: 'Configure o segundo fator', sub: 'A sua empresa pede um código do celular além da senha.', url: '/acesso/confirmar/configurar', botao: 'Ligar e entrar' },
  senha: { titulo: 'Troque a sua senha', sub: 'O prazo da senha venceu. Escolha uma nova para continuar.', url: '/acesso/confirmar/senha', botao: 'Trocar e entrar' },
  convite: { titulo: 'Crie a sua senha', sub: 'Depois é só entrar com o seu usuário e a senha nova.', url: '', botao: 'Criar senha' },
  confirmar: { titulo: 'Confirme a sua senha', sub: 'Esta parte do sistema pede a senha de novo.', url: '/confirmar-senha', botao: 'Continuar' },
};

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      {erro ? <p role="alert" className="text-sm text-destructive">{erro}</p> : null}
    </div>
  );
}

function PassoDeAcesso({ passo, segredo, endereco, minimo, usuario, enviar_para }: Props) {
  const t = TEXTO[passo];
  const { data, setData, post, processing, errors } = useForm({ codigo: '', atual: '', nova: '', nova_confirmation: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    post(enviar_para ?? t.url, { preserveScroll: true });
  };

  return (
    <>
      <Head title={t.titulo} />
      <Stack asChild justify="center" gap={0} className="mx-auto min-h-[calc(100vh-200px)] max-w-md px-4 py-16 sm:px-6"><section>
        <div className="rounded-lg border border-border bg-card p-8 shadow-xl shadow-primary/5 sm:p-10" data-contract="passo-de-acesso">
          <h1 className="text-center text-2xl font-bold tracking-tight text-foreground">{t.titulo}</h1>
          <p className="mt-2 text-center text-sm text-muted-foreground">{t.sub}</p>

          <form onSubmit={enviar} className="mt-8 space-y-4" noValidate>
            {passo === 'configurar' && endereco && segredo ? (
              <ol className="space-y-4 text-sm text-foreground">
                <li>1. Instale um autenticador (Google Authenticator, Microsoft Authenticator ou outro).</li>
                <li>
                  2. Leia este código no aplicativo:
                  <div className="mx-auto mt-3 w-fit rounded-md bg-white p-3"><QRCode value={endereco} size={176} title="Código para o aplicativo autenticador" /></div>
                  <p className="mt-2 text-xs text-muted-foreground">Ou digite a chave: <span className="break-all font-mono text-foreground">{segredo}</span></p>
                </li>
                <li>3. Digite abaixo os 6 números que aparecem.</li>
              </ol>
            ) : null}

            {passo === 'confirmar' ? (
              <Campo id="atual" rotulo="Senha" erro={errors.atual}>
                <Input id="atual" type="password" autoComplete="current-password" autoFocus value={data.atual} onChange={(e) => setData('atual', e.target.value)} />
              </Campo>
            ) : passo === 'senha' || passo === 'convite' ? (
              <>
                {passo === 'convite' ? <p className="text-sm text-foreground">Seu usuário: <strong>{usuario}</strong></p> : <Campo id="atual" rotulo="Senha atual" erro={errors.atual ?? errors.codigo}>
                  <Input id="atual" type="password" autoComplete="current-password" autoFocus value={data.atual} onChange={(e) => setData('atual', e.target.value)} />
                </Campo>}
                <Campo id="nova" rotulo={`Senha nova (mínimo ${minimo} caracteres)`} erro={errors.nova}>
                  <Input id="nova" type="password" autoComplete="new-password" value={data.nova} onChange={(e) => setData('nova', e.target.value)} />
                </Campo>
                <Campo id="nova2" rotulo="Repita a senha nova">
                  <Input id="nova2" type="password" autoComplete="new-password" value={data.nova_confirmation} onChange={(e) => setData('nova_confirmation', e.target.value)} />
                </Campo>
              </>
            ) : (
              <Campo id="codigo" rotulo="Código" erro={errors.codigo}>
                <Input id="codigo" inputMode={passo === 'configurar' ? 'numeric' : 'text'} autoComplete="one-time-code" autoFocus maxLength={20}
                  value={data.codigo} onChange={(e) => setData('codigo', e.target.value)} />
              </Campo>
            )}

            <Button type="submit" size="lg" className="w-full" disabled={processing}>{t.botao}</Button>
          </form>

          {passo === 'convite' ? null : <p className="mt-6 text-center text-sm">
            <Link href="/logout" method="post" as="button" className="text-muted-foreground underline underline-offset-4 hover:text-foreground">Sair</Link>
          </p>}
        </div>
      </section></Stack>
    </>
  );
}

PassoDeAcesso.layout = (page: ReactNode) => <SiteLayout>{page}</SiteLayout>;

export default PassoDeAcesso;
