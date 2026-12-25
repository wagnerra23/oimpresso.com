// Loja/Atendimento — Ajuda no atendimento (/loja/atendimento), UC-VLOJ-466 e 467: o que combina com a peça e o tamanho da cliente.
// Para usar com a cliente na frente: escolhe a peça (e a cliente, se quiser) e lê a resposta. Só consulta.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import BuscaDePeca, { type PecaAchada } from '../_shared/BuscaDePeca';
import EscolherCliente, { type ClienteEscolhido } from '../_shared/EscolherCliente';
import { EscolhaDoFiltro } from '../_shared/Filtros';

interface Sugestao {
  combina: { base: 'vendas' | 'colecao' | 'nada'; pecas: { product_id: number; peca: string; vendas: number | null; tamanhos: string[] }[] } | null;
  tamanho: { tamanho: string | null; porque: string; voltou: string[] } | null;
}
export interface AtendimentoProps { lojas: Record<string, string>; combina: boolean; tamanho: boolean }

export default function Atendimento({ lojas, combina, tamanho }: AtendimentoProps) {
  const [peca, setPeca] = useState<{ product_id: number; peca: string } | null>(null);
  const [cliente, setCliente] = useState<ClienteEscolhido | null>(null);
  const [loja, setLoja] = useState<string | null>(null);
  const [resposta, setResposta] = useState<Sugestao | null>(null);
  const [erro, setErro] = useState(false);
  useEffect(() => {
    setResposta(null);
    if (!peca) return undefined;
    const corta = new AbortController();
    const q = new URLSearchParams({ product_id: String(peca.product_id), ...(cliente ? { contact_id: String(cliente.id) } : {}), ...(loja ? { loja } : {}) });
    fetch(`/loja/atendimento/sugestao?${q}`, { headers: { Accept: 'application/json' }, signal: corta.signal })
      .then((r) => { if (!r.ok) throw new Error(); return r.json(); }).then((j: Sugestao) => { setErro(false); setResposta(j); })
      .catch((e: Error) => { if (e.name !== 'AbortError') setErro(true); });
    return () => corta.abort();
  }, [peca, cliente, loja]);

  const t = resposta?.tamanho;
  const c = resposta?.combina;
  return (
    <>
      <Head title="Ajuda no atendimento" />
      <PageHeader title="Ajuda no atendimento" subtitle="EscolhaDoFiltro a peça que a cliente quer. O resto sai das vendas da loja." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Card>
          <CardContent className="pt-6">
            <Grid fit="sm" gap={4}>
              <Stack gap={1} align="stretch">
                <Label>Peça</Label>
                <BuscaDePeca url="/loja/atendimento/pecas" rotulo="Peça" escolhida={peca?.peca ?? null} onEscolher={(p: PecaAchada | null) => setPeca(p)} />
              </Stack>
              {tamanho && <EscolherCliente url="/loja/atendimento/clientes" valor={cliente} onChange={setCliente} rotulo="Cliente (para o tamanho)" />}
              {Object.keys(lojas).length > 1 && <EscolhaDoFiltro rotulo="Loja" valor={loja} opcoes={lojas} todas="Todas" mudar={setLoja} />}
            </Grid>
          </CardContent>
        </Card>
        {erro && <p role="alert" className="text-sm text-destructive">Não deu para consultar agora. Tente de novo.</p>}
        {peca && tamanho && !cliente && <p className="text-sm text-muted-foreground">EscolhaDoFiltro a cliente para ver o tamanho dela.</p>}
        {t && (
          <Card>
            <CardHeader><CardTitle className="text-base">Tamanho dela nesta peça</CardTitle></CardHeader>
            <CardContent>
              <p className="text-2xl font-semibold">{t.tamanho ?? 'Não sei dizer'}</p>
              <p className="text-sm text-muted-foreground">{t.porque}</p>
              {t.voltou.length > 0 && <p className="text-sm">Desta mesma peça, ela já devolveu: {t.voltou.join(', ')}.</p>}
            </CardContent>
          </Card>
        )}
        {combina && c && (
          <Card>
            <CardHeader><CardTitle className="text-base">Combina com {peca?.peca}</CardTitle></CardHeader>
            <CardContent>
              {c.base === 'nada' && <p className="text-sm text-muted-foreground">Ainda não há venda junto suficiente para sugerir.</p>}
              {c.base === 'colecao' && <p className="text-sm text-muted-foreground">Ainda sem venda junto: estas são da mesma coleção.</p>}
              <ul className="divide-y divide-border">
                {c.pecas.map((p) => (
                  <li key={p.product_id} className="py-3">
                    <Inline gap={3} justify="between" wrap>
                      <Stack gap={0} align="start">
                        <span className="font-medium">{p.peca}</span>
                        <span className="text-sm text-muted-foreground">Tem: {p.tamanhos.join(', ')}{p.vendas !== null && ` · saiu junto em ${p.vendas} vendas`}</span>
                      </Stack>
                      <Button size="sm" variant="outline" aria-label={`Ver ${p.peca}`} onClick={() => setPeca({ product_id: p.product_id, peca: p.peca })}>Ver esta</Button>
                    </Inline>
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        )}
      </Stack>
    </>
  );
}

Atendimento.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
