// Onda E (2026-12-14) · custo-hora da pessoa, uma linha por colaborador (UC-PCPOS-02). Saiu de Postos/Index.tsx para
// ser medido em teste: enquanto salva o botão diz "Salvando…" e não aceita outro clique; o erro do servidor
// (`ColaboradorCustoController`, regra UC-PCCH-*) aparece na linha e marca o campo inválido.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Inline } from '@/Components/layout';

export interface Colaborador { id: number; nome: string; custo_hora: string | null }

export default function CustoPessoa({ c }: { c: Colaborador }) {
  const [valor, setValor] = useState(c.custo_hora ?? '');
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const salvar = () => router.put(`/producao/colaboradores/${c.id}/custo-hora`, { custo_hora: valor.trim().replace(',', '.') }, {
    preserveScroll: true,
    // 'errors': sem isso a página era refeita ao voltar o erro e a mensagem desta linha sumia antes de aparecer.
    preserveState: 'errors',
    onStart: () => { setSalvando(true); setErro(null); },
    onError: (e) => setErro(e.custo_hora ?? e.user_id ?? 'Não foi possível salvar.'),
    onFinish: () => setSalvando(false),
  });
  return (
    <li>
      <Inline gap={3} wrap><span className="min-w-0 flex-1 text-sm">{c.nome}</span>
        <div className="w-28 shrink-0"><Input inputMode="decimal" aria-label={`Custo-hora de ${c.nome}`} aria-invalid={erro ? true : undefined} value={valor} onChange={(e) => setValor(e.target.value)} /></div>
        <Button size="sm" variant="outline" onClick={salvar} disabled={salvando || !valor.trim()}>{salvando ? 'Salvando…' : 'Salvar'}</Button></Inline>
      {erro && <p className="text-xs text-destructive" role="alert">{erro}</p>}
    </li>
  );
}
