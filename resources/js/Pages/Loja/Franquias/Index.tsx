// Loja/Franquias — franqueados, pedidos e royalties do mês (/loja/franquias). Chave `franquia` (UC-VLOJ-688 a 697).
// A mesma tela serve à rede e ao franqueado: o servidor só manda o que cada um pode ver. As contas são de App\Services\Loja\RoyaltiesDoMes.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import SubNav from '@/Components/shared/SubNav';
import { Inline, Stack } from '@/Components/layout';
import { brl, dia } from '../_shared/texto';
import ContaDoFranqueado from './_components/ContaDoFranqueado';
import Contrato from './_components/Contrato';
import { mesDaFranquia, taxaDaFranquia, type ContaDoMes, type Franqueado, type PedidoAberto, type PedidoNaLista } from './_components/franquia';
import PedidoNovoDaFranquia from './_components/PedidoNovoDaFranquia';
import PedidoDaFranquia from './_components/PedidoDaFranquia';

export interface FranquiasProps {
  rede: boolean; mes: string; mesAtual: string; hoje: string; franqueados: Franqueado[]; contas: ContaDoMes[] | null; fundoDoAno: number | null; pedidos: PedidoNaLista[]; aberto: PedidoAberto | null;
  situacoes: Record<string, string>; lojas: Record<string, string>; tabelas: Record<string, string>; podePedir: boolean;
}
type Aba = 'mes' | 'pedidos' | 'contratos';

