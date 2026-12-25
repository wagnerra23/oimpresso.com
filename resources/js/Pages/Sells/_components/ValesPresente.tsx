// Campo de vale-presente no pagamento da venda (chave `vale_presente`, UC-VLOJ-221). Ver valesPresente.ts.
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { enviarJson } from '@/Lib/enviarJson';
import type { ValeNaVenda } from './valesPresente';

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export default function ValesPresente({ vales, pagos, finalizada, onChange }: {
  vales: ValeNaVenda[]; pagos: number[]; finalizada: boolean; onChange: (vales: ValeNaVenda[]) => void;
}) {
  const [codigo, setCodigo] = useState('');
  const [erro, setErro] = useState('');
  const [buscando, setBuscando] = useState(false);

  async function usar() {
    if (!codigo.trim() || buscando) return;
    setBuscando(true); setErro('');
    const r = await enviarJson<ValeNaVenda>('/loja/vales-presente/saldo', { codigo });
    setBuscando(false);
    if (!r.ok) { setErro(Object.values(r.erros)[0] ?? ''); return; }
    if (vales.some((v) => v.codigo === r.dados.codigo)) { setErro('Este vale já está na venda.'); return; }
    onChange([...vales, { codigo: r.dados.codigo, saldo: r.dados.saldo }]);
    setCodigo('');
  }

  return (
    <Stack gap={2} align="stretch" className="rounded-md border border-border p-3" data-testid="vales-presente">
      <Label htmlFor="vale_presente">Vale-presente</Label>
      {vales.map((v, i) => (
        <Inline key={v.codigo} gap={2} justify="between" wrap className="text-sm">
          <span>
            Vale final {v.codigo.slice(-4)}: paga <strong className="tabular-nums">{brl(pagos[i] ?? 0)}</strong>
            <span className="text-muted-foreground">, sobram {brl(v.saldo - (pagos[i] ?? 0))} para a próxima compra</span>
          </span>
          <Button type="button" variant="ghost" size="sm" aria-label={`Tirar o vale final ${v.codigo.slice(-4)}`} onClick={() => onChange(vales.filter((x) => x !== v))}>Tirar</Button>
        </Inline>
      ))}
      <Inline gap={2} wrap>
        <Input
          id="vale_presente" className="max-w-xs font-mono" autoComplete="off" placeholder="VP-0000-0000-0000" value={codigo} onChange={(e) => setCodigo(e.target.value)}
          onKeyDown={(e) => { if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey) { e.preventDefault(); void usar(); } }}
        />
        <Button type="button" variant="outline" size="sm" disabled={!codigo.trim() || buscando} onClick={() => void usar()}>{buscando ? 'Conferindo…' : 'Usar vale'}</Button>
      </Inline>
      {erro && <p role="alert" className="text-xs text-destructive">{erro}</p>}
      {vales.length > 0 && !finalizada && <p role="alert" className="text-xs text-destructive">O vale só paga venda finalizada. Tire o vale para salvar assim.</p>}
    </Stack>
  );
}
