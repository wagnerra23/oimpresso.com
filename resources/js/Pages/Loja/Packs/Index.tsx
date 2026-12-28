// @memcofre
//   tela: /loja/packs
//   casos: ./Index.casos.md · charter: ./Index.charter.md
//   permissao: purchase.create · liga por empresa: chave `pack_na_compra` (RegrasDaLoja)
import { useState, type ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import ConfirmarAcao from '@/Components/shared/ConfirmarAcao';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import type { Pack } from '@/Pages/Purchase/_components/packs';

interface Form { id: number | null; nome: string; linhas: { tamanho: string; pecas: string }[] }
export interface PacksProps { packs: Pack[]; grades: { id: string; nome: string; tamanhos: string[] }[] }

const VAZIO: Form = { id: null, nome: '', linhas: [{ tamanho: '', pecas: '1' }] };
const resumo = (p: Pack) => p.composicao.map((c) => `${c.pecas} ${c.tamanho}`).join(' · ');

export default function Packs({ packs, grades }: PacksProps) {
  const [form, setForm] = useState<Form | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const [apagar, setApagar] = useState<Pack | null>(null);

  const mandar = async (url: string, corpo: Record<string, unknown>) => {
    setOcupado(true);
    const r = await enviarJson(url, corpo);
    setOcupado(false);
    setErro(r.ok ? '' : Object.values(r.erros)[0] ?? '');
    if (r.ok) { setForm(null); router.reload(); }
  };
  // Tamanho com zero peça é o jeito de tirar da caixa.
  const linhas = (form?.linhas ?? []).filter((l) => l.tamanho.trim() && Number(l.pecas) > 0);
  const pecas = linhas.reduce((s, l) => s + Number(l.pecas), 0);
  const mudaLinha = (i: number, m: Partial<Form['linhas'][number]>) => setForm((f) => f && { ...f, linhas: f.linhas.map((l, j) => (j === i ? { ...l, ...m } : l)) });

  return (
    <>
      <Head title="Packs de fábrica" />
      <PageHeader title="Packs de fábrica" subtitle="Quantas peças de cada tamanho vêm na caixa. Na compra, a caixa abre em peças." actions={<Button onClick={() => { setErro(''); setForm(VAZIO); }}>Novo pack</Button>} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {erro && !form && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
        {packs.length === 0
          ? <EmptyState icon="package" title="Nenhum pack cadastrado" description="Cadastre a caixa que o fornecedor vende, por exemplo 1 P, 2 M, 2 G e 1 GG." />
          : (
            <ul className="divide-y divide-border rounded-lg border px-3">
              {packs.map((p) => (
                <li key={p.id} className="py-3">
                  <Inline wrap justify="between" gap={3}>
                    <Stack gap={0} align="start"><Text size="sm" weight="medium">{p.nome}</Text><Text size="xs" tone="muted">{p.pecas} peças: {resumo(p)}</Text></Stack>
                    <Inline gap={2}>
                      <Button size="sm" variant="outline" aria-label={`Mudar ${p.nome}`} onClick={() => { setErro(''); setForm({ id: p.id, nome: p.nome, linhas: p.composicao.map((c) => ({ tamanho: c.tamanho, pecas: String(c.pecas) })) }); }}>Mudar</Button>
                      <Button size="sm" variant="ghost" aria-label={`Excluir ${p.nome}`} onClick={() => setApagar(p)}>Excluir</Button>
                    </Inline>
                  </Inline>
                </li>
              ))}
            </ul>
          )}
      </Stack>

      <Sheet open={form !== null} onOpenChange={(a) => { if (!a) setForm(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>{form?.id ? 'Mudar pack' : 'Novo pack'}</SheetTitle>
            <SheetDescription>Escreva os tamanhos como estão no cadastro das peças.</SheetDescription>
          </SheetHeader>
          {form && (
            <Stack gap={3} align="stretch" className="px-4">
              <Stack gap={1} align="stretch"><Label htmlFor="pack-nome">Nome</Label><Input id="pack-nome" maxLength={80} placeholder="Caixa adulto 6 peças" value={form.nome} onChange={(e) => setForm({ ...form, nome: e.target.value })} /></Stack>
              {grades.length > 0 && (
                <Stack gap={1} align="stretch">
                  <Label htmlFor="pack-grade">Começar por uma grade pronta</Label>
                  <Select value="" onValueChange={(v) => setForm({ ...form, linhas: (grades.find((g) => g.id === v)?.tamanhos ?? []).map((tamanho) => ({ tamanho, pecas: '1' })) })}>
                    <SelectTrigger id="pack-grade"><SelectValue placeholder="Escolher tamanhos" /></SelectTrigger>
                    <SelectContent>{grades.map((g) => <SelectItem key={g.id} value={g.id}>{g.nome}</SelectItem>)}</SelectContent>
                  </Select>
                </Stack>
              )}
              {form.linhas.map((l, i) => (
                <Inline key={i} gap={2}>
                  <Input aria-label={`Tamanho ${i + 1}`} maxLength={40} placeholder="Tamanho" value={l.tamanho} onChange={(e) => mudaLinha(i, { tamanho: e.target.value })} />
                  <div className="w-24"><Input aria-label={`Peças do tamanho ${i + 1}`} type="number" min={0} max={999} value={l.pecas} onChange={(e) => mudaLinha(i, { pecas: e.target.value })} /></div>
                </Inline>
              ))}
              <Inline justify="between">
                <Button variant="ghost" size="sm" onClick={() => setForm({ ...form, linhas: [...form.linhas, { tamanho: '', pecas: '1' }] })}>Mais um tamanho</Button>
                <Text size="sm" role="status">{pecas} {pecas === 1 ? 'peça' : 'peças'} na caixa</Text>
              </Inline>
              {erro && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setForm(null)}>Voltar</Button>
            <Button disabled={ocupado || !form?.nome.trim() || pecas === 0}
              onClick={() => { void mandar(form?.id ? `/loja/packs/${form.id}` : '/loja/packs', { nome: form?.nome, composicao: linhas.map((l) => ({ tamanho: l.tamanho.trim(), pecas: Number(l.pecas) })) }); }}>
              {ocupado ? 'Gravando…' : 'Gravar pack'}
            </Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>
      <ConfirmarAcao onFechar={() => setApagar(null)} pedido={apagar && {
        titulo: `Excluir ${apagar.nome}?`, descricao: 'As compras já lançadas não mudam: nelas a caixa já virou peças.', rotuloConfirmar: 'Excluir', perigo: true,
        onConfirmar: () => { void mandar(`/loja/packs/${apagar.id}/excluir`, {}); setApagar(null); },
      }} />
    </>
  );
}

Packs.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
