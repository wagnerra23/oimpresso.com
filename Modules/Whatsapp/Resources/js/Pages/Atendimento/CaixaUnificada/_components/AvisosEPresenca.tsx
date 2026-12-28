// Sino de avisos (atribuição, prazo, lembrete, citação) e a presença de quem atende (UC-CXU-44, UC-CXU-47).
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { toast } from 'sonner';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { horaCurta, pedir } from './pedir';

export interface Aviso { id: number; tipo: string; conversation_id: number | null; texto: string; created_at: string }
export interface Presenca { ausente: boolean; motivo: string | null }

const BOTAO = 'inline-flex items-center gap-1 px-2.5 py-1.5 text-[11.5px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors';
const MOTIVOS = ['Almoço', 'Reunião', 'Atendimento externo', 'Fim do expediente'];

export default function AvisosEPresenca({ avisos, presenca, onAbrir }: { avisos: Aviso[]; presenca: Presenca; onAbrir: (conversaId: number) => void }) {
  const [aberto, setAberto] = useState(false);

  async function ler(a?: Aviso) {
    try {
      await pedir(route('atendimento.painel.ler_avisos'), 'POST', a ? { id: a.id } : {});
      router.reload({ only: ['avisos'] });
    } catch (e) {
      toast.error((e as Error).message);
    }
    if (a?.conversation_id) {
      setAberto(false);
      onAbrir(a.conversation_id);
    }
  }

  async function mudar(ausente: boolean, motivo?: string) {
    try {
      await pedir(route('atendimento.painel.presenca'), 'POST', { ausente, motivo });
      router.reload({ only: ['minhaPresenca'] });
    } catch (e) {
      toast.error((e as Error).message);
    }
  }

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <button type="button" className={BOTAO} data-testid="caixa-unif-presenca" title="Ausente, você não recebe conversa nova da distribuição">
            <span className={`inline-block w-2 h-2 rounded-full ${presenca.ausente ? 'bg-warning' : 'bg-success'}`} aria-hidden />
            {presenca.ausente ? `Ausente${presenca.motivo ? ` · ${presenca.motivo}` : ''}` : 'Presente'}
          </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-52">
          <DropdownMenuItem onClick={() => mudar(false)} className="text-[12px]">Presente</DropdownMenuItem>
          {MOTIVOS.map(m => <DropdownMenuItem key={m} onClick={() => mudar(true, m)} className="text-[12px]">Ausente: {m.toLowerCase()}</DropdownMenuItem>)}
        </DropdownMenuContent>
      </DropdownMenu>
      <Popover open={aberto} onOpenChange={setAberto}>
        <PopoverTrigger asChild>
          <button type="button" className={BOTAO} data-testid="caixa-unif-avisos" aria-label={`Avisos: ${avisos.length} não lidos`}>
            <Bell size={13} aria-hidden />
            {avisos.length > 0 && <span className="min-w-[15px] px-1 text-center text-[9.5px] font-mono rounded-full bg-primary text-primary-foreground">{avisos.length > 29 ? '30+' : avisos.length}</span>}
          </button>
        </PopoverTrigger>
        <PopoverContent align="end" className="w-80 p-1.5">
          {avisos.length === 0 ? <p className="px-2 py-3 text-[12px] text-muted-foreground">Nenhum aviso novo.</p> : (
            <>
              <ul className="max-h-80 overflow-auto">
                {avisos.map(a => (
                  <li key={a.id}>
                    <button type="button" onClick={() => ler(a)} className="w-full rounded px-2 py-1.5 text-left hover:bg-muted" data-testid={`caixa-unif-aviso-${a.id}`}>
                      <span className={`block text-[12px] ${a.tipo === 'prazo_estourado' ? 'text-destructive' : 'text-foreground'}`}>{a.texto}</span>
                      <small className="text-[10.5px] text-muted-foreground">{horaCurta(a.created_at)}</small>
                    </button>
                  </li>
                ))}
              </ul>
              <button type="button" onClick={() => ler()} className="mt-1 w-full rounded px-2 py-1.5 text-[11px] text-muted-foreground hover:bg-muted hover:text-foreground">Marcar todos como lidos</button>
            </>
          )}
        </PopoverContent>
      </Popover>
    </>
  );
}
