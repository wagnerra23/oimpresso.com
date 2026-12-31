// O canal Chamados da Jana (ADR 0509, UC-VOZ-36 e UC-VOZ-39): o que espera a decisão do dono da plataforma.
// Duas esperas: começar um chamado que outra pessoa aceitou, e dar por pronto o que foi resolvido.
// Aprovar não publica nada. Com PR, quem relatou só recebe a resposta quando a correção entra no ar (UC-VOZ-42).
// Âncora de design: prototipo-ui/cowork/Wagner/jana-unica-page.jsx (canal `cham`).

import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import { falar } from '@/Lib/chamados';
import NovidadeDaSemana, { type Rascunho } from './NovidadeDaSemana';

interface Decisao {
  id: number;
  etapa: 'comecar' | 'entrega';
  titulo: string;
  modulo: string | null;
  empresa: string | null;
  autor: string | null;
  relato: string;
  quem_fez: string | null;
  entrega: Partial<Record<'causa' | 'mudanca' | 'testes' | 'risco' | 'link' | 'novidade', string>>;
  /** Tem PR: o chamado só conclui, e a pessoa só é avisada, com a correção no ar. */
  espera_publicar?: boolean;
  /** O texto que quem relatou recebe. */
  resposta: string;
}

const ENTREGA = [['causa', 'O que era'], ['mudanca', 'O que muda'], ['testes', 'Testes'], ['risco', 'Risco'], ['novidade', 'Nas Novidades, para todos os clientes']] as const;
const MOTIVOS = ['Não precisa mais', 'Não é assim que deve funcionar', 'Agora não'];

function Cartao({ d, decidir }: { d: Decisao; decidir: (acao: string, texto: string) => Promise<string | null> }) {
  const [escrevendo, setEscrevendo] = useState<'ajuste' | 'recusar' | null>(null);
  const [texto, setTexto] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [indo, setIndo] = useState(false);
  const campo = `decisao-${d.id}`;
  const quem = d.quem_fez === 'claude' ? 'O Claude' : (d.quem_fez ?? 'A equipe');

  const mandar = async (acao: string, t: string) => {
    if (acao !== 'aprovar' && !t.trim()) { setErro(acao === 'ajuste' ? 'Escreva o que falta ajustar.' : 'Diga por que não.'); return; }
    setIndo(true);
    const problema = await decidir(acao, t.trim());
    setIndo(false);
    setErro(problema);
  };

  return (
    <article aria-label={`Chamado ${d.id}`} className="space-y-3 rounded-lg border bg-card p-4">
      <Inline gap={2} wrap>
        <Badge variant="warning" dot>{d.etapa === 'comecar' ? 'Pede para começar' : 'Pronto, espera você'}</Badge>
        <span className="text-xs text-muted-foreground">{[`Chamado ${d.id}`, d.modulo, d.empresa].filter(Boolean).join(' · ')}</span>
      </Inline>
      <h3 className="break-words text-sm font-semibold">{d.titulo}</h3>
      <p className="whitespace-pre-line break-words text-sm text-muted-foreground">{d.autor ? `${d.autor}: ` : ''}“{d.relato}”</p>

      {d.etapa === 'entrega' && (
        <dl className="space-y-2 text-sm">
          {ENTREGA.map(([k, rotulo]) => d.entrega[k] && (
            <div key={k}>
              <dt className="text-xs text-muted-foreground">{rotulo}</dt>
              <dd className="whitespace-pre-line break-words">{d.entrega[k]}</dd>
            </div>
          ))}
          {d.entrega.link?.startsWith('https://') && (
            <div><a className="underline underline-offset-4" href={d.entrega.link} target="_blank" rel="noreferrer">Ver a mudança no GitHub</a></div>
          )}
          {Object.keys(d.entrega).length === 0 && <p>{quem} marcou como pronto, sem dizer o que mudou. Peça ajuste se quiser saber mais.</p>}
          <div>
            <dt className="text-xs text-muted-foreground">{d.espera_publicar ? 'Quem relatou recebe, quando entrar no ar' : 'Quem relatou recebe'}</dt>
            <dd className="whitespace-pre-line break-words">{d.resposta}</dd>
          </div>
        </dl>
      )}

      {escrevendo ? (
        <form className="space-y-2" noValidate onSubmit={(e: FormEvent) => { e.preventDefault(); void mandar(escrevendo, texto); }}>
          <Label htmlFor={campo}>{escrevendo === 'ajuste' ? 'O que falta ajustar?' : 'Por que não?'}</Label>
          {escrevendo === 'recusar' && (
            <Inline gap={2} wrap>
              {MOTIVOS.map((m) => <Button key={m} type="button" size="sm" variant="outline" aria-pressed={texto === m} onClick={() => { setTexto(m); setErro(null); }}>{m}</Button>)}
            </Inline>
          )}
          <Textarea id={campo} rows={2} maxLength={500} value={texto} aria-invalid={erro ? true : undefined} onChange={(e) => { setTexto(e.target.value); setErro(null); }} />
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <Inline gap={2}>
            <Button type="submit" size="sm" disabled={indo}>{escrevendo === 'ajuste' ? 'Pedir ajuste' : 'Não fazer'}</Button>
            <Button type="button" size="sm" variant="ghost" onClick={() => { setEscrevendo(null); setTexto(''); setErro(null); }}>Cancelar</Button>
          </Inline>
        </form>
      ) : (
        <>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <Inline gap={2} wrap>
            <Button size="sm" disabled={indo} onClick={() => void mandar('aprovar', d.etapa === 'entrega' ? d.resposta : '')}>{d.etapa === 'comecar' ? 'Pode começar' : 'Aprovar'}</Button>
            {d.etapa === 'entrega' && <Button size="sm" variant="outline" disabled={indo} onClick={() => setEscrevendo('ajuste')}>Pedir ajuste</Button>}
            <Button size="sm" variant="outline" disabled={indo} onClick={() => setEscrevendo('recusar')}>Não</Button>
            <Button asChild size="sm" variant="ghost"><Link href={`/voz-do-cliente?situacao=triaged&chamado=${d.id}`}>Abrir o chamado</Link></Button>
          </Inline>
        </>
      )}
    </article>
  );
}

