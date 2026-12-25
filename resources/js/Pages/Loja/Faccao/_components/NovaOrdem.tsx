// Nova ordem de confecção: a peça, a facção e a grade inteira de uma vez, com o preço da mão de obra por peça.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Grid, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import BuscaDePeca from '../../_shared/BuscaDePeca';
import { primeiroErro } from '../../_shared/texto';

interface Tamanho { variation_id: number; nome: string; tem_ficha: boolean }

export default function NovaOrdem({ lojas, faccoes, onFechar, onFeita }: { lojas: Record<string, string>; faccoes: { id: number; nome: string }[]; onFechar: () => void; onFeita: (id: number) => void }) {
  const [peca, setPeca] = useState<{ id: number; nome: string } | null>(null);
  const [grade, setGrade] = useState<Tamanho[]>([]);
  const [qtd, setQtd] = useState<Record<number, number>>({});
  const [f, setF] = useState({ loja: Object.keys(lojas)[0] ?? '', faccao: '', mao: 0, prazo: '', observacao: '' });
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const total = Object.values(qtd).reduce((s, n) => s + n, 0);
  const semFicha = grade.filter((g) => !g.tem_ficha);

  function escolher(p: { product_id: number; peca: string } | null) {
    setPeca(p ? { id: p.product_id, nome: p.peca } : null); setGrade([]); setQtd({}); setErro('');
    if (p) {
      fetch(`/loja/faccao/grade/${p.product_id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error()))).then((g: Tamanho[]) => setGrade(g)).catch(() => setErro('Não deu para abrir os tamanhos. Escolha a peça de novo.'));
    }
  }
  async function criar() {
    if (!peca) return;
    setOcupado(true); setErro('');
    const r = await enviarJson<{ id: number }>('/loja/faccao', {
      location_id: Number(f.loja), contact_id: Number(f.faccao), product_id: peca.id, prazo: f.prazo || null, observacao: f.observacao || null,
      grade: grade.filter((g) => (qtd[g.variation_id] ?? 0) > 0).map((g) => ({ variation_id: g.variation_id, quantidade: qtd[g.variation_id], mao_de_obra: f.mao })),
    });
    setOcupado(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    onFeita(r.dados.id);
  }

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader><SheetTitle>Nova ordem</SheetTitle><SheetDescription>O tecido só sai do estoque quando você mandar para a facção.</SheetDescription></SheetHeader>
        <Stack gap={4} align="stretch" className="mt-4">
          <BuscaDePeca url="/loja/faccao/pecas" rotulo="Peça a confeccionar" escolhida={peca?.nome ?? null} onEscolher={escolher} />
          {grade.length > 0 && (
            <Stack gap={2} align="stretch">
              <p className="text-sm font-medium">Quantas de cada tamanho</p>
              <Grid fit="xs" gap={2}>
                {grade.map((g) => <Stack key={g.variation_id} gap={1} align="stretch"><Label htmlFor={`fac-${g.variation_id}`}>{g.nome}</Label><NumericInputPtBR id={`fac-${g.variation_id}`} precision={0} disabled={!g.tem_ficha} value={qtd[g.variation_id] ?? 0} onChange={(n) => setQtd((q) => ({ ...q, [g.variation_id]: n }))} /></Stack>)}
              </Grid>
              {semFicha.length > 0 && <p className="text-xs text-muted-foreground">Sem ficha técnica: {semFicha.map((g) => g.nome).join(', ')}. Cadastre em Fabricação, Receitas, para poder pedir.</p>}
            </Stack>
          )}
          <Grid fit="sm" gap={3}>
            <Stack gap={1} align="stretch"><Label htmlFor="fac-quem">Facção</Label><Select value={f.faccao} onValueChange={(v) => setF({ ...f, faccao: v })}><SelectTrigger id="fac-quem"><SelectValue placeholder="Escolha o fornecedor" /></SelectTrigger><SelectContent>{faccoes.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>)}</SelectContent></Select></Stack>
            {Object.keys(lojas).length > 1 && <Stack gap={1} align="stretch"><Label htmlFor="fac-loja">Tecido sai de, e a peça volta para</Label><Select value={f.loja} onValueChange={(v) => setF({ ...f, loja: v })}><SelectTrigger id="fac-loja"><SelectValue /></SelectTrigger><SelectContent>{Object.entries(lojas).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}</SelectContent></Select></Stack>}
            <Stack gap={1} align="stretch"><Label htmlFor="fac-mao">Mão de obra por peça boa</Label><NumericInputPtBR id="fac-mao" value={f.mao} onChange={(v) => setF({ ...f, mao: v })} /></Stack>
            <Stack gap={1} align="stretch"><Label htmlFor="fac-prazo">Volta até</Label><Input id="fac-prazo" type="date" value={f.prazo} onChange={(e) => setF({ ...f, prazo: e.target.value })} /></Stack>
          </Grid>
          <Stack gap={1} align="stretch"><Label htmlFor="fac-obs">Observação</Label><Input id="fac-obs" value={f.observacao} onChange={(e) => setF({ ...f, observacao: e.target.value })} /></Stack>
          {faccoes.length === 0 && <p className="text-sm text-muted-foreground">Cadastre a facção como fornecedor, em Contatos.</p>}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter className="mt-6"><Button variant="outline" onClick={onFechar}>Voltar</Button><Button disabled={ocupado || !peca || !f.faccao || total === 0} onClick={() => void criar()}>Criar ordem{total > 0 ? ` de ${total} ${total === 1 ? 'peça' : 'peças'}` : ''}</Button></SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
