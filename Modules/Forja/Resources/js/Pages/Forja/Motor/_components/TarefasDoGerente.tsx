// Tarefas do próprio gerente (onda B), resumidas na tela /forja/motor: as quatro contagens
// (precisa de você, trabalhando, parado, feito) e as 3 primeiras que esperam o dono, com o link
// "Ver todas as tarefas" para a página própria (/forja/motor/tarefas), onde fica a lista inteira
// em seções e o detalhe de cada uma (passos, histórico, "Já fiz", parar e retomar).
// O que sai da empresa é cartão na lista "Para decidir": aqui não se aprova nada.

import { Link } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import { ESTADOS_DO_TRABALHO, type TrabalhoDoGerente } from './tipos';

const QUANTAS_NO_RESUMO = 3;

export default function TarefasDoGerente({
  trabalhos,
  onVerCartao,
}: {
  trabalhos: TrabalhoDoGerente[];
  onVerCartao: (id: number) => void;
}) {
  const precisam = trabalhos.filter((t) => t.estado === 'precisa_de_voce');
  const primeiras = precisam.slice(0, QUANTAS_NO_RESUMO);
  const outras = precisam.length - primeiras.length;

  return (
    <Card data-contract="tarefas-do-gerente" className="mt-8">
      <CardHeader className="pb-2">
        <Inline gap={2} justify="between" wrap>
          <CardTitle className="text-base">Tarefas do gerente</CardTitle>
          <Button asChild size="sm" variant="outline" data-contract="ver-todas-as-tarefas">
            <Link href="/forja/motor/tarefas">Ver todas as tarefas</Link>
          </Button>
        </Inline>
      </CardHeader>
      <CardContent className="text-sm">
        <Stack gap={2}>
          <Inline gap={2} wrap data-contract="tarefas-do-gerente-contagem">
            {ESTADOS_DO_TRABALHO.map((e) => (
              <Badge key={e.chave} variant={e.variante}>
                {e.rotulo}: {trabalhos.filter((t) => t.estado === e.chave).length}
              </Badge>
            ))}
          </Inline>
          {trabalhos.length === 0 ? (
            <p className="text-xs text-muted-foreground">
              Nenhuma tarefa. Peça na conversa: "cobra todos os vencidos acima de 30 dias". Cartão de reposição aprovado
              também vira tarefa: o gerente acompanha até o estoque voltar.
            </p>
          ) : primeiras.length === 0 ? (
            <p className="text-xs text-muted-foreground">Nenhuma tarefa precisa de você agora.</p>
          ) : (
            <Stack asChild gap={0} divider>
              <ul>
                {primeiras.map((t) => {
                  const cartoes = t.passos.find((p) => p.estado !== 'feito' && p.cartoes.length > 0)?.cartoes ?? [];
                  const primeiro = cartoes[0];
                  return (
                    <li key={t.id} data-testid={`motor-trabalho-${t.id}`} className="py-2">
                      <Stack gap={1}>
                        <Link href={`/forja/motor/tarefas?tarefa=${t.id}`} className="font-medium hover:underline">
                          {t.titulo}
                        </Link>
                        <span className="text-xs text-muted-foreground">{t.proxima_acao}</span>
                        {primeiro !== undefined && (
                          <Inline gap={2}>
                            <Button size="sm" variant="outline" onClick={() => onVerCartao(primeiro)}>
                              {cartoes.length === 1 ? 'Ver o cartão' : `Ver os ${cartoes.length} cartões`}
                            </Button>
                          </Inline>
                        )}
                      </Stack>
                    </li>
                  );
                })}
              </ul>
            </Stack>
          )}
          {outras > 0 && (
            <p className="text-xs text-muted-foreground">
              {outras === 1 ? 'Mais 1 tarefa precisa de você.' : `Mais ${outras} tarefas precisam de você.`}
            </p>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
