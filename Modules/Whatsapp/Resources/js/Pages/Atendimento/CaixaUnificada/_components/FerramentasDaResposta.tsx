// Artigo da base e mensagem agendada, sem sair da resposta (UC-CXU-50, UC-CXU-70).
import { useState } from 'react';
import { BookOpen, CalendarClock, Loader2 } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { Stack } from '@/Components/layout';
import { pedir } from './pedir';

interface Artigo { id: number; titulo: string; resumo: string; texto: string }

const ICONE = 'w-6 h-6 rounded-md border border-transparent grid place-items-center text-muted-foreground opacity-70 hover:opacity-100 hover:text-foreground hover:bg-muted flex-shrink-0';

export function FerramentasDaResposta({ conversaId, texto, podeAgendar, onUsar, onAgendou }: {
  conversaId: number; texto: string; podeAgendar: boolean; onUsar: (texto: string) => void; onAgendou: () => void;
}) {
  const [busca, setBusca] = useState('');
  const [artigos, setArtigos] = useState<Artigo[] | null>(null);
  const [procurando, setProcurando] = useState(false);
  const [aberto, setAberto] = useState<'artigo' | 'agenda' | null>(null);
  const [quando, setQuando] = useState('');
  const [salvando, setSalvando] = useState(false);

  async function procurar() {
    if (busca.trim().length < 4) return;
    setProcurando(true);
    try {
      setArtigos((await pedir<{ artigos: Artigo[] }>(`${route('atendimento.conversa.artigos', conversaId)}?q=${encodeURIComponent(busca)}`)).artigos);
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setProcurando(false);
    }
  }

  async function agendar() {
    setSalvando(true);
    try {
      await pedir(route('atendimento.conversa.agendar', conversaId), 'POST', { texto, quando: quando.replace('T', ' ') });
      toast.success('Mensagem agendada.');
      setAberto(null);
      setQuando('');
      onAgendou();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setSalvando(false);
    }
  }

  return (
    <>
      <Popover open={aberto === 'artigo'} onOpenChange={o => setAberto(o ? 'artigo' : null)}>
        <PopoverTrigger asChild>
          <button type="button" className={ICONE} title="Procurar artigo da base" aria-label="Procurar artigo da base" data-testid="caixa-unif-composer-artigo"><BookOpen size={12} aria-hidden /></button>
        </PopoverTrigger>
        <PopoverContent align="start" side="top" className="w-80 p-2">
          <Input value={busca} onChange={e => setBusca(e.target.value)} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); procurar(); } }} placeholder="Assunto e Enter" aria-label="Procurar artigo" />
          {procurando && <p className="flex items-center gap-1.5 px-1 py-2 text-[11px] text-muted-foreground"><Loader2 size={12} className="animate-spin" aria-hidden /> Procurando…</p>}
          {!procurando && artigos !== null && (artigos.length === 0
            ? <p className="px-1 py-2 text-[11px] text-muted-foreground">Nenhum artigo aprovado sobre isso.</p>
            : (
              <ul className="mt-1 max-h-72 overflow-auto">
                {artigos.map(a => (
                  <li key={a.id}>
                    <button type="button" className="w-full rounded px-2 py-1.5 text-left hover:bg-muted" onClick={() => { onUsar(a.texto.replace(/\s*\n\s*/g, ' ').slice(0, 4000)); setAberto(null); }} title="Pôr na resposta, para você revisar">
                      <span className="block text-[12px] font-medium">{a.titulo}</span>
                      <span className="block truncate text-[10.5px] text-muted-foreground">{a.resumo || a.texto.slice(0, 120)}</span>
                    </button>
                  </li>
                ))}
              </ul>
            ))}
        </PopoverContent>
      </Popover>
      {podeAgendar && (
        <Popover open={aberto === 'agenda'} onOpenChange={o => setAberto(o ? 'agenda' : null)}>
          <PopoverTrigger asChild>
            <button type="button" className={ICONE} title="Agendar esta mensagem" aria-label="Agendar esta mensagem" data-testid="caixa-unif-composer-agendar"><CalendarClock size={12} aria-hidden /></button>
          </PopoverTrigger>
          <PopoverContent align="start" side="top" className="w-72 p-2.5">
            {texto.trim() === '' ? <p className="text-[12px] text-muted-foreground">Escreva a mensagem primeiro, depois escolha a hora.</p> : (
              <Stack gap={2}>
                <p className="line-clamp-3 text-[12px]">{texto}</p>
                <Input type="datetime-local" value={quando} onChange={e => setQuando(e.target.value)} aria-label="Quando mandar" />
                <Button size="sm" onClick={agendar} disabled={!quando || salvando}>{salvando ? 'Salvando…' : 'Agendar'}</Button>
              </Stack>
            )}
          </PopoverContent>
        </Popover>
      )}
    </>
  );
}
