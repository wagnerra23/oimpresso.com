// US-RB-072 — escolher um cliente dentro de uma ação do contrato (quem paga, revenda). A busca é a da Nova assinatura:
// só a empresa da sessão, com o limite de buscas por minuto do servidor.

import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Inline } from '@/Components/layout';
import { chamar } from './contrato';

interface Achado { id: number; name: string | null }

export default function BuscaDoCliente({ id, valor, nome, onChange }: { id: string; valor: number | null; nome: string | null; onChange: (v: number | null) => void }) {
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<Achado[] | null>(null);
  const [rotulo, setRotulo] = useState(nome);

  useEffect(() => {
    if (busca.trim().length < 2) { setAchados(null); return; }
    let vale = true;
    const t = setTimeout(() => {
      void chamar<{ contacts: Achado[] }>(`contacts/search?q=${encodeURIComponent(busca.trim())}`).then((r) => { if (vale) setAchados(r.ok ? (r.dados?.contacts ?? []) : []); });
    }, 300);
    return () => { vale = false; clearTimeout(t); };
  }, [busca]);

  if (valor !== null) {
    return (
      <Inline gap={2} className="justify-between rounded-md border border-border px-3 py-1.5 text-sm">
        <span id={id}>{rotulo ?? 'Cliente escolhido'}</span>
        <Button type="button" size="sm" variant="ghost" className="h-6 px-2 text-xs" onClick={() => { onChange(null); setBusca(''); }}>Tirar</Button>
      </Inline>
    );
  }
  return (
    <div>
      <Input id={id} value={busca} placeholder="Nome, CPF ou CNPJ" autoComplete="off" onChange={(e) => setBusca(e.target.value)} />
      {achados && (
        <ul className="mt-1 rounded-md border border-border bg-card text-sm" aria-label="Clientes achados">
          {achados.length === 0 && <li className="px-3 py-1.5 text-muted-foreground">Nenhum cliente com esse nome.</li>}
          {achados.map((a) => (
            <li key={a.id}>
              <button type="button" className="w-full px-3 py-1.5 text-left hover:bg-muted" onClick={() => { setRotulo(a.name ?? 'Cliente achado'); onChange(a.id); setAchados(null); }}>{a.name ?? 'Cliente achado'}</button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
