// Botão "Reclamar ou sugerir" — presente em toda tela do AppShellV2 (ADR 0105, Voz do Cliente).
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-05..UC-SHELL-08).
//
// Quem usa relata a dor NA tela em que ela acontece. O que a pessoa não digita vai junto:
// a URL atual e o `data-screen-label` da tela. O servidor resolve empresa e autor pela sessão
// (Tier 0, ADR 0093) — o front nunca manda business_id.
//
// Envio por fetch JSON, não por visita Inertia: a visita recarregaria a tela de origem e
// poderia perder o que a pessoa estava digitando ali.
import { usePage } from '@inertiajs/react';
import { MessageSquareWarning } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';

export type TipoSinal = 'problema' | 'sugestao' | 'elogio';

const TIPOS: Array<{ value: TipoSinal; label: string }> = [
  { value: 'problema', label: 'Problema' },
  { value: 'sugestao', label: 'Sugestão' },
  { value: 'elogio', label: 'Elogio' },
];

/** Severidade 1..4 do StoreSinalRequest (0..4). Só faz sentido para problema. */
const SEVERIDADES = [
  { value: '1', label: 'Incomoda' },
  { value: '2', label: 'Atrapalha' },
  { value: '3', label: 'Trava uma tarefa' },
  { value: '4', label: 'Impede de trabalhar' },
];

const MSG_RECEBIDO = 'Recebido. Obrigado — isso vai para a fila de melhorias.';

export const MSG_SEM_EMPRESA =
  'Sua sessão não está ligada a nenhuma empresa, então o relato não pôde ser gravado. Saia e entre de novo.';

/** O que fica gravado junto com o texto — dito antes do envio (LGPD Art. 9º, transparência). */
export const AVISO_DO_QUE_VAI =
  'Junto com o que você escrever, ficam gravados a tela em que você está e o seu primeiro nome, para quem cuida do sistema entender o relato e responder.';

const PERGUNTA: Record<TipoSinal, string> = {
  problema: 'O que aconteceu?',
  sugestao: 'O que você sugere?',
  elogio: 'O que funcionou bem?',
};

/** Onde a pessoa estava — capturado, nunca digitado. */
function contextoDaTela(): { url_vista: string; tela: string | null } {
  const url = `${window.location.pathname}${window.location.search}`.slice(0, 500);
  const rotulo = document.querySelector('[data-screen-label]')?.getAttribute('data-screen-label')?.trim();
  return { url_vista: url, tela: rotulo ? rotulo.slice(0, 120) : null };
}

interface PropsCompartilhadas {
  csrf_token?: string;
  shell?: { voz_do_cliente?: boolean };
  [k: string]: unknown;
}

/**
 * Onde o gatilho aparece:
 * - `sidebar` (padrão): item fixo no pé da barra lateral, acima do usuário. Não cobre nada da
 *   tela — o flutuante no canto inferior direito ficava em cima das opções da venda
 *   (ROTA LIVRE, 2026-12-11). `compacto` = barra recolhida (rail): só o ícone.
 * - `flutuante`: só quando a barra lateral está escondida (modo `hidden`) — ícone pequeno no
 *   canto inferior ESQUERDO, longe dos botões de ação, que ficam à direita.
 * - `topbar`: mantido para quem ainda o use; o shell não o monta mais.
 */
