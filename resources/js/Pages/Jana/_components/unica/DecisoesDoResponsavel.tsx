// A conversa de quem o dono escolheu para responder por uma área (ADR 0506, UC-JUNICA-85; protótipo
// jana-unica-page.jsx, "Ver como a Eliana vê"). Uma decisão por vez, só das áreas dela, com o mesmo
// cartão do dono: mesma rota de decidir, que confere a área no servidor.

import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Decisao, Fala } from './DecisaoNaConversa';
import type { RegistroLigado } from './motor';
import { aberturaDoResponsavel, juntarAreas, type ParteDoResponsavel } from './parteDoResponsavel';

export default function DecisoesDoResponsavel({
  dados,
  enviadas,
  onAbrirFicha,
  escolhida = null,
}: {
  dados: ParteDoResponsavel;
  /** Mensagens mandadas nesta visita: a abertura só aparece antes da primeira. */
  enviadas: number;
  onAbrirFicha: (r: RegistroLigado) => void;
  /** A decisão tocada na lista de assuntos (UC-JUNICA-89). */
  escolhida?: { id: number } | null;
}) {
  const { auth } = usePage<{ auth?: { user?: { name?: string } | null } }>().props;
  const nome = (auth?.user?.name ?? '').trim().split(/\s+/)[0] ?? '';
  const total = dados.propostas.length;
  // A frase de abertura não muda enquanto a pessoa decide.
  const [inicio] = useState(() => aberturaDoResponsavel(nome, total));
  const atual = dados.propostas.find((c) => c.id === escolhida?.id) ?? dados.propostas[0];
  const faltam = total - 1;

  return (
    <div data-contract="jana-fala-do-responsavel">
      {enviadas === 0 && (
        <Fala>
          <p>{inicio}</p>
          <p className="-mt-1 text-[length:var(--fs-3)] text-muted-foreground">
            Você responde por {juntarAreas(dados.areas)}. O resto fica com o dono da empresa.
          </p>
        </Fala>
      )}
      {atual && (
        <Fala>
          <Decisao
            key={`${atual.id}:${atual.mensagem?.hash ?? ''}`}
            c={atual}
            envioLigado={dados.envioLigado}
            emPausa={dados.emPausa}
            motivos={dados.motivosRecusa}
            resta={faltam > 0 ? `Depois desta, ${faltam === 1 ? 'falta 1' : `faltam ${faltam}`}.` : 'É a última por agora.'}
            onAbrirFicha={onAbrirFicha}
            // A rota de decidir volta para a tela, que relê esta parte: o cartão decidido some sozinho.
            onAprovado={() => undefined}
          />
        </Fala>
      )}
    </div>
  );
}
