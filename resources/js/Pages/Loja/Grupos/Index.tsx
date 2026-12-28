// Loja/Grupos — Grupos de lojas e sortimento (/loja/grupos), UC-VLOJ-478 a 480. Chave `grupos_de_lojas`.
// O sortimento é o vínculo peça × loja de sempre; ver App\Services\Loja\GruposDeLojas.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import ConfirmarAcao, { type PedidoConfirmacao } from '@/Components/shared/ConfirmarAcao';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { primeiroErro } from '../_shared/texto';
import Sortimento from './_components/Sortimento';

export interface Grupo { id: number; nome: string; lojas: number[] }
export interface GruposProps { lojas: Record<string, string>; grupos: Grupo[]; categorias: Record<string, string>; colecoes: string[] }
interface Sugestao { grupos: { lojas: number[]; porque: string }[]; pouca_venda: number[] }

export default function Grupos({ lojas, grupos, categorias, colecoes }: GruposProps) {
  const [edicao, setEdicao] = useState<{ id: number | null; nome: string; lojas: number[] } | null>(null);
  const [aberto, setAberto] = useState<number | null>(null);
  const [sugestao, setSugestao] = useState<Sugestao | null>(null);
  const [pedido, setPedido] = useState<PedidoConfirmacao | null>(null);
  const [erro, setErro] = useState('');
  const nomes = (ids: number[]) => ids.map((id) => lojas[id] ?? 'Loja fechada').join(', ');
  const outroGrupo = (loja: number) => grupos.find((g) => g.id !== edicao?.id && g.lojas.includes(loja));

  async function gravar() {
    if (!edicao) return;
    const r = await enviarJson(edicao.id ? `/loja/grupos/${edicao.id}` : '/loja/grupos', { nome: edicao.nome, lojas: edicao.lojas });
    if (r.ok) { setEdicao(null); setErro(''); router.reload({ only: ['grupos'] }); } else setErro(primeiroErro(r.erros));
  }
  async function excluir(g: Grupo) {
    const r = await enviarJson(`/loja/grupos/${g.id}/excluir`, {});
    if (r.ok) { setErro(''); router.reload({ only: ['grupos'] }); } else setErro(primeiroErro(r.erros));
  }
  async function sugerir() {
    try {
      const r = await fetch('/loja/grupos/sugestao', { headers: { Accept: 'application/json' } });
      if (!r.ok) throw new Error();
      setSugestao((await r.json()) as Sugestao);
      setErro('');
    } catch { setErro('Não deu para comparar as lojas agora. Tente de novo.'); }
  }
  return (
    <>
      <Head title="Grupos de lojas" />
      <PageHeader title="Grupos de lojas" subtitle="Junte as lojas parecidas e escolha de uma vez o que cada grupo vende."
        actions={<Inline gap={2} wrap><Button variant="outline" onClick={() => void sugerir()}>Sugerir grupos</Button><Button onClick={() => setEdicao({ id: null, nome: '', lojas: [] })}>Novo grupo</Button></Inline>} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        {sugestao && (
          <Card>
            <CardHeader><CardTitle className="text-base">Lojas que vendem parecido</CardTitle></CardHeader>
            <CardContent>
              <Stack gap={3} align="stretch">
                <p className="text-sm text-muted-foreground">Pelo que cada loja vendeu em 120 dias, por categoria e tamanho.</p>
                {sugestao.grupos.map((g) => (
                  <Inline key={g.lojas.join('-')} gap={3} justify="between" wrap>
                    <Stack gap={0} align="start"><span className="text-sm font-medium">{nomes(g.lojas)}</span><span className="text-sm text-muted-foreground">{g.porque}</span></Stack>
                    <Button size="sm" variant="outline" aria-label={`Criar grupo com ${nomes(g.lojas)}`} onClick={() => setEdicao({ id: null, nome: '', lojas: g.lojas })}>Criar este grupo</Button>
                  </Inline>
                ))}
                {sugestao.pouca_venda.length > 0 && <p className="text-sm">Pouca venda para comparar: {nomes(sugestao.pouca_venda)}.</p>}
              </Stack>
            </CardContent>
          </Card>
        )}
        {edicao && (
          <Card data-contract="edicao-do-grupo">
            <CardHeader><CardTitle className="text-base">{edicao.id ? 'Mudar grupo' : 'Novo grupo'}</CardTitle></CardHeader>
            <CardContent>
              <Stack gap={3} align="stretch">
                <Stack gap={1} align="start"><Label htmlFor="grupo-nome">Nome</Label><Input id="grupo-nome" className="w-64!" maxLength={60} placeholder="Ex.: Shopping" value={edicao.nome} onChange={(e) => setEdicao({ ...edicao, nome: e.target.value })} /></Stack>
                {Object.entries(lojas).map(([id, nome]) => (
                  <Inline key={id} gap={2}>
                    <Checkbox id={`grupo-loja-${id}`} checked={edicao.lojas.includes(Number(id))} onCheckedChange={(v) => setEdicao({ ...edicao, lojas: v === true ? [...edicao.lojas, Number(id)] : edicao.lojas.filter((l) => l !== Number(id)) })} />
                    <Label htmlFor={`grupo-loja-${id}`}>{nome}{outroGrupo(Number(id)) && ` (sai de ${outroGrupo(Number(id))!.nome})`}</Label>
                  </Inline>
                ))}
                <Inline gap={2}><Button disabled={edicao.nome.trim() === '' || edicao.lojas.length === 0} onClick={() => void gravar()}>Gravar grupo</Button><Button variant="ghost" onClick={() => setEdicao(null)}>Cancelar</Button></Inline>
              </Stack>
            </CardContent>
          </Card>
        )}
        {grupos.length === 0 && !edicao && <EmptyState icon="store" title="Nenhum grupo ainda" description="Crie um grupo ou peça a sugestão pelas vendas." />}
        {grupos.map((g) => (
          <Card key={g.id}>
            <CardHeader>
              <Inline gap={3} justify="between" wrap>
                <Stack gap={0} align="start"><CardTitle className="text-base">{g.nome}</CardTitle><span className="text-sm text-muted-foreground">{nomes(g.lojas) || 'Sem loja'}</span></Stack>
                <Inline gap={2} wrap>
                  <Button size="sm" variant="outline" aria-expanded={aberto === g.id} disabled={g.lojas.length === 0} onClick={() => setAberto(aberto === g.id ? null : g.id)}>{aberto === g.id ? 'Fechar peças' : 'Escolher peças'}</Button>
                  <Button size="sm" variant="outline" aria-label={`Mudar ${g.nome}`} onClick={() => setEdicao({ ...g })}>Mudar</Button>
                  <Button size="sm" variant="ghost" aria-label={`Excluir ${g.nome}`} onClick={() => setPedido({ titulo: `Excluir o grupo ${g.nome}?`, descricao: 'As lojas e as peças delas ficam como estão. Só o grupo some.', rotuloConfirmar: 'Excluir grupo', perigo: true, onConfirmar: () => void excluir(g) })}>Excluir</Button>
                </Inline>
              </Inline>
            </CardHeader>
            {aberto === g.id && <CardContent><Sortimento key={g.lojas.join('-')} grupo={g} categorias={categorias} colecoes={colecoes} /></CardContent>}
          </Card>
        ))}
      </Stack>
      <ConfirmarAcao pedido={pedido} onFechar={() => setPedido(null)} />
    </>
  );
}

Grupos.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
