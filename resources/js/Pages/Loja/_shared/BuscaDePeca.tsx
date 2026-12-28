// Busca de peça das telas da loja: digita nome ou código e escolhe. `url` responde a lista de tamanhos (variações).
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Inline, Stack } from '@/Components/layout';

export interface PecaAchada { product_id: number; variation_id: number; peca: string; nome: string }

export default function BuscaDePeca({ url, rotulo, porTamanho = false, escolhida, onEscolher }: {
  url: string; rotulo: string; porTamanho?: boolean; escolhida: string | null; onEscolher: (p: PecaAchada | null) => void;
}) {
  const [termo, setTermo] = useState('');
  const [achadas, setAchadas] = useState<PecaAchada[]>([]);
  const [visto, setVisto] = useState<{ termo: string; falhou: boolean } | null>(null); // a última busca que respondeu
  useEffect(() => {
    if (termo.trim().length < 2) { setAchadas([]); return undefined; }
    const corta = new AbortController();
    const t = window.setTimeout(() => {
      fetch(`${url}?term=${encodeURIComponent(termo.trim())}`, { headers: { Accept: 'application/json' }, signal: corta.signal })
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status))))).then((l: PecaAchada[]) => {
          setAchadas(porTamanho ? l : l.filter((p, i) => l.findIndex((q) => q.product_id === p.product_id) === i));
          setVisto({ termo: termo.trim(), falhou: false });
        }).catch(() => { if (!corta.signal.aborted) { setAchadas([]); setVisto({ termo: termo.trim(), falhou: true }); } });
    }, 250);
    return () => { window.clearTimeout(t); corta.abort(); };
  }, [termo, url, porTamanho]);

  if (escolhida) {
    return <Inline gap={2} wrap><span className="text-sm font-medium">{escolhida}</span><Button type="button" size="sm" variant="ghost" onClick={() => onEscolher(null)}>Trocar</Button></Inline>;
  }
  return (
    <Stack gap={1} align="stretch">
      <Input type="search" aria-label={rotulo} placeholder="Nome ou código da peça" value={termo} onChange={(e) => setTermo(e.target.value)} />
      {achadas.length > 0 && (
        <ul className="max-h-56 overflow-y-auto rounded-md border border-border">
          {achadas.map((p) => (
            <li key={p.variation_id}>
              <button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted" onClick={() => { setTermo(''); onEscolher(p); }}>{porTamanho ? p.nome : p.peca}</button>
            </li>
          ))}
        </ul>
      )}
      {termo.trim().length >= 2 && achadas.length === 0 && (
        <p className="text-xs text-muted-foreground">{visto?.termo !== termo.trim() ? 'Procurando...' : visto.falhou ? 'Não deu para procurar. Tente de novo.' : 'Nenhuma peça encontrada.'}</p>
      )}
    </Stack>
  );
}
