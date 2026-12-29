// Balcão de peças na Nova venda (regras `similares_na_venda`, `peca_pelo_carro` e `venda_perdida`). Oferece e anota: quem
// troca a peça é a pessoa. Contas em ./pecasDoBalcao.ts.
import { useEffect, useState } from 'react';
import { Car, PackageX } from 'lucide-react';
import { toast } from 'sonner';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { enviarJson } from '@/Lib/enviarJson';
import { pedir } from '@/Lib/pedir';
import { brl, primeiroErro, qtd } from '@/Pages/Loja/_shared/texto';
import { buscarParaVenda, emFalta, type BalcaoLigado, type LinhaDoCarrinho, type PecaOferecida } from './pecasDoBalcao';
import ProductSearchAutocomplete, { type ProductSearchResult } from './ProductSearchAutocomplete';

interface Props { ligado: BalcaoLigado; loja: number | null; tabela: number | null; cliente: number | null; linhas: LinhaDoCarrinho[]; onAdicionar: (p: ProductSearchResult) => void }

function Oferecidas({ pecas, onPor }: { pecas: PecaOferecida[]; onPor: (p: PecaOferecida) => void }) {
  return (
    <ul className="divide-y divide-border rounded-md border border-border">
      {pecas.map((p) => (
        <li key={p.variation_id} className="px-3 py-2">
          <Inline justify="between" gap={3} wrap>
            <span className="min-w-0 text-sm">
              <span className="font-medium">{p.nome}</span> <span className="text-muted-foreground">{p.sku}</span>
              <span className="block text-muted-foreground">{brl(p.preco)}{p.saldo === null ? '' : p.saldo > 0 ? `, ${qtd(p.saldo)} no estoque` : ', sem estoque nesta loja'}{p.motor ? `, motor ${p.motor}` : ''}</span>
            </span>
            <Button type="button" size="sm" variant="outline" aria-label={`Colocar ${p.nome} na venda`} onClick={() => onPor(p)}>Colocar na venda</Button>
          </Inline>
        </li>
      ))}
    </ul>
  );
}

const mensagem = (e: unknown) => (e instanceof Error ? e.message : 'Não deu para concluir. Tente de novo.');

function useSimilares(ligado: boolean, loja: number | null, pecas: number[]) {
  const [achadas, setAchadas] = useState<Record<string, PecaOferecida[]>>({});
  const chave = ligado && loja ? [...pecas].sort((a, b) => a - b).join(',') : '';
  useEffect(() => {
    setAchadas({});
    if (chave === '') return undefined;
    let vale = true;
    pedir<{ similares: Record<string, PecaOferecida[]> }>(`/balcao-de-pecas/similares?loja=${loja}&${chave.split(',').map((p) => `pecas[]=${p}`).join('&')}`)
      .then((r) => { if (vale) setAchadas(r.similares); }).catch(() => undefined); // é uma ajuda: sem ela, a venda segue como sempre
    return () => { vale = false; };
  }, [chave, loja]);
  return achadas;
}

