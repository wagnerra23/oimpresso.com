// Peças comuns das telas de Gestão: formatos, bloco com tabela, troca de mês e o formulário em janela.
import { router } from '@inertiajs/react';
import { useEffect, useId, useState, type ComponentProps, type CSSProperties, type ReactNode } from 'react';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { mesPorExtenso } from './formatos';

export interface Opcao { id: number | string; nome: string }
type Valor = string | boolean | File | null;

function outroMes(m: string, passo: number): string {
  const [a = 0, n = 1] = m.split('-').map(Number);
  const d = new Date(Date.UTC(a, n - 1 + passo, 1));
  return d.toISOString().slice(0, 7);
}

export function TrocaMes({ mes, url }: { mes: string; url: string }) {
  const ir = (m: string) => router.get(url, { mes: m }, { preserveScroll: true });
  return (
    <Inline gap={2} align="center">
      <Button type="button" size="sm" variant="outline" aria-label="Mês anterior" onClick={() => ir(outroMes(mes, -1))}>‹</Button>
      <span className="min-w-36 text-center text-sm font-medium" aria-live="polite">{mesPorExtenso(mes)}</span>
      <Button type="button" size="sm" variant="outline" aria-label="Próximo mês" onClick={() => ir(outroMes(mes, 1))}>›</Button>
    </Inline>
  );
}

/** Corpo da tela: a mesma margem do cabeçalho. Sem ele os blocos encostam na borda. */
export function CorpoDaGestao({ children }: { children: ReactNode }) {
  return <Stack gap={4} className="px-6 pt-4 pb-7" data-contract="corpo">{children}</Stack>;
}

/** Números da tela: dois por linha no celular; o último, quando sobra sozinho, ocupa a linha. */
export function KpiGridDaGestao({ cols, children }: { cols: 2 | 3 | 4; children: ReactNode }) {
  return <KpiGrid cols={cols} className="grid-cols-2 max-lg:[&>*:last-child:nth-child(odd)]:col-span-2">{children}</KpiGrid>;
}

/** Um número que nunca sai cortado: a letra diminui até caber na largura do cartão. */
export function KpiCardDaGestao(props: ComponentProps<typeof KpiCard>) {
  return (
    <div className="@container min-w-0" style={{ '--letras': String(props.value).length } as CSSProperties}>
      <KpiCard {...props} className="h-full [&_.truncate]:text-[length:min(var(--fs-7),calc((100cqw_-_2.2rem)/(var(--letras)*0.58)))]" />
    </div>
  );
}

/** Nome que abre a ficha, dentro de tabela: alinhado com o resto da linha e quebrando quando é comprido. */
export function Abrir({ children, onClick, ...resto }: { children: ReactNode; onClick: () => void; 'aria-expanded'?: boolean }) {
  return <Button type="button" variant="link" size="sm" className="h-auto min-h-6 justify-start p-0 text-left whitespace-normal" onClick={onClick} {...resto}>{children}</Button>;
}

export function Bloco({ titulo, acao, children, className, ancora }: { titulo: ReactNode; acao?: ReactNode; children: ReactNode; className?: string; ancora?: string }) {
  return (
    <Card className={cn('gap-3 py-5', className)} data-contract={ancora}>
      <CardHeader className="px-4 sm:px-6">
        <Inline align="center" justify="between" gap={3} wrap>
          <CardTitle as="h2" className="m-0 text-base">{titulo}</CardTitle>
          {acao}
        </Inline>
      </CardHeader>
      <CardContent className="px-4 sm:px-6">{children}</CardContent>
    </Card>
  );
}

export interface Coluna<T> { titulo: string; valor: (l: T) => ReactNode; direita?: boolean }

// Com mais de três colunas a tabela não cabe no celular: cada linha vira uma ficha, com o nome da coluna ao
// lado do valor e sem o que está em branco. Os papéis vão escritos porque `display: block` os apaga.
const FICHA = {
  linha: 'max-md:block max-md:py-2',
  primeira: 'max-md:block max-md:px-0 max-md:py-0.5 max-md:font-medium',
  valor: 'max-md:flow-root max-md:px-0 max-md:py-0.5 max-md:text-right max-md:before:float-left max-md:before:mr-3 max-md:before:text-xs max-md:before:leading-5 max-md:before:text-muted-foreground max-md:before:content-[attr(data-rotulo)]',
};
const emBranco = (v: ReactNode) => v === null || v === undefined || v === false || v === '' || v === '—';

