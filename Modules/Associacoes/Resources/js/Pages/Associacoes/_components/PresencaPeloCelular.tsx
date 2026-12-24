// Presença pelo celular no encontro (US-ASSOC-012 · UC-ASSOCA-08): a pessoa da associação toca "+" a
// cada pessoa que chega. Só o número muda — ninguém digita nome. Alvos de 44 px.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Minus, Plus } from 'lucide-react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

export default function PresencaPeloCelular({ id, presentes, titulo }: { id: number; presentes: number; titulo: string }) {
  const [n, setN] = useState(presentes);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState(false);
  const marcar = async (delta: 1 | -1) => {
    setOcupado(true);
    setErro(false);
    try {
      const res = await fetch(`/associacoes/atividades/${id}/presenca`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ delta }),
      });
      const j = (await res.json().catch(() => ({}))) as { presentes?: number };
      if (res.ok && typeof j.presentes === 'number') {
        setN(j.presentes);
        router.reload({ only: ['painel'] });
      } else {
        setErro(true);
      }
    } catch {
      setErro(true);
    } finally {
      setOcupado(false);
    }
  };
  return (
    <Stack gap={0} align="end"><Inline gap={1} justify="end" data-contract="presenca">
      <Button type="button" variant="ghost" size="icon" className="size-11" disabled={ocupado || n === 0} aria-label={`Tirar uma presença de ${titulo}`} onClick={() => marcar(-1)}><Minus className="size-4" /></Button>
      <span className="min-w-8 text-center font-mono tabular-nums" aria-live="polite">{n}</span>
      <Button type="button" variant="outline" size="icon" className="size-11" disabled={ocupado} aria-label={`Marcar mais uma presença em ${titulo}`} onClick={() => marcar(1)}><Plus className="size-4" /></Button>
    </Inline>{erro && <Text size="xs" tone="destructive" role="alert">Não gravou. Toque de novo.</Text>}</Stack>
  );
}
