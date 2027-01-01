// Prazo e responsável que gravam sozinhos, na linha e na tarefa aberta (US-PCP-037).
import { useEffect, useRef, useState } from 'react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { cn } from '@/Lib/utils';
import { dm, type Pessoa, type Tarefa } from './tipos';

const ESPERA = 700;

/** Quem digita a data passa por dias que não escolheu (1, depois 15): só grava quando a pessoa para, ou sai do campo. */
export function Prazo({ t, hoje, aEsquerda, aoMudar }: { t: Tarefa; hoje: string; aEsquerda?: boolean; aoMudar: (dia: string) => void }) {
  const [dia, setDia] = useState(t.prazo ?? '');
  const relogio = useRef<number | undefined>(undefined);
  const pendente = useRef<string | null>(null);
  const mudar = useRef(aoMudar);
  mudar.current = aoMudar;
  useEffect(() => { if (pendente.current === null) setDia(t.prazo ?? ''); }, [t.prazo]);
  const gravar = () => {
    window.clearTimeout(relogio.current);
    const d = pendente.current;
    pendente.current = null;
    if (d !== null && d !== t.prazo) mudar.current(d);
  };
  const gravarAgora = useRef(gravar);
  gravarAgora.current = gravar;
  useEffect(() => () => gravarAgora.current(), []); // fechar a tarefa logo depois de escolher não perde a escolha
  const texto = !dia ? 'Sem prazo' : dia === hoje ? 'hoje' : dm(dia);
  const tarde = !!dia && dia < hoje && t.situacao !== 'completed';
  if (!t.pode.editar) return <span className={cn('inline-flex min-h-8 items-center text-sm', tarde && 'text-destructive-fg')}>{texto}</span>;
  return (
    <label className={cn('relative inline-flex min-h-11 min-w-11 items-center rounded-md text-sm hover:bg-muted focus-within:outline-2 focus-within:outline-ring md:min-h-8', aEsquerda ? 'justify-start' : 'justify-end px-1', tarde && 'text-destructive-fg')}>
      <span aria-hidden="true" className="border-b border-dotted border-current">{texto}</span>
      <input type="date" value={dia} aria-label={`Prazo de ${t.titulo}`} className="absolute inset-0 h-full w-full cursor-pointer opacity-0"
        onClick={(e) => { try { e.currentTarget.showPicker(); } catch { /* o navegador abre o campo sozinho */ } }}
        onChange={(e) => {
          const v = e.target.value;
          setDia(v);
          window.clearTimeout(relogio.current);
          // Ano pela metade ("0202") e campo limpo não são escolha.
          pendente.current = v >= '2000-01-01' ? v : null;
          if (pendente.current) relogio.current = window.setTimeout(() => gravarAgora.current(), ESPERA);
        }}
        onBlur={() => { if (pendente.current === null) setDia(t.prazo ?? ''); gravar(); }} />
    </label>
  );
}

const NINGUEM = 'ninguem';
interface EscolherProps { nome: string; valor: Pessoa | null; pessoas: Pessoa[]; vazio: string; comNinguem?: boolean; ocupada: boolean; aoEscolher: (id: number | null) => void }

/** As opções só existem com a lista aberta: são até 300 linhas na tela, cada uma com a empresa inteira para escolher. */
export function EscolherPessoa({ nome, valor, pessoas, vazio, comNinguem, ocupada, aoEscolher }: EscolherProps) {
  const [aberto, setAberto] = useState(false);
  const opcoes = valor && !pessoas.some((p) => p.id === valor.id) ? [valor, ...pessoas] : pessoas;
  return (
    <Select open={aberto} onOpenChange={setAberto} disabled={ocupada} value={valor ? String(valor.id) : comNinguem ? NINGUEM : ''}
      onValueChange={(v) => { if (v) aoEscolher(v === NINGUEM ? null : Number(v)); }}>
      <SelectTrigger className="min-h-11 w-full md:min-h-9" aria-label={nome}><SelectValue placeholder={vazio}>{valor?.nome ?? vazio}</SelectValue></SelectTrigger>
      <SelectContent>{aberto && <>{comNinguem && <SelectItem value={NINGUEM}>{vazio}</SelectItem>}{opcoes.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.nome}</SelectItem>)}</>}</SelectContent>
    </Select>
  );
}
