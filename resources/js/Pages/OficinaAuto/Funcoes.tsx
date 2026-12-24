// @memcofre tela=/oficina-auto/funcoes module=OficinaAuto
// Tela da plataforma (superadmin): liga e desliga as funções da oficina em cada empresa. O servidor confere
// antes o que prenderia uma OS em andamento e recusa essa função. Contrato em Funcoes.charter.md + Funcoes.casos.md.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Box, Inline, Stack } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import EmpresaDasFuncoes, { type Empresa } from './_components/funcoes/EmpresaDasFuncoes';

export default function FuncoesDaOficina({ busca, empresas }: { busca: string; empresas: Empresa[] }) {
  const [texto, setTexto] = useState(busca);
  const procurar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/oficina-auto/funcoes', texto.trim() ? { busca: texto.trim() } : {}, { preserveScroll: true });
  };

  return (
    <>
      <Head title="Funções da oficina por empresa" />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader title="Funções da oficina por empresa" />
        <Box className="min-h-0 flex-1 overflow-y-auto px-6 pb-6 pt-4 max-md:px-4">
          <Stack gap={5} className="max-w-4xl">
            <p className="text-sm text-muted-foreground">
              Ligue uma empresa por vez e confira. A função que prenderia uma OS em andamento, ou sem o cadastro de que precisa, fica desligada e diz por quê.
            </p>
            <Inline asChild gap={2} align="center">
              <form onSubmit={procurar} role="search">
                <Input value={texto} onChange={(e) => setTexto(e.target.value)} aria-label="Nome ou número da empresa" placeholder="Nome ou número da empresa" className="max-w-xs" />
                <Button type="submit" variant="outline">Procurar</Button>
              </form>
            </Inline>
            {empresas.length === 0
              ? <p className="text-sm text-muted-foreground">{busca ? 'Nenhuma empresa ativa com esse nome ou número.' : 'Nenhuma empresa com o pacote da oficina. Procure pelo nome ou número.'}</p>
              : empresas.map((e) => <EmpresaDasFuncoes key={e.id} inicial={e} />)}
          </Stack>
        </Box>
      </Stack>
    </>
  );
}

FuncoesDaOficina.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
