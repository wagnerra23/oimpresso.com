/**
 * Simular a arte em cima da foto da fachada (US-COMVIS-078): a pessoa puxa os quatro cantos e a arte acompanha a perspectiva.
 * Tudo no navegador, sem IA e sem enviar nada. A imagem que sai leva escrito que é simulação.
 */
import { useEffect, useRef, useState, type PointerEvent } from 'react';

import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { projetar, type Canto } from '../_lib/perspectiva';

const INICIO: Canto[] = [[0.25, 0.3], [0.75, 0.3], [0.75, 0.55], [0.25, 0.55]];

const carregar = (src: string) => new Promise<HTMLImageElement>((ok, erro) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => erro(new Error('Imagem não abriu.')); i.src = src; });
const abrir = (f: File) => carregar(URL.createObjectURL(f));

/** Pinta a arte em triângulos pequenos: o canvas só sabe deformar sem perspectiva, e de perto cada pedaço é plano. */
function pintar(ctx: CanvasRenderingContext2D, arte: HTMLImageElement, cantos: Canto[], L: number, A: number) {
  const N = 14;
  const p = (i: number, j: number) => { const [x, y] = projetar(cantos, i / N, j / N); return [x * L, y * A] as Canto; };
  const [sw, sh] = [arte.naturalWidth / N, arte.naturalHeight / N];
  const triangulo = (s: Canto[], t: Canto[]) => {
    const [[u0, v0], [u1, v1], [u2, v2]] = s as [Canto, Canto, Canto];
    const [[x0, y0], [x1, y1], [x2, y2]] = t as [Canto, Canto, Canto];
    const k = u0 * (v1 - v2) + u1 * (v2 - v0) + u2 * (v0 - v1);
    if (!k) return;
    ctx.save(); ctx.beginPath(); ctx.moveTo(x0, y0); ctx.lineTo(x1, y1); ctx.lineTo(x2, y2); ctx.closePath(); ctx.clip();
    ctx.transform((x0 * (v1 - v2) + x1 * (v2 - v0) + x2 * (v0 - v1)) / k, (y0 * (v1 - v2) + y1 * (v2 - v0) + y2 * (v0 - v1)) / k, (x0 * (u2 - u1) + x1 * (u0 - u2) + x2 * (u1 - u0)) / k, (y0 * (u2 - u1) + y1 * (u0 - u2) + y2 * (u1 - u0)) / k,
      (x0 * (u1 * v2 - u2 * v1) + x1 * (u2 * v0 - u0 * v2) + x2 * (u0 * v1 - u1 * v0)) / k, (y0 * (u1 * v2 - u2 * v1) + y1 * (u2 * v0 - u0 * v2) + y2 * (u0 * v1 - u1 * v0)) / k);
    ctx.drawImage(arte, 0, 0); ctx.restore();
  };
  for (let i = 0; i < N; i++) for (let j = 0; j < N; j++) {
    const q = (a: number, b: number) => [a * sw, b * sh] as Canto;
    triangulo([q(i, j), q(i + 1, j), q(i + 1, j + 1)], [p(i, j), p(i + 1, j), p(i + 1, j + 1)]);
    triangulo([q(i, j), q(i + 1, j + 1), q(i, j + 1)], [p(i, j), p(i + 1, j + 1), p(i, j + 1)]);
  }
}

