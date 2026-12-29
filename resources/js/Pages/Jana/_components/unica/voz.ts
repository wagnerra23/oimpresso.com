// Ditado e leitura do navegador para o campo da tela única (UC-JUNICA-51). Web Speech API, sem dependência.

type Resultado = { isFinal: boolean; 0: { transcript: string } };
export type Reconhecedor = {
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
