// Artefatos (UC-JUNICA-54, etapa 6): tudo o que a Jana terminou, o mais novo primeiro, com "Novo"
// até a pessoa abrir. Nesta etapa é o resultado de cada tarefa longa (a frase e as tabelas do cartão
// da tarefa); abre ao lado, com a planilha para baixar. Corrigir, Pedir uma mudança e as versões
// entram nas próximas partes: o charter não deixa mostrar botão do que ainda não existe.

import { router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { ResultadoDoTrabalhoLongo, type RelatorioDoTrabalhoLongo } from './motor';
import { baixarPlanilha } from './planilha';

export type ArtefatoDaJana = {
  id: number;
  titulo: string;
  /** ISO 8601; `null` não chega (só entra o que terminou), mas o tipo admite. */
  terminado_em: string | null;
  novo: boolean;
  relatorio: RelatorioDoTrabalhoLongo;
};

function quando(iso: string | null): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return `Terminado em ${d.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long' })}`;
}

function Artefato({ a, onVoltar }: { a: ArtefatoDaJana; onVoltar: () => void }) {
  return (
    <Stack gap={3} data-contract="jana-artefato">
      <Inline gap={2} wrap>
        <Button size="sm" variant="ghost" onClick={onVoltar}>
          <ArrowLeft className="h-4 w-4" aria-hidden /> Artefatos
        </Button>
      </Inline>
      <Stack gap={1}>
        <h3 className="text-base font-semibold">{a.titulo}</h3>
        <span className="text-xs text-muted-foreground">{quando(a.terminado_em)}</span>
      </Stack>
      <ResultadoDoTrabalhoLongo tarefa={{ id: a.id, trabalho_longo: { relatorio: a.relatorio, cancelado: false, pode_cancelar: false } }} />
      {a.relatorio.tabelas.length > 0 && (
        <Inline gap={2} wrap>
          <Button size="sm" variant="outline" onClick={() => baixarPlanilha(a.titulo, a.relatorio.tabelas)}>
            Baixar planilha
          </Button>
        </Inline>
      )}
    </Stack>
  );
}

export default function ArtefatosDaJana({ artefatos }: { artefatos: ArtefatoDaJana[] }) {
  const [abertoId, setAbertoId] = useState<number | null>(null);
  const aberto = artefatos.find((a) => a.id === abertoId) ?? null;

  const abrir = (a: ArtefatoDaJana) => {
    setAbertoId(a.id);
    if (a.novo) router.post(`/forja/motor/artefatos/${a.id}/aberto`, {}, { preserveScroll: true, preserveState: true });
  };

  if (aberto) return <Artefato a={aberto} onVoltar={() => setAbertoId(null)} />;

  return (
    <Stack gap={3} data-contract="jana-artefatos">
      <p className="text-sm text-muted-foreground">Tudo que a Jana terminou. Abra para ver o resultado.</p>
      {artefatos.length === 0 ? (
        <p className="text-sm text-muted-foreground">Ainda não tem nada pronto. Quando ela terminar uma tarefa, o resultado aparece aqui.</p>
      ) : (
        <ul aria-label="Artefatos" className="divide-y rounded-md border">
          {artefatos.map((a) => (
            <li key={a.id}>
              <button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted" onClick={() => abrir(a)}>
                <strong className="block font-medium">{a.titulo}</strong>
                <span className="block text-xs text-muted-foreground">
                  {a.novo && (
                    <Badge variant="info" className="mr-1.5">
                      Novo
                    </Badge>
                  )}
                  {quando(a.terminado_em)}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </Stack>
  );
}
