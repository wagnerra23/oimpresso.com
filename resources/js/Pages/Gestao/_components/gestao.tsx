// Peças comuns das telas de Gestão: formatos, bloco com tabela, troca de mês e o formulário em janela.
import { router } from '@inertiajs/react';
import { useEffect, useId, useState, type ReactNode } from 'react';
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

export function Bloco({ titulo, acao, children, className, ancora }: { titulo: ReactNode; acao?: ReactNode; children: ReactNode; className?: string; ancora?: string }) {
  return (
    <Card className={className} data-contract={ancora}>
      <CardHeader className="pb-2">
        <Inline align="center" justify="between" gap={3} wrap>
          <CardTitle className="text-base">{titulo}</CardTitle>
          {acao}
        </Inline>
      </CardHeader>
      <CardContent>{children}</CardContent>
    </Card>
  );
}

export interface Coluna<T> { titulo: string; valor: (l: T) => ReactNode; direita?: boolean }

/** Tabela simples de leitura. Sem linhas, mostra o texto de vazio no lugar. */
export function TabelaDaGestao<T>({ linhas, colunas, vazio, chave, destaque, rodape }: {
  linhas: T[]; colunas: Coluna<T>[]; vazio: string; chave: (l: T, i: number) => string | number; destaque?: (l: T) => boolean; rodape?: ReactNode[];
}) {
  if (!linhas.length) return <p className="py-3 text-sm text-muted-foreground">{vazio}</p>;
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b text-left text-xs text-muted-foreground">
            {colunas.map((c) => <th key={c.titulo} scope="col" className={cn('px-2 py-2 font-medium', c.direita && 'text-right')}>{c.titulo}</th>)}
          </tr>
        </thead>
        <tbody className="divide-y">
          {linhas.map((l, i) => (
            <tr key={chave(l, i)} className={cn(destaque?.(l) && 'bg-destructive/10')}>
              {colunas.map((c) => <td key={c.titulo} className={cn('px-2 py-2 align-top', c.direita && 'text-right tabular-nums')}>{c.valor(l)}</td>)}
            </tr>
          ))}
        </tbody>
        {rodape && (
          <tfoot>
            <tr className="border-t font-medium">
              {rodape.map((r, i) => <td key={i} className={cn('px-2 py-2', colunas[i]?.direita && 'text-right tabular-nums')}>{r}</td>)}
            </tr>
          </tfoot>
        )}
      </table>
    </div>
  );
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
export function Formulario({ botao, titulo, descricao, campos, url, metodo = 'post', extra, enviar = 'Salvar', variante = 'outline', arruma, aoEnviar }: {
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
