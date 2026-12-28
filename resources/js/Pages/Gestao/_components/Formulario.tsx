import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { EscolhaDaGestao as Escolha } from './Escolha';
import { montarUrl } from './formato';
import type { Acao, Campo, LinhaComAcoes, Opcao } from './tipos';

type Dado = string | number | boolean | string[] | File | null;
const HTML: Partial<Record<Campo['tipo'], string>> = { data: 'date', hora: 'time', data_hora: 'datetime-local', inteiro: 'number', texto: 'text' };

function inicial(c: Campo, linha?: LinhaComAcoes): Dado {
  const daLinha = linha?.[c.nome];
  const v = daLinha !== undefined && daLinha !== null && typeof daLinha !== 'object' ? daLinha : c.padrao;
  if (c.tipo === 'varios') return Array.isArray(c.padrao) ? c.padrao.map(String) : [];
  if (c.tipo === 'sim_nao') return Boolean(v);
  // Em branco é diferente de zero: valor não informado não vira "de graça" nem "limite zero" no servidor.
  if (c.tipo === 'moeda' || c.tipo === 'percentual') return v === undefined || v === null || v === '' ? null : Number(v);
  return v === undefined || v === null || Array.isArray(v) ? '' : String(v);
}

/** Busca no servidor enquanto digita: a lista nunca vem inteira para a tela. */
function CampoDeBusca({ id, campo, valor, onEscolher, invalido, descritoPor }: { id: string; campo: Campo; valor: string; onEscolher: (v: string) => void; invalido: boolean; descritoPor?: string }) {
  const [termo, setTermo] = useState('');
  const [achados, setAchados] = useState<Opcao[]>([]);
  const [escolhido, setEscolhido] = useState<Opcao | null>(null);
  const [situacao, setSituacao] = useState<'parado' | 'buscando' | 'vazio' | 'falhou'>('parado');
  useEffect(() => {
    if (termo.trim().length < 2) { setAchados([]); setSituacao('parado'); return; }
    const parar = new AbortController();
    const t = setTimeout(async () => {
      setSituacao('buscando');
      try {
        const r = await fetch(`${campo.busca}${campo.busca?.includes('?') ? '&' : '?'}q=${encodeURIComponent(termo.trim())}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: parar.signal });
        if (!r.ok) throw new Error(String(r.status));
        const l = (await r.json()) as Opcao[];
        setAchados(l);
        setSituacao(l.length ? 'parado' : 'vazio');
      } catch {
        if (!parar.signal.aborted) setSituacao('falhou');
      }
    }, 250);
    return () => { clearTimeout(t); parar.abort(); };
  }, [termo, campo.busca]);
  if (escolhido && valor) {
    return (
      <Inline justify="between" align="center" gap={2} className="min-h-11 rounded-md border border-border px-3">
        <Text size="sm" weight="medium">{escolhido.rotulo}</Text>
        <Button type="button" variant="ghost" size="sm" onClick={() => { setEscolhido(null); onEscolher(''); }}>Trocar</Button>
      </Inline>
    );
  }
  return (
    <Stack gap={1}>
      <Input id={id} value={termo} onChange={(e) => setTermo(e.target.value)} placeholder="Digite 2 letras ou mais" autoComplete="off" aria-invalid={invalido} aria-describedby={descritoPor} />
      <div role="status" className="text-xs text-muted-foreground">
        {situacao === 'buscando' && 'Buscando…'}
        {situacao === 'vazio' && 'Nada encontrado com esse nome.'}
        {situacao === 'falhou' && 'A busca falhou. Digite de novo.'}
      </div>
      {achados.length > 0 && (
        <ul className="divide-y divide-border rounded-md border border-border" aria-label={`Resultados de ${campo.rotulo}`}>
          {achados.map((o) => (
            <li key={o.valor}><button type="button" className="min-h-11 w-full px-3 text-left text-sm hover:bg-muted" onClick={() => { setEscolhido(o); onEscolher(o.valor); }}>{o.rotulo}</button></li>
          ))}
        </ul>
      )}
    </Stack>
  );
}

export function Formulario({ acao, linha, onPronto, onCancelar }: { acao: Acao; linha?: LinhaComAcoes; onPronto?: () => void; onCancelar?: () => void }) {
  const base = useId();
  const campos = acao.campos ?? [];
  const [dados, setDados] = useState<Record<string, Dado>>(() => Object.fromEntries(campos.map((c) => [c.nome, inicial(c, linha)])));
  const [erros, setErros] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  // Uma chave por abertura do formulário: reenviar o mesmo pedido não repete o efeito no servidor.
  const [chave] = useState(() => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random()}`));
  const caixa = useRef<HTMLFormElement>(null);
  const mudar = (nome: string, v: Dado) => setDados((d) => ({ ...d, [nome]: v }));
  // Campo que parte do que já existe ("Nova versão"): busca ao abrir. Se falhar, diz, para ninguém escrever por cima sem saber.
  const [semBase, setSemBase] = useState(false);
  useEffect(() => {
    const vem = (acao.campos ?? []).filter((c) => c.carrega);
    if (vem.length === 0) return;
    const parar = new AbortController();
    vem.forEach(async (c) => {
      try {
        const r = await fetch(montarUrl(c.carrega ?? '', linha), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: parar.signal });
        if (!r.ok) throw new Error(String(r.status));
        const { valor } = (await r.json()) as { valor: string };
        setDados((d) => (d[c.nome] ? d : { ...d, [c.nome]: valor }));
      } catch {
        if (!parar.signal.aborted) setSemBase(true);
      }
    });
    return () => parar.abort();
  }, [acao, linha]);
  const nomes = new Set(campos.map((c) => c.nome));
  const gerais = Object.entries(erros).filter(([k]) => !nomes.has(k.split('.')[0] ?? k)).map(([, v]) => v);

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    if (enviando) return;
    setEnviando(true);
    setErros({});
    const temArquivo = Object.values(dados).some((v) => v instanceof File);
    const corpo = { ...dados, _chave: chave } as Record<string, string | number | boolean | string[] | File | null>;
    const metodo = acao.metodo === 'put' || acao.metodo === 'patch' || acao.metodo === 'delete' ? acao.metodo : 'post';
    router.visit(montarUrl(acao.url, linha), {
      method: temArquivo ? 'post' : metodo,
      data: temArquivo && metodo !== 'post' ? { ...corpo, _method: metodo } : corpo,
      forceFormData: temArquivo,
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => onPronto?.(),
      onError: (er) => { setErros(er as Record<string, string>); setTimeout(() => caixa.current?.querySelector<HTMLElement>('[aria-invalid="true"],[role="alert"]')?.focus(), 0); },
      onFinish: () => setEnviando(false),
    });
  };

  return (
    <Stack asChild gap={4}><form ref={caixa} onSubmit={enviar} noValidate>
      {acao.confirmar && <Text size="sm">{acao.confirmar}</Text>}
      {semBase && <div role="alert" className="rounded-md border border-border p-3 text-sm">O texto anterior não abriu. Feche e abra de novo, ou copie de "Ver o texto".</div>}
      {gerais.length > 0 && <div role="alert" tabIndex={-1} className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">{gerais.join(' ')}</div>}
      {campos.map((c) => {
        const id = `${base}-${c.nome}`;
        const erro = erros[c.nome] ?? Object.entries(erros).find(([k]) => k.startsWith(`${c.nome}.`))?.[1];
        const descrito = [c.ajuda ? `${id}-a` : null, erro ? `${id}-e` : null].filter(Boolean).join(' ') || undefined;
        const v = dados[c.nome] ?? null;
        const comum = { id, 'aria-invalid': Boolean(erro), 'aria-describedby': descrito, 'aria-required': c.obrigatorio };
        return (
          <Stack key={c.nome} gap={1}>
            {c.tipo !== 'sim_nao' && <Label htmlFor={id}>{c.rotulo}{c.obrigatorio && <span aria-hidden="true"> *</span>}</Label>}
            {(c.tipo === 'texto' || c.tipo === 'inteiro' || c.tipo === 'data' || c.tipo === 'hora' || c.tipo === 'data_hora') && (
              <Input {...comum} type={HTML[c.tipo]} value={String(v ?? '')} onChange={(e) => mudar(c.nome, e.target.value)} />
            )}
            {c.tipo === 'texto_longo' && <Textarea {...comum} rows={4} value={String(v ?? '')} onChange={(e) => mudar(c.nome, e.target.value)} />}
            {(c.tipo === 'moeda' || c.tipo === 'percentual') && <NumericInputPtBR {...comum} value={Number(v ?? 0)} onChange={(n: number) => mudar(c.nome, n === 0 && v === null ? null : n)} />}
            {(c.tipo === 'moeda' || c.tipo === 'percentual') && v === null && !c.obrigatorio && <p className="text-xs text-muted-foreground">Não informado</p>}
            {c.tipo === 'opcao' && (
              <Escolha {...comum} valor={String(v ?? '')} opcoes={c.opcoes ?? []} onEscolher={(x) => mudar(c.nome, x)} />
            )}
            {c.tipo === 'sim_nao' && (
              <Inline gap={2} align="center"><Switch id={id} checked={Boolean(v)} onCheckedChange={(x) => mudar(c.nome, x)} aria-describedby={descrito} /><Label htmlFor={id}>{c.rotulo}</Label></Inline>
            )}
            {c.tipo === 'varios' && (
              <Grid asChild gap={2} className="sm:grid-cols-2"><fieldset aria-describedby={descrito}><legend className="sr-only">{c.rotulo}</legend>
                {(c.opcoes ?? []).map((o) => {
                  const l = Array.isArray(v) ? v : [];
                  return <Inline key={o.valor} gap={2} align="center"><Checkbox id={`${id}-${o.valor}`} checked={l.includes(o.valor)} onCheckedChange={(x) => mudar(c.nome, x === true ? [...l, o.valor] : l.filter((y) => y !== o.valor))} /><Label htmlFor={`${id}-${o.valor}`}>{o.rotulo}</Label></Inline>;
                })}
              </fieldset></Grid>
            )}
            {c.tipo === 'busca' && <CampoDeBusca id={id} campo={c} valor={String(v ?? '')} onEscolher={(x) => mudar(c.nome, x)} invalido={Boolean(erro)} descritoPor={descrito} />}
            {c.tipo === 'arquivo' && <Input {...comum} type="file" accept={c.aceita} onChange={(e) => mudar(c.nome, e.target.files?.[0] ?? null)} />}
            {c.ajuda && <p id={`${id}-a`} className="text-xs text-muted-foreground">{c.ajuda}</p>}
            {erro && <p id={`${id}-e`} role="alert" className="text-sm text-destructive">{erro}</p>}
          </Stack>
        );
      })}
      <Inline gap={2} justify="end" wrap>
        {onCancelar && <Button type="button" variant="ghost" onClick={onCancelar}>Voltar</Button>}
        <Button type="submit" variant={acao.perigo ? 'destructive' : 'default'} disabled={enviando}>{enviando ? 'Enviando…' : acao.rotulo}</Button>
      </Inline>
    </form></Stack>
  );
}
