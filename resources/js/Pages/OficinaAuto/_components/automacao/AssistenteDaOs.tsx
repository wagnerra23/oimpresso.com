// Assistente da OS: a IA lê e sugere, a pessoa confere e aplica. Nada muda na OS sem um clique em cada sugestão.
import { Camera, Mic, Square } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
<<<<<<< HEAD
=======
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
import Secao from '../../ServiceOrders/_components/detalhe/Secao';
import type { DetalheOs } from '../../ServiceOrders/_components/detalhe/tipos';
import { pedir } from '../recursos/api';
import { reais, type RecursosDaOs } from '../recursos/tipos';
import TextoSugerido, { type Sugestao } from './TextoSugerido';
<<<<<<< HEAD
=======
import { avisoDoLimite } from './avisoDoLimite';
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
import { useDitado } from './useDitado';

interface ServicoSugerido { id: number; nome: string; total: number | null; motivo: string }
interface ItemDaVistoria { categoria: string; descricao: string; severity: 'ok' | 'atencao' | 'critico' }
type Resultado =
  | { tipo: 'servicos'; servicos: ServicoSugerido[]; faltando: string[] }
  | { tipo: 'causas'; causas: Array<{ causa: string; conferir: string }> }
  | { tipo: 'vistoria'; itens: ItemDaVistoria[] }
  | { tipo: 'foto'; item: ItemDaVistoria; servicos: ServicoSugerido[] }
  | { tipo: 'texto'; rotulo: string; s: Sugestao };

const SITUACAO = { ok: 'Bom', atencao: 'Atenção', critico: 'Crítico' } as const;
const PEDE_TEXTO = {
  vistoria: { rotulo: 'O que você viu no carro', botao: 'Separar em itens', exemplo: 'Pastilha dianteira no fim, disco riscado, pneus bons' },
  texto_cliente: { rotulo: 'Sua anotação', botao: 'Escrever para o cliente', exemplo: 'Em branco, usa a queixa e a vistoria desta OS' },
  resposta: { rotulo: 'O que o cliente perguntou', botao: 'Sugerir resposta', exemplo: 'Meu carro fica pronto hoje?' },
} as const;
type Modo = keyof typeof PEDE_TEXTO;