/** Tabela simples de leitura. Sem linhas, mostra o texto de vazio no lugar. */
export function TabelaDaGestao<T>({ linhas, colunas, vazio, chave, destaque, rodape }: {
  linhas: T[]; colunas: Coluna<T>[]; vazio: string; chave: (l: T, i: number) => string | number; destaque?: (l: T) => boolean; rodape?: ReactNode[];
}) {
  if (!linhas.length) return <p className="m-0 py-1 text-sm text-muted-foreground">{vazio}</p>;
  const ficha = colunas.length > 3;
  /* eslint-disable jsx-a11y/no-redundant-roles, jsx-a11y/no-interactive-element-to-noninteractive-role -- em `display: block` o navegador deixa de anunciar a tabela; o papel escrito a devolve */
  const celula = (c: Coluna<T>, i: number, v: ReactNode) => (
    <td key={c.titulo} role="cell" data-rotulo={c.titulo} className={cn('px-2 py-2 align-top', c.direita && 'text-right tabular-nums', ficha && (i === 0 ? FICHA.primeira : FICHA.valor), ficha && emBranco(v) && 'max-md:hidden')}>{v}</td>
  );
  return (
    <div className="overflow-x-auto">
      <table role="table" className={cn('w-full text-sm', ficha && 'max-md:block')}>
        <thead role="rowgroup" className={cn(ficha && 'max-md:hidden')}>
          <tr role="row" className="border-b text-left text-xs text-muted-foreground">
            {colunas.map((c) => <th key={c.titulo} role="columnheader" scope="col" className={cn('px-2 py-2 font-medium', c.direita && 'text-right')}>{c.titulo}</th>)}
          </tr>
        </thead>
        <tbody role="rowgroup" className={cn('divide-y', ficha && 'max-md:block')}>
          {linhas.map((l, i) => (
            <tr key={chave(l, i)} role="row" className={cn(destaque?.(l) && 'bg-destructive/10', destaque?.(l) && ficha && 'max-md:px-2', ficha && FICHA.linha)}>
              {colunas.map((c, k) => celula(c, k, c.valor(l)))}
            </tr>
          ))}
        </tbody>
        {rodape && (
          <tfoot role="rowgroup" className={cn(ficha && 'max-md:block')}>
            <tr role="row" className={cn('border-t font-medium', ficha && FICHA.linha)}>
              {colunas.map((c, k) => celula(c, k, rodape[k]))}
            </tr>
          </tfoot>
        )}
      </table>
    </div>
  );
  /* eslint-enable jsx-a11y/no-redundant-roles, jsx-a11y/no-interactive-element-to-noninteractive-role */
}

export interface Campo {
  nome: string;
  rotulo: string;
  tipo?: 'texto' | 'numero' | 'data' | 'area' | 'opcao' | 'sim' | 'arquivo' | 'busca';
  /** Para `busca`: onde procurar pelo nome. */
  fonte?: 'cliente' | 'produto';
  opcoes?: Opcao[];
  inicial?: string | boolean;
  opcional?: boolean;
  ajuda?: string;
  /** Mostra o campo só quando os outros valores pedem. */
  quando?: (v: Record<string, Valor>) => boolean;
}

/** Procura cliente ou produto pelo nome, a partir de duas letras, e guarda o id escolhido. */
function Busca({ fonte, id, descrito, mudar }: { fonte: 'cliente' | 'produto'; id: string; descrito?: string; mudar: (v: Valor) => void }) {
  const [texto, setTexto] = useState('');
  const [escolhido, setEscolhido] = useState<Opcao | null>(null);
  const [achados, setAchados] = useState<Opcao[]>([]);
  useEffect(() => {
    if (texto.trim().length < 2 || escolhido?.nome === texto) { setAchados([]); return undefined; }
    const corta = new AbortController();
    const espera = setTimeout(() => {
      const url = fonte === 'cliente' ? `/contacts/customers?q=${encodeURIComponent(texto)}` : `/products/list?term=${encodeURIComponent(texto)}`;
      fetch(url, { signal: corta.signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then((r) => (r.ok ? r.json() : []))
        .then((ls: { id?: number; text?: string; product_id?: number; name?: string }[]) => {
          const unicos = new Map(ls.map((l) => [l.product_id ?? l.id ?? 0, { id: l.product_id ?? l.id ?? 0, nome: l.name ?? l.text ?? '' }]));
          setAchados([...unicos.values()].slice(0, 8));
        })
        .catch(() => undefined);
    }, 300);
    return () => { clearTimeout(espera); corta.abort(); };
  }, [texto, fonte, escolhido]);
  const escolher = (o: Opcao) => { setEscolhido(o); setTexto(o.nome); setAchados([]); mudar(String(o.id)); };
  return (
    <Stack gap={1}>
      <Input id={id} aria-describedby={descrito} autoComplete="off" placeholder="Digite o nome" value={texto} onChange={(e) => { setTexto(e.target.value); if (escolhido) { setEscolhido(null); mudar(''); } }} />
      {achados.length > 0 && (
        <ul className="divide-y rounded-md border" aria-label="Resultados">
          {achados.map((o) => <li key={o.id}><Button type="button" variant="ghost" size="sm" className="w-full justify-start" onClick={() => escolher(o)}>{o.nome}</Button></li>)}
        </ul>
      )}
    </Stack>
  );
}

/** Uma linha de formulário: rótulo, controle e ajuda ligados por id. */
function LinhaDoCampo({ campo, valor, mudar, erro }: { campo: Campo; valor: Valor; mudar: (v: Valor) => void; erro?: string }) {
  const id = useId();
  const texto = typeof valor === 'string' ? valor : '';
  const ajuda = erro ?? campo.ajuda;
  const comum = { id, 'aria-invalid': Boolean(erro), 'aria-describedby': ajuda ? `${id}-a` : undefined };
  let controle: ReactNode;
  if (campo.tipo === 'opcao') {
    controle = (
      <Select value={texto} onValueChange={mudar}>
        <SelectTrigger {...comum}><SelectValue placeholder="Escolha" /></SelectTrigger>
        <SelectContent>{(campo.opcoes ?? []).map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.nome}</SelectItem>)}</SelectContent>
      </Select>
    );
  } else if (campo.tipo === 'busca') {
    controle = <Busca id={id} descrito={comum['aria-describedby']} fonte={campo.fonte ?? 'cliente'} mudar={mudar} />;
  } else if (campo.tipo === 'sim') {
    controle = <Switch {...comum} checked={valor === true} onCheckedChange={mudar} />;
  } else if (campo.tipo === 'area') {
    controle = <Textarea {...comum} value={texto} onChange={(e) => mudar(e.target.value)} rows={3} />;
  } else if (campo.tipo === 'arquivo') {
    controle = <Input {...comum} type="file" onChange={(e) => mudar(e.target.files?.[0] ?? null)} />;
  } else {
    const tipo = campo.tipo === 'data' ? 'date' : campo.tipo === 'numero' ? 'number' : 'text';
    controle = <Input {...comum} type={tipo} step={tipo === 'number' ? 'any' : undefined} value={texto} onChange={(e) => mudar(e.target.value)} />;
  }
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{campo.rotulo}{campo.opcional && <span className="font-normal text-muted-foreground"> (opcional)</span>}</Label>
      {controle}
      {ajuda && <p id={`${id}-a`} className={cn('text-xs', erro ? 'text-destructive' : 'text-muted-foreground')}>{ajuda}</p>}
    </Stack>
  );
}

