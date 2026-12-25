// Loja/Metas — Metas do mês (/loja/metas). Chave `metas_da_loja` (UC-VLOJ-227 a 230).
// Toda a conta vem do servidor (App\Services\Loja\MetasDaLoja). A vendedora recebe só a linha dela.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

interface Resultado {
  vendas: number; bruto: number; devolvido: number; vendido: number; ticket: number | null; pecas_por_venda: number | null;
  meta: number | null; pct: number | null; falta: number | null; por_dia: number | null;
}
export interface Vendedora extends Resultado { id: number | null; nome: string; comissao: { pct: number; valor: number }; proxima: { pct: number; falta: number } | null }
export interface LojaNoMes extends Resultado { id: number; nome: string }
export interface MetasProps {
  painel: { mes: string; dias_restantes: number; total: Resultado; vendedoras: Vendedora[]; lojas: LojaNoMes[] };
  gere: boolean; faixasUrl: string | null;
  semFaixas?: { usuariosUrl: string | null } | null; // o plano não tem as faixas por meta (UC-VLOJ-754)
}

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (v: number, casas = 1) => v.toLocaleString('pt-BR', { maximumFractionDigits: casas });

/** Barra da meta. Passou de 100%: a barra fica cheia e o número diz quanto. */
function Barra({ r, nome }: { r: Resultado; nome: string }) {
  if (r.meta === null || r.pct === null) return <p className="text-sm text-muted-foreground">Sem meta neste mês.</p>;
  const cheio = Math.min(100, Math.max(0, r.pct));
  return (
    <Stack gap={1} align="stretch">
      <div role="progressbar" aria-label={`Meta de ${nome}`} aria-valuenow={Math.round(r.pct)} aria-valuemin={0} aria-valuemax={100} className="h-2 overflow-hidden rounded-full bg-muted">
        <div className={'h-full rounded-full ' + (r.pct >= 100 ? 'bg-success' : 'bg-primary')} style={{ width: `${cheio}%` }} />
      </div>
      <p className="text-sm">
        <strong className="tabular-nums">{num(r.pct)}%</strong> de {brl(r.meta)}
        {r.falta ? <span className="text-muted-foreground">, faltam {brl(r.falta)}{r.por_dia ? ` (${brl(r.por_dia)} por dia)` : ''}</span> : <span className="text-success">, meta batida</span>}
      </p>
    </Stack>
  );
}

function Numeros({ r }: { r: Resultado }) {
  return (
    <p className="text-xs text-muted-foreground">
      {r.vendas.toLocaleString('pt-BR')} {r.vendas === 1 ? 'venda' : 'vendas'}
      {r.ticket !== null && ` · ticket médio ${brl(r.ticket)}`}
      {r.pecas_por_venda !== null && ` · ${num(r.pecas_por_venda, 2)} peças por venda`}
      {r.devolvido > 0 && ` · ${brl(r.devolvido)} devolvidos`}
    </p>
  );
}

function MetaDaLoja({ loja, mes }: { loja: LojaNoMes; mes: string }) {
  const [valor, setValor] = useState(loja.meta ?? 0);
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  async function salvar() {
    setSalvando(true);
    const r = await enviarJson('/loja/metas', { location_id: loja.id, mes, valor });
    setSalvando(false);
    if (r.ok) { setErro(''); router.reload({ only: ['painel'] }); } else setErro(Object.values(r.erros)[0] ?? '');
  }
  return (
    <Stack gap={1} align="stretch">
      <Inline gap={2}>
        <NumericInputPtBR aria-label={`Meta de ${loja.nome} no mês, em reais`} className="w-36!" precision={2} value={valor} onChange={setValor} />
        <Button size="sm" variant="outline" disabled={salvando || valor === (loja.meta ?? 0)} onClick={() => void salvar()}>Salvar meta</Button>
      </Inline>
      {erro && <p role="alert" className="text-xs text-destructive">{erro}</p>}
    </Stack>
  );
}

