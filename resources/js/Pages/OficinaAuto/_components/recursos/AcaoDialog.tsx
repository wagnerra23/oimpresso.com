// Um diálogo para todas as ações das funções da oficina: a ação diz os campos, aqui eles viram formulário.
// A recusa do servidor aparece dentro do diálogo, sem perder o que foi digitado.
import { Loader2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { cn } from '@/Lib/utils';
import { pedir, type Resposta } from './api';
import EscolhaRemota, { type Opcao, type TipoDeBusca } from './EscolhaRemota';

export type Valores = Record<string, unknown>;

export interface Campo {
  nome: string;
  rotulo: string;
  tipo: 'texto' | 'area' | 'inteiro' | 'decimal' | 'dinheiro' | 'data' | 'datahora' | 'hora' | 'sim' | 'lista' | 'busca' | 'itens';
  inicial?: unknown;
  obrigatorio?: boolean;
  ajuda?: string;
  opcoes?: Array<{ valor: string; nome: string; nota?: string }>;
  busca?: TipoDeBusca;
  max?: number;
  /** Ocupa meia linha. */
  meia?: boolean;
  /** Só aparece (e só é enviado) quando a condição vale. */
  se?: (v: Valores) => boolean;
}

export interface Acao {
  titulo: string;
  descricao?: string;
  campos?: Campo[];
  confirmar: string;
  destrutivo?: boolean;
  url: string;
  /** Quando o endereço depende do que foi escolhido (o cliente do contrato novo). */
  urlDe?: (v: Valores) => string;
  metodo?: 'POST' | 'PUT' | 'PATCH';
  /** Transforma os valores no corpo do pedido. Sem ela, vai o que está no formulário. */
  corpo?: (v: Valores) => unknown;
  aoTerminar?: (r: Resposta) => void;
}

const vazio = (c: Campo): unknown => c.inicial ?? (c.tipo === 'sim' ? false : c.tipo === 'itens' ? [] : c.tipo === 'busca' || c.tipo === 'decimal' || c.tipo === 'dinheiro' ? null : '');

/** O que o servidor espera: campo em branco vai nulo, número vai número, escolha vai o id. */
export function paraEnviar(campos: Campo[], v: Valores): Valores {
  return Object.fromEntries(campos.filter((c) => !c.se || c.se(v)).map((c) => {
    const x = v[c.nome];
    if (c.tipo === 'busca') return [c.nome, (x as Opcao | null)?.id ?? null];
    if (c.tipo === 'itens') return [c.nome, (x as string[]).map(Number)];
    if (c.tipo === 'inteiro') return [c.nome, x === '' || x === null ? null : Number(x)];
    return [c.nome, x === '' ? null : x];
  }));
}

function CampoDaAcao({ c, valor, mudar }: { c: Campo; valor: unknown; mudar: (v: unknown) => void }) {
  const id = `acao-${c.nome}`;
  const comum = { id, required: c.obrigatorio, 'aria-describedby': c.ajuda ? `${id}-ajuda` : undefined };
  const texto = String(valor ?? '');
  if (c.tipo === 'sim') {
    return (
      <Inline align="start" gap={2} className="col-span-full">
        <Checkbox id={id} checked={valor === true} onCheckedChange={(x) => mudar(x === true)} className="mt-0.5" />
        <Stack gap={0}>
          <Label htmlFor={id} className="font-normal leading-snug">{c.rotulo}</Label>
          {c.ajuda ? <span className="text-xs text-muted-foreground">{c.ajuda}</span> : null}
        </Stack>
      </Inline>
    );
  }
  if (c.tipo === 'itens') {
    const marcados = valor as string[];
    return (
      <fieldset className="col-span-full min-w-0">
        <legend className="mb-1.5 text-sm font-medium">{c.rotulo}</legend>
        <ul className="max-h-60 divide-y divide-border/60 overflow-y-auto rounded-md border border-border">
          {(c.opcoes ?? []).map((o) => (
            <Inline asChild key={o.valor} gap={2} align="start" className="px-3 py-2">
              <li>
                <Checkbox id={`${id}-${o.valor}`} className="mt-0.5" checked={marcados.includes(o.valor)}
                  onCheckedChange={(x) => mudar(x === true ? [...marcados, o.valor] : marcados.filter((m) => m !== o.valor))} />
                <Label htmlFor={`${id}-${o.valor}`} className="min-w-0 flex-1 font-normal leading-snug">{o.nome}</Label>
                {o.nota ? <span className="shrink-0 text-xs tabular-nums text-muted-foreground">{o.nota}</span> : null}
              </li>
            </Inline>
          ))}
        </ul>
        {c.ajuda ? <p id={`${id}-ajuda`} className="mt-1 text-xs text-muted-foreground">{c.ajuda}</p> : null}
      </fieldset>
    );
  }
  return (
    <Stack gap={1} className={cn('min-w-0', c.meia ? 'max-sm:col-span-full' : 'col-span-full')}>
      <Label htmlFor={id}>{c.rotulo}{c.obrigatorio ? '' : <span className="font-normal text-muted-foreground"> (opcional)</span>}</Label>
      {c.tipo === 'area' ? <Textarea {...comum} rows={3} maxLength={c.max ?? 255} value={texto} onChange={(e) => mudar(e.target.value)} />
        : c.tipo === 'lista' ? (
          <Select value={texto} onValueChange={mudar}>
            <SelectTrigger id={id} className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
            <SelectContent>{(c.opcoes ?? []).map((o) => <SelectItem key={o.valor} value={o.valor}>{o.nome}</SelectItem>)}</SelectContent>
          </Select>
        )
        : c.tipo === 'busca' ? <EscolhaRemota id={id} tipo={c.busca ?? 'cliente'} valor={valor as Opcao | null} onEscolher={mudar} opcional={!c.obrigatorio} />
        : c.tipo === 'dinheiro' || c.tipo === 'decimal' ? <NumericInputPtBR {...comum} value={Number(valor) || 0} onChange={mudar} className="tabular-nums" />
        : <Input {...comum} type={{ texto: 'text', inteiro: 'number', data: 'date', datahora: 'datetime-local', hora: 'time' }[c.tipo]}
            {...(c.tipo === 'inteiro' ? { min: 0, max: c.max, step: 1, inputMode: 'numeric' as const } : { maxLength: c.max ?? 255 })}
            value={texto} onChange={(e) => mudar(e.target.value)} />}
      {c.ajuda ? <p id={`${id}-ajuda`} className="text-xs text-muted-foreground">{c.ajuda}</p> : null}
    </Stack>
  );
}

function Formulario({ acao, onFechar, onFeito }: { acao: Acao; onFechar: () => void; onFeito: () => void }) {
  const campos = acao.campos ?? [];
  const [valores, setValores] = useState<Valores>(() => Object.fromEntries(campos.map((c) => [c.nome, vazio(c)])));
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const visiveis = campos.filter((c) => !c.se || c.se(valores));
  const falta = visiveis.some((c) => c.obrigatorio && (valores[c.nome] === '' || valores[c.nome] === null || (Array.isArray(valores[c.nome]) && (valores[c.nome] as unknown[]).length === 0)));

  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    e.stopPropagation(); // o diálogo pode estar dentro do formulário da OS
    if (falta || enviando) return;
    setEnviando(true);
    setErro(null);
    try {
      const r = await pedir(acao.urlDe ? acao.urlDe(valores) : acao.url, acao.metodo ?? 'POST', acao.corpo ? acao.corpo(valores) : paraEnviar(campos, valores));
      toast.success(String(r.msg ?? 'Feito.'));
      if (r.aviso) toast.warning(String(r.aviso), { duration: 12000 });
      if (r.precisa_nova_aprovacao === true) toast.warning('O cliente já tinha aprovado. O que entrou a mais precisa de um novo sim dele.', { duration: 12000 });
      acao.aoTerminar?.(r);
      onFeito();
    } catch (x) {
      setErro(x instanceof Error ? x.message : 'Não foi possível concluir.');
      setEnviando(false);
    }
  };

  return (
    <form onSubmit={(e) => void enviar(e)} className="contents">
      <DialogHeader>
        <DialogTitle>{acao.titulo}</DialogTitle>
        <DialogDescription className={acao.descricao ? undefined : 'sr-only'}>{acao.descricao ?? acao.titulo}</DialogDescription>
      </DialogHeader>
      {campos.length > 0 ? (
        <Grid cols={2} gap={4} className="max-h-[60vh] overflow-y-auto p-0.5">
          {visiveis.map((c) => <CampoDaAcao key={c.nome} c={c} valor={valores[c.nome]} mudar={(v) => setValores((a) => ({ ...a, [c.nome]: v }))} />)}
        </Grid>
      ) : null}
      {erro ? <p role="alert" className="text-sm text-destructive-fg">{erro}</p> : null}
      <DialogFooter>
        <Button type="button" variant="ghost" onClick={onFechar}>Voltar</Button>
        <Button type="submit" variant={acao.destrutivo ? 'destructive' : 'default'} disabled={falta || enviando}>
          {enviando ? <Loader2 className="size-4 animate-spin" aria-hidden /> : null}
          {acao.confirmar}
        </Button>
      </DialogFooter>
    </form>
  );
}

/** `acao` nula = fechado. Cada ação aberta começa com os valores dela. */
export default function AcaoDialog({ acao, onFechar, onFeito }: { acao: Acao | null; onFechar: () => void; onFeito?: () => void }) {
  const [vez, setVez] = useState(0);
  useEffect(() => { if (acao) setVez((n) => n + 1); }, [acao]);
  return (
    <Dialog open={acao !== null} onOpenChange={(o) => !o && onFechar()}>
      <DialogContent className="sm:max-w-lg">
        {acao ? <Formulario key={vez} acao={acao} onFechar={onFechar} onFeito={() => { onFechar(); onFeito?.(); }} /> : null}
      </DialogContent>
    </Dialog>
  );
}
