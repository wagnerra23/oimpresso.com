// "Seu jeito de escrever" (onda C do gerente de gabinete, US-FORJA-016).
//
// O gerente aprende sozinho com as edições que o dono faz no texto dos cartões (cobrança, lembrete,
// recado a fornecedor, funcionário ou parceiro): saudação, despedida, tratamento, tamanho, emoji,
// exclamação, frases que ele corta e frases que ele acrescenta. Um traço só entra depois de 3 edições
// que concordam. Aqui o dono vê, em palavras simples, o que foi aprendido e quantas edições ensinaram
// cada traço; pode esquecer um traço ou recomeçar tudo. A linha de baixo mostra se ele está editando
// menos com o tempo.
//
// Os dados vêm em `jeito` (props da página), só para o dono: para os outros vem null e a seção some.
// O texto do cartão continua sempre visível e editável; nada sai sem a aprovação dele.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

export type TracoDoJeito = { id: number; texto: string; edicoes: number; observadas: number; confianca: number };

export type JeitoDoDono = {
  tipos: { tipo: string; rotulo: string; tracos: TracoDoJeito[] }[];
  edicoes: number;
  aprovacoes: number;
  tendencia: { texto: string; suficiente: boolean; recente: number | null; anterior: number | null };
};

function quantas(t: TracoDoJeito): string {
  const ensinou = t.edicoes === 1 ? '1 edição' : `${t.edicoes} edições`;
  return t.observadas > t.edicoes ? `${ensinou} de ${t.observadas}` : ensinou;
}

export default function JeitoDeEscrever() {
  const props = usePage().props as { jeito?: JeitoDoDono | null; errors?: Record<string, string> };
  const jeito = props.jeito;
  const [ocupado, setOcupado] = useState<number | 'tudo' | null>(null);
  const [confirmar, setConfirmar] = useState(false);
  if (!jeito) return null;

  const esquecer = (id: number) => {
    setOcupado(id);
    router.post(`/forja/motor/jeito/${id}/esquecer`, {}, { preserveScroll: true, onFinish: () => setOcupado(null) });
  };
  const recomecar = () => {
    setOcupado('tudo');
    router.post('/forja/motor/jeito/recomecar', {}, {
      preserveScroll: true,
      onFinish: () => {
        setOcupado(null);
        setConfirmar(false);
      },
    });
  };
  const aprendidos = jeito.tipos.reduce((n, t) => n + t.tracos.length, 0);

  return (
    <Card data-contract="jeito-de-escrever" className="mt-8">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Seu jeito de escrever</CardTitle>
      </CardHeader>
      <CardContent className="text-sm">
        <Stack gap={3}>
          {aprendidos === 0 ? (
            <Text size="xs" tone="muted">
              {jeito.edicoes === 0
                ? 'Ainda nada. Quando você edita o texto de um cartão antes de aprovar, o gerente aprende o seu jeito e os próximos rascunhos já saem assim.'
                : 'Ainda aprendendo: um jeito só vale depois de 3 edições suas que concordam.'}
            </Text>
          ) : (
            jeito.tipos.map((tipo) => (
              <Stack key={tipo.tipo} gap={1} data-testid={`motor-jeito-${tipo.tipo}`}>
                <Text size="xs" weight="medium">
                  {tipo.rotulo}
                </Text>
                <ul className="divide-y divide-border">
                  {tipo.tracos.map((t) => (
                    <li key={t.id} className="py-1">
                      <Inline justify="between" gap={2} wrap>
                        <span>
                          {t.texto}
                          <span className="text-xs text-muted-foreground"> · aprendido com {quantas(t)}</span>
                        </span>
                        <Button size="sm" variant="ghost" disabled={ocupado !== null} onClick={() => esquecer(t.id)}>
                          Esquecer
                        </Button>
                      </Inline>
                    </li>
                  ))}
                </ul>
              </Stack>
            ))
          )}

          <Text size="xs" tone="muted" data-contract="jeito-tendencia">
            {jeito.tendencia.texto}
          </Text>

          {props.errors?.jeito && (
            <Text size="xs" tone="destructive">
              {props.errors.jeito}
            </Text>
          )}

          {aprendidos > 0 && (
            <Inline gap={2} wrap>
              {confirmar ? (
                <>
                  <Text size="xs">O gerente volta ao jeito padrão e esquece tudo o que aprendeu. Recomeçar?</Text>
                  <Button size="sm" variant="outline" disabled={ocupado !== null} onClick={recomecar}>
                    Sim, recomeçar
                  </Button>
                  <Button size="sm" variant="ghost" onClick={() => setConfirmar(false)}>
                    Não
                  </Button>
                </>
              ) : (
                <Button size="sm" variant="ghost" onClick={() => setConfirmar(true)}>
                  Recomeçar tudo
                </Button>
              )}
            </Inline>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