export default function Metas({ painel, gere, faixasUrl, semFaixas = null }: MetasProps) {
  const { total } = painel;
  return (
    <>
      <Head title="Metas do mês" />
      <PageHeader
        title="Metas do mês"
        subtitle={gere ? 'Vendido já sem o que foi devolvido, por vendedora e por loja.' : 'O que você vendeu no mês, já sem o que foi devolvido.'}
        actions={(
          <Input type="month" aria-label="Mês" className="w-44!" value={painel.mes}
            onChange={(e) => { if (/^\d{4}-\d{2}$/.test(e.target.value)) router.get('/loja/metas', { mes: e.target.value }, { preserveScroll: true }); }} />
        )}
      />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Grid fit="sm" gap={3}>
          <KpiCard label="Vendido" value={brl(total.vendido)} description={total.pct !== null ? `${num(total.pct)}% da meta das lojas${painel.lojas.some((l) => l.meta === null) ? ' que têm meta' : ''}` : undefined} />
          <KpiCard label="Ticket médio" value={total.ticket === null ? 'Sem vendas' : brl(total.ticket)} description={total.devolvido > 0 ? 'Antes das devoluções' : undefined} />
          <KpiCard label="Peças por venda" value={total.pecas_por_venda === null ? 'Sem vendas' : num(total.pecas_por_venda, 2)} />
          <KpiCard label="Dias para o fim do mês" value={String(painel.dias_restantes)} description="Contando hoje" />
        </Grid>

        <Card>
          <CardHeader>
            <Inline gap={3} justify="between" wrap>
              <CardTitle className="text-base">{gere ? 'Vendedoras' : 'Sua meta'}</CardTitle>
              {faixasUrl && <Button variant="outline" size="sm" asChild><Link href={faixasUrl}>Metas e faixas de comissão</Link></Button>}
            </Inline>
          </CardHeader>
          <CardContent>
            {semFaixas && (
              <p className="pb-2 text-sm text-muted-foreground">
                A meta por vendedora e a comissão por faixa precisam do módulo Essentials (RH), que não está no plano. Sem ele, a comissão é um percentual fixo por vendedora,
                no cadastro dela: Usuários, editar, Vendas, dados pessoais, banco, “Comissão sobre a venda (%)”. O valor sai no Relatório do Agente Comercial.{' '}
                {semFaixas.usuariosUrl ? <Link className="underline" href={semFaixas.usuariosUrl}>Abrir Usuários</Link> : 'Peça a quem cadastra os usuários.'}
              </p>
            )}
            {painel.vendedoras.length === 0
              ? <EmptyState icon="target" title="Nenhuma venda neste mês" description="Assim que alguém vender ou tiver faixa de comissão, aparece aqui." />
              : (
                <ul className="divide-y divide-border">
                  {painel.vendedoras.map((v) => (
                    <li key={v.id ?? 'sem'} className="py-4">
                      <Grid fit="sm" gap={3}>
                        <Stack gap={1} align="start">
                          <span className="font-medium">{v.nome}</span>
                          <span className="text-lg tabular-nums">{brl(v.vendido)}</span>
                          <Numeros r={v} />
                        </Stack>
                        {v.id === null
                          ? <p className="text-sm text-muted-foreground">Escolha a vendedora na venda para ela contar na meta e na comissão.</p>
                          : <Barra r={v} nome={v.nome} />}
                        {v.id !== null && !(semFaixas && v.comissao.pct === 0) && (
                          <Stack gap={0} align="start" className="text-sm">
                            <span>Comissão: <strong className="tabular-nums">{brl(v.comissao.valor)}</strong> ({num(v.comissao.pct, 2)}%)</span>
                            {v.proxima && <span className="text-xs text-muted-foreground">Mais {brl(v.proxima.falta)} e passa para {num(v.proxima.pct, 2)}%</span>}
                          </Stack>
                        )}
                      </Grid>
                    </li>
                  ))}
                </ul>
              )}
          </CardContent>
        </Card>

        {gere && (
          <Card>
            <CardHeader><CardTitle className="text-base">Lojas</CardTitle></CardHeader>
            <CardContent>
              <ul className="divide-y divide-border">
                {painel.lojas.map((l) => (
                  <li key={`${l.id}-${painel.mes}`} className="py-4">
                    <Grid fit="sm" gap={3}>
                      <Stack gap={1} align="start">
                        <span className="font-medium">{l.nome}</span>
                        <span className="text-lg tabular-nums">{brl(l.vendido)}</span>
                        <Numeros r={l} />
                      </Stack>
                      <Barra r={l} nome={l.nome} />
                      <MetaDaLoja loja={l} mes={painel.mes} />
                    </Grid>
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

Metas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