export default function ReclamarOuSugerir({
  variante = 'sidebar',
  compacto = false,
}: {
  variante?: 'topbar' | 'flutuante' | 'sidebar';
  compacto?: boolean;
}) {
  const { props } = usePage<PropsCompartilhadas>();
  const [aberto, setAberto] = useState(false);
  const [tipo, setTipo] = useState<TipoSinal>('problema');
  const [texto, setTexto] = useState('');
  const [severidade, setSeveridade] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  if (!props.shell?.voz_do_cliente) return null;

  const limpar = () => {
    setTipo('problema');
    setTexto('');
    setSeveridade('');
    setErro(null);
  };

  const enviar = async () => {
    if (texto.trim().length < 5) {
      setErro('Conte um pouco mais — com poucas palavras não dá pra investigar.');
      return;
    }
    setEnviando(true);
    setErro(null);
    const csrf =
      (typeof props.csrf_token === 'string' && props.csrf_token) ||
      (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ||
      '';
    try {
      const r = await fetch('/voz-do-cliente/sinal', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrf,
        },
        body: JSON.stringify({
          tipo,
          texto: texto.trim(),
          severidade: tipo === 'problema' && severidade ? Number(severidade) : null,
          ...contextoDaTela(),
        }),
      });
      const json = (await r.json().catch(() => ({}))) as { msg?: string; message?: string; errors?: Record<string, string[]> };
      if (r.ok) {
        toast.success(json.msg ?? MSG_RECEBIDO);
        limpar();
        setAberto(false);
        return;
      }
      if (r.status === 422 && json.errors) {
        setErro(Object.values(json.errors)[0]?.[0] ?? 'Confira o que foi escrito.');
      } else if (r.status === 419) {
        setErro('Sua sessão expirou. Recarregue a página e tente de novo.');
      } else if (r.status === 403) {
        // O envio só exige login (StoreSinalRequest::authorize). O único 403 é a sessão sem
        // empresa (SinalController::store) — falar de "permissão" aqui mandava a pessoa ao lugar errado.
        setErro(MSG_SEM_EMPRESA);
      } else {
        setErro('Não foi possível enviar agora. Tente de novo.');
      }
    } catch {
      setErro('Sem conexão. Tente de novo.');
    } finally {
      setEnviando(false);
    }
  };

  const gatilho =
    variante === 'sidebar' ? (
      <button
        type="button"
        className="sb-item"
        onClick={() => setAberto(true)}
        data-contract="shell-reclamar"
        data-variante="sidebar"
        aria-label="Reclamar ou sugerir"
        title="Reclamar ou sugerir — vai junto a tela em que você está"
        style={compacto ? { justifyContent: 'center', padding: 0 } : undefined}
      >
        <MessageSquareWarning size={15} aria-hidden="true" style={{ flex: '0 0 auto' }} />
        {!compacto && <span>Reclamar ou sugerir</span>}
      </button>
    ) : variante === 'flutuante' ? (
      <Button
        type="button"
        variant="outline"
        size="icon"
        onClick={() => setAberto(true)}
        data-contract="shell-reclamar"
        data-variante="flutuante"
        aria-label="Reclamar ou sugerir"
        title="Reclamar ou sugerir — vai junto a tela em que você está"
        style={{ position: 'fixed', left: 16, bottom: 16, zIndex: 40, boxShadow: 'var(--shadow-md, 0 2px 8px rgb(0 0 0 / 0.12))' }}
      >
        <MessageSquareWarning className="size-4" aria-hidden="true" />
      </Button>
    ) : (
      <Button
        type="button"
        variant="ghost"
        size="sm"
        onClick={() => setAberto(true)}
        data-contract="shell-reclamar"
        aria-label="Reclamar ou sugerir"
        title="Reclamar ou sugerir — vai junto a tela em que você está"
      >
        <MessageSquareWarning className="size-4" aria-hidden="true" />
        <span className="hidden md:inline">Reclamar ou sugerir</span>
      </Button>
    );

  return (
    <>
      {gatilho}
      <Dialog
        open={aberto}
        onOpenChange={(v) => {
          setAberto(v);
          if (!v) setErro(null);
        }}
      >
        <DialogContent className="sm:max-w-lg" data-contract="shell-reclamar-dialogo">
          <DialogHeader>
            <DialogTitle>Reclamar ou sugerir</DialogTitle>
            <DialogDescription>
              {AVISO_DO_QUE_VAI}
            </DialogDescription>
          </DialogHeader>
          <Stack gap={4}>
            <Stack gap={2}>
              <span id="reclamar-tipo" className="text-sm font-medium">Tipo</span>
              <Segmented
                aria-labelledby="reclamar-tipo"
                value={tipo}
                onValueChange={(v) => setTipo(v as TipoSinal)}
                options={TIPOS}
              />
            </Stack>
            <Stack gap={2}>
              <Label htmlFor="reclamar-texto">{PERGUNTA[tipo]}</Label>
              <Textarea
                id="reclamar-texto"
                rows={5}
                required
                maxLength={2000}
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                aria-invalid={erro ? true : undefined}
                placeholder={tipo === 'problema' ? 'Ex.: cliquei em Salvar e a tela não respondeu.' : undefined}
              />
            </Stack>
            {tipo === 'problema' && (
              <Stack gap={2}>
                <span id="reclamar-severidade" className="text-sm font-medium">Quanto atrapalha? (opcional)</span>
                <Segmented
                  aria-labelledby="reclamar-severidade"
                  value={severidade}
                  onValueChange={setSeveridade}
                  options={SEVERIDADES}
                />
              </Stack>
            )}
            {erro && (
              <p role="alert" className="text-sm text-destructive">
                {erro}
              </p>
            )}
          </Stack>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setAberto(false)}>
              Cancelar
            </Button>
            <Button type="button" disabled={enviando} onClick={() => void enviar()}>
              {enviando ? 'Enviando…' : 'Enviar'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
