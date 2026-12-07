// @memcofre
//   tela: /paciente/{token}/saude/exercicios
//   module: NucleoPaciente
//   stories: US-ASSOC-040 (Meus exercícios · UC-AMB-40)
//   permissao: pública (sem login) — link + PIN + teleatendimento, business assinado no token
//
// Meus exercícios: só o que o fisioterapeuta prescreveu (programa ativo, pelo contrato FonteDeSaudeDoApp).
// Em dia ruim (crise ou dor alta registradas hoje, ou "Hoje está difícil"), mostra a versão leve que o
// PROFISSIONAL escreveu; sem ela, só "fale com o fisioterapeuta" — o app não inventa nem corrige treino
// (ADR 0487 item 5). A câmera que conta repetições ainda não existe no app (bullet em backlog).
import { useState } from 'react';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { MolduraSaude } from './_components/MolduraSaude';
import type { DestinoDaBarra } from '../_components/Hoje';

interface Item {
  id: number;
  nome: string | null;
  passos: string[];
  cuidados: string[];
  series: number | null;
  repeticoes: number | null;
  segurar_s: number | null;
  vezes_ao_dia: number;
  observacao: string | null;
}

interface Programa {
  origem: string;
  itens: Item[];
  leve: string[];
  dia_ruim: boolean;
  instrucao_pare: string | null;
}

interface Props {
  token: string;
  /** Barra de baixo do associado (fluxo único); null para o paciente só da clínica. */
  barra?: DestinoDaBarra[] | null;
  programa: Programa | null;
}

function dose(i: Item): string {
  const partes: string[] = [];
  if (i.series) partes.push(`${i.series} séries`);
  if (i.repeticoes) partes.push(`${i.repeticoes} vezes`);
  if (i.segurar_s) partes.push(`segure ${i.segurar_s} segundos`);
  if (i.vezes_ao_dia > 1) partes.push(`${i.vezes_ao_dia} vezes ao dia`);

  return partes.join(' · ');
}

export default function Exercicios({ token, programa, barra }: Props) {
  const [diaRuim, setDiaRuim] = useState<boolean>(programa?.dia_ruim ?? false);

  if (programa === null) {
    return (
      <MolduraSaude titulo="Meus exercícios" token={token} barra={barra} ativo="exercicios">
        <p className="text-base text-muted-foreground" data-testid="sem-programa">
          Você ainda não tem exercícios passados por um fisioterapeuta. Quando ele montar o seu programa, ele aparece aqui.
        </p>
      </MolduraSaude>
    );
  }

  return (
    <MolduraSaude titulo="Meus exercícios" token={token} barra={barra} ativo="exercicios">
      <Button
        type="button"
        variant={diaRuim ? 'default' : 'outline'}
        className="min-h-11 text-base"
        aria-pressed={diaRuim}
        onClick={() => setDiaRuim((v) => !v)}
      >
        {diaRuim ? 'Voltar ao programa de sempre' : 'Hoje está difícil'}
      </Button>

      {diaRuim ? (
        <Stack gap={3} data-testid="versao-leve">
          <h2 className="text-lg font-semibold">Versão leve para hoje</h2>
          {programa.leve.length > 0 ? (
            <ol className="list-decimal space-y-2 pl-6 text-base">
              {programa.leve.map((l, i) => <li key={i}>{l}</li>)}
            </ol>
          ) : (
            <p className="text-base">Seu fisioterapeuta não deixou uma versão leve. Fale com ele antes de fazer os exercícios hoje.</p>
          )}
          {programa.instrucao_pare && <p className="rounded-md border p-3 text-base">{programa.instrucao_pare}</p>}
        </Stack>
      ) : (
        <Stack gap={4} data-testid="programa">
          {programa.itens.map((i) => (
            <Stack key={i.id} gap={2} className="rounded-lg border p-4">
              <h2 className="text-lg font-semibold">{i.nome ?? 'Exercício'}</h2>
              {dose(i) && <p className="text-base text-muted-foreground">{dose(i)}</p>}
              {i.passos.length > 0 && (
                <ol className="list-decimal space-y-1 pl-6 text-base">
                  {i.passos.map((p, k) => <li key={k}>{p}</li>)}
                </ol>
              )}
              {i.cuidados.length > 0 && <p className="text-base">Cuidado: {i.cuidados.join(' · ')}</p>}
              {i.observacao && <p className="text-base">{i.observacao}</p>}
            </Stack>
          ))}
          {programa.instrucao_pare && <p className="text-base text-muted-foreground">Se doer muito: {programa.instrucao_pare}</p>}
        </Stack>
      )}
    </MolduraSaude>
  );
}
