// Plano da associação no Início (US-ASSOC-046 · canvas AssocPlano · UC-INICIO-30).
// Só para a associação, no computador: o plano atual, quantos associados ativos e o que o Premium
// inclui. Sem preço e sem botão de compra — mudar de plano é falar com a plataforma. No app do
// associado nada disso aparece como oferta (no plano Associação as aulas simplesmente não existem).
import { Check, Sparkles } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

export interface PlanoEstado {
  plano: 'associacao' | 'premium';
  premium: boolean;
  rotulo: string;
  associados_ativos: number;
  premium_inclui: { titulo: string; detalhe: string }[];
  todos_incluem: string[];
  como_mudar: string;
}

export default function PlanoDaAssociacao({ plano }: { plano: PlanoEstado }) {
  return (
    <Card data-contract="plano-da-associacao">
      <CardHeader>
        <Inline justify="between" gap={3} wrap>
          <CardTitle className="text-base">Plano da associação</CardTitle>
          <Badge variant={plano.premium ? 'success' : 'neutral'}>{plano.rotulo}</Badge>
        </Inline>
      </CardHeader>
      <CardContent>
        <Stack gap={4}>
          <p className="text-sm text-muted-foreground">
            {plano.associados_ativos === 1 ? '1 associado ativo' : `${plano.associados_ativos} associados ativos`}
          </p>
          <Stack gap={2}>
            <span className="text-sm font-medium">Os dois planos incluem</span>
            <ul className="text-sm">
              {plano.todos_incluem.map((t) => (
                <li key={t}>
                  <Inline gap={2}><Check className="size-4 text-muted-foreground" aria-hidden /><span>{t}</span></Inline>
                </li>
              ))}
            </ul>
          </Stack>
          <Stack gap={2}>
            <Inline gap={2}><Sparkles className="size-4" aria-hidden /><span className="text-sm font-medium">{plano.premium ? 'O seu Premium inclui' : 'O Premium inclui'}</span></Inline>
            <ul className="text-sm">
              {plano.premium_inclui.map((i) => (
                <li key={i.titulo} className="py-1">
                  <span className="block font-medium">{i.titulo}</span>
                  <span className="block text-muted-foreground">{i.detalhe}</span>
                </li>
              ))}
            </ul>
          </Stack>
          <p className="text-sm text-muted-foreground">{plano.como_mudar}</p>
        </Stack>
      </CardContent>
    </Card>
  );
}
