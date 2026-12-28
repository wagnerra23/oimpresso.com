// Portal do contador · resultado do mês de um cliente (US-FIN-102). Só leitura: nenhum botão grava.

import type { ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { QuadroDaRotina } from '@/Pages/Financeiro/Rotinas/_components/QuadroDaRotina';
import type { Quadro } from '@/Pages/Financeiro/Rotinas/_lib/planilha';

interface Props { empresa: { id: number; nome: string }; mes: string; quadro: Quadro & { avisos: string[] } }

export default function Cliente({ empresa, mes, quadro }: Props): ReactNode {
  return (
    <Stack gap={4} className="mx-auto min-h-screen w-full max-w-4xl bg-background p-6">
      <Head title={`${empresa.nome} · Portal do Contador`} />
      <Inline gap={2}>
        <Button asChild size="sm" variant="ghost"><Link href="/advisor"><ArrowLeft aria-hidden /> Meus clientes</Link></Button>
      </Inline>
      <Card>
        <CardHeader>
          <CardTitle>{empresa.nome}</CardTitle>
          <CardDescription>Resultado do mês, só para leitura.</CardDescription>
        </CardHeader>
        <CardContent>
          <Stack gap={4}>
            <Inline gap={3} align="end">
              <Stack gap={1}>
                <Label htmlFor="mes">Mês</Label>
                <Input id="mes" type="month" value={mes} onChange={(e) => e.target.value && router.get(`/advisor/cliente/${empresa.id}`, { mes: e.target.value }, { preserveScroll: true })} />
              </Stack>
              <Button asChild variant="outline"><a href={`/advisor/cliente/${empresa.id}/contas?mes=${mes}`}><Download aria-hidden /> Baixar as contas do mês</a></Button>
            </Inline>
            <QuadroDaRotina quadro={quadro} />
            {quadro.avisos.map((a) => <p key={a} className="m-0 text-sm text-muted-foreground">{a}</p>)}
          </Stack>
        </CardContent>
      </Card>
    </Stack>
  );
}