export function SimularNaFoto({ fotos = [] }: { /** As que a visita já tem: não precisa enviar de novo. */ fotos?: { id: number; url: string }[] }) {
  const tela = useRef<HTMLCanvasElement>(null);
  const [foto, setFoto] = useState<HTMLImageElement | null>(null);
  const [arte, setArte] = useState<HTMLImageElement | null>(null);
  const [cantos, setCantos] = useState<Canto[]>(INICIO);
  const [puxando, setPuxando] = useState<number | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  useEffect(() => {
    const c = tela.current; const ctx = c?.getContext('2d');
    if (!c || !ctx || !foto) return;
    const escala = Math.min(1, 1600 / foto.naturalWidth);
    c.width = Math.round(foto.naturalWidth * escala); c.height = Math.round(foto.naturalHeight * escala);
    ctx.drawImage(foto, 0, 0, c.width, c.height);
    if (arte) pintar(ctx, arte, cantos, c.width, c.height);
    const letra = Math.max(14, Math.round(c.width / 45));
    ctx.font = `600 ${letra}px sans-serif`; ctx.textBaseline = 'bottom';
    ctx.lineWidth = letra / 5; ctx.strokeStyle = 'black'; ctx.fillStyle = 'white';
    ctx.strokeText('Simulação: cor, tamanho e posição podem mudar', letra, c.height - letra); ctx.fillText('Simulação: cor, tamanho e posição podem mudar', letra, c.height - letra);
  }, [foto, arte, cantos]);
  const mover = (e: PointerEvent<HTMLDivElement>) => {
    if (puxando === null) return;
    const r = e.currentTarget.getBoundingClientRect();
    const x = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)); const y = Math.min(1, Math.max(0, (e.clientY - r.top) / r.height));
    setCantos((l) => l.map((c, i) => (i === puxando ? [x, y] : c)));
  };
  const empurrar = (i: number, tecla: string) => { const d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[tecla]; if (d) setCantos((l) => l.map((c, n) => (n === i ? [Math.min(1, Math.max(0, c[0] + d[0]! / 100)), Math.min(1, Math.max(0, c[1] + d[1]! / 100))] : c))); return !!d; };
  const comecar = (i: HTMLImageElement) => { setFoto(i); setCantos(INICIO); };
  const escolher = (guardar: (i: HTMLImageElement) => void) => (f: File) => { setErro(null); abrir(f).then(guardar).catch(() => setErro('Esta imagem não abriu. Use PNG ou JPG.')); };
  const baixar = () => tela.current?.toBlob((b) => { if (!b) return; const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = 'simulacao.jpg'; a.click(); URL.revokeObjectURL(a.href); }, 'image/jpeg', 0.9);
  return (
    <Stack gap={3} data-contract="simular">
      <Inline wrap gap={2}>
        {([['Foto da fachada', escolher(comecar)], ['Imagem da arte', escolher(setArte)]] as const).map(([nome, f]) => (
          <label key={nome} className="inline-flex h-9 w-fit cursor-pointer items-center rounded-md border border-border px-3 text-sm">{nome}<input type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" aria-label={nome} onChange={(e) => { const x = e.target.files?.[0]; e.target.value = ''; if (x) f(x); }} /></label>
        ))}
        {foto && arte && <Button type="button" size="sm" onClick={baixar}>Baixar a simulação</Button>}
      </Inline>
      {fotos.length > 0 && !foto && (
        <Stack gap={1} data-contract="fotos-da-visita">
          <p className="text-sm">Use uma foto desta visita:</p>
          <Inline wrap gap={2}>{fotos.map((f, i) => <button key={f.id} type="button" aria-label={`Usar a foto ${i + 1} da visita`} className="rounded border border-border hover:border-primary" onClick={() => { setErro(null); carregar(f.url).then(comecar).catch(() => setErro('Esta foto não abriu. Escolha outra ou envie do aparelho.')); }}><img src={f.url} alt="" className="h-16 w-16 rounded object-cover" loading="lazy" /></button>)}</Inline>
        </Stack>
      )}
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      {foto && (
        <>
          <p className="text-sm text-muted-foreground">{arte ? 'Puxe os quatro cantos até a arte encaixar na parede.' : 'Agora escolha a imagem da arte.'}</p>
          <div className="relative touch-none select-none" onPointerMove={mover} onPointerUp={() => setPuxando(null)} onPointerLeave={() => setPuxando(null)}>
            <canvas ref={tela} className="w-full rounded border border-border" aria-label="Arte em cima da foto" role="img" />
            {arte && cantos.map((c, i) => <button key={i} type="button" aria-label={`Canto ${i + 1}`} onPointerDown={() => setPuxando(i)} onKeyDown={(e) => { if (empurrar(i, e.key)) e.preventDefault(); }} className="absolute h-6 w-6 -translate-x-1/2 -translate-y-1/2 cursor-move rounded-full border-2 border-primary bg-card/80" style={{ left: `${c[0] * 100}%`, top: `${c[1] * 100}%` }} />)}
          </div>
        </>
      )}
    </Stack>
  );
}