/** Botão que abre uma janela com os campos e envia para a rota. O erro do servidor aparece no campo. */
export function FormularioDaGestao({ botao, titulo, descricao, campos, url, metodo = 'post', extra, enviar = 'Salvar', variante = 'outline', arruma, aoEnviar }: {
  botao: string; titulo: string; descricao?: string; campos: Campo[]; url: string; metodo?: 'post' | 'put'; extra?: Record<string, unknown>;
  enviar?: string; variante?: 'default' | 'outline' | 'ghost'; arruma?: (v: Record<string, Valor>) => Record<string, unknown>;
  /** Em vez de enviar para `url`, entrega os valores (consulta que só muda a tela). */
  aoEnviar?: (v: Record<string, unknown>) => void;
}) {
  const [aberto, setAberto] = useState(false);
  const inicio = () => Object.fromEntries(campos.map((c) => [c.nome, c.inicial ?? (c.tipo === 'sim' ? false : c.tipo === 'arquivo' ? null : '')])) as Record<string, Valor>;
  const [valores, setValores] = useState<Record<string, Valor>>(inicio);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  const visiveis = campos.filter((c) => !c.quando || c.quando(valores));
  const falta = visiveis.some((c) => !c.opcional && c.tipo !== 'sim' && (valores[c.nome] === '' || valores[c.nome] === null));

  const mandar = () => {
    // Campo escondido ou opcional em branco não vai: o servidor recebe só o que a pessoa preencheu.
    const dados = Object.fromEntries(visiveis.map((c) => [c.nome, valores[c.nome]]).filter(([, v]) => v !== '' && v !== null)) as Record<string, Valor>;
    if (aoEnviar) { setAberto(false); aoEnviar(dados); return; }
    setEnviando(true);
    router.visit(url, {
      method: metodo,
      data: { ...(arruma ? arruma(dados) : dados), ...extra } as never,
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => { setAberto(false); setValores(inicio()); setErros({}); },
      onError: setErros,
      onFinish: () => setEnviando(false),
    });
  };

  return (
    <>
      <Button type="button" size="sm" variant={variante} onClick={() => { setValores(inicio()); setErros({}); setAberto(true); }}>{botao}</Button>
      <Dialog open={aberto} onOpenChange={setAberto}>
        <DialogContent className="max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{titulo}</DialogTitle>
            <DialogDescription>{descricao ?? 'Preencha os campos e salve.'}</DialogDescription>
          </DialogHeader>
          <Stack gap={3}>
            {visiveis.map((c) => <LinhaDoCampo key={c.nome} campo={c} valor={valores[c.nome] ?? null} erro={erros[c.nome]} mudar={(v) => setValores((a) => ({ ...a, [c.nome]: v }))} />)}
            {erros.gestao && <p role="alert" className="text-sm text-destructive">{erros.gestao}</p>}
          </Stack>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setAberto(false)}>Cancelar</Button>
            <Button type="button" onClick={mandar} disabled={enviando || falta}>{enviando ? 'Enviando…' : enviar}</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}

/** Mensagem de recusa do servidor (`errors.gestao`), fora de janela. */
export function RecusaDaGestao({ errors }: { errors?: Record<string, string> }) {
  return errors?.gestao ? <p role="alert" className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm">{errors.gestao}</p> : null;
}
