// As regras do dono por cliente: "não cobrar" e o tom da mensagem. Ver e tirar.
// Para criar: no cartão do cliente ("Regras para ...") ou na conversa ("não cobra mais o João").

import { router } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { ROTULO_TOM, type RegraCliente } from './tipos';

export default function RegrasDoDono({ regras }: { regras: RegraCliente[] }) {
  const remover = (id: number) => router.delete(`/forja/motor/regras-cliente/${id}`, { preserveScroll: true });

  return (
    <Card data-contract="regras-do-dono" className="mt-8">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Suas regras por cliente</CardTitle>
      </CardHeader>
      <CardContent className="space-y-2 text-sm">
        {regras.length === 0 ? (
          <p className="text-xs text-muted-foreground">
            Nenhuma regra. Crie no cartão do cliente, em "Ver detalhes", ou diga na conversa: "não cobra mais o João".
          </p>
        ) : (
          <ul className="divide-y divide-border">
            {regras.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <span className="flex items-center gap-2">
                  <span>{r.cliente}</span>
                  {r.tipo === 'nao_cobrar' ? (
                    <Badge variant="warning">Não cobrar</Badge>
                  ) : (
                    <Badge variant="neutral">Tom {(ROTULO_TOM[r.valor ?? ''] ?? r.valor ?? '').toLowerCase()}</Badge>
                  )}
                </span>
                <Button size="sm" variant="ghost" onClick={() => remover(r.id)}>
                  Tirar a regra
                </Button>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}
