// O que a empresa de software conta a quem usa: as novidades, o plano e o aviso no alto (US-FORJA-030).
// Só aparece com a função ligada para a empresa da pessoa; o servidor decide o que ela pode ler.
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { Star, TriangleAlert } from 'lucide-react';
import { Box, Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { abrirRelatar, falar } from '@/Lib/chamados';

interface Novidade { id: number; tipo: 'novidade' | 'manutencao' | 'problema'; titulo: string; texto: string; inicio: string | null; fim: string | null; publicada_em: string; resolvida_em: string | null; atualizacoes: Array<{ texto: string; created_at: string }>; lida: boolean }
interface ItemDoPlano { id: number; titulo: string; situacao: string; prazo: string | null; apoiei: boolean }
export interface Aviso { id: number; tipo: string; titulo: string; texto: string; inicio: string | null; fim: string | null }

const dia = (d: string) => d.slice(0, 10).split('-').reverse().join('/');
const hora = (d: string) => `${dia(d)} às ${d.slice(11, 16)}`;

function useLeitura() {
  const [dados, setDados] = useState<{ novidades: Novidade[]; plano: ItemDoPlano[] | null } | null>(null);
  const [falhou, setFalhou] = useState(false);
  const ler = useCallback(async () => {
    const r = await falar<{ novidades: Novidade[]; plano: ItemDoPlano[] | null }>('/novidades');
    setFalhou(!r.ok);
    if (r.dados) setDados(r.dados);
  }, []);
  useEffect(() => void ler(), [ler]);
  const espera: ReactNode = falhou
    ? <Stack gap={2} align="start"><Text size="sm" tone="destructive" role="alert">Não foi possível carregar.</Text><Button size="sm" variant="outline" onClick={() => void ler()}>Tentar de novo</Button></Stack>
    : <Skeleton className="h-24 w-full" />;
  return { dados, espera, ler };
}

export function Novidades({ token }: { token?: string }) {
  const { dados, espera } = useLeitura();
  // Abriu e viu: conta como lida. O selo "Nova" fica até a janela fechar.
  useEffect(() => { if (dados?.novidades.some((n) => !n.lida)) void falar('/novidades/lidas', {}, token); }, [dados, token]);
  if (!dados) return <>{espera}</>;
  if (!dados.novidades.length) return <Text size="sm" tone="muted">Nenhuma novidade por enquanto.</Text>;
  return (
    <ul className="divide-y" aria-label="Novidades">
      {dados.novidades.map((n) => (
        <li key={n.id} className="space-y-1 py-4 first:pt-0">
          <Inline gap={2} wrap>
            <Text as="h3" size="base" weight="semibold">{n.titulo}</Text>
            {!n.lida && <Badge variant="info">Nova</Badge>}
            {n.tipo !== 'novidade' && (n.resolvida_em ? <Badge variant="success" dot>Resolvido</Badge> : <Badge variant="warning" dot>{n.tipo === 'manutencao' ? 'Manutenção' : 'Estamos resolvendo'}</Badge>)}
          </Inline>
          <Text size="xs" tone="muted">{n.tipo === 'manutencao' && n.inicio && n.fim ? `De ${hora(n.inicio)} a ${hora(n.fim)}` : dia(n.publicada_em)}</Text>
          <Text size="sm" className="whitespace-pre-line break-words">{n.texto}</Text>
          {n.atualizacoes.map((a, i) => <Text key={i} size="sm"><b>{hora(a.created_at)}:</b> {a.texto}</Text>)}
        </li>
      ))}
    </ul>
  );
}

export function PlanoPublicado({ token }: { token?: string }) {
  const { dados, espera, ler } = useLeitura();
  const [erro, setErro] = useState<string | null>(null);
  if (!dados) return <>{espera}</>;
  if (!dados.plano?.length) return <Text size="sm" tone="muted">Nada no plano por enquanto.</Text>;
  const apoiar = async (x: ItemDoPlano) => {
    const r = await falar(`/novidades/plano/${x.id}`, {}, token);
    setErro(r.ok ? null : r.msg);
    if (r.ok) await ler();
  };
  return (
    <Stack gap={2}>
      <Text size="sm" tone="muted">O que estamos fazendo. Se algo ajuda você, conte com um toque.</Text>
      {erro && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
      <ul className="divide-y" aria-label="Plano">
        {dados.plano.map((x) => (
          <Inline asChild key={x.id} justify="between" gap={3} wrap className="py-3">
            <li>
              <Stack gap={1}>
                <Text size="sm">{x.titulo}</Text>
                <Inline gap={2}><Badge variant={x.situacao === 'Pronto' ? 'success' : x.situacao === 'Em andamento' ? 'info' : 'neutral'} dot>{x.situacao}</Badge>{x.prazo && x.situacao !== 'Pronto' && <Text as="span" size="xs" tone="muted">previsto para {dia(x.prazo)}</Text>}</Inline>
              </Stack>
              {x.situacao !== 'Pronto' && <Button size="sm" variant={x.apoiei ? 'secondary' : 'outline'} aria-pressed={x.apoiei} aria-label={`Também preciso: ${x.titulo}`} onClick={() => void apoiar(x)}>{x.apoiei ? 'Você precisa disto' : 'Também preciso'}</Button>}
            </li>
          </Inline>
        ))}
      </ul>
    </Stack>
  );
}

/** "Ficou bom?" no chamado que terminou. Vale a última nota; a palavra é opcional. */
export function DarNota({ tarefa, nota, token }: { tarefa: string; nota: number | null; token?: string }) {
  const [dada, setDada] = useState(nota);
  const [texto, setTexto] = useState('');
  const [msg, setMsg] = useState<{ ok: boolean; texto: string } | null>(null);
  const dar = async (n: number, t?: string) => {
    const r = await falar(`/novidades/nota/${tarefa}`, { nota: n, texto: t || null }, token);
    setMsg({ ok: r.ok, texto: r.msg });
    if (r.ok) setDada(n);
  };
  return (
    <Stack gap={2}>
      <Inline gap={1} role="group" aria-label="Ficou bom?">
        <Text as="span" size="sm" className="mr-1">Ficou bom?</Text>
        {[1, 2, 3, 4, 5].map((n) => (
          <Button key={n} type="button" size="icon" variant="ghost" className="size-9" aria-label={`Nota ${n} de 5`} aria-pressed={dada === n} onClick={() => void dar(n)}>
            <Star className={dada !== null && n <= dada ? 'size-5 text-warning' : 'size-5 text-muted-foreground'} fill={dada !== null && n <= dada ? 'currentColor' : 'none'} aria-hidden />
          </Button>
        ))}
      </Inline>
      {msg && <Text size="sm" tone={msg.ok ? 'muted' : 'destructive'} role={msg.ok ? 'status' : 'alert'}>{msg.texto}</Text>}
      {msg?.ok && dada !== null && (
        <Inline gap={2} asChild>
          <form onSubmit={(e) => { e.preventDefault(); void dar(dada, texto.trim()); setTexto(''); }}>
            <Input aria-label="Quer dizer por quê?" placeholder="Quer dizer por quê? (opcional)" maxLength={300} value={texto} onChange={(e) => setTexto(e.target.value)} />
            <Button type="submit" size="sm" variant="outline" disabled={!texto.trim()}>Enviar</Button>
          </form>
        </Inline>
      )}
    </Stack>
  );
}

/** O que a pessoa precisa saber agora: problema em aberto ou manutenção perto. Fica até terminar. */
export function AvisoNoAlto({ aviso }: { aviso: Aviso | null | undefined }) {
  if (!aviso) return null;
  return (
    <Box role="status" px={4} py={2} className="border-b border-warning/20 bg-warning-soft text-warning-fg" data-contract="aviso-do-sistema">
      <Inline gap={2} wrap>
        <TriangleAlert className="size-4 shrink-0" aria-hidden />
        <span className="text-sm font-medium">{aviso.titulo}</span>
        {aviso.tipo === 'manutencao' && aviso.inicio && aviso.fim && <span className="text-sm">De {hora(aviso.inicio)} a {hora(aviso.fim)}</span>}
        <Button size="sm" variant="link" className="h-auto p-0 text-warning-fg underline" onClick={() => abrirRelatar('novidades')}>Ver mais</Button>
      </Inline>
    </Box>
  );
}