export default function Franquias({ rede, mes, mesAtual, hoje, franqueados, contas, fundoDoAno, pedidos, aberto, situacoes, lojas, tabelas, podePedir }: FranquiasProps) {
  const [aba, setAba] = useState<Aba>(contas && !aberto ? 'mes' : 'pedidos');
  const [contrato, setContrato] = useState<Franqueado | 'novo' | null>(null);
  const [pedindo, setPedindo] = useState(false);
  const ir = (mais: Record<string, string | number | undefined>) => router.get('/loja/franquias', { mes, ...mais }, { preserveScroll: true, preserveState: true });
  const esperando = pedidos.filter((p) => ['enviado', 'aprovado', 'separado'].includes(p.situacao)).length;
  const abas = [...(contas ? [{ value: 'mes', label: 'Royalties do mês' }] : []), { value: 'pedidos', label: 'Pedidos', ...(esperando ? { badge: esperando } : {}) }, ...(rede ? [{ value: 'contratos', label: 'Franqueados' }] : [])];

  return (
    <>
      <Head title="Franquias" />
      <PageHeader title="Franquias" subtitle={rede ? 'O pedido, a venda e os royalties de cada franqueado.' : 'Seus pedidos de mercadoria e a conta do mês com a rede.'}
        actions={<Inline gap={2}>{podePedir && franqueados.length > 0 && <Button variant={rede ? 'outline' : 'default'} onClick={() => setPedindo(true)}>Pedir mercadoria</Button>}{rede && <Button onClick={() => setContrato('novo')}>Novo franqueado</Button>}</Inline>} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {franqueados.length === 0 ? (
          <Card><CardContent className="py-4"><EmptyState icon="store" title="Nenhum franqueado" description={rede ? 'Cadastre o franqueado com as lojas dele e o contrato. O mês é calculado sozinho.' : 'As lojas em que você trabalha não são de um franqueado, ou nem todas as dele são suas.'} /></CardContent></Card>
        ) : (
          <>
            {abas.length > 1 && <SubNav ariaLabel="Franquias" value={aba} onChange={(v) => setAba(v as Aba)} items={abas} />}
            {aba === 'mes' && contas && (
              <Stack gap={4} align="stretch">
                <Inline gap={3} wrap align="end" justify="between">
                  <Stack gap={1}><Label htmlFor="fr-mes">Mês</Label><Input id="fr-mes" type="month" max={mesAtual} defaultValue={mes} key={mes} onChange={(e) => { if (/^20\d{2}-\d{2}$/.test(e.target.value) && e.target.value !== mes) ir({ mes: e.target.value }); }} /></Stack>
                  {fundoDoAno !== null && <span className="text-sm text-muted-foreground">Fundo de propaganda fechado em {mes.slice(0, 4)}: {brl(fundoDoAno)}</span>}
                </Inline>
                {mes >= mesAtual && <p className="text-sm text-muted-foreground">{mesDaFranquia(mes)} ainda não acabou: os números são de até agora.</p>}
                {contas.length === 0 ? <Card><CardContent className="py-4"><EmptyState icon="calendar" title="Nenhum contrato valendo neste mês" description="Escolha outro mês, ou confira quando o contrato começa." /></CardContent></Card>
                  : contas.map((c) => <ContaDoFranqueado key={`${c.franqueado_id}-${mes}-${c.fechado?.id ?? 0}-${c.relatorio?.vendas ?? ''}-${c.relatorio?.devolucoes ?? ''}`} conta={c} mes={mes} rede={rede} deFora={!!franqueados.find((f) => f.id === c.franqueado_id)?.de_fora} onMudou={() => router.reload()} />)}
              </Stack>
            )}
            {aba === 'pedidos' && (
              <Card><CardContent className="py-2">
                {pedidos.length === 0 ? <EmptyState icon="package" title="Nenhum pedido ainda" description="O pedido de mercadoria do franqueado aparece aqui até ser entregue." /> : (
                  <ul className="divide-y divide-border">
                    {pedidos.map((p) => (
                      <li key={p.id}><button type="button" className="w-full py-3 text-left hover:bg-muted" onClick={() => ir({ ver: p.id })}>
                        <Inline gap={3} justify="between" wrap>
                          <Stack gap={0} align="start"><Inline gap={2} wrap><strong className="text-sm">Pedido {p.id}, {p.nome}</strong><Badge variant={p.situacao === 'concluido' ? 'success' : p.situacao === 'enviado' ? 'warning' : 'neutral'}>{situacoes[p.situacao] ?? p.situacao}</Badge></Inline><span className="text-xs text-muted-foreground">{dia(p.quando)}, para {p.loja ?? 'a loja de fora'}</span></Stack>
                          <span className="text-sm tabular-nums">{brl(p.total)}</span>
                        </Inline>
                      </button></li>
                    ))}
                  </ul>
                )}
              </CardContent></Card>
            )}
            {aba === 'contratos' && rede && (
              <Card><CardContent className="py-2"><ul className="divide-y divide-border">
                {franqueados.map((f) => (
                  <li key={f.id} className="py-3"><Inline gap={3} justify="between" wrap>
                    <Stack gap={0} align="start"><strong className="text-sm">{f.nome}</strong><span className="text-xs text-muted-foreground">{[...f.lojas.map((l) => l.nome), ...(f.de_fora ? ['loja de fora'] : [])].join(', ')}</span>
                      <span className="text-xs text-muted-foreground">Royalties {taxaDaFranquia(f.royalties_pct ?? 0)}, fundo {taxaDaFranquia(f.fundo_pct ?? 0)}, mínimo {brl(f.minimo ?? 0)}, vence dia {f.dia_vencimento}, desde {dia(f.inicio ?? '')}{f.fim ? ` até ${dia(f.fim)}` : ''}</span></Stack>
                    <Button size="sm" variant="outline" aria-label={`Mudar o contrato de ${f.nome}`} onClick={() => setContrato(f)}>Mudar</Button>
                  </Inline></li>
                ))}
              </ul></CardContent></Card>
            )}
          </>
        )}
      </Stack>
      {contrato && <Contrato franqueado={contrato === 'novo' ? null : contrato} todos={franqueados} lojas={lojas} tabelas={tabelas} hoje={hoje} onFechar={() => setContrato(null)} onGravou={() => { setContrato(null); router.reload(); }} />}
      {pedindo && <PedidoNovoDaFranquia franqueados={franqueados} onFechar={() => setPedindo(false)} onFeito={(id) => { setPedindo(false); setAba('pedidos'); ir({ ver: id }); }} />}
      {aberto && <PedidoDaFranquia key={`${aberto.id}-${aberto.situacao}`} pedido={aberto} franqueado={franqueados.find((f) => f.id === aberto.franqueado_id)} rede={rede} podePedir={podePedir} lojas={lojas} situacoes={situacoes} hoje={hoje} onFechar={() => ir({})} onMudou={() => router.reload()} />}
    </>
  );
}

Franquias.layout = (page: ReactNode) => <AppShellV2 title="Franquias" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Franquias' }]}>{page}</AppShellV2>;
