// A sacola do cliente: passar peça, ver o preço, pedir para tirar. O leitor de código digita e dá Enter no campo.
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { brl } from '../../_shared/texto';
import type { Estado } from './terminal';

interface Props { estado: Estado; ocupado: boolean; onLer: (codigo: string) => void; onTirar: (variacao: number, manter: boolean) => void; onFechar: () => void; onDesistir: () => void }

export default function Sacola({ estado, ocupado, onLer, onTirar, onFechar, onDesistir }: Props) {
  const [codigo, setCodigo] = useState('');
  const campo = useRef<HTMLInputElement>(null);
  const esperando = estado.itens.some((i) => i.tirar);
  // O campo fica sempre pronto para o leitor, mesmo depois de tocar na tela.
  useEffect(() => { if (!ocupado) campo.current?.focus(); }, [ocupado, estado]);
  const vazia = estado.itens.length === 0;

  return (
    <Stack gap={6} align="stretch">
      <form onSubmit={(e) => { e.preventDefault(); if (codigo.trim()) onLer(codigo.trim()); setCodigo(''); }}>
        <Stack gap={2} align="stretch">
          <Label htmlFor="auto-codigo" className="text-xl">{vazia ? 'Passe a etiqueta da primeira peça no leitor' : 'Passe a próxima peça'}</Label>
          <Inline gap={2}>
            <Input id="auto-codigo" ref={campo} className="h-14 text-xl" autoComplete="off" placeholder="Ou digite o código da etiqueta" value={codigo} onChange={(e) => setCodigo(e.target.value)} />
            <Button type="submit" className="h-14 text-lg" variant="outline" disabled={codigo.trim() === ''}>Incluir</Button>
          </Inline>
        </Stack>
      </form>
      {!vazia && (
        <>
          <ul className="divide-y divide-border rounded-lg border border-border" aria-label="Suas peças">
            {estado.itens.map((i) => (
              <li key={i.variation_id} className="p-4">
                <Inline gap={3} justify="between" wrap>
                  <Stack gap={0} align="start">
                    <span className="text-lg font-medium">{i.quantidade > 1 ? `${i.quantidade} x ` : ''}{i.nome}</span>
                    {i.preco < i.cheio && <span className="text-base text-muted-foreground">de <s>{brl(i.cheio)}</s> por {brl(i.preco)}</span>}
                    {i.tirar && <span role="status" className="text-base">Esperando a atendente liberar.</span>}
                  </Stack>
                  <Inline gap={3}>
                    <span className="text-lg tabular-nums">{brl(i.total)}</span>
                    <Button variant="ghost" className="h-12 text-base" disabled={ocupado} aria-label={i.tirar ? `Ficar com ${i.nome}` : `Tirar ${i.nome}`} onClick={() => onTirar(i.variation_id, i.tirar)}>{i.tirar ? 'Ficar com ela' : i.quantidade > 1 ? 'Tirar uma' : 'Tirar'}</Button>
                  </Inline>
                </Inline>
              </li>
            ))}
          </ul>
          <Inline gap={3} justify="between" wrap>
            <span className="text-2xl font-semibold tabular-nums" role="status">{estado.pecas} {estado.pecas === 1 ? 'peça' : 'peças'}: {brl(estado.total)}</span>
            <Inline gap={2} wrap>
              <Button variant="ghost" className="h-14 text-lg" disabled={ocupado} onClick={onDesistir}>Desistir</Button>
              <Button className="h-14 px-8 text-lg" disabled={ocupado || esperando} onClick={onFechar}>Terminei</Button>
            </Inline>
          </Inline>
        </>
      )}
    </Stack>
  );
}
