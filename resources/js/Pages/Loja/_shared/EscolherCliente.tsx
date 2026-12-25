// Escolher o cliente pelo nome ou código. `url` é a busca da própria tela (responde `revendedores`).
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';

export interface ClienteEscolhido { id: number; nome: string }

export default function EscolherCliente({ url, valor, onChange, rotulo = 'Cliente' }: { url: string; valor: ClienteEscolhido | null; onChange: (c: ClienteEscolhido | null) => void; rotulo?: string }) {
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<ClienteEscolhido[]>([]);
  const [visto, setVisto] = useState<{ termo: string; falhou: boolean } | null>(null); // a última busca que respondeu
  useEffect(() => {
    if (valor || busca.trim().length < 2) { setAchados([]); return; }
    let vale = true;
    const t = setTimeout(() => {
      fetch(`${url}?q=${encodeURIComponent(busca.trim())}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? (r.json() as Promise<{ revendedores: ClienteEscolhido[] }>) : Promise.reject(new Error(String(r.status)))))
        .then((j) => { if (vale) { setAchados(j.revendedores); setVisto({ termo: busca.trim(), falhou: false }); } })
        .catch(() => { if (vale) { setAchados([]); setVisto({ termo: busca.trim(), falhou: true }); } });
    }, 250);
    return () => { vale = false; clearTimeout(t); };
  }, [busca, url, valor]);

  return (
    <Stack gap={1} align="stretch">
      <Label htmlFor="escolher-cliente">{rotulo}</Label>
      {valor ? (
        <Inline gap={2} justify="between" className="rounded-md border border-border px-3 py-1">
          <strong className="text-sm">{valor.nome}</strong>
          <Button type="button" variant="ghost" size="sm" onClick={() => onChange(null)}>Trocar</Button>
        </Inline>
      ) : (
        <>
          <Input id="escolher-cliente" type="search" autoComplete="off" placeholder="Nome ou código" value={busca} onChange={(e) => setBusca(e.target.value)} />
          {achados.length > 0 && (
            <ul className="max-h-40 overflow-y-auto rounded-md border border-border" aria-label="Clientes encontrados">
              {achados.map((c) => (
                <li key={c.id}><button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted" onClick={() => { onChange({ id: c.id, nome: c.nome }); setBusca(''); }}>{c.nome}</button></li>
              ))}
            </ul>
          )}
          {busca.trim().length >= 2 && achados.length === 0 && (
            <p className="text-xs text-muted-foreground">{visto?.termo !== busca.trim() ? 'Procurando...' : visto.falhou ? 'Não deu para procurar. Tente de novo.' : 'Nenhum cliente com esse nome.'}</p>
          )}
        </>
      )}
    </Stack>
  );
}
