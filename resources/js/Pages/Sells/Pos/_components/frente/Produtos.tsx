// O lado direito da frente de caixa: bipe, busca, categorias, marca e a grade com foto. A busca é do servidor.
import { Search } from 'lucide-react';
import { useEffect, useRef, useState, type RefObject } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import { type Produto } from './carrinho';
import { Foto } from './Janela';
import { lerProdutos, type Onde } from './servidor';
import { brl } from '../pos';

const TODAS = 'todas';
interface Props {
  visivel: boolean; onde: Onde; /** Muda depois de cada venda: o saldo mudou. */ versao: number; categorias: { id: number; nome: string }[]; marcas: { id: number; nome: string }[];
  noCarrinho: Map<number, number>; vendeSemSaldo: boolean; campo: RefObject<HTMLInputElement | null>;
  onToque: (p: Produto) => void; onCodigo: (codigo: string, listados: Produto[]) => void;
}

export default function Produtos({ visivel, onde, versao, categorias, marcas, noCarrinho, vendeSemSaldo, campo, onToque, onCodigo }: Props) {
  const [q, setQ] = useState('');
  const [busca, setBusca] = useState('');
  const [categoria, setCategoria] = useState<number | null>(null);
  const [marca, setMarca] = useState<number | null>(null);
  const [tentativa, setTentativa] = useState(0);
  const filtro = JSON.stringify([onde, busca, categoria, marca, versao, tentativa]);
  // A página vale só para o filtro em que foi pedida: mudou o filtro, volta à primeira.
  const [pedida, setPedida] = useState({ filtro: '', pagina: 1 });
  const pagina = pedida.filtro === filtro ? pedida.pagina : 1;
  const [estado, setEstado] = useState<{ produtos: Produto[]; temMais: boolean; erro: boolean; lendo: boolean }>({ produtos: [], temMais: false, erro: false, lendo: true });
  const area = useRef<HTMLDivElement>(null);

  useEffect(() => { const t = window.setTimeout(() => setBusca(q.trim()), 250); return () => window.clearTimeout(t); }, [q]);
  useEffect(() => {
    const corta = new AbortController();
    setEstado((e) => ({ ...e, lendo: true, erro: false }));
    // Com texto na busca, procura na loja toda; a categoria marcada vale só para a grade.
    lerProdutos(onde, { q: busca, categoria: busca ? null : categoria, marca, pagina }, corta.signal)
      .then((r) => { if (!corta.signal.aborted) setEstado((e) => ({ produtos: pagina === 1 ? r.produtos : [...e.produtos, ...r.produtos], temMais: r.tem_mais, erro: false, lendo: false })); })
      .catch(() => { if (!corta.signal.aborted) setEstado((e) => ({ ...e, erro: true, lendo: false })); });
    if (pagina === 1) area.current?.scrollTo?.({ top: 0 });
    return () => corta.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [filtro, pagina]);

  const limpar = () => { setQ(''); setBusca(''); setCategoria(null); setMarca(null); };
  return (
    <Stack gap={0} asChild><section aria-label="Produtos" className={cn('min-h-0 min-w-0 flex-1', !visivel && 'max-lg:hidden')}>
      <Inline gap={2} className="px-4 pt-3">
        <div className="relative flex-1">
          <Search aria-hidden="true" className="absolute top-3 left-3.5 size-5 text-muted-foreground" />
          <Input variant="shadcn"
            ref={campo} type="search" autoComplete="off" autoFocus value={q} placeholder="Bipe ou busque" aria-label="Código de barras ou nome do produto"
            className="h-11 bg-card px-11 text-base md:text-base" onChange={(e) => setQ(e.target.value)}
            onKeyDown={(e) => {
              if (e.key !== 'Enter') return;
              e.preventDefault();
              const codigo = e.currentTarget.value.trim();
              // O leitor manda o Enter antes de a busca voltar: só vale a lista que já é deste texto.
              if (codigo) { onCodigo(codigo, busca === codigo && !estado.lendo ? estado.produtos : []); setQ(''); setBusca(''); }
            }}
          />
          <kbd aria-hidden="true" className="absolute top-3 right-3.5 hidden text-sm text-muted-foreground lg:inline">/</kbd>
        </div>
        {marcas.length > 0 && (
          <Select value={marca === null ? TODAS : String(marca)} onValueChange={(v) => setMarca(v === TODAS ? null : Number(v))}>
            <SelectTrigger variant="shadcn" aria-label="Marca" className="h-11 w-28 bg-card data-[size=default]:h-11 sm:w-40"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={TODAS}>Marcas</SelectItem>
              {marcas.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.nome}</SelectItem>)}
            </SelectContent>
          </Select>
        )}
      </Inline>
      <Inline gap={2} wrap={false} role="group" aria-label="Categorias" className="shrink-0 overflow-x-auto px-4 py-2.5">
        {[{ id: null, nome: 'Tudo' }, ...categorias].map((c) => {
          const marcada = busca === '' && categoria === c.id;
          return <Button key={c.id ?? 0} type="button" variant={marcada ? 'default' : 'outline'} aria-pressed={marcada} className="h-9 shrink-0 rounded-full px-3.5" onClick={() => { setCategoria(c.id); setQ(''); setBusca(''); }}>{c.nome}</Button>;
        })}
      </Inline>
      <div ref={area} aria-busy={estado.lendo} className="min-h-0 flex-1 overflow-y-auto px-4 pb-4">
        {estado.erro ? (
          <div role="alert" className="py-12 text-center text-muted-foreground">Não deu para buscar os produtos.<br /><Button type="button" variant="link" className="h-11" onClick={() => setTentativa((t) => t + 1)}>Tentar de novo</Button></div>
        ) : !estado.lendo && estado.produtos.length === 0 ? (
          <div className="py-12 text-center text-muted-foreground">Nenhum produto encontrado.<br /><Button type="button" variant="link" className="h-11" onClick={limpar}>Limpar busca e filtros</Button></div>
        ) : (
          <Grid className="grid-cols-[repeat(auto-fill,minmax(8.75rem,1fr))] gap-2.5 2xl:grid-cols-[repeat(auto-fill,minmax(10.75rem,1fr))]" asChild><ul className={cn(estado.lendo && estado.produtos.length > 0 && 'opacity-60')}>
            {estado.lendo && estado.produtos.length === 0 && Array.from({ length: 12 }, (_, i) => <li key={i}><Skeleton className="h-42 w-full rounded-lg 2xl:h-52" /></li>)}
            {estado.produtos.map((p) => <li key={p.id}><Cartao p={p} noCarrinho={p.pecas.reduce((n, v) => n + (noCarrinho.get(v.id) ?? 0), 0)} vendeSemSaldo={vendeSemSaldo} onToque={() => onToque(p)} /></li>)}
          </ul></Grid>
        )}
        {estado.temMais && !estado.erro && <Inline justify="center" className="mt-4"><Button type="button" variant="outline" className="h-11" disabled={estado.lendo} onClick={() => setPedida({ filtro, pagina: pagina + 1 })}>Mostrar mais produtos</Button></Inline>}
      </div>
    </section></Stack>
  );
}

