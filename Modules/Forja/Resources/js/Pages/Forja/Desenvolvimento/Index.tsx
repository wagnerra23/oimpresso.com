// Desenvolvimento — as telas da empresa de software ao lado da Lista da Equipe (US-FORJA-030).
//
// @memcofre
//   tela: /forja/desenvolvimento/{aba}
//   module: Forja
//   permissao: jana.mcp.usage.all; Ajustes só superadmin
//
// Cada aba só existe com a chave dela ligada (RecursosDoDesenvolvimento). Tudo nasce desligado: quem
// liga é o dono, em Ajustes. A regra e a conta moram no servidor; aqui só se mostra e se pede.
import type { ComponentType, ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Box, Stack } from '@/Components/layout';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import SubNav from '@/Components/shared/SubNav';
import { Skeleton } from '@/Components/ui/skeleton';
import ForjaHub from '../../team-mcp/Forja/_components/ForjaHub';
import Ajustes from './_components/Ajustes';
import Ciclos from './_components/Ciclos';
import Defeitos from './_components/Defeitos';
import Horas from './_components/Horas';
import Medidas from './_components/Medidas';
import Novidades from './_components/Novidades';
import Versoes from './_components/Versoes';
import type { Pode } from './_components/comum';

export interface Filtros { mes: string; ciclo: number | null; dias: number; equipe: number | null }
interface Props { aba: string; abas: Record<string, string>; pode: Pode; filtros: Filtros; dados?: unknown }

// Cada aba conhece a forma dos dados que o PainelController manda para ela.
const TELAS: Record<string, ComponentType<{ dados: never; pode: Pode; filtros: Filtros }>> = {
  defeitos: Defeitos, ciclos: Ciclos, versoes: Versoes, novidades: Novidades, horas: Horas, medidas: Medidas, ajustes: Ajustes,
};

export default function Desenvolvimento({ aba, abas, pode, filtros, dados }: Props) {
  const Tela = TELAS[aba];
  return (
    <>
      <ForjaHub active="desenvolvimento" />
      <Box p={4} data-screen-label={`Desenvolvimento · ${abas[aba] ?? ''}`} data-contract="forja.desenvolvimento">
        <Stack gap={4}>
          <SubNav variant="segmented" ariaLabel="Desenvolvimento" value={aba}
            items={Object.entries(abas).map(([value, label]) => ({ value, label, href: `/forja/desenvolvimento/${value}`, inertia: true }))} />
          <DeferredComErro data="dados" fallback={<Stack gap={3} aria-busy="true"><Skeleton className="h-20 w-full" /><Skeleton className="h-64 w-full" /></Stack>}>
            {dados !== undefined && Tela && <Tela key={aba} dados={dados as never} pode={pode} filtros={filtros} />}
          </DeferredComErro>
        </Stack>
      </Box>
    </>
  );
}

Desenvolvimento.layout = (page: ReactNode) => (
  <AppShellV2 title="Desenvolvimento" breadcrumbItems={[{ label: 'Equipe', href: '/forja/trabalho' }, { label: 'Desenvolvimento' }]}>{page}</AppShellV2>
);
