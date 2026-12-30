// Sino do layout — presente em toda tela do AppShellV2. Lê as notificações do Laravel da pessoa
// (tabela `notifications`), as mesmas do sino das telas antigas.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-27 a UC-SHELL-31).
//
// O número chega com a tela (`shell.sino`), é conferido de minuto em minuto com a aba visível e
// na hora quando alguém avisa pelo evento `sino:atualizar` (a conexão de tempo real do layout).
import { useCallback, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';

interface PropsCompartilhadas {
  shell?: { sino?: number };
  csrf_token?: string;
  [k: string]: unknown;
}

interface Aviso {
  id: string;
  texto: string;
  url: string;
  lida: boolean;
  quando: string;
}

/** Nome do evento que manda o sino conferir o número agora. */
export const SINO_ATUALIZAR = 'sino:atualizar';
const INTERVALO_MS = 60_000;

const csrfDaPagina = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

async function pedir(url: string, init: RequestInit = {}): Promise<{ nao_lidas?: number; itens?: Aviso[] } | null> {
  try {
    const r = await fetch(url, {
      ...init,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(init.headers ?? {}) },
    });
    return r.ok ? await r.json() : null;
  } catch {
    return null; // sem conexão: o sino fica com o último número
  }
}

export default function Sino({ compacto = false }: { compacto?: boolean }) {
  const { props } = usePage<PropsCompartilhadas>();
  const doServidor = props.shell?.sino;
  const [n, setN] = useState(doServidor ?? 0);
  const [aberto, setAberto] = useState(false);
  const [itens, setItens] = useState<Aviso[] | null>(null);
  const [falhou, setFalhou] = useState(false);

  // Cada tela nova traz o número do servidor.
  useEffect(() => {
    if (typeof doServidor === 'number') setN(doServidor);
  }, [doServidor]);

  const conferir = useCallback(async () => {
    const r = await pedir('/sino?resumo=1', { method: 'GET' });
    if (r && typeof r.nao_lidas === 'number') setN(r.nao_lidas);
  }, []);

  useEffect(() => {
    const noTempo = setInterval(() => {
      if (document.visibilityState === 'visible') void conferir();
    }, INTERVALO_MS);
    const naHora = () => void conferir();
    window.addEventListener(SINO_ATUALIZAR, naHora);
    return () => {
      clearInterval(noTempo);
      window.removeEventListener(SINO_ATUALIZAR, naHora);
    };
  }, [conferir]);

  const abrir = async (vai: boolean) => {
    setAberto(vai);
    if (!vai) return;
    setFalhou(false);
    const r = await pedir('/sino', { method: 'GET' });
    if (!r || !Array.isArray(r.itens)) {
      setFalhou(true);
      return;
    }
    setItens(r.itens);
    if (typeof r.nao_lidas === 'number') setN(r.nao_lidas);
  };

  const lerTudo = async () => {
    const r = await pedir('/sino/lidas', {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': props.csrf_token || csrfDaPagina() },
    });
    if (!r) {
      setFalhou(true);
      return;
    }
    setN(0);
    setItens((atual) => (atual ?? []).map((a) => ({ ...a, lida: true })));
  };

  if (typeof doServidor !== 'number') return null; // tela sem a prop do layout (visitante)

  const nome = n > 0 ? `Notificações, ${n} não ${n === 1 ? 'lida' : 'lidas'}` : 'Notificações';

  return (
    <Popover open={aberto} onOpenChange={abrir}>
      <PopoverTrigger asChild>
        <button
          type="button"
          className="sb-item"
          data-contract="shell-sino"
          aria-label={nome}
          title={nome}
          style={compacto ? { justifyContent: 'center', padding: 0, position: 'relative' } : undefined}
        >
          <Bell size={15} aria-hidden="true" style={{ flex: '0 0 auto' }} />
          {!compacto && <span>Notificações</span>}
          {n > 0 && (
            <Badge
              className="tabular-nums"
              aria-hidden="true"
              data-contract="shell-sino-numero"
              style={compacto ? { position: 'absolute', top: 2, right: 2, padding: '0 4px', fontSize: 10 } : { marginLeft: 'auto' }}
            >
              {n > 99 ? '99+' : n}
            </Badge>
          )}
        </button>
      </PopoverTrigger>
      <PopoverContent side="right" align="end" className="w-96 max-w-[92vw] p-0" data-contract="shell-sino-lista">
        <Inline justify="between" gap={2} className="border-b border-border px-3 py-2">
          <strong className="text-sm">Notificações</strong>
          <Button type="button" variant="ghost" size="sm" disabled={n === 0} onClick={lerTudo}>
            Marcar todas como lidas
          </Button>
        </Inline>
        <div className="max-h-[60vh] overflow-auto" aria-live="polite">
          {falhou && <p role="alert" className="px-3 py-4 text-sm text-destructive">Não foi possível carregar. Tente de novo.</p>}
          {!falhou && itens === null && <p className="px-3 py-4 text-sm text-muted-foreground">Carregando…</p>}
          {!falhou && itens !== null && itens.length === 0 && (
            <p className="px-3 py-4 text-sm text-muted-foreground">Nenhuma notificação.</p>
          )}
          {!falhou && itens !== null && itens.length > 0 && (
            <ul className="m-0 list-none p-0">
              {itens.map((a) => {
                const corpo = (
                  <>
                    <span className={a.lida ? 'text-sm text-muted-foreground' : 'text-sm font-medium text-foreground'}>{a.texto}</span>
                    <span className="mt-0.5 block text-xs text-muted-foreground">
                      {a.quando}
                      {!a.lida && <span> · não lida</span>}
                    </span>
                  </>
                );
                return (
                  <li key={a.id} className="border-b border-border last:border-b-0" data-lida={a.lida ? 'sim' : 'nao'}>
                    {a.url ? (
                      <a href={a.url} className="block px-3 py-2 hover:bg-muted">
                        {corpo}
                      </a>
                    ) : (
                      <div className="px-3 py-2">{corpo}</div>
                    )}
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}
