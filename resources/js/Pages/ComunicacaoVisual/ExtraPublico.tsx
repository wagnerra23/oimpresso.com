// Rota PÚBLICA sem login: o cliente aceita ou recusa o serviço a mais pedido no local (US-COMVIS-065)
// Charter: ExtraPublico.charter.md · Casos: ExtraPublico.casos.md
// Tier 0: a empresa vem do token (só o sha256 no banco), nunca da URL (ADR 0093)
import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { comPrefixo } from './_components/rotulos';

export interface PropsExtra { token: string; extra: { empresa: string; os: string; descricao: string; valor: number; situacao: 'esperando' | 'aceito' | 'recusado' | 'vencido' | 'cancelado' } }

const RESPOSTA = { aceito: 'Você aceitou este serviço. A equipe já pode fazer.', recusado: 'Você recusou este serviço. Nada será cobrado.', vencido: 'Este link venceu. Peça outro à empresa.', cancelado: 'A empresa cancelou este pedido. Nada será cobrado.' };

export default function ExtraPublico({ token, extra }: PropsExtra) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [nome, setNome] = useState('');
  const f = useForm({});
  const responder = (aceita: boolean) => { f.transform(() => ({ aceita, nome })); f.post(`/extra-cv/${token}`, { preserveScroll: true }); };
  return (
    <Inline align="stretch" justify="center" gap={0} className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={`Serviço a mais · ${extra.empresa}`} />
      <main className="w-full max-w-md space-y-4" data-contract="extra-publico">
        <header className="text-center"><p className="text-sm text-muted-foreground">{extra.empresa}</p><h1 className="text-xl font-bold">Serviço a mais na {comPrefixo(extra.os)}</h1></header>
        <section className="rounded-lg border bg-card p-5 shadow-sm">
          <p>{extra.descricao}</p>
          <p className="mt-2 text-2xl font-bold tabular-nums">{extra.valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}</p>
          <p className="mt-1 text-sm text-muted-foreground">Este valor soma ao do pedido.</p>
        </section>
        {(errors.decisao || errors.nome) && <Alert variant="destructive" role="alert"><AlertDescription>{errors.decisao ?? errors.nome}</AlertDescription></Alert>}
        {extra.situacao !== 'esperando' ? <Alert role="status"><AlertDescription>{RESPOSTA[extra.situacao]}</AlertDescription></Alert> : (
          <Stack gap={3}>
            <Stack gap={1}><Label htmlFor="ext-nome">Seu nome</Label><Input id="ext-nome" maxLength={120} autoComplete="name" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>
            <Button type="button" className="h-11" disabled={f.processing || nome.trim() === ''} onClick={() => responder(true)}>Aceitar o serviço</Button>
            <Button type="button" variant="outline" className="h-11" disabled={f.processing || nome.trim() === ''} onClick={() => responder(false)}>Não quero</Button>
          </Stack>
        )}
      </main>
    </Inline>
  );
}
