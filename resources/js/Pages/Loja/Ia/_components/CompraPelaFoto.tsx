// IA-P03: foto da nota ou do pedido do fornecedor vira compra pendente, depois de conferida linha a linha.
import { useRef, useState } from 'react';
import { Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
import { enviarJson } from '@/Lib/enviarJson';
import { reduzirFoto } from '@/Lib/reduzirFoto';
import AvisoDaIa from '../../_shared/AvisoDaIa';
import BuscaDePeca from '../../_shared/BuscaDePeca';
import NotaJaLancada from '../../_shared/NotaJaLancada';
import { brl, primeiroErro } from '../../_shared/texto';
import { corpoDaCompra, problemaDaCompra, totalDaCompra, type CompraLida, type ItemLido } from './compra';

interface Props { lojas: Record<string, string>; fornecedores: { id: number; nome: string }[] }

export default function CompraPelaFoto({ lojas, fornecedores }: Props) {
  const { parada } = useLimiteDaIa();
  const unica = Object.keys(lojas).length === 1 ? Number(Object.keys(lojas)[0]) : null;
  const [foto, setFoto] = useState<File | null>(null);
  const [lida, setLida] = useState<CompraLida | null>(null);
  const [loja, setLoja] = useState<number | null>(unica);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState('');
  const [repetida, setRepetida] = useState('');
  const chave = useRef('');
  const [gravada, setGravada] = useState<{ id: number; numero: string; total: number } | null>(null);

  async function ler() {
    if (!foto) return;
    const corpo = new FormData();
    setOcupado(true);
    corpo.append('foto', await reduzirFoto(foto));
    const r = await enviarJson<CompraLida>('/loja/ia/compra', corpo);
    setOcupado(false);
    setGravada(null); setRepetida('');
    chave.current = `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    if (r.ok) { setLida(r.dados); setErro(''); } else setErro(primeiroErro(r.erros));
  }
  async function gravar(mesmoAssim = false) {
    if (!lida) return;
    const problema = problemaDaCompra(lida.contact_id, loja, lida.itens);
    if (problema || !lida.contact_id || !loja) { setErro(problema ?? ''); return; }
    setOcupado(true);
    const r = await enviarJson<{ id: number; numero: string; total: number }>('/loja/ia/compra/gravar', corpoDaCompra(lida.contact_id, loja, lida.numero ?? '', lida.itens, chave.current, mesmoAssim));
    setOcupado(false);
    setRepetida(r.erros.repetida ?? '');
    if (r.ok) { setGravada(r.dados); setLida(null); setFoto(null); setErro(''); } else setErro(r.erros.repetida ? '' : primeiroErro(r.erros));
  }
  const mudar = (i: number, m: Partial<ItemLido>) => setLida((l) => l && { ...l, itens: l.itens.map((x, j) => (j === i ? { ...x, ...m } : x)) });
  const total = lida ? totalDaCompra(lida.itens) : 0;

  return (
    <Stack gap={3} align="stretch">
      <Stack gap={1} align="stretch">
        <Label htmlFor="ia-foto">Foto da nota ou do pedido do fornecedor</Label>
        <Input id="ia-foto" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" onChange={(e) => setFoto(e.target.files?.[0] ?? null)} />
      </Stack>
      <Inline gap={2} wrap><Button disabled={!foto || ocupado || parada} onClick={() => void ler()}>{ocupado && !lida ? 'Lendo a foto…' : 'Ler a foto'}</Button></Inline>
      <AvisoDaIa />
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      {repetida && <NotaJaLancada motivo={repetida} ocupado={ocupado} onConfirmar={() => void gravar(true)} />}
      {gravada && <p role="status" className="text-sm">Compra {gravada.numero} gravada como pendente, {brl(gravada.total)}. Nada entrou no estoque. <a className="underline" href={`/purchases/${gravada.id}/edit`}>Abrir a compra para receber</a></p>}
      {lida && (
        <>
          <Grid fit="sm" gap={3}>
            <Stack gap={1} align="stretch">
              <Label htmlFor="ia-fornecedor">Fornecedor</Label>
              <Select value={lida.contact_id ? String(lida.contact_id) : ''} onValueChange={(v) => setLida({ ...lida, contact_id: Number(v) })}>
                <SelectTrigger id="ia-fornecedor"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>{fornecedores.map((f) => <SelectItem key={f.id} value={String(f.id)}>{f.nome}</SelectItem>)}</SelectContent>
              </Select>
              {lida.fornecedor && <p className="text-xs text-muted-foreground">No papel: {lida.fornecedor}</p>}
            </Stack>
            <Stack gap={1} align="stretch">
              <Label htmlFor="ia-numero">Número</Label>
              <Input id="ia-numero" maxLength={60} value={lida.numero ?? ''} onChange={(e) => setLida({ ...lida, numero: e.target.value })} />
            </Stack>
            <Stack gap={1} align="stretch">
              <Label htmlFor="ia-loja">Loja que recebe</Label>
              <Select value={loja ? String(loja) : ''} onValueChange={(v) => setLoja(Number(v))}>
                <SelectTrigger id="ia-loja"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>{Object.entries(lojas).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}</SelectContent>
              </Select>
            </Stack>
          </Grid>
          <ul className="divide-y divide-border rounded-md border border-border">
            {lida.itens.map((i, n) => (
              <li key={`${n}-${i.descricao}`} className="p-3" data-contract="item-lido">
                <Grid fit="sm" gap={3}>
                  <Stack gap={1} align="stretch">
                    <span className="text-sm">{[i.descricao, i.referencia, i.tamanho, i.cor].filter(Boolean).join(' · ')}</span>
                    <BuscaDePeca url="/loja/ia/pecas" rotulo={`Peça da linha ${n + 1}`} porTamanho escolhida={i.peca?.nome ?? null}
                      onEscolher={(p) => mudar(n, { peca: p && { variation_id: p.variation_id, nome: p.nome } })} />
                  </Stack>
                  <Inline gap={2} align="end">
                    <Stack gap={1} align="stretch"><Label>Peças</Label><NumericInputPtBR aria-label={`Quantidade da linha ${n + 1}`} className="w-24!" precision={0} value={i.quantidade ?? 0} onChange={(v) => mudar(n, { quantidade: v })} /></Stack>
                    <Stack gap={1} align="stretch"><Label>Custo (R$)</Label><NumericInputPtBR aria-label={`Custo da linha ${n + 1}`} className="w-28!" precision={2} value={i.custo ?? 0} onChange={(v) => mudar(n, { custo: v })} /></Stack>
                    <Button type="button" size="sm" variant="ghost" aria-label={`Tirar a linha ${n + 1}`} onClick={() => setLida({ ...lida, itens: lida.itens.filter((_, j) => j !== n) })}><Trash2 className="h-4 w-4" aria-hidden="true" /></Button>
                  </Inline>
                </Grid>
              </li>
            ))}
          </ul>
          <Inline gap={3} justify="between" wrap>
            <span className="text-sm">Soma das linhas: <strong>{brl(total)}</strong>{lida.total !== null && Math.abs(lida.total - total) >= 0.01 && ` · No papel: ${brl(lida.total)}. Confira a diferença.`}</span>
            <Button disabled={ocupado} onClick={() => void gravar()}>Gravar compra pendente</Button>
          </Inline>
        </>
      )}
    </Stack>
  );
}
