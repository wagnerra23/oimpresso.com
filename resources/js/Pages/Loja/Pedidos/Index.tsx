// Loja/Pedidos — Reservas e pedidos (/loja/pedidos). Chaves `reserva_com_sinal` e `pedido_online` (UC-VLOJ-350 a 357).
// Peça guardada com sinal e prazo, no balcão ou pela conversa, até virar venda. Quem confere e grava é o servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import LinksDasVendedoras from './_components/LinksDasVendedoras';
import NovoPedido from './_components/NovoPedido';
import DetalheDoPedido from './_components/DetalheDoPedido';
import { brl, dia, type PedidoAberto, type PedidoLinha } from './_components/pedido';

export interface PedidosProps {
  filtros: { estado: string; q: string }; abas: { estado: string; rotulo: string; n: number }[]; pedidos: PedidoLinha[]; detalhe: PedidoAberto | null;
  sinaisDeHoje: { forma: string; valor: number }[]; origens: Record<string, string>; formas: Record<string, string>; formasDoSinal: Record<string, string>;
  locais: { id: number; nome: string }[]; vendedoras: { id: number; nome: string }[]; prazoPadrao: string; hoje: string; cliente: { id: number; nome: string } | null;
  permissoes: { criar: boolean; dinheiro: boolean };
}
const URL_DA_TELA = '/loja/pedidos';

export default function Pedidos(p: PedidosProps) {
  const doBalcao = 'balcao' in p.origens;
  const deFora = Object.keys(p.origens).find((o) => o !== 'balcao');
  // Vindo da ficha ou da conversa com ?cliente=, já abre com o cliente escolhido.
  const [novo, setNovo] = useState<string | null>(p.cliente ? (deFora ?? 'balcao') : null);
  const [links, setLinks] = useState(false);
  const [busca, setBusca] = useState(p.filtros.q);
  const ir = (mais: Record<string, string | number | undefined>) => router.get(URL_DA_TELA, { estado: p.filtros.estado, q: p.filtros.q || undefined, ...mais }, { preserveState: true, preserveScroll: true });

  return (
    <>
      <Head title="Reservas e pedidos" />
      <PageHeader
        title="Reservas e pedidos" subtitle="Peças guardadas para o cliente: com sinal, prazo e entrega."
        actions={p.permissoes.criar ? (
          <Inline gap={2} wrap>
            {doBalcao && <Button onClick={() => setNovo('balcao')}>Nova reserva</Button>}
            {deFora && <Button variant={doBalcao ? 'outline' : 'default'} onClick={() => setNovo(deFora)}>Novo pedido</Button>}
            {deFora && <Button variant="outline" onClick={() => setLinks(true)}>Link da vendedora</Button>}
          </Inline>
        ) : undefined}
      />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {p.sinaisDeHoje.length > 0 && (
          <p className="text-sm text-muted-foreground">Sinais de hoje sem turno de caixa aberto: {p.sinaisDeHoje.map((s) => `${s.forma} ${brl(s.valor)}`).join(' · ')}. Esse dinheiro não aparece no fechamento do caixa: some à parte ao contar a gaveta.</p>
        )}
        <Inline gap={2} wrap justify="between">
          <Inline asChild gap={2} wrap>
            <nav aria-label="Filtrar pedidos">
              {p.abas.map((a) => <Button key={a.estado} type="button" size="sm" variant={a.estado === p.filtros.estado ? 'default' : 'outline'} aria-current={a.estado === p.filtros.estado ? 'page' : undefined} onClick={() => ir({ estado: a.estado })}>{a.rotulo} ({a.n})</Button>)}
            </nav>
          </Inline>
          <form onSubmit={(e) => { e.preventDefault(); ir({ q: busca.trim() || undefined }); }}>
            <Input type="search" aria-label="Buscar reserva" placeholder="Número ou cliente" value={busca} onChange={(e) => setBusca(e.target.value)} />
          </form>
        </Inline>
        <Card>
          <CardContent className="py-2">
            {p.pedidos.length === 0
              ? <EmptyState icon="package" title={p.filtros.q ? 'Nada com essa busca' : 'Nada por aqui'} description={p.filtros.q ? 'Tente o número da reserva ou outro nome.' : 'Quando um cliente pedir para guardar uma peça, registre aqui.'} />
              : (
                <ul className="divide-y divide-border">
                  {p.pedidos.map((l) => (
                    <li key={l.id}>
                      <button type="button" className="w-full py-3 text-left hover:bg-muted" onClick={() => ir({ ver: l.id })}>
                        <Inline gap={3} justify="between" wrap>
                          <Stack gap={0} align="start">
                            <Inline gap={2} wrap><strong>{l.cliente}</strong><Badge variant={l.vencido ? 'danger' : 'neutral'}>{l.vencido ? 'Prazo vencido' : l.etapa_nome}</Badge></Inline>
                            <span className="text-xs text-muted-foreground">{l.numero} · {l.origem} · {l.entrega ? 'entrega' : 'retira na loja'}{l.ate ? ` · até ${dia(l.ate)}` : ''}</span>
                          </Stack>
                          <Stack gap={0} align="end"><span className="font-medium">{brl(l.total)}</span>{l.falta > 0 && l.sinal > 0 && <span className="text-xs text-muted-foreground">falta {brl(l.falta)}</span>}</Stack>
                        </Inline>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
          </CardContent>
        </Card>
      </Stack>
      {novo !== null && (
        <NovoPedido key={novo} aberto origem={novo} origens={p.origens} formas={p.formas} formasDoSinal={p.formasDoSinal} locais={p.locais} vendedoras={p.vendedoras}
          prazoPadrao={p.prazoPadrao} hoje={p.hoje} cliente={p.cliente} onFechar={() => setNovo(null)} onFeito={(id) => { setNovo(null); router.get(URL_DA_TELA, { ver: id }); }} />
      )}
      {links && <LinksDasVendedoras onFechar={() => setLinks(false)} />}
      <DetalheDoPedido pedido={p.detalhe} formas={p.formas} formasDoSinal={p.formasDoSinal} hoje={p.hoje} permissoes={p.permissoes}
        onFechar={() => ir({ ver: undefined })} onMudou={() => router.reload()} />
    </>
  );
}

Pedidos.layout = (page: ReactNode) => <AppShellV2 title="Reservas e pedidos" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Reservas e pedidos' }]}>{page}</AppShellV2>;
