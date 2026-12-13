// Tarefas do próprio gerente (onda B): trabalho de vários passos que ele toca sozinho.
// Quatro estados: precisa de você, trabalhando, parado (com motivo) e feito (com resultado).
// O que sai da empresa é cartão na lista "Para decidir": aqui não se aprova nada, só se marca
// como feito o passo que é do dono (ex.: conferir o rascunho em Compras), se para ou se retoma.

import { router } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import { ESTADOS_DO_TRABALHO, type TrabalhoDoGerente } from './tipos';

const MARCA_DO_PASSO: Record<string, string> = { feito: '✓', parado: '!', a_fazer: '○' };

function Trabalho({ t, onVerCartao }: { t: TrabalhoDoGerente; onVerCartao: (id: number) => void }) {
  const estado = ESTADOS_DO_TRABALHO.find((e) => e.chave === t.estado);
  const post = (acao: string) => router.post(`/forja/motor/gerente/trabalhos/${t.id}/${acao}`, {}, { preserveScroll: true });
  const cartoesDoPasso = t.passos.find((p) => p.estado !== 'feito' && p.cartoes.length > 0)?.cartoes ?? [];

  return (
    <li data-testid={`motor-trabalho-${t.id}`} className="py-3">
      <Stack gap={2}>
        <Inline gap={2} wrap justify="between">
          <span className="font-medium">{t.titulo}</span>
          <Badge variant={estado?.variante ?? 'neutral'}>{estado?.rotulo ?? t.estado}</Badge>
        </Inline>
        {t.estado === 'parado' && t.motivo && <p className="text-xs text-destructive">Parado: {t.motivo}</p>}
        {t.estado === 'feito' && t.resultado && <p className="text-xs">Resultado: {t.resultado}</p>}
        {t.estado !== 'feito' && t.proxima_acao && <p className="text-xs">Próximo passo: {t.proxima_acao}</p>}
        <details className="text-xs text-muted-foreground">
          <summary className="cursor-pointer">Passos ({t.passos.filter((p) => p.estado === 'feito').length} de {t.passos.length})</summary>
          <ol className="mt-1 space-y-1">
            {t.passos.map((p, i) => (
              <li key={i}>
                {MARCA_DO_PASSO[p.estado] ?? '○'} {p.texto}
                {p.quem === 'dono' ? ' (você)' : ''}
                {p.resultado ? ` — ${p.resultado}` : ''}
                {p.estado === 'parado' && p.motivo ? ` — parado: ${p.motivo}` : ''}
                {p.estado === 'a_fazer' && p.detalhe ? ` — ${p.detalhe}` : ''}
              </li>
            ))}
          </ol>
          {t.pedido && <p className="mt-1">Você pediu: "{t.pedido}"</p>}
        </details>
        {(cartoesDoPasso.length > 0 || t.pode_marcar_feito || t.pode_parar || t.pode_retomar) && (
          <Inline gap={2} wrap>
            {cartoesDoPasso.length > 0 && t.estado !== 'feito' && (
              <Button size="sm" variant="outline" onClick={() => onVerCartao(cartoesDoPasso[0])}>
                {cartoesDoPasso.length === 1 ? 'Ver o cartão' : `Ver os ${cartoesDoPasso.length} cartões`}
              </Button>
            )}
            {t.pode_marcar_feito && (
              <Button size="sm" onClick={() => post('feito')}>
                Já fiz
              </Button>
            )}
            {t.pode_parar && (
              <Button size="sm" variant="ghost" onClick={() => post('parar')}>
                Parar
              </Button>
            )}
            {t.pode_retomar && (
              <Button size="sm" variant="outline" onClick={() => post('retomar')}>
                Retomar
              </Button>
            )}
          </Inline>
        )}
      </Stack>
    </li>
  );
}

export default function TarefasDoGerente({
  trabalhos,
  soQuePrecisa,
  onVerCartao,
  onMostrarTudo,
}: {
  trabalhos: TrabalhoDoGerente[];
  soQuePrecisa: boolean;
  onVerCartao: (id: number) => void;
  onMostrarTudo: () => void;
}) {
  const visiveis = soQuePrecisa ? trabalhos.filter((t) => t.estado === 'precisa_de_voce') : trabalhos;
  const escondidas = trabalhos.length - visiveis.length;

  return (
    <Card data-contract="tarefas-do-gerente" className="mt-8">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Tarefas do gerente</CardTitle>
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
          ) : visiveis.length === 0 ? (
            <p className="text-xs text-muted-foreground">Nenhuma tarefa do gerente precisa de você agora.</p>
          ) : (
            <ul className="divide-y divide-border">
              {visiveis.map((t) => (
                <Trabalho key={t.id} t={t} onVerCartao={onVerCartao} />
              ))}
            </ul>
          )}
          {soQuePrecisa && escondidas > 0 && (
            <p className="text-xs text-muted-foreground">
              {escondidas === 1 ? '1 tarefa o gerente toca sozinho.' : `${escondidas} tarefas o gerente toca sozinho.`}{' '}
              <button type="button" className="underline" onClick={onMostrarTudo}>
                Mostrar tudo
              </button>
            </p>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
