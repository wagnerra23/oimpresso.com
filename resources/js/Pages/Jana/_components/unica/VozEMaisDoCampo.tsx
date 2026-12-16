// Voz e menu "+" do campo da tela única (UC-JUNICA-51; âncora `jana-tela-unica.html`, `FAZ` e `ouvir`).
// Voz: o ditado do navegador (Web Speech API, sem dependência). A pessoa fala, a pausa envia, e a Jana lê a
// resposta em voz alta; o texto fica sempre na tela. Sem ditado no navegador, o microfone não aparece.
// "+": só as ações que a Jana atende de verdade; cada uma põe o começo do pedido no campo.

import { useComposerRuntime } from '@assistant-ui/react';
import { Mic, Plus, Square } from 'lucide-react';
import { useEffect, useRef, useState, type ComponentType } from 'react';

type Resultado = { isFinal: boolean; 0: { transcript: string } };
type Reconhecedor = {
  lang: string;
  interimResults: boolean;
  continuous: boolean;
  start(): void;
  stop(): void;
  abort(): void;
  onstart: (() => void) | null;
  onresult: ((e: { results: ArrayLike<Resultado> }) => void) | null;
  onerror: ((e: { error: string }) => void) | null;
  onend: (() => void) | null;
};

export function reconhecedorDoNavegador(): (new () => Reconhecedor) | null {
  if (typeof window === 'undefined') return null;
  const w = window as unknown as { SpeechRecognition?: new () => Reconhecedor; webkitSpeechRecognition?: new () => Reconhecedor };
  return w.SpeechRecognition ?? w.webkitSpeechRecognition ?? null;
}

/** Lê a resposta em voz alta, sem a marcação do markdown. Sem leitura no navegador, não faz nada. */
export function lerEmVoz(texto: string) {
  if (typeof window === 'undefined' || !window.speechSynthesis || typeof SpeechSynthesisUtterance === 'undefined') return;
  const limpo = texto.replace(/[*_`#>|]/g, '').replace(/\[([^\]]+)\]\([^)]*\)/g, '$1').trim();
  if (!limpo) return;
  const fala = new SpeechSynthesisUtterance(limpo);
  fala.lang = 'pt-BR';
  window.speechSynthesis.cancel();
  window.speechSynthesis.speak(fala);
}

export const LINHAS_DA_VOZ = {
  abrindo: 'Abrindo o microfone…',
  ouvindo: 'Ouvindo. Quando você parar de falar, eu respondo.',
  semMicrofone: 'O microfone não está liberado aqui. Dá para continuar escrevendo.',
  naoOuvi: 'Não consegui ouvir. Tente de novo ou escreva.',
} as const;

/** Microfone do campo. `onLinha` é o que aparece abaixo do campo; `onPelaVoz` avisa que o envio veio da fala. */
export function BotaoDeVoz({ onLinha, onPelaVoz }: { onLinha: (t: string | null) => void; onPelaVoz: () => void }) {
  const composer = useComposerRuntime();
  const [Rec] = useState(reconhecedorDoNavegador);
  const [liberado, setLiberado] = useState(true);
  const [ligado, setLigado] = useState(false);
  const rec = useRef<Reconhecedor | null>(null);

  useEffect(() => () => rec.current?.abort(), []);
  if (!Rec || !liberado) return null;

  const ouvir = () => {
    if (rec.current) {
      rec.current.stop();
      return;
    }
    let dito = '';
    let falhou = false;
    const r = new Rec();
    r.lang = 'pt-BR';
    r.interimResults = true;
    r.continuous = false; // a pausa na fala encerra, e o que foi dito vai embora
    r.onstart = () => onLinha(LINHAS_DA_VOZ.ouvindo);
    r.onresult = (e) => {
      dito = Array.from(e.results, (x) => x[0].transcript).join('').trimStart();
      composer.setText(dito);
    };
    r.onerror = (e) => {
      falhou = true;
      if (e.error === 'not-allowed' || e.error === 'service-not-allowed') {
        setLiberado(false);
        onLinha(LINHAS_DA_VOZ.semMicrofone);
      } else if (e.error !== 'aborted') {
        onLinha(LINHAS_DA_VOZ.naoOuvi);
      }
    };
    r.onend = () => {
      rec.current = null;
      setLigado(false);
      if (falhou) return;
      onLinha(null);
      if (dito.trim()) {
        onPelaVoz();
        composer.send();
      }
    };
    rec.current = r;
    setLigado(true);
    onLinha(LINHAS_DA_VOZ.abrindo);
    window.speechSynthesis?.cancel();
    r.start();
  };

  return (
    <button
      type="button"
      onClick={ouvir}
      aria-label={ligado ? 'Parar de ouvir' : 'Falar'}
      title="Falar com a Jana"
      aria-pressed={ligado}
      data-jana-voz
      className={
        'flex h-9 w-9 shrink-0 items-center justify-center rounded-lg transition hover:bg-accent focus:outline-none focus:ring-2 focus:ring-ring ' +
        (ligado ? 'bg-accent text-foreground' : 'text-muted-foreground')
      }
    >
      {ligado ? <Square className="h-3.5 w-3.5" aria-hidden /> : <Mic className="h-4 w-4" aria-hidden />}
    </button>
  );
}

export type AcaoDoMais = { rotulo: string; detalhe: string; texto: string; Icone: ComponentType<{ className?: string }> };

/** O "+" do campo: abre as ações; escolher uma põe o começo do pedido no campo. Esc fecha e devolve o foco. */
export function MenuDoMais({ acoes }: { acoes: AcaoDoMais[] }) {
  const composer = useComposerRuntime();
  const [aberto, setAberto] = useState(false);
  const botao = useRef<HTMLButtonElement | null>(null);
  const grupo = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (aberto) grupo.current?.querySelector('button')?.focus();
  }, [aberto]);

  if (acoes.length === 0) return null;

  const fechar = () => {
    setAberto(false);
    botao.current?.focus();
  };
  const escolher = (a: AcaoDoMais) => {
    composer.setText(a.texto);
    setAberto(false);
    const campo = botao.current?.closest('form, [data-jana-campo]')?.querySelector('textarea');
    campo?.focus();
    campo?.setSelectionRange(a.texto.length, a.texto.length);
  };

  return (
    <>
      <button
        ref={botao}
        type="button"
        onClick={() => setAberto((v) => !v)}
        aria-label="O que você quer fazer?"
        aria-expanded={aberto}
        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition hover:bg-accent focus:outline-none focus:ring-2 focus:ring-ring"
      >
        <Plus className="h-4 w-4" aria-hidden />
      </button>
      {aberto && (
        <div
          ref={grupo}
          role="group"
          aria-label="O que você quer fazer?"
          onKeyDown={(e) => {
            if (e.key === 'Escape') {
              e.stopPropagation();
              fechar();
            }
          }}
          className="absolute bottom-full left-0 z-10 mb-2 grid w-full max-w-sm gap-1 rounded-lg border border-border bg-card p-1.5 shadow-md"
        >
          {acoes.map((a) => (
            <button
              key={a.rotulo}
              type="button"
              onClick={() => escolher(a)}
              className="grid grid-cols-[auto_1fr] items-center gap-x-2.5 rounded-md px-2.5 py-2 text-left hover:bg-muted focus:bg-muted focus:outline-none"
            >
              <a.Icone className="row-span-2 h-4 w-4 text-muted-foreground" />
              <strong className="text-sm font-medium">{a.rotulo}</strong>
              <small className="text-xs text-muted-foreground">{a.detalhe}</small>
            </button>
          ))}
        </div>
      )}
    </>
  );
}