function Cartao({ p, noCarrinho, vendeSemSaldo, onToque }: { p: Produto; noCarrinho: number; vendeSemSaldo: boolean; onToque: () => void }) {
  const saldo = p.pecas.reduce((n, v) => n + Math.max(0, v.saldo), 0);
  const acabou = p.controla_estoque && saldo <= 0;
  const precos = p.pecas.map((v) => v.preco);
  const menor = precos.length > 0 ? Math.min(...precos) : 0;
  const cheio = p.pecas.find((v) => v.preco === menor)?.cheio ?? null;
  const numero = saldo.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
  return (
    <Stack gap={0} asChild><button
      type="button" disabled={acabou && !vendeSemSaldo} onClick={onToque}
      className="relative h-42 w-full overflow-hidden rounded-lg border border-border bg-card text-left transition hover:border-primary hover:shadow-md active:scale-[.98] disabled:cursor-not-allowed disabled:opacity-50 2xl:h-52"
    >
      <Foto src={p.foto} className="h-22 w-full shrink-0 2xl:h-32" />
      {noCarrinho > 0 && <span aria-label={`${noCarrinho} no carrinho`} className="absolute top-1.5 right-1.5 min-w-6 rounded-full bg-primary px-1.5 text-center text-xs leading-6 font-semibold text-primary-foreground">{noCarrinho.toLocaleString('pt-BR')}</span>}
      <Stack gap={0} justify="between" asChild><span className="min-h-0 flex-1 px-2.5 py-2">
        <span className="line-clamp-2 text-sm leading-tight font-medium">{p.nome}</span>
        <Inline gap={1} align="baseline" justify="between" asChild><span className="whitespace-nowrap">
          <strong className="shrink-0 font-semibold tabular-nums">{Math.max(...precos, 0) > menor && <small className="font-normal">de </small>}{brl.format(menor)}</strong>
          {cheio !== null && cheio > menor
            ? <small className="min-w-0 truncate text-xs text-success-fg">promoção</small>
            : p.controla_estoque && <small className={cn('text-xs', !acabou && saldo <= 3 ? 'text-warning-fg' : 'text-muted-foreground')}>{acabou ? 'Esgotado' : saldo <= 3 ? `só ${numero}` : `${numero} un`}</small>}
        </span></Inline>
      </span></Stack>
    </button></Stack>
  );
}