function PecaEmFalta({ ligado, loja, tabela, cliente, onPor }: Omit<Props, 'linhas' | 'onAdicionar'> & { onPor: (p: PecaOferecida) => void }) {
  const [peca, setPeca] = useState<ProductSearchResult | null>(null);
  const [descricao, setDescricao] = useState('');
  const [quantas, setQuantas] = useState(1);
  const [erro, setErro] = useState('');
  const [enviando, setEnviando] = useState(false);
  const similares = useSimilares(ligado.similares, loja, peca ? [peca.variation_id] : [])[String(peca?.variation_id ?? '')] ?? [];

  async function anotar() {
    setEnviando(true); setErro('');
    const r = await enviarJson<{ mensagem: string }>('/balcao-de-pecas/venda-perdida', { loja, peca: peca?.variation_id ?? null, descricao: peca ? '' : descricao, quantidade: quantas, cliente });
    setEnviando(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    toast.success(r.dados.mensagem);
    setPeca(null); setDescricao(''); setQuantas(1);
  }

  return (
    <Stack gap={4} align="stretch" className="px-4 pb-6">
      {peca
        ? <Inline gap={2} wrap><span className="text-sm font-medium">{peca.name}</span><Button type="button" size="sm" variant="ghost" onClick={() => setPeca(null)}>Trocar</Button></Inline>
        : <ProductSearchAutocomplete locationId={loja} priceGroupId={tabela} contactId={cliente} onSelect={setPeca} placeholder="Peça que o cliente pediu" />}
      {similares.length > 0 && <Stack gap={2} align="stretch"><p className="text-sm font-medium">Estas servem no lugar e têm saldo</p><Oferecidas pecas={similares} onPor={onPor} /></Stack>}
      {ligado.perdida && (
        <Stack gap={3} align="stretch">
          {!peca && <Stack gap={1} align="stretch"><Label htmlFor="falta_descricao">Ou escreva, se não está no cadastro</Label><Input id="falta_descricao" maxLength={190} value={descricao} onChange={(e) => setDescricao(e.target.value)} /></Stack>}
          <Inline gap={3} align="end" wrap>
            <Stack gap={1}><Label htmlFor="falta_quantas">Quantas ele queria</Label><NumericInputPtBR id="falta_quantas" value={quantas} onChange={setQuantas} className="w-28 tabular-nums" /></Stack>
            <Button type="button" disabled={enviando || !loja || quantas <= 0 || (!peca && descricao.trim() === '')} onClick={() => void anotar()}>{enviando ? 'Anotando…' : 'Anotar que faltou'}</Button>
          </Inline>
          <p className="text-xs text-muted-foreground">Entra na lista de vendas perdidas e na sugestão de compra. O mesmo cliente pedindo a mesma peça no mês conta uma vez.</p>
        </Stack>
      )}
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
    </Stack>
  );
}

function PeloCarro({ loja, onPor }: { loja: number | null; onPor: (p: PecaOferecida) => void }) {
  const [carros, setCarros] = useState<Array<{ marca: string; modelo: string; motor: string }>>([]);
  const [f, setF] = useState({ marca: '', modelo: '', motor: '', ano: '' });
  const [achou, setAchou] = useState<{ pecas: PecaOferecida[]; aviso: string | null } | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  useEffect(() => {
    if (loja) pedir<{ carros: typeof carros }>(`/balcao-de-pecas/pelo-carro?loja=${loja}`).then((r) => setCarros(r.carros)).catch(() => undefined); // só completa o que se digita
  }, [loja]);
  const igual = (a: string, b: string) => a.trim().toLowerCase() === b.trim().toLowerCase();
  const daMarca = carros.filter((c) => igual(c.marca, f.marca));
  const opcoes = { marca: carros.map((c) => c.marca), modelo: daMarca.map((c) => c.modelo), motor: daMarca.filter((c) => c.modelo === '' || igual(c.modelo, f.modelo)).map((c) => c.motor), ano: [] as string[] };
  const mudar = (campo: keyof typeof f, valor: string) => { setF({ ...f, [campo]: valor }); setAchou(null); };

  async function procurar() {
    setOcupado(true); setErro('');
    const q = new URLSearchParams({ loja: String(loja) });
    Object.entries(f).forEach(([k, v]) => { if (v.trim()) q.set(k, v.trim()); });
    try { setAchou(await pedir(`/balcao-de-pecas/pelo-carro?${q.toString()}`)); } catch (e) { setErro(mensagem(e)); } finally { setOcupado(false); }
  }

  return (
    <form className="px-4 pb-6" onSubmit={(e) => { e.preventDefault(); e.stopPropagation(); void procurar(); }}>
      <Stack gap={4} align="stretch">
        <Grid cols={2} gap={3}>
          {([['marca', 'Marca'], ['modelo', 'Modelo'], ['motor', 'Motor'], ['ano', 'Ano']] as const).map(([campo, rotulo]) => (
            <Stack key={campo} gap={1} align="stretch">
              <Label htmlFor={`carro_${campo}`}>{rotulo}</Label>
              <Input id={`carro_${campo}`} list={`carro_${campo}_lista`} autoComplete="off" inputMode={campo === 'ano' ? 'numeric' : undefined} maxLength={campo === 'ano' ? 4 : 40} value={f[campo]} onChange={(e) => mudar(campo, e.target.value)} />
              <datalist id={`carro_${campo}_lista`}>{[...new Set(opcoes[campo])].filter(Boolean).map((o) => <option key={o} value={o} />)}</datalist>
            </Stack>
          ))}
        </Grid>
        <Inline><Button type="submit" disabled={!loja || !f.marca.trim() || ocupado}>{ocupado ? 'Procurando…' : 'Procurar'}</Button></Inline>
        {!loja && <p className="text-sm text-muted-foreground">Escolha a loja da venda antes.</p>}
        {achou?.aviso && <p role="status" className="text-sm font-medium text-warning-fg">{achou.aviso}</p>}
        {achou && achou.pecas.length > 0 && <Oferecidas pecas={achou.pecas} onPor={onPor} />}
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      </Stack>
    </form>
  );
}

export default function BalcaoDePecas({ ligado, loja, tabela, cliente, linhas, onAdicionar }: Props) {
  const [aberta, setAberta] = useState<'falta' | 'carro' | null>(null);
  const faltas = emFalta(linhas, loja);
  const similares = useSimilares(ligado.similares, loja, faltas.map((f) => f.peca));
  const por = async (p: PecaOferecida) => {
    if (!loja) return;
    try { onAdicionar(await buscarParaVenda(p, loja, tabela, cliente)); setAberta(null); } catch (e) { toast.error(mensagem(e)); }
  };
  const comSimilar = faltas.filter((f) => (similares[String(f.peca)] ?? []).length > 0);
  return (
    <Stack gap={3} align="stretch" data-testid="balcao-de-pecas">
      <Inline gap={2} wrap>
        {ligado.carro && <Button type="button" variant="outline" size="sm" onClick={() => setAberta('carro')}><Car className="mr-1 h-4 w-4" aria-hidden="true" /> Achar pelo carro</Button>}
        {(ligado.perdida || ligado.similares) && <Button type="button" variant="outline" size="sm" onClick={() => setAberta('falta')}><PackageX className="mr-1 h-4 w-4" aria-hidden="true" /> Não tem a peça</Button>}
      </Inline>
      {comSimilar.map((f) => (
        <Stack key={f.peca} gap={2} align="stretch" role="status">
          <p className="text-sm">Faltam {qtd(f.falta)} de <strong>{f.nome}</strong>. Estas servem no lugar:</p>
          <Oferecidas pecas={similares[String(f.peca)] ?? []} onPor={(p) => void por(p)} />
        </Stack>
      ))}
      <Sheet open={aberta !== null} onOpenChange={(a) => { if (!a) setAberta(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-lg">
          <SheetHeader>
            <SheetTitle>{aberta === 'carro' ? 'Achar a peça pelo carro' : 'Não tem a peça'}</SheetTitle>
            <SheetDescription>{aberta === 'carro' ? 'As peças cadastradas para a marca, o modelo, o motor e o ano.' : 'Veja o que serve no lugar ou anote o que o cliente pediu.'}</SheetDescription>
          </SheetHeader>
          {aberta === 'carro' && <PeloCarro loja={loja} onPor={(p) => void por(p)} />}
          {aberta === 'falta' && <PecaEmFalta ligado={ligado} loja={loja} tabela={tabela} cliente={cliente} onPor={(p) => void por(p)} />}
        </SheetContent>
      </Sheet>
    </Stack>
  );
}
