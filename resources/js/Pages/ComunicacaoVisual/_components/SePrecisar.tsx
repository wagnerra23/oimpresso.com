/**
 * O que a empresa ligou e esta OS ainda não usa (UC-CVFIC-15): em vez de um cartão vazio para cada função, um botão que abre
 * o cartão. Assim que algo é registrado, o cartão passa para o lugar dele na ficha.
 */
import { useState, type ReactNode } from 'react';

import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline } from '@/Components/layout';

export interface Bloco { id: string; nome: string; vazio: boolean; no: ReactNode }

export function SePrecisar({ blocos }: { blocos: Bloco[] }) {
  const [abertos, setAbertos] = useState<string[]>([]);
  if (blocos.length === 0) return null;
  return (
    <>
      <Card data-contract="se-precisar">
        <CardHeader><CardTitle className="text-sm font-medium">Se precisar nesta OS</CardTitle></CardHeader>
        <CardContent>
          <Inline wrap gap={2}>
            {blocos.map((b) => {
              const aberto = abertos.includes(b.id);
              return <Button key={b.id} type="button" size="sm" variant={aberto ? 'secondary' : 'outline'} aria-expanded={aberto} aria-controls={`bloco-${b.id}`} onClick={() => setAbertos(aberto ? abertos.filter((x) => x !== b.id) : [...abertos, b.id])}>{b.nome}</Button>;
            })}
          </Inline>
        </CardContent>
      </Card>
      {blocos.map((b) => <div key={b.id} id={`bloco-${b.id}`} hidden={!abertos.includes(b.id)}>{b.no}</div>)}
    </>
  );
}
