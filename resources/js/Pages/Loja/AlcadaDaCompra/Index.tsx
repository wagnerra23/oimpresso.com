// @memcofre
//   tela: /loja/alcada-da-compra
//   casos: ./Index.casos.md · charter: ./Index.charter.md
//   permissao: business_settings.access define · compras.alcada.gerente e compras.alcada.diretoria aprovam
//   liga por empresa: chave `alcada_na_compra` (RegrasDaLoja)
import { useState, type ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import ConfirmarAcao from '@/Components/shared/ConfirmarAcao';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

interface Limites { ativo: boolean; comprador_ate: number; gerente_ate: number }
interface Pedido { id: number; ref: string; fornecedor: string; loja: string; valor: number; nivel: 'gerente' | 'diretoria'; quem: string; quando: string; meu: boolean }
export interface AlcadaProps { limites: Limites; podeDefinir: boolean; aprovadores: { gerente: string[]; diretoria: string[] }; pedidos: Pedido[] }

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string) => iso.split('-').reverse().join('/');
const nomes = (l: string[]) => (l.length === 0 ? 'ninguém ainda' : l.join(', '));

export default function AlcadaDaCompra({ limites, podeDefinir, aprovadores, pedidos }: AlcadaProps) {
  const [form, setForm] = useState(limites);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const [recusar, setRecusar] = useState<Pedido | null>(null);

  const mandar = async (url: string, corpo: Record<string, unknown>, feito: string) => {
    setOcupado(true);
    const r = await enviarJson(url, corpo);
    setOcupado(false);
    setAviso({ ok: r.ok, texto: r.ok ? feito : Object.values(r.erros)[0] ?? '' });
    if (r.ok) router.reload();
  };
  const invertido = form.gerente_ate < form.comprador_ate;

  return (
    <>
      <Head title="Alçada da compra" />
      <PageHeader title="Alçada da compra" subtitle="Até que valor cada um fecha um pedido de compra sozinho, e os pedidos que esperam aprovação." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {aviso && <Text size="sm" role={aviso.ok ? 'status' : 'alert'} tone={aviso.ok ? 'success' : 'destructive'}>{aviso.texto}</Text>}

        <Card>
          <CardHeader><CardTitle className="text-base">Esperando aprovação</CardTitle></CardHeader>
          <CardContent>
            {pedidos.length === 0 ? <Text size="sm" tone="muted">Nenhum pedido esperando.</Text> : (
              <ul className="divide-y divide-border">
                {pedidos.map((p) => (
                  <li key={p.id} className="py-3">
                    <Inline wrap justify="between" gap={3}>
                      <Stack gap={0} align="start">
                        <Inline gap={2} wrap><Text size="sm" weight="medium">Pedido {p.ref} · {brl(p.valor)}</Text><Badge variant="warning">{p.nivel === 'gerente' ? 'Gerente' : 'Diretoria'}</Badge></Inline>
                        <Text size="xs" tone="muted">{p.fornecedor} · {p.loja} · pedido por {p.quem} em {dia(p.quando)}</Text>
                      </Stack>
                      {p.meu
                        ? (
                          <Inline gap={2}>
                            <Button size="sm" disabled={ocupado} aria-label={`Aprovar o pedido ${p.ref}`} onClick={() => { void mandar(`/loja/alcada-da-compra/${p.id}`, { aprovar: true }, `Pedido ${p.ref} aprovado.`); }}>Aprovar</Button>
                            <Button size="sm" variant="outline" disabled={ocupado} aria-label={`Recusar o pedido ${p.ref}`} onClick={() => setRecusar(p)}>Recusar</Button>
                          </Inline>
                        )
                        : <Text size="xs" tone="muted">Acima da sua alçada.</Text>}
                    </Inline>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle className="text-base">Limites</CardTitle></CardHeader>
          <CardContent>
            <fieldset disabled={!podeDefinir || ocupado}>
              <Stack gap={3} align="stretch">
                <Label className="font-normal"><Checkbox checked={form.ativo} disabled={!podeDefinir} onCheckedChange={(v) => setForm({ ...form, ativo: v === true })} /> Pedido acima do limite espera aprovação antes de poder ser recebido</Label>
                <Inline gap={2} wrap><Label htmlFor="alc-comprador">Quem compra fecha sozinho até (R$)</Label><div className="w-36"><NumericInputPtBR id="alc-comprador" value={form.comprador_ate} onChange={(n) => setForm({ ...form, comprador_ate: n })} /></div></Inline>
                <Inline gap={2} wrap><Label htmlFor="alc-gerente">O gerente aprova até (R$)</Label><div className="w-36"><NumericInputPtBR id="alc-gerente" value={form.gerente_ate} onChange={(n) => setForm({ ...form, gerente_ate: n })} /></div></Inline>
                <Text size="sm" tone="muted">Acima de {brl(form.gerente_ate)}, só a diretoria aprova. Gerente: {nomes(aprovadores.gerente)}. Diretoria: {nomes(aprovadores.diretoria)}. Isso se define em Usuários › Papéis.</Text>
                {invertido && <Text size="sm" tone="destructive" role="alert">O limite do gerente não pode ser menor que o de quem compra.</Text>}
                {podeDefinir
                  ? <Inline><Button disabled={ocupado || invertido} onClick={() => { void mandar('/loja/alcada-da-compra', { ...form }, 'Limites gravados. Valem para os próximos pedidos.'); }}>Gravar limites</Button></Inline>
                  : <Text size="xs" tone="muted">Só quem configura a empresa muda os limites.</Text>}
              </Stack>
            </fieldset>
          </CardContent>
        </Card>
      </Stack>
      <ConfirmarAcao onFechar={() => setRecusar(null)} pedido={recusar && {
        titulo: `Recusar o pedido ${recusar.ref}?`, descricao: 'O pedido fica no sistema e não pode ser recebido.', rotuloConfirmar: 'Recusar pedido', perigo: true,
        justificativa: { rotulo: 'Motivo', minimo: 3, maximo: 255 },
        onConfirmar: (motivo) => { void mandar(`/loja/alcada-da-compra/${recusar.id}`, { aprovar: false, motivo }, `Pedido ${recusar.ref} recusado.`); setRecusar(null); },
      }} />
    </>
  );
}

AlcadaDaCompra.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