export default function AssistenteDaOs({ os, d, onMudou }: { os: DetalheOs; d: RecursosDaOs; onMudou: () => void }) {
  const [modo, setModo] = useState<Modo | null>(null);
  const [mais, setMais] = useState(false);
  const [texto, setTexto] = useState('');
  const [ocupado, setOcupado] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [r, setR] = useState<Resultado | null>(null);
  const [usados, setUsados] = useState<string[]>([]);
<<<<<<< HEAD
=======
  const ia = useLimiteDaIa();
  const parada = avisoDoLimite(ia);
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
  const foto = useRef<HTMLInputElement>(null);
  const ditado = useDitado((t) => setTexto((antes) => (antes.trim() ? `${antes.trim()} ${t}` : t)), setErro);
  const base = `ordens-servico/${os.id}/assistente`;
  const orca = d.recursos.includes('orcamento');

  const rodar = async (nome: string, chamar: () => Promise<Resultado>) => {
    if (ocupado) return;
    setOcupado(nome); setErro(null); setR(null); setUsados([]);
    try { setR(await chamar()); } catch (e) { setErro(e instanceof Error ? e.message : 'A IA não respondeu.'); } finally { setOcupado(null); }
  };
  const abrir = (m: Modo) => { setModo(modo === m ? null : m); setTexto(''); setErro(null); setR(null); };
  const comTexto = () => {
    if (modo === null) return;
    if (modo === 'vistoria') void rodar(modo, async () => ({ tipo: 'vistoria', itens: (await pedir<{ itens: ItemDaVistoria[] }>(`${base}/vistoria`, 'POST', { texto })).itens }));
    else void rodar(modo, async () => ({ tipo: 'texto', rotulo: PEDE_TEXTO[modo].botao, s: await pedir<Sugestao>(`${base}/escrever`, 'POST', { tarefa: modo, texto: texto.trim() || null }) }));
  };
  const aplicar = async (chave: string, url: string, corpo: unknown, feito: string) => {
    setOcupado(chave);
    try { await pedir(url, 'POST', corpo); setUsados((u) => [...u, chave]); toast.success(feito); onMudou(); } catch (e) { toast.error(e instanceof Error ? e.message : 'Não foi possível aplicar.'); } finally { setOcupado(null); }
  };
  const lerFoto = (f: File | undefined) => {
    if (!f) return;
    const corpo = new FormData();
    corpo.append('foto', f);
    setModo(null);
    void rodar('foto', async () => {
      const x = await pedir<{ descricao: string; severity: ItemDaVistoria['severity']; servicos: ServicoSugerido[] }>(`${base}/foto`, 'POST', corpo);
      return { tipo: 'foto', item: { categoria: 'outro', descricao: x.descricao, severity: x.severity }, servicos: x.servicos };
    });
  };

  const aplicavel = (chave: string, rotulo: string, onClick: () => void) => (usados.includes(chave)
    ? <span className="shrink-0 text-sm text-success-fg">Feito</span>
    : <Button type="button" size="sm" variant="outline" disabled={ocupado !== null} onClick={onClick}>{rotulo}</Button>);
  const servicos = (lista: ServicoSugerido[]) => lista.map((s) => (
    <Inline asChild key={s.id} justify="between" gap={3} className="py-2">
      <li>
        <span className="min-w-0"><span className="block text-foreground">{s.nome}{d.ve_valores && s.total !== null ? <span className="tabular-nums text-muted-foreground"> · {reais(s.total)}</span> : null}</span><span className="block text-xs text-muted-foreground">{s.motivo}</span></span>
        {aplicavel(`s${s.id}`, 'Lançar', () => void aplicar(`s${s.id}`, `ordens-servico/${os.id}/servico`, { servico_id: s.id }, 'Serviço lançado.'))}
      </li>
    </Inline>
  ));
  const itens = (lista: ItemDaVistoria[]) => lista.map((i, n) => (
    <Inline asChild key={`${n}${i.descricao}`} justify="between" gap={3} className="py-2">
      <li>
        <span className="min-w-0"><span className="block text-foreground">{i.descricao}</span><span className={i.severity === 'ok' ? 'block text-xs text-muted-foreground' : 'block text-xs font-medium text-warning-fg'}>{SITUACAO[i.severity]}</span></span>
        {aplicavel(`v${n}`, 'Pôr na vistoria', () => void aplicar(`v${n}`, `ordens-servico/${os.id}/dvi`, i, 'Item na vistoria.'))}
      </li>
    </Inline>
  ));

<<<<<<< HEAD
=======
  if (parada !== null && r === null) {
    return <Secao titulo="Assistente"><p className="text-sm text-muted-foreground">{parada}</p></Secao>;
  }

>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
  return (
    <Secao titulo="Assistente">
      <Inline wrap gap={2}>
        {orca ? <Button type="button" size="sm" variant="outline" disabled={ocupado !== null} onClick={() => { setModo(null); void rodar('servicos', async () => ({ tipo: 'servicos', ...(await pedir<{ servicos: ServicoSugerido[]; faltando: string[] }>(`${base}/servicos`, 'POST')) })); }}>Sugerir serviços</Button> : null}
        <Button type="button" size="sm" variant={modo === 'texto_cliente' ? 'secondary' : 'outline'} aria-expanded={modo === 'texto_cliente'} onClick={() => abrir('texto_cliente')}>Explicar ao cliente</Button>
        <Button type="button" size="sm" variant="outline" disabled={ocupado !== null} onClick={() => foto.current?.click()}><Camera className="size-4" aria-hidden />Ler foto</Button>
        <Button type="button" size="sm" variant="outline" disabled={ocupado !== null} onClick={() => { setModo(null); void rodar('resumo', async () => ({ tipo: 'texto', rotulo: 'Resumo do carro', s: await pedir<Sugestao>(`${base}/escrever`, 'POST', { tarefa: 'resumo' }) })); }}>Resumo do carro</Button>
        <Button type="button" size="sm" variant="ghost" aria-expanded={mais} onClick={() => setMais(!mais)}>{mais ? 'Menos' : 'Mais'}</Button>
        <input ref={foto} type="file" accept="image/jpeg,image/png,image/webp" capture="environment" className="sr-only" tabIndex={-1} aria-label="Foto da peça" onChange={(e) => { lerFoto(e.target.files?.[0]); e.target.value = ''; }} />
      </Inline>
      {mais ? (
        <Inline wrap gap={2} className="mt-2">
          <Button type="button" size="sm" variant="outline" disabled={ocupado !== null} onClick={() => { setModo(null); void rodar('causas', async () => ({ tipo: 'causas', causas: (await pedir<{ causas: Array<{ causa: string; conferir: string }> }>(`${base}/causas`, 'POST')).causas })); }}>Causas possíveis</Button>
          <Button type="button" size="sm" variant={modo === 'vistoria' ? 'secondary' : 'outline'} aria-expanded={modo === 'vistoria'} onClick={() => abrir('vistoria')}>Falar a vistoria</Button>
          <Button type="button" size="sm" variant={modo === 'resposta' ? 'secondary' : 'outline'} aria-expanded={modo === 'resposta'} onClick={() => abrir('resposta')}>Responder o cliente</Button>
        </Inline>
      ) : null}

      {modo !== null ? (
        <Stack gap={2} className="mt-4">
          <Label htmlFor="assistente-texto">{PEDE_TEXTO[modo].rotulo}</Label>
          <Textarea id="assistente-texto" rows={3} maxLength={4000} value={texto} placeholder={PEDE_TEXTO[modo].exemplo} onChange={(e) => setTexto(e.target.value)} />
          <Inline gap={2} wrap>
            {ditado.podeGravar ? (
              <Button type="button" size="sm" variant="outline" disabled={ditado.estado === 'lendo'} aria-pressed={ditado.estado === 'gravando'} onClick={ditado.alternar}>
                {ditado.estado === 'gravando' ? <Square className="size-4" aria-hidden /> : <Mic className="size-4" aria-hidden />}
                {ditado.estado === 'gravando' ? 'Parar' : ditado.estado === 'lendo' ? 'Escrevendo' : 'Ditar'}
              </Button>
            ) : null}
            <Button type="button" size="sm" disabled={ocupado !== null || ditado.estado !== 'parado' || (modo !== 'texto_cliente' && texto.trim() === '')} onClick={comTexto}>{PEDE_TEXTO[modo].botao}</Button>
          </Inline>
        </Stack>
      ) : null}

      <div aria-live="polite" className="mt-4 empty:hidden">
        {ocupado !== null && r === null ? <p className="text-sm text-muted-foreground">Lendo a OS</p> : null}
        {erro ? <p role="alert" className="text-sm text-destructive-fg">{erro}</p> : null}
        {r?.tipo === 'texto' ? <TextoSugerido s={r.s} rotulo={r.rotulo} /> : null}
        {r?.tipo === 'servicos' ? (r.servicos.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum serviço pronto da casa combina com esta OS.</p> : <ul className="divide-y divide-border/60">{servicos(r.servicos)}</ul>) : null}
        {r?.tipo === 'servicos' && r.faltando.length > 0 ? <p className="mt-2 text-sm text-muted-foreground">Não está nos serviços prontos: {r.faltando.join(', ')}.</p> : null}
        {r?.tipo === 'vistoria' ? <ul className="divide-y divide-border/60">{itens(r.itens)}</ul> : null}
        {r?.tipo === 'foto' ? <ul className="divide-y divide-border/60">{itens([r.item])}{orca ? servicos(r.servicos) : null}</ul> : null}
        {r?.tipo === 'causas' ? (
          <ol className="divide-y divide-border/60">{r.causas.map((c) => <li key={c.causa} className="py-2"><span className="block text-foreground">{c.causa}</span><span className="block text-xs text-muted-foreground">Conferir: {c.conferir}</span></li>)}</ol>
        ) : null}
        {r !== null && r.tipo !== 'texto' ? <p className="mt-2 text-xs text-muted-foreground">Sugestão de IA. Quem confere e decide é você.</p> : null}
      </div>
    </Secao>
  );
}
