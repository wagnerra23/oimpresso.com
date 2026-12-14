// O resultado da semana passada em uma linha (onda B do gerente de gabinete).
//
// A linha vem pronta do servidor (ResultadoDaSemana::calcular), montada por regra a partir do que
// o relatório mensal e o grupo de controle medem. Sem dado suficiente, ela diz isso: a tela nunca
// inventa número.

import { Box, Text } from '@/Components/layout';
import type { ResultadoDaSemana as Semana } from './tipos';

export default function ResultadoDaSemana({ semana }: { semana: Semana | null | undefined }) {
  if (!semana) return null;
  return (
    <Box data-contract="resultado-semana" className="mt-4" p={3} rounded="md" border bg={semana.suficiente ? 'card' : 'muted'}>
      <Text size="sm" weight={semana.suficiente ? 'medium' : 'normal'} tone={semana.suficiente ? 'default' : 'muted'}>
        {semana.texto}
      </Text>
    </Box>
  );
}
