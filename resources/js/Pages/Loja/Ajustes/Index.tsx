// Loja/Ajustes — Ajuste e bainha (/loja/ajustes). Chave `ajuste_de_peca` (UC-VLOJ-358 a 362).
// A ordem nasce da peça de uma venda, vai para a costureira, volta pronta e é entregue (cobrada ou cortesia).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import MensagemPronta from '../_shared/MensagemPronta';
import MandarPeca, { type Servico, type VendaDoAjuste } from './_components/MandarPeca';

export interface Ajuste {
  id: number; numero: string; peca: string; o_que: string; cliente: string; celular: string | null; costureira: string; prazo: string; atrasado: boolean; valor: number;
  situacao: 'costureira' | 'pronto' | 'entregue'; venda: { id: number; numero: string }; cobranca_id: number | null; mensagem: string;
}
export interface AjustesProps {
  situacao: Ajuste['situacao']; contagem: Record<Ajuste['situacao'], number>; ajustes: Ajuste[]; venda: VendaDoAjuste | null; procurou: boolean; servicos: Servico[];
  costureiras: { id: number; nome: string }[]; formas: Record<string, string>; hoje: string;
}
const ABAS: [Ajuste['situacao'], string][] = [['costureira', 'Na costureira'], ['pronto', 'Prontos'], ['entregue', 'Entregues']];
const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');
const URL_DA_TELA = '/loja/ajustes';

export default function Ajustes(p: AjustesProps) {
  const [numero, setNumero] = useState('');
  const [forma, setForma] = useState(Object.keys(p.formas)[0] ?? 'pix');
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const ir = (mais: Record<string, string>) => router.get(URL_DA_TELA, mais);

  async function fazer(id: number, acao: string, corpo: Record<string, unknown>) {
    setOcupado(true);
    const r = await enviarJson(`${URL_DA_TELA}/${id}/${acao}`, corpo);
    setOcupado(false);
    setErro(r.ok ? '' : Object.values(r.erros)[0] ?? '');
    if (r.ok) router.reload();
  }

  return (
    <>
      <Head title="Ajuste e bainha" />
      <PageHeader title="Ajuste e bainha" subtitle="Peças vendidas que estão com a costureira, e as prontas para o cliente buscar." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {p.venda
          ? <MandarPeca venda={p.venda} servicos={p.servicos} costureiras={p.costureiras} hoje={p.hoje} onFeito={() => ir({ situacao: 'costureira' })} onSair={() => ir({ situacao: p.situacao })} />
          : (
            <form onSubmit={(e) => { e.preventDefault(); if (numero.trim()) ir({ numero: numero.trim() }); }}>
              <Inline gap={2} wrap>
                <Input className="max-w-xs" aria-label="Número da venda" placeholder="Número da venda" value={numero} onChange={(e) => setNumero(e.target.value)} />
                <Button type="submit" variant="outline" disabled={!numero.trim()}>Mandar peça para ajuste</Button>
                {p.procurou && <p role="alert" className="text-sm text-destructive">Venda não encontrada nesta loja.</p>}
              </Inline>
            </form>
          )}
        <Inline asChild gap={2} wrap>
          <nav aria-label="Situação dos ajustes">
            {ABAS.map(([k, nome]) => <Button key={k} type="button" size="sm" variant={k === p.situacao ? 'default' : 'outline'} aria-current={k === p.situacao ? 'page' : undefined} onClick={() => ir({ situacao: k })}>{nome} ({p.contagem[k]})</Button>)}
          </nav>
        </Inline>
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        {p.ajustes.length === 0 && <EmptyState icon="scissors" title="Nada por aqui" description="Abra a venda e use “Mandar ajustar”, ou digite o número da venda acima." />}
        {p.ajustes.map((a) => (
          <Card key={a.id}>
            <CardContent className="py-4">
              <Stack gap={3} align="stretch">
                <Inline gap={3} justify="between" wrap>
                  <Stack gap={0} align="start">
                    <Inline gap={2} wrap><strong>{a.peca}</strong>{a.atrasado && <Badge variant="danger">Atrasado</Badge>}</Inline>
                    <span className="text-sm">{a.o_que}</span>
                    <span className="text-xs text-muted-foreground">{a.numero} · {a.cliente} · venda {a.venda.numero}{a.costureira ? ` · ${a.costureira}` : ''} · até {dia(a.prazo)}</span>
                  </Stack>
                  <span className="text-sm font-medium">{a.valor > 0 ? brl(a.valor) : 'Cortesia'}</span>
                </Inline>
                {a.situacao === 'pronto' && <MensagemPronta texto={a.mensagem} celular={a.celular} />}
                {a.situacao !== 'entregue' && (
                  <Inline gap={2} wrap>
                    {a.situacao === 'costureira' && <Button type="button" size="sm" disabled={ocupado} onClick={() => void fazer(a.id, 'situacao', { pronto: true })}>Ficou pronto</Button>}
                    {a.situacao === 'pronto' && a.valor > 0 && (
                      <Select value={forma} onValueChange={setForma}><SelectTrigger className="w-40" aria-label={`Como ${a.cliente} pagou`}><SelectValue /></SelectTrigger>
                        <SelectContent>{Object.entries(p.formas).map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent></Select>
                    )}
                    {a.situacao === 'pronto' && <Button type="button" size="sm" disabled={ocupado} onClick={() => void fazer(a.id, 'entregar', a.valor > 0 ? { forma } : {})}>{a.valor > 0 ? `Receber ${brl(a.valor)} e entregar` : 'Entregar'}</Button>}
                    {a.situacao === 'pronto' && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void fazer(a.id, 'situacao', { pronto: false })}>Voltou para a costureira</Button>}
                    <Button asChild size="sm" variant="outline"><a href={`${URL_DA_TELA}/${a.id}/papel`} target="_blank" rel="noopener noreferrer">Papel da costureira</a></Button>
                  </Inline>
                )}
              </Stack>
            </CardContent>
          </Card>
        ))}
      </Stack>
    </>
  );
}

Ajustes.layout = (page: ReactNode) => <AppShellV2 title="Ajuste e bainha" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Ajuste e bainha' }]}>{page}</AppShellV2>;
