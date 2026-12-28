// Loja/Fidelidade — Fidelidade por nível (/loja/fidelidade), UC-VLOJ-510 a 514. Chave `fidelidade_por_nivel`.
// O comprado no período define o nível; o nível multiplica os pontos que o sistema já conta.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import Tabela from '../_shared/Tabela';
import { brl, primeiroErro, qtd } from '../_shared/texto';

interface Nivel { nome: string; minimo: number; multiplicador: number }
interface Cliente { id: number; nome: string; comprado: number; pontos: number; nivel: string | null; multiplicador: number; proximo: string | null; falta: number | null }
export interface FidelidadeProps { niveis: Nivel[]; meses: number; busca: string; pontos: { ligados: boolean; por: number }; podeMudar: boolean; clientes: Cliente[]; por_nivel: Record<string, number>; cortou: boolean }

function Niveis({ niveis, por }: { niveis: Nivel[]; por: number }) {
  const [lista, setLista] = useState(niveis);
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const muda = (i: number, m: Partial<Nivel>) => { setAviso(null); setLista(lista.map((n, j) => (j === i ? { ...n, ...m } : n))); };
  async function salvar() {
    setOcupado(true); setAviso(null);
    const r = await enviarJson('/loja/fidelidade', { niveis: lista });
    setOcupado(false);
    setAviso(r.ok ? { erro: false, texto: 'Níveis gravados. Valem nas próximas vendas; as já feitas ficam como estão.' } : { erro: true, texto: primeiroErro(r.erros) });
    if (r.ok) router.reload({ only: ['niveis', 'clientes', 'por_nivel'] });
  }
  return (
    <Stack gap={3} align="stretch">
      {lista.map((n, i) => (
        <Inline key={i} gap={2} wrap className="text-sm" data-contract="nivel">
          <Input aria-label={`Nome do nível ${i + 1}`} className="w-32!" maxLength={40} value={n.nome} onChange={(e) => muda(i, { nome: e.target.value })} />
          <span>a partir de R$</span>
          <NumericInputPtBR aria-label={`Comprado para o nível ${i + 1}, em reais`} className="w-32!" precision={2} value={n.minimo} onChange={(v) => muda(i, { minimo: v })} />
          <span>multiplica os pontos por</span>
          <NumericInputPtBR aria-label={`Multiplicador do nível ${i + 1}`} className="w-20!" precision={2} value={n.multiplicador} onChange={(v) => muda(i, { multiplicador: v })} />
          {por > 0 && <span className="text-muted-foreground">(venda de {brl(100)} dá {qtd(Math.floor(Math.round((100 / por) * n.multiplicador * 1e6) / 1e6))} pontos)</span>}
          <Button size="sm" variant="ghost" aria-label={`Tirar o nível ${n.nome || i + 1}`} onClick={() => { setAviso(null); setLista(lista.filter((_, j) => j !== i)); }}>Tirar</Button>
        </Inline>
      ))}
      <Inline gap={2}>
        <Button size="sm" variant="outline" disabled={lista.length >= 8} onClick={() => setLista([...lista, { nome: '', minimo: (lista.at(-1)?.minimo ?? 0) + 500, multiplicador: lista.at(-1)?.multiplicador ?? 1 }])}>Novo nível</Button>
        <Button size="sm" disabled={ocupado} onClick={() => void salvar()}>Gravar níveis</Button>
      </Inline>
      {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={`text-sm ${aviso.erro ? 'text-destructive' : ''}`}>{aviso.texto}</p>}
    </Stack>
  );
}

export default function Fidelidade({ niveis, meses, busca, pontos, podeMudar, clientes, por_nivel, cortou }: FidelidadeProps) {
  const [q, setQ] = useState(busca);
  return (
    <>
      <Head title="Fidelidade por nível" />
      <PageHeader title="Fidelidade por nível" subtitle={`O que a cliente comprou nos últimos ${meses} ${meses === 1 ? 'mês' : 'meses'}, menos o que devolveu, define o nível. A compra que faz subir conta na próxima.`} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {!pontos.ligados && <p role="note" className="text-sm">Os pontos estão desligados nesta empresa: ligue em Configurações da empresa, Pontos de recompensa. Sem eles o nível aparece aqui, mas não dá nada.</p>}
        <Card>
          <CardHeader><CardTitle className="text-base">Níveis</CardTitle></CardHeader>
          <CardContent>
            {podeMudar ? <Niveis key={JSON.stringify(niveis)} niveis={niveis} por={pontos.por} />
              : <ul className="text-sm">{niveis.map((n) => <li key={n.nome}>{n.nome}: a partir de {brl(n.minimo)}, pontos × {qtd(n.multiplicador)}</li>)}</ul>}
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle className="text-base">Clientes</CardTitle></CardHeader>
          <CardContent>
            <Stack gap={3} align="stretch">
              <Inline gap={3} wrap justify="between">
                <form onSubmit={(e) => { e.preventDefault(); router.get('/loja/fidelidade', q.trim() ? { q: q.trim() } : {}, { preserveScroll: true }); }}>
                  <Input type="search" aria-label="Procurar cliente" placeholder="Nome ou celular" value={q} onChange={(e) => setQ(e.target.value)} />
                </form>
                <span className="text-sm text-muted-foreground">{Object.entries(por_nivel).map(([n, t]) => `${n}: ${t}`).join(' · ')}</span>
              </Inline>
              {clientes.length === 0
                ? <EmptyState icon="users" title="Nenhuma cliente com compra no período" description={busca ? 'Procure por outro nome.' : 'Quem comprar com cadastro aparece aqui.'} />
                : (
                  <Tabela legenda="Clientes por nível" linhas={clientes} chave={(c) => c.id} colunas={[
                    { titulo: 'Cliente', ver: (c) => c.nome },
                    { titulo: 'Nível', ver: (c) => (c.nivel ? <Badge variant="secondary">{c.nivel}</Badge> : 'Sem nível') },
                    { titulo: 'Comprado', numero: true, ver: (c) => brl(c.comprado) },
                    { titulo: 'Falta para subir', numero: true, ver: (c) => (c.falta === null ? (c.nivel ? 'Já está no último' : 'Crie os níveis primeiro') : `${brl(c.falta)} para ${c.proximo}`) },
                    { titulo: 'Pontos', numero: true, ver: (c) => qtd(c.pontos) },
                  ]} />
                )}
              {cortou && <p className="text-xs text-muted-foreground">Mostrando as 100 que mais compraram. Procure pelo nome para ver outra.</p>}
            </Stack>
          </CardContent>
        </Card>
      </Stack>
    </>
  );
}

Fidelidade.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
