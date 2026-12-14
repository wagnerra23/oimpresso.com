// Lembretes, rotinas e vigias que o dono pediu ao gerente na conversa ("me lembra sexta de ligar
// pro fornecedor", "todo dia 5 me mostra quem está devendo", "avisa se a lona baixar de 10 rolos").
// Aqui só se pausa, retoma e apaga; vigia com nome ambíguo espera o dono escolher o certo.
// O aviso aparece em "Tarefas do gerente" e, com "Avisos no meu WhatsApp" ligado, no celular.

import { router } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import { ROTULO_TIPO_ROTINA, type RotinaDoDono } from './tipos';

const ROTULO_ESTADO: Record<RotinaDoDono['estado'], string> = {
  ativa: 'Ativo',
  pausada: 'Pausado',
  confirmar: 'Escolha o nome',
  concluida: 'Já avisei',
};

function Linha({ r }: { r: RotinaDoDono }) {
  const base = `/forja/motor/gerente/rotinas/${r.id}`;
  const post = (acao: string, dados: Record<string, number> = {}) => router.post(`${base}/${acao}`, dados, { preserveScroll: true });
  const apagar = () => router.delete(base, { preserveScroll: true });
  const quando =
    r.tipo === 'vigia'
      ? r.agora
        ? `Agora: ${r.agora}`
        : null
      : r.estado === 'concluida'
        ? r.ultimo_em && `Avisei em ${r.ultimo_em}`
        : r.proximo_em && `Próxima vez: ${r.proximo_em}`;

  return (
    <li data-testid={`motor-rotina-${r.id}`} className="py-2">
      <Stack gap={1}>
        <Inline gap={2} wrap justify="between">
          <Inline gap={2} wrap>
            <Badge variant="neutral">{ROTULO_TIPO_ROTINA[r.tipo]}</Badge>
            <span>{r.tipo === 'vigia' ? r.descricao : `${r.descricao}: ${r.texto}`}</span>
          </Inline>
          <Badge variant={r.estado === 'confirmar' ? 'warning' : r.estado === 'ativa' ? 'success' : 'neutral'}>{ROTULO_ESTADO[r.estado]}</Badge>
        </Inline>
        {quando && <p className="text-xs text-muted-foreground">{quando}</p>}
        {r.estado === 'confirmar' && (
          <Stack gap={1} data-contract="vigia-escolher">
            <p className="text-xs">Achei mais de um com esse nome. Qual é o certo?</p>
            <Inline gap={2} wrap>
              {r.candidatos.map((c) => (
                <Button key={c.id} size="sm" variant="outline" onClick={() => post('confirmar', { escolha: c.id })}>
                  {c.nome}
                </Button>
              ))}
            </Inline>
          </Stack>
        )}
        <Inline gap={2} wrap>
          {r.estado === 'ativa' && (
            <Button size="sm" variant="ghost" onClick={() => post('pausar')}>
              Pausar
            </Button>
          )}
          {r.estado === 'pausada' && (
            <Button size="sm" variant="outline" onClick={() => post('retomar')}>
              Retomar
            </Button>
          )}
          <Button size="sm" variant="ghost" onClick={apagar}>
            Apagar
          </Button>
        </Inline>
      </Stack>
    </li>
  );
}

export default function RotinasDoDono({ rotinas }: { rotinas: RotinaDoDono[] }) {
  return (
    <Card data-contract="rotinas-do-dono" className="mt-8">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Lembretes, rotinas e vigias</CardTitle>
      </CardHeader>
      <CardContent className="text-sm">
        {rotinas.length === 0 ? (
          <p className="text-xs text-muted-foreground">
            Nenhum. Peça na conversa: "me lembra sexta de ligar pro fornecedor", "todo dia 5 me mostra quem está devendo" ou
            "avisa se a lona baixar de 10 rolos".
          </p>
        ) : (
          <ul className="divide-y divide-border">
            {rotinas.map((r) => (
              <Linha key={r.id} r={r} />
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}
