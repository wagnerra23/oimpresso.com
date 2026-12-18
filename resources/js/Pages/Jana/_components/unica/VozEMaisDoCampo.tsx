// Voz e menu "+" do campo da tela única (UC-JUNICA-51; âncora `jana-unica-page.jsx`, `FAZ` e `ouvir`).
// Voz: o ditado do navegador (Web Speech API, sem dependência). A pessoa fala, a pausa envia, e a Jana lê a
// resposta em voz alta; o texto fica sempre na tela. Sem ditado no navegador, o microfone não aparece.
// "+": só as ações que a Jana atende de verdade; cada uma põe o começo do pedido no campo.

import { useComposerRuntime } from '@assistant-ui/react';
import { Mic, Plus, Square } from 'lucide-react';
import { useEffect, useRef, useState, type ComponentType } from 'react';
import { Grid, Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { LINHAS_DA_VOZ, reconhecedorDoNavegador, type Reconhecedor } from './voz';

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
    <Inline
      asChild
      gap={0}
      justify="center"
      className={cn(
        'h-9 w-9 shrink-0 rounded-lg transition hover:bg-accent focus:outline-none focus:ring-2 focus:ring-ring',
        ligado ? 'bg-accent text-foreground' : 'text-muted-foreground',
      )}
    >
      <button type="button" onClick={ouvir} aria-label={ligado ? 'Parar de ouvir' : 'Falar'} title="Falar com a Jana" aria-pressed={ligado} data-jana-voz>
        {ligado ? <Square className="h-3.5 w-3.5" aria-hidden /> : <Mic className="h-4 w-4" aria-hidden />}
      </button>
    </Inline>
  );
}

/** `texto` põe o começo do pedido no campo; `fazer` leva a outro lugar da tela (o campo de tarefa, por exemplo). */
export type AcaoDoMais = { rotulo: string; detalhe: string; Icone: ComponentType<{ className?: string }> } & ({ texto: string; fazer?: never } | { fazer: () => void; texto?: never });

/** O "+" do campo: abre as ações; escolher uma põe o começo do pedido no campo. Esc fecha e devolve o foco. */
export function MenuDoMais({ acoes }: { acoes: AcaoDoMais[] }) {
  const composer = useComposerRuntime();
  const [aberto, setAberto] = useState(false);
  const botao = useRef<HTMLButtonElement | null>(null);
  const grupo = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    const g = grupo.current;
    if (!aberto || !g) return;
    g.querySelector('button')?.focus();
    const esc = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return;
      e.stopPropagation();
      setAberto(false);
      botao.current?.focus();
    };
    g.addEventListener('keydown', esc);
    return () => g.removeEventListener('keydown', esc);
  }, [aberto]);

  if (acoes.length === 0) return null;

  const escolher = (a: AcaoDoMais) => {
    setAberto(false);
    if (a.fazer) {
      a.fazer();
      return;
    }
    composer.setText(a.texto);
    const campo = botao.current?.closest('form, [data-jana-campo]')?.querySelector('textarea');
    campo?.focus();
    campo?.setSelectionRange(a.texto.length, a.texto.length);
  };

  return (
    <>
      <Inline
        asChild
        gap={0}
        justify="center"
        className="h-9 w-9 shrink-0 rounded-lg text-muted-foreground transition hover:bg-accent focus:outline-none focus:ring-2 focus:ring-ring"
      >
        <button ref={botao} type="button" onClick={() => setAberto((v) => !v)} aria-label="O que você quer fazer?" aria-expanded={aberto}>
          <Plus className="h-4 w-4" aria-hidden />
        </button>
      </Inline>
      {aberto && (
        // Como o protótipo (`jana-unica-page.jsx`, `.faz`): da largura do campo, duas colunas, ícone de 20px na
        // cor de destaque numa coluna de 34px, 4px acima do campo.
        <Grid
          ref={grupo}
          cols={2}
          gap={0}
          role="group"
          aria-label="O que você quer fazer?"
          className="absolute inset-x-0 bottom-full z-10 mb-1 gap-0.5 rounded-lg border border-border bg-card p-2 shadow-[0_14px_34px_-14px_rgb(0_0_0/0.45)]"
        >
          {acoes.map((a) => (
            <Grid
              key={a.rotulo}
              asChild
              gap={0}
              className="grid-cols-[34px_minmax(0,1fr)] items-center rounded-md px-2.5 py-[9px] text-left leading-[1.35] hover:bg-muted focus:bg-muted focus:outline-none"
            >
              <button type="button" onClick={() => escolher(a)}>
                <a.Icone className="row-span-2 h-5 w-5 text-primary" aria-hidden />
                <strong className="text-[length:var(--fs-4)] font-medium">{a.rotulo}</strong>
                <small className="text-[length:var(--fs-3)] text-muted-foreground">{a.detalhe}</small>
              </button>
            </Grid>
          ))}
        </Grid>
      )}
    </>
  );
}
