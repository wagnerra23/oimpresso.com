// Lê código de barras pela câmera do celular (US-ESTOQUE-008), com o leitor do próprio navegador. Onde ele não existe,
// a tela diz e a pessoa segue bipando com o leitor de mão ou digitando.

import { useEffect, useRef, useState } from 'react';

interface Detector {
  detect: (fonte: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
}
type ComDetector = Window & { BarcodeDetector?: new () => Detector };

/** O mesmo código só vale de novo depois deste tempo: a câmera vê a mesma etiqueta várias vezes por segundo. */
const ESPERA_DO_MESMO_CODIGO = 2000;

export default function LeitorDeCodigo({ onLer }: { onLer: (codigo: string) => void }) {
  const video = useRef<HTMLVideoElement>(null);
  const ler = useRef(onLer);
  ler.current = onLer;
  const [erro, setErro] = useState<string | null>(null);

  useEffect(() => {
    const Leitor = (window as ComDetector).BarcodeDetector;
    if (!Leitor || !navigator.mediaDevices) {
      setErro('Este navegador não lê código pela câmera. Use o Chrome no Android, um leitor de mão ou digite o código.');
      return;
    }
    const leitor = new Leitor();
    let fluxo: MediaStream | null = null;
    let relogio: ReturnType<typeof setInterval> | undefined;
    let parado = false;
    const visto = { codigo: '', em: 0 };

    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
      .then(async (f) => {
        fluxo = f;
        if (parado || !video.current) {
          f.getTracks().forEach((t) => t.stop());
          return;
        }
        video.current.srcObject = f;
        await video.current.play();
        relogio = setInterval(() => {
          if (!video.current) return;
          leitor.detect(video.current).then(([achado]) => {
            if (!achado || parado) return;
            const agora = Date.now();
            if (achado.rawValue === visto.codigo && agora - visto.em < ESPERA_DO_MESMO_CODIGO) return;
            visto.codigo = achado.rawValue;
            visto.em = agora;
            ler.current(achado.rawValue);
          }).catch(() => undefined); // um quadro ilegível não é erro
        }, 300);
      })
      .catch(() => setErro('Não foi possível abrir a câmera. Confira a permissão do navegador.'));

    return () => {
      parado = true;
      clearInterval(relogio);
      fluxo?.getTracks().forEach((t) => t.stop());
    };
  }, []);

  if (erro) return <p role="alert" className="text-sm text-destructive">{erro}</p>;
  return <video ref={video} muted playsInline aria-label="Câmera lendo o código de barras" className="max-h-64 w-full rounded-md bg-muted object-cover" />;
}
