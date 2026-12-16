// Ajustes › Plano (UC-JUNICA-49; protótipo jana-tela-unica.html, `ajustes()` bloco `pla` e painel `pro()`).
// O plano vem do pacote da empresa (`jana_pro_module`, marcado no Superadmin), lido por `useJanaPro`;
// o uso do mês, das respostas da Jana gravadas nas conversas da empresa. Sem franquia guardada no
// sistema, não mostra "de N"; sem fluxo de teste, não mostra o botão de testar (charter: não mostra
// botão do que não existe). O comparativo abre aqui mesmo, e "Agora não" volta.

import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import useJanaPro from '../useJanaPro';

export type UsoDaIa = { respostas: number };

/** No seu plano × Jana Pro. Decisão [W] 2026-12-15: a básica vem em todo pacote, o Pro é por empresa. */
const LINHAS: [string, boolean][] = [
  ['Conversa com os dados do seu negócio', true],
  ['Resumo da manhã e decisões do dia', true],
  ['Metas e caixa da semana', true],
  ['Escreve e manda cobrança, lembrete e recado', false],
  ['Trabalhos longos', false],
  ['Equipe usando, cada um com sua permissão', false],
];

function SimNao({ sim }: { sim: boolean }) {
  return sim ? <strong className="text-primary">Sim</strong> : <span className="text-muted-foreground">Não</span>;
}

function Comparativo({ onFechar }: { onFechar: () => void }) {
  return (
    <Stack gap={3} data-testid="jana-plano-comparativo">
      <p className="text-sm">No seu plano a Jana conversa, resume o dia e traz as decisões. No Pro ela também faz o trabalho por você.</p>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead>
            <tr className="text-left text-xs text-muted-foreground">
              <th scope="col" className="py-1 font-normal">
                <span className="sr-only">O que ela faz</span>
              </th>
              <th scope="col" className="py-1 font-normal">No seu plano</th>
              <th scope="col" className="py-1 font-normal">Jana Pro</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {LINHAS.map(([nome, noPlano]) => (
              <tr key={nome}>
                <td className="py-2 pr-2">{nome}</td>
                <td className="py-2"><SimNao sim={noPlano} /></td>
                <td className="py-2"><SimNao sim /></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <Inline gap={6} wrap>
        <span className="text-sm">
          <small className="block text-xs text-muted-foreground">Por mês</small>
          <b>Do seu pacote</b>
        </span>
        <span className="text-sm">
          <small className="block text-xs text-muted-foreground">Para</small>
          <b>a empresa toda</b>
        </span>
      </Inline>
      <p className="text-xs text-muted-foreground">Seus dados ficam só na sua empresa. Ela nunca manda nada sem o seu sim.</p>
      <Inline gap={2}>
        <Button size="sm" variant="outline" onClick={onFechar}>
          Agora não
        </Button>
      </Inline>
    </Stack>
  );
}

export default function PlanoDaJana({ uso }: { uso?: UsoDaIa }) {
  const pro = useJanaPro();
  const [comparando, setComparando] = useState(false);
  const respostas = uso === undefined ? (
    <Skeleton className="h-4 w-12" />
  ) : (
    <span className="text-sm tabular-nums" data-testid="jana-plano-respostas">{uso.respostas.toLocaleString('pt-BR')}</span>
  );

  return (
    <Card className="mt-4" data-contract="jana-plano">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Plano</CardTitle>
        <p className="text-xs text-muted-foreground">{pro ? 'Jana Pro' : 'Jana no seu plano'}</p>
      </CardHeader>
      <CardContent>
        {comparando ? (
          <Comparativo onFechar={() => setComparando(false)} />
        ) : (
          <Stack gap={3}>
            <ul className="divide-y divide-border text-sm">
              <li className="flex items-center justify-between gap-3 py-2">
                <span>
                  Respostas da IA neste mês
                  <small className="block text-xs text-muted-foreground">Na conversa com a Jana, para a empresa toda</small>
                </span>
                {respostas}
              </li>
              {pro ? (
                <li className="py-2">
                  Jana Pro
                  <small className="block text-xs text-muted-foreground">Por mês, para a empresa toda.</small>
                </li>
              ) : (
                <>
                  <li className="flex items-center justify-between gap-3 py-2">
                    <span>
                      Conversa, resumo da manhã, decisões e metas
                      <small className="block text-xs text-muted-foreground">Incluídos no seu plano do oimpresso</small>
                    </span>
                    <span className="text-xs text-muted-foreground">Incluído</span>
                  </li>
                  {LINHAS.filter(([, noPlano]) => !noPlano).map(([nome]) => (
                    <li key={nome} className="flex items-center justify-between gap-3 py-2">
                      <span>{nome}</span>
                      <span className="text-xs text-muted-foreground">Jana Pro</span>
                    </li>
                  ))}
                </>
              )}
            </ul>
            {!pro && (
              <Inline gap={2}>
                <Button size="sm" onClick={() => setComparando(true)}>
                  Conhecer o Jana Pro
                </Button>
              </Inline>
            )}
          </Stack>
        )}
      </CardContent>
    </Card>
  );
}
