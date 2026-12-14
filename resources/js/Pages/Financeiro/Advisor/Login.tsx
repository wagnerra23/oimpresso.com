// @memcofre tela=/advisor/login module=Financeiro
// Onda 31 (2026-05-20) #57 US-FIN-037 — Portal Advisor login isolado.
// NÃO usa AppShellV2 — advisor é entidade global, não tem sidebar POS UltimatePOS.
// Charter: Login.charter.md (status draft).

import { FormEvent, KeyboardEvent, useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';
import { Head, useForm, usePage } from '@inertiajs/react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

interface FlashShape {
  success?: string;
  error?: string;
}

function Login() {
  const { props } = usePage<{ flash?: FlashShape }>();
  const flash = props.flash ?? {};
  const [mostrarSenha, setMostrarSenha] = useState(false);
  const [capsLock, setCapsLock] = useState(false);

  // Aviso de Caps Lock: a causa mais comum de "senha errada" que não é senha errada.
  const lerCapsLock = (e: KeyboardEvent<HTMLInputElement>) =>
    setCapsLock(e.getModifierState?.('CapsLock') ?? false);

  const form = useForm({
    email: '',
    password: '',
    remember: false,
  });

  const submit = (e: FormEvent) => {
    e.preventDefault();
    form.post('/advisor/login', {
      preserveScroll: true,
      onError: () => form.reset('password'),
    });
  };

  return (
    <>
      <Head title="Portal do Contador" />

      <div className="min-h-screen flex items-center justify-center bg-background p-4">
        <div className="w-full max-w-md">
          <div className="text-center mb-6">
            <div className="inline-flex items-center justify-center w-14 h-14 rounded-lg bg-primary mb-3">
              <svg
                className="w-7 h-7 text-primary-foreground"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                aria-hidden="true"
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                />
              </svg>
            </div>
            <h1 className="text-2xl font-bold text-foreground">Portal do Contador</h1>
            <p className="text-sm text-muted-foreground mt-1">
              Acesso somente leitura aos clientes que te concederam permissão
            </p>
          </div>

          <Card>
            <CardContent className="space-y-4">
              {flash.success && (
                <Alert role="status">
                  <AlertDescription>{flash.success}</AlertDescription>
                </Alert>
              )}
              {flash.error && (
                <Alert variant="destructive" role="alert">
                  <AlertDescription>{flash.error}</AlertDescription>
                </Alert>
              )}

              <form onSubmit={submit} className="space-y-4" aria-busy={form.processing || undefined}>
                <div className="space-y-1.5">
                  <Label htmlFor="email" variant="shadcn">
                    E-mail
                  </Label>
                  <Input
                    id="email"
                    type="email"
                    autoComplete="username"
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    aria-invalid={!!form.errors.email}
                    aria-describedby={form.errors.email ? 'email-erro' : undefined}
                    autoFocus
                    required
                  />
                  {form.errors.email && (
                    <p id="email-erro" role="alert" className="text-xs text-destructive">
                      {form.errors.email}
                    </p>
                  )}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="password" variant="shadcn">
                    Senha
                  </Label>
                  <div className="relative">
                    <Input
                      id="password"
                      type={mostrarSenha ? 'text' : 'password'}
                      autoComplete="current-password"
                      className="pr-10"
                      value={form.data.password}
                      onChange={(e) => form.setData('password', e.target.value)}
                      onKeyUp={lerCapsLock}
                      onKeyDown={lerCapsLock}
                      onBlur={() => setCapsLock(false)}
                      aria-invalid={!!form.errors.password}
                      aria-describedby={
                        [form.errors.password ? 'password-erro' : '', capsLock ? 'password-caps' : '']
                          .filter(Boolean)
                          .join(' ') || undefined
                      }
                      required
                    />
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      className="absolute right-0 top-0 h-full"
                      onClick={() => setMostrarSenha((v) => !v)}
                      aria-label={mostrarSenha ? 'Esconder senha' : 'Mostrar senha'}
                      aria-pressed={mostrarSenha}
                    >
                      {mostrarSenha ? (
                        <EyeOff className="h-4 w-4" aria-hidden="true" />
                      ) : (
                        <Eye className="h-4 w-4" aria-hidden="true" />
                      )}
                    </Button>
                  </div>
                  {capsLock && (
                    <p id="password-caps" className="text-xs text-warning-fg">
                      Caps Lock ligado.
                    </p>
                  )}
                  {form.errors.password && (
                    <p id="password-erro" role="alert" className="text-xs text-destructive">
                      {form.errors.password}
                    </p>
                  )}
                </div>

                <div className="flex items-center gap-2">
                  <Checkbox
                    id="remember"
                    checked={form.data.remember}
                    onCheckedChange={(v) => form.setData('remember', v === true)}
                  />
                  <Label htmlFor="remember" variant="shadcn" className="font-normal cursor-pointer">
                    Lembrar de mim
                  </Label>
                </div>

                <Button type="submit" className="w-full" disabled={form.processing}>
                  {form.processing ? 'Entrando…' : 'Entrar'}
                </Button>
              </form>

              <div className="border-t border-border pt-4 text-center">
                <p className="text-xs text-muted-foreground">
                  Não tem acesso ainda ou esqueceu a senha? Fale com o seu cliente: ele adiciona você em
                  <br />
                  <code className="text-xs text-foreground">Financeiro → Configurações → Contador</code>
                </p>
              </div>
            </CardContent>
          </Card>

          <div className="text-center mt-6">
            <a href="/" className="text-xs text-muted-foreground hover:text-foreground hover:underline">
              Voltar ao oimpresso
            </a>
          </div>
        </div>
      </div>
    </>
  );
}

export default Login;
