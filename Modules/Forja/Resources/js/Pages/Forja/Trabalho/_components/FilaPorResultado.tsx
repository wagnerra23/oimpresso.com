// O que fazer primeiro: quantos clientes ganham e quanto dói, pelo trabalho que dá, com a conta à vista.
import { useCallback, useEffect, useState } from 'react';
import { Box, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { falar } from '@/Lib/chamados';
import { dia, numero, plural } from '../../Desenvolvimento/_components/comum';
import { Miudo, Situacao } from '../../Desenvolvimento/_components/pecas';

interface Item { id: string; titulo: string; situacao: string; quem: string | null; pontos: number; na_frente: boolean; clientes: number; conta: Array<{ nome: string; pontos: number }>; divide: string }
interface Fila { fila: Item[]; previsao: { por_semana: number; datas: Record<string, { cedo: string; tarde: string }> } }

export default function FilaPorResultado({ abrir, equipe }: { abrir?: (id: string) => void; equipe?: string | null }) {
  const [f, setF] = useState<Fila | null>(null);
  const [falhou, setFalhou] = useState(false);
  const [conta, setConta] = useState<string | null>(null);
  const ler = useCallback(async () => {
    const r = await falar<Fila>(`/forja/tarefas/fila${equipe ? `?equipe=${equipe}` : ''}`);
    setFalhou(!r.ok);
    if (r.dados) setF(r.dados);
  }, [equipe]);
  useEffect(() => void ler(), [ler]);

  if (falhou) return <Stack className="p-3" align="start" gap={2}><Text size="sm" tone="destructive" role="alert">Não foi possível montar a fila.</Text><Button size="sm" variant="outline" onClick={() => void ler()}>Tentar de novo</Button></Stack>;
  if (!f) return <Box p={3}><Skeleton className="h-64 w-full" /></Box>;
  if (!f.fila.length) return <EmptyState icon="list-ordered" title="Nada na fila" />;
  return (
    <Stack gap={2} asChild>
      <ol className="p-3" data-contract="forja.fila-por-resultado">
        <Miudo>{f.previsao.por_semana > 0 ? `A equipe entrega ${numero(f.previsao.por_semana)} por semana; as datas saem daí.` : 'Sem entregas nas últimas semanas, ainda não dá para prever datas.'}</Miudo>
        {f.fila.map((t, i) => {
          const d = f.previsao.datas[t.id];
          return (
            <Box asChild key={t.id} bg="card" border rounded="md" p={3}>
              <li>
                <Inline justify="between" gap={3} wrap>
                  <Inline gap={2} wrap>
                    <Text as="span" size="sm" tone="muted" numeric="tabular">{i + 1}</Text>
                    {abrir ? <Button variant="link" className="h-auto whitespace-normal p-0 text-left" onClick={() => abrir(t.id)}>{t.titulo}</Button> : <Text as="span" weight="medium">{t.titulo}</Text>}
                    {t.na_frente && <Badge variant="danger">Impede um cliente de trabalhar</Badge>}
                    {t.situacao !== 'todo' && <Situacao s={t.situacao} />}
                  </Inline>
                  <Inline gap={3}>
                    {d && <Miudo>{d.cedo === d.tarde ? `sai perto de ${dia(d.cedo)}` : `sai entre ${dia(d.cedo).slice(0, 5)} e ${dia(d.tarde).slice(0, 5)}`}</Miudo>}
                    <Button size="sm" variant="ghost" aria-expanded={conta === t.id} onClick={() => setConta(conta === t.id ? null : t.id)}>{plural(Math.round(t.pontos), 'ponto', 'pontos')}</Button>
                  </Inline>
                </Inline>
                {conta === t.id && <Text size="sm" tone="muted">{t.conta.length ? t.conta.map((c) => `${c.nome}: ${numero(c.pontos)}`).join(' + ') : 'Ninguém disse ainda a quem ajuda'}; {t.divide}. Total: {numero(t.pontos)}.</Text>}
              </li>
            </Box>
          );
        })}
      </ol>
    </Stack>
  );
}
