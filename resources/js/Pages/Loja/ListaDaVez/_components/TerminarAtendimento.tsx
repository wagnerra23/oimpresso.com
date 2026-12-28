// Gaveta de fim de atendimento: com qual venda, ou por que não vendeu. A peça que faltou é opcional.
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import type { NaFila, VendaDeHoje } from '../Index';

export interface Terminado { vendeu: boolean; transaction_id: number | null; motivo: string | null; observacao: string | null; product_id: number | null; tamanho: string | null }
interface Peca { id: number; nome: string; tamanhos: string[] }
interface Props { quem: NaFila | null; vendas: VendaDeHoje[]; motivos: Record<string, string>; erro: string; ocupado: boolean; fechar: () => void; terminar: (c: Terminado) => void }

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const DEPOIS = 'depois';
const NAO = 'nao:';

export default function TerminarAtendimento({ quem, vendas, motivos, erro, ocupado, fechar, terminar }: Props) {
  const [escolha, setEscolha] = useState(''); // id da venda, 'depois' ou 'nao:<motivo>'
  const [observacao, setObservacao] = useState('');
  const [termo, setTermo] = useState('');
  const [achadas, setAchadas] = useState<Peca[]>([]);
  const [peca, setPeca] = useState<Peca | null>(null);
  const [tamanho, setTamanho] = useState('');
  useEffect(() => { setEscolha(''); setObservacao(''); setTermo(''); setAchadas([]); setPeca(null); setTamanho(''); }, [quem?.user_id]);

  const motivo = escolha.startsWith(NAO) ? escolha.slice(NAO.length) : null;
  const faltou = motivo === 'tamanho' || motivo === 'cor';
  useEffect(() => {
    if (!faltou || peca || termo.trim().length < 2) { setAchadas([]); return; }
    const parar = new AbortController();
    const t = setTimeout(() => {
      fetch(`/loja/lista-da-vez/pecas?term=${encodeURIComponent(termo.trim())}`, { signal: parar.signal, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? (r.json() as Promise<Peca[]>) : [])).then(setAchadas).catch(() => undefined);
    }, 250);
    return () => { clearTimeout(t); parar.abort(); };
  }, [termo, faltou, peca]);

  // As vendas dela primeiro: quase sempre é a última que ela fez.
  // Venda lançada antes de ela começar a atender é de outra cliente (UC-VLOJ-722).
  const ordenadas = vendas.filter((v) => !quem || !v.lancada || v.lancada >= quem.desde).sort((a, b) => Number(b.vendedora === quem?.user_id) - Number(a.vendedora === quem?.user_id));
  const opcao = (valor: string, texto: string) => (
    <Inline key={valor} gap={2}><RadioGroupItem id={`fim-${valor}`} value={valor} /><Label htmlFor={`fim-${valor}`}>{texto}</Label></Inline>
  );

  return (
    <Sheet open={quem !== null} onOpenChange={(a) => { if (!a) fechar(); }}>
      <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>Terminar o atendimento{quem ? ` de ${quem.nome}` : ''}</SheetTitle>
          <SheetDescription>Marque a venda, ou o motivo de não ter vendido.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} align="stretch" className="px-4">
          <RadioGroup aria-label="Como terminou" value={escolha} onValueChange={setEscolha}>
            <p className="text-sm font-medium">Vendeu</p>
            {ordenadas.map((v) => opcao(String(v.id), `${v.numero && v.numero !== '0' ? `Venda ${v.numero}` : 'Venda sem número'}, ${v.hora}, ${brl(v.total)}`))}
            {quem && ordenadas.length === 0 && <p className="text-xs text-muted-foreground">Nenhuma venda desta loja desde {quem.desde.slice(11, 16)}.</p>}
            {opcao(DEPOIS, 'Vendeu, e a venda não está nesta lista')}
            <p className="mt-2 text-sm font-medium">Não vendeu</p>
            {Object.entries(motivos).map(([k, nome]) => opcao(NAO + k, nome))}
          </RadioGroup>
          {faltou && (
            <Stack gap={2} align="stretch">
              <Label htmlFor="fim-peca">Qual peça faltou (opcional)</Label>
              {peca ? (
                <Inline gap={2} justify="between"><span className="text-sm">{peca.nome}</span><Button size="sm" variant="ghost" onClick={() => { setPeca(null); setTamanho(''); }}>Trocar</Button></Inline>
              ) : (
                <>
                  <Input id="fim-peca" autoComplete="off" placeholder="Nome ou código" value={termo} onChange={(e) => setTermo(e.target.value)} />
                  {achadas.map((a) => <Button key={a.id} variant="outline" className="justify-start" onClick={() => setPeca(a)}>{a.nome}</Button>)}
                </>
              )}
              <Label htmlFor="fim-tamanho">{motivo === 'cor' ? 'Que cor ela queria (opcional)' : 'Que tamanho ela queria (opcional)'}</Label>
              <Input id="fim-tamanho" maxLength={40} list="fim-tamanhos" value={tamanho} onChange={(e) => setTamanho(e.target.value)} />
              <datalist id="fim-tamanhos">{(peca?.tamanhos ?? []).map((t) => <option key={t} value={t} />)}</datalist>
            </Stack>
          )}
          {motivo && (
            <Stack gap={1} align="stretch">
              <Label htmlFor="fim-obs">Observação (opcional)</Label>
              <Input id="fim-obs" maxLength={160} value={observacao} onChange={(e) => setObservacao(e.target.value)} />
            </Stack>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter>
          <Button disabled={!escolha || ocupado} onClick={() => terminar({
            vendeu: motivo === null, transaction_id: motivo === null && escolha !== DEPOIS ? Number(escolha) : null, motivo, observacao: observacao.trim() || null,
            product_id: faltou ? peca?.id ?? null : null, tamanho: faltou ? tamanho.trim() || null : null,
          })}>Terminar</Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
