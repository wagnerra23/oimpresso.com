// Grava a fala e devolve o texto. O áudio vai uma vez para a transcrição e não fica guardado.
import { useCallback, useEffect, useRef, useState } from 'react';
import { pedir } from '../recursos/api';

const LIMITE_MS = 120_000;
export type EstadoDoDitado = 'parado' | 'gravando' | 'lendo';

export function useDitado(onTexto: (t: string) => void, onErro: (m: string) => void): { estado: EstadoDoDitado; podeGravar: boolean; alternar: () => void } {
  const [estado, setEstado] = useState<EstadoDoDitado>('parado');
  const gravador = useRef<MediaRecorder | null>(null);
  const vivo = useRef(true);
  const largar = useCallback(() => { vivo.current = false; if (gravador.current?.state === 'recording') gravador.current.stop(); }, []);
  useEffect(() => { vivo.current = true; return largar; }, [largar]);
  const podeGravar = typeof window !== 'undefined' && 'MediaRecorder' in window && !!navigator.mediaDevices;

  const comecar = async () => {
    let som: MediaStream;
    try {
      som = await navigator.mediaDevices.getUserMedia({ audio: true });
    } catch {
      onErro('O navegador não liberou o microfone.');
      return;
    }
    const partes: Blob[] = [];
    const g = new MediaRecorder(som);
    const fim = setTimeout(() => { if (g.state === 'recording') g.stop(); }, LIMITE_MS);
    g.ondataavailable = (e) => partes.push(e.data);
    g.onstop = () => {
      clearTimeout(fim);
      som.getTracks().forEach((t) => t.stop());
      if (!vivo.current) return;
      setEstado('lendo');
      const f = new FormData();
      f.append('audio', new Blob(partes, { type: g.mimeType.split(';')[0] }), 'ditado');
      pedir<{ texto: string }>('assistente/ditar', 'POST', f).then((r) => { if (vivo.current) onTexto(r.texto); })
        .catch((e) => { if (vivo.current) onErro(e instanceof Error ? e.message : 'Não foi possível entender o áudio.'); })
        .finally(() => { if (vivo.current) setEstado('parado'); });
    };
    gravador.current = g;
    g.start();
    setEstado('gravando');
  };

  return { estado, podeGravar, alternar: () => { if (estado === 'gravando') gravador.current?.stop(); else if (estado === 'parado') void comecar(); } };
}
