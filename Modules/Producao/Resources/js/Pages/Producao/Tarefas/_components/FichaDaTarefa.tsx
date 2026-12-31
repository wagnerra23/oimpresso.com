// A tarefa aberta, ao lado da lista (UC-PCTAR-04). "Parada" pede o motivo e o guarda como comentário: não existe campo de motivo.
import { useRef, useState } from 'react';
import { X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { EscolherPessoa, Prazo } from './Campos';
import { depoisDaOs, dm, nomes, PRIORIDADES, SITUACOES, type Ficha, type Pessoa, type Prioridade, type Situacao, type Tarefa } from './tipos';

export interface AcoesDaFicha {
  situar: (t: Tarefa, para: Situacao, motivo?: string) => Promise<boolean>;
  comentar: (t: Tarefa, texto: string, chave: string) => Promise<boolean>;
  prazo: (t: Tarefa, dia: string) => void;
  prioridade: (t: Tarefa, p: Prioridade) => void;
  pessoas: (t: Tarefa, entram: number[], saem: number[]) => void;
  assumir: (t: Tarefa) => void;
}
interface Props { t: Tarefa; ficha: Ficha | null; hoje: string; eu: number; pessoas: Pessoa[]; ocupada: boolean; acoes: AcoesDaFicha; aoFechar: () => void }

const Campo = ({ nome, children }: { nome: string; children: React.ReactNode }) => (
  <div className="grid grid-cols-[88px_minmax(0,1fr)] items-start gap-4 text-sm"><dt className="flex min-h-8 items-center text-muted-foreground">{nome}</dt><dd className="flex min-h-8 min-w-0 flex-col items-start justify-center gap-1">{children}</dd></div>);

export default function FichaDaTarefa({ t, ficha, hoje, eu, pessoas, ocupada, acoes, aoFechar }: Props) {
  const [parar, setParar] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [texto, setTexto] = useState('');
  const chave = useRef(novaChaveDeEnvio());
  const tarde = depoisDaOs(t);
  const situar = (s: Situacao) => {
    if (s === 'on_hold' && t.situacao !== 'on_hold') return setParar(true);
    setParar(false);
    if (s !== t.situacao) void acoes.situar(t, s);
  };
  const confirmarParada = async () => { if (await acoes.situar(t, 'on_hold', motivo.trim())) { setParar(false); setMotivo(''); } };
  const comentar = async () => { if (await acoes.comentar(t, texto.trim(), chave.current)) { setTexto(''); chave.current = novaChaveDeEnvio(); } };
  const os = t.os;
  return (
    <Sheet open onOpenChange={(v) => { if (!v) aoFechar(); }}>
      <SheetContent className="w-full gap-0 overflow-y-auto sm:max-w-xl" data-contract="producao-tarefa-aberta">
        <SheetHeader className="pr-14"><SheetTitle className="break-words">{t.titulo}</SheetTitle>
          <SheetDescription>{[t.ref, os ? os.numero : t.os_oculta ? 'em uma OS que você não pode abrir' : 'sem OS'].filter(Boolean).join(' · ')}</SheetDescription></SheetHeader>
        <Stack gap={5} className="p-4 pt-0" aria-busy={ocupada}>
          {t.pode.andar
            ? <Segmented aria-label="Situação" value={parar ? 'on_hold' : t.situacao} disabled={ocupada} onValueChange={(v) => situar(v as Situacao)} options={SITUACOES} className="w-full flex-wrap [&_button]:min-h-11 [&_button]:flex-auto sm:[&_button]:min-h-9" />
            : <Inline gap={3} wrap><span className="text-sm">{SITUACOES.find((s) => s.value === t.situacao)?.label}</span>
              {t.pode.assumir && <Button className="min-h-11 md:min-h-9" disabled={ocupada} onClick={() => acoes.assumir(t)}>Eu faço</Button>}</Inline>}
          {parar && <Stack gap={2}>
            <Label htmlFor="pt-motivo">Por que parou?</Label>
            <Textarea id="pt-motivo" autoFocus rows={2} maxLength={1900} value={motivo} placeholder="Ex.: o cliente só libera a entrada na sexta" onChange={(e) => setMotivo(e.target.value)} />
            <Inline gap={2} justify="end" wrap><Button variant="outline" className="min-h-11 md:min-h-9" onClick={() => { setParar(false); setMotivo(''); }}>Cancelar</Button>
              <Button className="min-h-11 md:min-h-9" disabled={ocupada || !motivo.trim()} onClick={() => void confirmarParada()}>Marcar como parada</Button></Inline>
          </Stack>}
          <dl className="flex flex-col gap-3">
            <Campo nome="Prazo"><Prazo aEsquerda t={t} hoje={hoje} aoMudar={(d) => acoes.prazo(t, d)} />
              {tarde && <span className="text-xs text-destructive-fg">Vence depois do prazo da OS, {dm(tarde)}</span>}</Campo>
            <Campo nome="Quem faz">
              <Inline gap={2} wrap>{t.pessoas.map((p) => <span key={p.id} className="inline-flex min-h-8 items-center gap-1 rounded-full border border-border pl-3 pr-1 text-sm">{p.id === eu ? 'Você' : p.nome}
                {t.pode.pessoas ? <button type="button" disabled={ocupada} aria-label={`Tirar ${p.nome}`} onClick={() => acoes.pessoas(t, [], [p.id])} className="inline-flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring md:size-7"><X size={14} aria-hidden /></button> : <span className="w-2" />}</span>)}
                {nomes(t, eu).length === 0 && <span className="text-muted-foreground">Ninguém ainda</span>}</Inline>
              {t.pode.pessoas && <EscolherPessoa nome="Pôr mais alguém" valor={null} vazio={t.pessoas.length ? 'Pôr mais alguém' : 'Escolher quem faz'} pessoas={pessoas.filter((p) => !t.pessoas.some((x) => x.id === p.id))} ocupada={ocupada}
                aoEscolher={(id) => { if (id !== null) acoes.pessoas(t, [id], []); }} />}
            </Campo>
            <Campo nome="Prioridade">{t.pode.editar
              ? <Select value={t.prioridade ?? ''} disabled={ocupada} onValueChange={(v) => { if (v) acoes.prioridade(t, v as Prioridade); }}>
                <SelectTrigger className="min-h-11 w-full md:min-h-9" aria-label="Prioridade"><SelectValue placeholder="Sem prioridade" /></SelectTrigger>
                <SelectContent>{PRIORIDADES.map((p) => <SelectItem key={p.value} value={p.value}>{p.label}</SelectItem>)}</SelectContent></Select>
              : PRIORIDADES.find((p) => p.value === t.prioridade)?.label ?? 'Sem prioridade'}</Campo>
            {os && <Campo nome="OS"><a href={os.href} className="inline-flex min-h-11 max-w-full items-center break-words text-primary hover:underline md:min-h-8"><span className="min-w-0"><span className="mono whitespace-nowrap">{os.numero}</span>{os.cliente && ` · ${os.cliente}`}</span></a>
              <span className="text-xs text-muted-foreground">{os.prazo ? `Prazo da OS ${dm(os.prazo)}` : 'OS sem prazo'}</span></Campo>}
            {ficha?.descricao && <Campo nome="Descrição"><p className="max-w-full whitespace-pre-line break-words">{ficha.descricao}</p></Campo>}
          </dl>
          <section aria-label="Comentários"><Stack gap={3}>
            <h3 className="text-sm font-semibold">Comentários</h3>
            {ficha === null ? <Skeleton className="h-16 w-full" /> : ficha.notas.length === 0 ? <p className="pcv-help">Nenhum comentário.</p>
              : <ul className="flex flex-col gap-3">{ficha.notas.map((n) => <li key={n.id} className="text-sm"><span className="text-xs text-muted-foreground"><b className="font-medium">{n.quem ?? 'Pessoa removida'}</b>{n.quando ? ` · ${dm(n.quando)} ${n.quando.slice(11, 16)}` : ''}</span>
                <p className="whitespace-pre-line break-words">{n.texto}</p></li>)}</ul>}
            {t.pode.andar && <>
              <Textarea aria-label="Escrever um comentário" rows={2} maxLength={2000} value={texto} placeholder="Escreva para quem está na tarefa" onChange={(e) => { setTexto(e.target.value); chave.current = novaChaveDeEnvio(); }} />
              <Inline gap={2} justify="end"><Button variant="outline" className="min-h-11 md:min-h-9" disabled={ocupada || !texto.trim()} onClick={() => void comentar()}>Comentar</Button></Inline></>}
          </Stack></section>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
