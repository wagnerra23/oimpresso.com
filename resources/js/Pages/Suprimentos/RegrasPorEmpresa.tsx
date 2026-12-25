// @memcofre
//   tela: /suprimentos/regras
//   module: Estoque (US-ESTOQUE-015)
//   tipo: tela da plataforma (superadmin): liga e desliga as regras de compra, estoque e fabricação por empresa
//   rules: o servidor confere antes quem perderia algo que usa hoje e recusa essa regra · empresa vem no endereço · Tier 0
//   adrs: 0093, 0104

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Box, Inline, Stack } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import RegrasDaEmpresa, { type EmpresaComRegras } from './_components/RegrasDaEmpresa';

export default function RegrasPorEmpresa({ busca, empresas }: { busca: string; empresas: EmpresaComRegras[] }) {
  const [texto, setTexto] = useState(busca);
  const procurar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/suprimentos/regras', texto.trim() ? { busca: texto.trim() } : {}, { preserveScroll: true });
  };

  return (
    <>
      <Head title="Regras de compra e estoque por empresa" />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader title="Regras de compra e estoque por empresa" />
        <Box className="min-h-0 flex-1 overflow-y-auto px-6 pb-6 pt-4 max-md:px-4">
          <Stack gap={5} className="max-w-4xl">
            <p className="text-sm text-muted-foreground">
              Ligue uma regra por vez, numa empresa, e confira. A que tiraria de alguém o que usa hoje fica desligada e diz o motivo.
            </p>
            <Inline asChild gap={2} align="center">
              <form onSubmit={procurar} role="search">
                <Input value={texto} onChange={(e) => setTexto(e.target.value)} aria-label="Nome ou número da empresa" placeholder="Nome ou número da empresa" className="max-w-xs" />
                <Button type="submit" size="sm" variant="outline">Procurar</Button>
              </form>
            </Inline>
            {empresas.length === 0
              ? <p className="text-sm text-muted-foreground">{busca ? 'Nenhuma empresa ativa com esse nome ou número.' : 'Nenhuma empresa com regra ligada. Procure pelo nome ou número.'}</p>
              : empresas.map((e) => <RegrasDaEmpresa key={e.id} inicial={e} />)}
          </Stack>
        </Box>
      </Stack>
    </>
  );
}

RegrasPorEmpresa.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
