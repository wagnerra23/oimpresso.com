/** Foto do local com cotas por cima (UC-CVVIS-10): dois toques marcam a linha, o texto diz a medida. A foto não muda. */
import { useState, type MouseEvent } from 'react';

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Inline, Stack } from '@/Components/layout';

export interface Cota { x1: number; y1: number; x2: number; y2: number; texto: string }
export interface Foto { id: number; url: string; legenda: string | null; marcacoes: Cota[] }

export function FotoComCotas({ foto, podeMarcar, ocupado, onSalvar }: { foto: Foto; podeMarcar: boolean; ocupado: boolean; onSalvar: (c: Cota[]) => void }) {
  const [inicio, setInicio] = useState<{ x: number; y: number } | null>(null);
  const [nova, setNova] = useState<Cota | null>(null);
  const [marcando, setMarcando] = useState(false);
  const cotas = nova ? [...foto.marcacoes, nova] : foto.marcacoes;

  function tocar(e: MouseEvent<HTMLButtonElement>) {
    const r = e.currentTarget.getBoundingClientRect();
    const p = { x: r.width ? (e.clientX - r.left) / r.width : 0, y: r.height ? (e.clientY - r.top) / r.height : 0 };
    if (!inicio) { setInicio(p); return; }
    setNova({ x1: inicio.x, y1: inicio.y, x2: p.x, y2: p.y, texto: '' });
    setInicio(null);
  }
  const fechar = () => { setMarcando(false); setNova(null); setInicio(null); };

  return (
    <Stack gap={2}>
      <div className="relative overflow-hidden rounded-md border border-border">
        <img src={foto.url} alt={foto.legenda ?? 'Foto do local'} className="block w-full" loading="lazy" />
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" className="pointer-events-none absolute inset-0 h-full w-full" aria-hidden="true">
          {cotas.map((c, i) => <line key={i} x1={c.x1 * 100} y1={c.y1 * 100} x2={c.x2 * 100} y2={c.y2 * 100} className="stroke-destructive" strokeWidth={2} vectorEffect="non-scaling-stroke" />)}
        </svg>
        {cotas.map((c, i) => c.texto && (
          <span key={i} className="pointer-events-none absolute -translate-x-1/2 -translate-y-1/2 rounded bg-background/90 px-1 text-xs font-medium text-foreground" style={{ left: `${((c.x1 + c.x2) / 2) * 100}%`, top: `${((c.y1 + c.y2) / 2) * 100}%` }}>{c.texto}</span>
        ))}
        {marcando && !nova && <button type="button" aria-label="Marcar ponto na foto" className="absolute inset-0 h-full w-full cursor-crosshair" onClick={tocar} />}
      </div>
      {foto.legenda && <span className="text-xs text-muted-foreground">{foto.legenda}</span>}
      {podeMarcar && !marcando && (
        <Inline gap={2}>
          <Button type="button" size="sm" variant="outline" onClick={() => setMarcando(true)}>Marcar cota</Button>
          {foto.marcacoes.length > 0 && <Button type="button" size="sm" variant="ghost" disabled={ocupado} onClick={() => onSalvar(foto.marcacoes.slice(0, -1))}>Tirar a última</Button>}
        </Inline>
      )}
      {marcando && !nova && <Inline gap={2}><span className="text-sm">{inicio ? 'Toque onde a medida termina.' : 'Toque onde a medida começa.'}</span><Button type="button" size="sm" variant="ghost" onClick={fechar}>Desistir</Button></Inline>}
      {nova && (
        <Inline wrap gap={2}>
          <Input aria-label="Medida ou observação" placeholder="4,50 m" className="w-36!" maxLength={60} value={nova.texto} onChange={(e) => setNova({ ...nova, texto: e.target.value })} />
          <Button type="button" size="sm" disabled={ocupado || nova.texto.trim() === ''} onClick={() => { onSalvar([...foto.marcacoes, nova]); fechar(); }}>Salvar cota</Button>
          <Button type="button" size="sm" variant="ghost" onClick={fechar}>Desistir</Button>
        </Inline>
      )}
    </Stack>
  );
}
