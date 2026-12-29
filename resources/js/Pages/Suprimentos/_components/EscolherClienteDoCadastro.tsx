// Escolher um cliente pelo nome, celular ou código. A busca é a mesma da venda (`/contacts/customers`), que já confere
// empresa e permissão; o servidor confere de novo ao gravar.
import { useEffect, useState } from 'react';
import { X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

interface Cliente { id: number; label: string }

export default function EscolherClienteDoCadastro({ id, valor, onChange }: { id: string; valor: Cliente | null; onChange: (c: Cliente | null) => void }) {
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<Cliente[]>([]);
  const [visto, setVisto] = useState<{ termo: string; falhou: boolean } | null>(null); // a última busca que respondeu
  const termo = busca.trim();

  useEffect(() => {
    if (valor || termo.length < 2) { setAchados([]); return; }
    let vale = true;
    const t = setTimeout(() => {
      fetch(`/contacts/customers?${new URLSearchParams({ q: termo })}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? (r.json() as Promise<{ id: number; text: string }[]>) : Promise.reject(new Error(String(r.status)))))
        .then((j) => { if (vale) { setAchados(j.slice(0, 15).map((c) => ({ id: c.id, label: c.text }))); setVisto({ termo, falhou: false }); } })
        .catch(() => { if (vale) { setAchados([]); setVisto({ termo, falhou: true }); } });
    }, 250);
    return () => { vale = false; clearTimeout(t); };
  }, [termo, valor]);

  if (valor) {
    return (
      <Button type="button" variant="outline" className="w-full justify-between" aria-label={`Trocar ${valor.label}`} onClick={() => onChange(null)}>
        {valor.label} <X className="h-4 w-4" />
      </Button>
    );
  }

  return (
    <>
      <Input id={id} type="search" autoComplete="off" placeholder="Nome, celular ou código" value={busca} onChange={(e) => setBusca(e.target.value)} />
      {achados.length > 0 && (
        <ul className="mt-1 max-h-40 overflow-y-auto rounded-md border border-border" aria-label="Clientes encontrados">
          {achados.map((c) => (
            <li key={c.id}><button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted" onClick={() => { onChange(c); setBusca(''); }}>{c.label}</button></li>
          ))}
        </ul>
      )}
      {termo.length >= 2 && achados.length === 0 && (
        <p className="mt-1 text-xs text-muted-foreground">{visto?.termo !== termo ? 'Procurando...' : visto.falhou ? 'Não deu para procurar. Tente de novo.' : 'Nenhum cliente com esse nome.'}</p>
      )}
    </>
  );
}
