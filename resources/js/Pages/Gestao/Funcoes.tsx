// Gestao/Funcoes — liga e desliga as funções da gestão na empresa. Tudo nasce desligado.
import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Inline, Stack } from '@/Components/layout';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

interface Funcao { chave: string; nome: string; ajuda: string; ligada: boolean }

export default function Funcoes({ funcoes }: { funcoes: Funcao[] }) {
  const mudar = (chave: string, ligada: boolean) => router.post('/gestao/funcoes', { chave, ligada }, { preserveScroll: true });
  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Funções da gestão" subtitle="Cada uma só aparece depois de ligada" below={<ModuleTabs modulo="Gestão" />} />
      </div>
      <Stack asChild gap={0} className="divide-y rounded-lg border bg-card" data-contract="funcoes">
        <ul>
          {funcoes.map((f) => (
            <Inline asChild key={f.chave} align="start" gap={3} className="px-4 py-3">
              <li>
                <Switch id={`f-${f.chave}`} checked={f.ligada} onCheckedChange={(v) => mudar(f.chave, v)} aria-describedby={`f-${f.chave}-a`} />
                <Stack gap={0}>
                  <Label htmlFor={`f-${f.chave}`} className="cursor-pointer">{f.nome}</Label>
                  <p id={`f-${f.chave}-a`} className="text-xs text-muted-foreground">{f.ajuda}</p>
                </Stack>
              </li>
            </Inline>
          ))}
        </ul>
      </Stack>
    </>
  );
}

Funcoes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
