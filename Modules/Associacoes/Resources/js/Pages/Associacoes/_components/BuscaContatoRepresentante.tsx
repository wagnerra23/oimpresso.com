// Escolher o contato do núcleo que representa a associação (`representante_contact_id`) na ficha
// (UC-ASSOC-09). A busca é no servidor, só nos contatos desta empresa, com celular mascarado.
import { useEffect, useState } from 'react';
import { Search, X } from 'lucide-react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

interface Contato { id: number; nome: string; telefone: string }

export default function BuscaContatoRepresentante({ fichaId, valor, nome, travado, onEscolher }: {
  fichaId: number; valor: number | null; nome: string | null; travado: boolean; onEscolher: (c: { id: number; nome: string } | null) => void;
}) {
  const [q, setQ] = useState('');
  const [lista, setLista] = useState<Contato[]>([]);
  useEffect(() => {
    if (q.trim().length < 3) { setLista([]); return; }
    const ctl = new AbortController();
    const t = window.setTimeout(() => {
      fetch(`/associacoes/${fichaId}/contatos-representante?q=${encodeURIComponent(q.trim())}`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: ctl.signal })
        .then((r) => (r.ok ? r.json() : { contatos: [] }))
        .then((j: { contatos?: Contato[] }) => setLista(j.contatos ?? []))
        .catch(() => undefined);
    }, 300);
    return () => { window.clearTimeout(t); ctl.abort(); };
  }, [q, fichaId]);

  return (
    <Stack gap={2} data-contract="representante-contato">
      <Label htmlFor="assoc-rep-busca">Contato que representa a associação</Label>
      {valor !== null ? (
        <Inline gap={2}>
          <Text size="sm" weight="medium">{nome ?? `Contato ${valor}`}</Text>
          {!travado && <Button type="button" variant="ghost" size="sm" onClick={() => onEscolher(null)}><X className="size-4" aria-hidden />Trocar</Button>}
        </Inline>
      ) : travado ? (
        <Text size="sm" tone="muted">Nenhum contato escolhido.</Text>
      ) : (
        <>
          <Inline gap={2}>
            <Search className="size-4 text-muted-foreground" aria-hidden />
            <Input id="assoc-rep-busca" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome ou celular (3 letras ou mais)" />
          </Inline>
          {lista.length > 0 && (
            <ul className="max-h-48 overflow-y-auto rounded-md border border-border">
              {lista.map((c) => (
                <li key={c.id}>
                  <button type="button" className="min-h-11 w-full px-3 text-left text-sm hover:bg-muted" onClick={() => { onEscolher({ id: c.id, nome: c.nome }); setQ(''); }}>
                    {c.nome} <span className="text-muted-foreground">{c.telefone}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
    </Stack>
  );
}
