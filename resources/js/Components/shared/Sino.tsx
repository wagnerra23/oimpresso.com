// Sino do layout — presente em toda tela do AppShellV2. Lê as notificações do Laravel da pessoa
// (tabela `notifications`), as mesmas do sino das telas antigas.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-27 a UC-SHELL-31, UC-SHELL-35 a UC-SHELL-37).
//
// Fica no topo da barra lateral, ao lado do nome da empresa; no celular, na barra fixa do alto.
// O número chega com a tela (`shell.sino`), é conferido de minuto em minuto com a aba visível e
// na hora quando alguém avisa pelo evento `sino:atualizar` (a conexão de tempo real do layout).
import { useCallback, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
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

interface Resposta {
  nao_lidas?: number;
  itens?: Aviso[];
  tem_mais?: boolean;
}

/** Nome do evento que manda o sino conferir o número agora. */
export const SINO_ATUALIZAR = 'sino:atualizar';
const INTERVALO_MS = 60_000;

const csrfDaPagina = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

async function pedir(url: string, init: RequestInit = {}): Promise<Resposta | null> {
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

/** `onde`: `barra` (topo da barra lateral, sobre fundo escuro) ou `celular` (barra fixa do alto). */
export default function Sino({ onde = 'barra' }: { onde?: 'barra' | 'celular' }) {
  const { props } = usePage<PropsCompartilhadas>();
  const doServidor = props.shell?.sino;
  const [n, setN] = useState(doServidor ?? 0);
  const [aberto, setAberto] = useState(false);
  const [itens, setItens] = useState<Aviso[] | null>(null);
  const [pagina, setPagina] = useState(1);
  const [temMais, setTemMais] = useState(false);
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

  const csrf = () => ({ 'X-CSRF-TOKEN': props.csrf_token || csrfDaPagina() });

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
    setPagina(1);
    setTemMais(r.tem_mais === true);
    if (typeof r.nao_lidas === 'number') setN(r.nao_lidas);
  };

  const maisAntigas = async () => {
    const r = await pedir(`/sino?pagina=${pagina + 1}`, { method: 'GET' });
    if (!r || !Array.isArray(r.itens)) {
      setFalhou(true);
      return;
    }
    const novas = r.itens;
    setItens((atual) => [...(atual ?? []), ...novas.filter((a) => !(atual ?? []).some((b) => b.id === a.id))]);
    setPagina((p) => p + 1);
    setTemMais(r.tem_mais === true);
  };

  const lerTudo = async () => {
    const r = await pedir('/sino/lidas', { method: 'POST', headers: csrf() });
    if (!r) {
      setFalhou(true);
      return;
    }
    setN(0);
    setItens((atual) => (atual ?? []).map((a) => ({ ...a, lida: true })));
  };

  // Clicar num aviso marca só ele. O pedido segue mesmo se a tela trocar (`keepalive`).
  const lerUm = (aviso: Aviso) => {
    if (aviso.lida) return;
    setItens((atual) => (atual ?? []).map((a) => (a.id === aviso.id ? { ...a, lida: true } : a)));
    setN((atual) => Math.max(0, atual - 1));
    const corpo = new FormData();
    corpo.append('id', aviso.id);
    void pedir('/sino/lidas', { method: 'POST', headers: csrf(), body: corpo, keepalive: true }).then((r) => {
      if (r && typeof r.nao_lidas === 'number') setN(r.nao_lidas);
    });
  };

  if (typeof doServidor !== 'number') return null; // tela sem a prop do layout (visitante)

  const nome = n > 0 ? `Notificações, ${n} não ${n === 1 ? 'lida' : 'lidas'}` : 'Notificações';
  const naBarra = onde === 'barra';

  return (
    <Popover open={aberto} onOpenChange={abrir}>
      <PopoverTrigger asChild>
        <button
          type="button"
          className={
            naBarra
              ? 'relative inline-flex size-8 shrink-0 items-center justify-center rounded-md hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
              : 'relative inline-flex size-11 shrink-0 items-center justify-center rounded-md text-foreground hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
          }
          style={naBarra ? { color: 'var(--sb-text-hi)' } : undefined}
          data-contract="shell-sino"
          data-onde={onde}
          aria-label={nome}
          title={nome}
        >
          <Bell size={naBarra ? 17 : 20} aria-hidden="true" />
          {n > 0 && (
            <span
              className="absolute -right-1 -top-1 min-w-4 rounded-full bg-destructive px-1 text-center text-[11px] font-medium leading-4 text-destructive-foreground tabular-nums"
              aria-hidden="true"
              data-contract="shell-sino-numero"
            >
              {n > 99 ? '99+' : n}
            </span>
          )}
        </button>
      </PopoverTrigger>
      <PopoverContent
        side={naBarra ? 'right' : 'bottom'}
        align={naBarra ? 'start' : 'end'}
        className="w-96 max-w-[92vw] p-0"
        data-contract="shell-sino-lista"
      >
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
                      <a href={a.url} className="block px-3 py-2 hover:bg-muted" onClick={() => lerUm(a)}>
                        {corpo}
                      </a>
                    ) : (
                      <button type="button" className="block w-full px-3 py-2 text-left hover:bg-muted" onClick={() => lerUm(a)}>
                        {corpo}
                      </button>
                    )}
                  </li>
                );
              })}
            </ul>
          )}
          {!falhou && temMais && (
            <div className="border-t border-border p-2 text-center">
              <Button type="button" variant="ghost" size="sm" onClick={maisAntigas}>
                Ver mais antigas
              </Button>
            </div>
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}
