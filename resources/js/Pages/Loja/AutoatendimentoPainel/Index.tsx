// Loja/AutoatendimentoPainel — o lado da loja do autoatendimento (/loja/autoatendimento/painel). Chave `autoatendimento` (UC-VLOJ-680 a 687).
// Quem chamou, o que liberar, o que conferir e o que receber; a gerente liga e desliga os terminais.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { brl, primeiroErro } from '../_shared/texto';
import FormTerminal from './_components/FormTerminal';
import { amostra, SITUACAO_DO_TERMINAL, type Agora, type PedidoAberto, type Terminal } from './_components/painel';
import ReceberPedido from './_components/ReceberPedido';

export interface PainelProps {
  lojas: Record<string, string>; codigo: string; terminais: Terminal[]; agora: Agora; aberto: PedidoAberto | null; formas: Record<string, string>; pixNoBanco: boolean;
  hoje: { pagos: number; valor: number; largados: number; conferidos: number; diferentes: number; retiradas: number }; permissoes: { atende: boolean; liga: boolean };
}
const BASE = '/loja/autoatendimento/painel';

export default function AutoatendimentoPainel({ lojas, codigo, terminais, agora, aberto, formas, pixNoBanco, hoje, permissoes }: PainelProps) {
  const [busca, setBusca] = useState('');
  const [erro, setErro] = useState('');
  const [form, setForm] = useState<Terminal | 'novo' | null>(null);
  const [paraLigar, setParaLigar] = useState<string | null>(null);
  const abrir = (c?: string) => router.get(BASE, c ? { codigo: c } : {}, { preserveScroll: true, preserveState: true });
  useEffect(() => { const t = window.setInterval(() => router.reload({ only: ['agora', 'terminais', 'hoje'] }), 5000); return () => window.clearInterval(t); }, []);
  async function mandar(url: string, corpo: Record<string, unknown> = {}) {
    const r = await enviarJson<{ codigo?: string }>(`${BASE}/${url}`, corpo);
    setErro(r.ok ? '' : primeiroErro(r.erros));
    if (r.ok) { if (r.dados.codigo) setParaLigar(r.dados.codigo); router.reload(); }
  }
  const nada = agora.chamadas.length + agora.retiradas.length + agora.pedidos.length === 0;

  return (
    <>
      <Head title="Autoatendimento" />
      <PageHeader title="Autoatendimento" subtitle={`Hoje: ${hoje.pagos} pagos (${brl(hoje.valor)}), ${hoje.largados} largados, ${hoje.conferidos} conferidos e ${hoje.diferentes} com diferença.`} actions={permissoes.liga ? <Button onClick={() => setForm('novo')}>Ligar um terminal</Button> : undefined} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        {paraLigar && (
          <Card><CardContent className="py-4"><Inline gap={3} justify="between" wrap>
            <Stack gap={1} align="start"><span className="text-sm">Abra <strong>/loja/autoatendimento</strong> no aparelho do terminal e digite este código. Não use este computador: quem liga o terminal sai do sistema naquele navegador. Vale uma vez, por 15 minutos.</span><strong className="text-2xl tracking-widest" data-testid="codigo-do-terminal">{paraLigar}</strong></Stack>
            <Button variant="outline" onClick={() => setParaLigar(null)}>Já digitei</Button>
          </Inline></CardContent></Card>
        )}
        {permissoes.atende && (
          <Card><CardHeader><CardTitle className="text-base">Agora</CardTitle></CardHeader><CardContent>
            <Stack gap={4} align="stretch">
              <form onSubmit={(e) => { e.preventDefault(); if (busca.trim()) abrir(busca.trim()); setBusca(''); }}>
                <Stack gap={1} align="stretch"><Label htmlFor="auto-busca">Código do pedido</Label><Inline gap={2}><Input id="auto-busca" className="w-56!" autoFocus autoComplete="off" placeholder="Leia o QR ou digite" value={busca} onChange={(e) => setBusca(e.target.value)} /><Button type="submit" variant="outline" disabled={busca.trim() === ''}>Abrir</Button></Inline></Stack>
              </form>
              {codigo !== '' && !aberto && <p role="alert" className="text-sm">Não achei o pedido {codigo} nas suas lojas.</p>}
              {nada ? <EmptyState icon="scan-line" title="Ninguém esperando" description="Quando um cliente chamar, pedir para tirar uma peça ou fechar a compra, aparece aqui." /> : (
                <ul className="divide-y divide-border">
                  {agora.chamadas.map((c) => <li key={`c${c.id}`} className="py-3"><Inline gap={2} justify="between" wrap><Inline gap={2}><Badge variant="warning">Chamou</Badge><span className="text-sm">{c.onde}</span></Inline><Button size="sm" onClick={() => void mandar(`terminais/${c.id}/atender`)}>Estou indo</Button></Inline></li>)}
                  {agora.retiradas.map((r) => <li key={`r${r.id}`} className="py-3"><Inline gap={2} justify="between" wrap><Inline gap={2}><Badge variant="warning">Tirar</Badge><span className="text-sm">{r.peca}, em {r.onde}</span></Inline><Inline gap={2}><Button size="sm" onClick={() => void mandar(`retiradas/${r.id}`, { libera: true })}>Liberar</Button><Button size="sm" variant="outline" onClick={() => void mandar(`retiradas/${r.id}`, { libera: false })}>Não tirar</Button></Inline></Inline></li>)}
                  {agora.pedidos.map((p) => <li key={`p${p.id}`} className="py-3"><Inline gap={2} justify="between" wrap><Inline gap={2} wrap><Badge variant={p.conferir ? 'warning' : 'neutral'}>{p.conferir ? 'Conferir' : 'Receber'}</Badge><span className="text-sm"><strong>{p.codigo}</strong>, {brl(p.total)}, em {p.onde}, até {p.expira_em.slice(11, 16)}</span></Inline><Button size="sm" variant="outline" onClick={() => abrir(p.codigo)}>Abrir</Button></Inline></li>)}
                </ul>
              )}
            </Stack>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle className="text-base">Terminais</CardTitle></CardHeader><CardContent>
          {terminais.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum terminal ligado ainda.</p> : (
            <ul className="divide-y divide-border">
              {terminais.map((t) => (
                <li key={t.id} className="py-3"><Inline gap={2} justify="between" wrap>
                  <Stack gap={0} align="start"><Inline gap={2} wrap><strong className="text-sm">{t.nome}</strong><Badge variant={t.situacao === 'no_ar' ? 'success' : t.situacao === 'sem_sinal' ? 'danger' : 'neutral'}>{SITUACAO_DO_TERMINAL[t.situacao]}</Badge></Inline><span className="text-xs text-muted-foreground">{t.loja}, {amostra(t.conferir_a_cada)}, {t.minutos} min para pagar{t.sacola ? `, sacola: ${t.sacola}` : ''}</span></Stack>
                  {permissoes.liga && <Inline gap={2} wrap><Button size="sm" variant="outline" onClick={() => setForm(t)}>Mudar</Button><Button size="sm" variant="outline" onClick={() => void mandar(`terminais/${t.id}/codigo`)}>{t.situacao === 'desligado' ? 'Ligar de novo' : 'Trocar de aparelho'}</Button>{t.situacao !== 'desligado' && <Button size="sm" variant="ghost" aria-label={`Desligar ${t.nome}`} onClick={() => void mandar(`terminais/${t.id}/revogar`)}>Desligar</Button>}</Inline>}
                </Inline></li>
              ))}
            </ul>
          )}
        </CardContent></Card>
      </Stack>
      {form && <FormTerminal terminal={form === 'novo' ? null : form} lojas={lojas} onFechar={() => setForm(null)} onGravou={(c) => { setForm(null); if (c) setParaLigar(c); router.reload(); }} />}
      {aberto && permissoes.atende && <ReceberPedido key={`${aberto.id}-${aberto.situacao}-${aberto.conferir}`} pedido={aberto} formas={formas} pixNoBanco={pixNoBanco} onFechar={() => abrir()} onMudou={() => router.reload()} />}
    </>
  );
}

AutoatendimentoPainel.layout = (page: ReactNode) => <AppShellV2 title="Autoatendimento" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Autoatendimento' }]}>{page}</AppShellV2>;