export default function ChamadosNaConversa({ onQuantas, escolhido = null }: { onQuantas: (n: number) => void; /** O chamado tocado na lista de assuntos: vem primeiro. */ escolhido?: number | null }) {
  const [lista, setLista] = useState<Decisao[] | null>(null);
  const [novidade, setNovidade] = useState<Rascunho | null>(null);
  const [feitas, setFeitas] = useState<string[]>([]);
  const [erro, setErro] = useState(false);

  const ler = useCallback(async () => {
    const r = await falar<{ decisoes: Decisao[]; novidade?: Rascunho | null }>('/voz-do-cliente/decisoes');
    setErro(!r.dados);
    if (r.dados) { setLista(r.dados.decisoes); setNovidade(r.dados.novidade ?? null); }
  }, []);
  useEffect(() => { void ler(); }, [ler]);
  useEffect(() => { if (lista) onQuantas(lista.length + (novidade ? 1 : 0)); }, [lista, novidade, onQuantas]);

  const decidir = (d: Decisao) => async (acao: string, texto: string) => {
    const r = await falar(`/voz-do-cliente/${d.id}/decidir`, { acao, texto });
    if (!r.ok) return r.msg;
    setFeitas((x) => [...x, r.msg]);
    setLista((l) => (l ?? []).filter((x) => x.id !== d.id));
    return null;
  };

  return (
    <Stack gap={3} className="px-4 pb-4" data-contract="jana-canal-chamados">
      {feitas.map((m, i) => <p key={i} role="status" className="text-sm">{m}</p>)}
      {erro ? (
        <Inline gap={2}>
          <p role="alert" className="text-sm text-destructive">Não foi possível ler os chamados que esperam você.</p>
          <Button size="sm" variant="outline" onClick={() => void ler()}>Tentar de novo</Button>
        </Inline>
      ) : lista === null ? (
        <Skeleton className="h-24 w-full" />
      ) : lista.length === 0 ? !novidade && (
        <p className="text-sm text-muted-foreground">Nenhum chamado espera a sua decisão.</p>
      ) : (
        [...lista].sort((a, b) => Number(b.id === escolhido) - Number(a.id === escolhido)).map((d) => <Cartao key={`${d.id}-${d.etapa}`} d={d} decidir={decidir(d)} />)
      )}
      {!erro && novidade && <NovidadeDaSemana key={novidade.id} n={novidade} feito={(m) => { setFeitas((x) => [...x, m]); setNovidade(null); }} />}
    </Stack>
  );
}
