// Portal do contador · criar a senha (US-FIN-102). Abre só pelo link assinado que foi ao e-mail dele, e funciona uma vez.

import type { FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function Senha({ nome, enviar }: { nome: string; enviar: string }) {
  const form = useForm({ password: '', password_confirmation: '' });
  const criar = (e: FormEvent) => { e.preventDefault(); form.post(enviar, { onError: () => form.reset() }); };

  return (
    <Stack gap={4} className="mx-auto min-h-screen w-full max-w-md bg-background p-6">
      <Head title="Criar senha · Portal do Contador" />
      <Card>
        <CardHeader>
          <CardTitle>Criar a sua senha</CardTitle>
          <CardDescription>{nome}, use ao menos 10 letras ou números. Depois você entra com o seu e-mail.</CardDescription>
        </CardHeader>
        <CardContent>
          <Stack asChild gap={4}>
            <form onSubmit={criar} aria-busy={form.processing || undefined}>
              {([['password', 'Senha'], ['password_confirmation', 'Repita a senha']] as const).map(([campo, rotulo]) => (
                <Stack key={campo} gap={1}>
                  <Label htmlFor={campo}>{rotulo}</Label>
                  <Input id={campo} type="password" autoComplete="new-password" required minLength={10} value={form.data[campo]} onChange={(e) => form.setData(campo, e.target.value)} />
                </Stack>
              ))}
              {form.errors.password && <p role="alert" className="m-0 text-sm text-destructive">{form.errors.password}</p>}
              <Button type="submit" disabled={form.processing}>{form.processing ? 'Criando…' : 'Criar senha'}</Button>
            </form>
          </Stack>
        </CardContent>
      </Card>
    </Stack>
  );
}
