// A conversa de quem o dono escolheu para responder por uma área (ADR 0506, UC-JUNICA-85; protótipo
// jana-unica-page.jsx, "Ver como a Eliana vê"). Uma decisão por vez, só das áreas dela, com o mesmo
// cartão do dono: mesma rota de decidir, que confere a área no servidor.

import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { CARTAO, Decisao, Fala } from './DecisaoNaConversa';
import type { RegistroLigado } from './motor';
import { tituloSemValor } from './tituloDoCartao';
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
  // Tocada na lista, a que ela já decidiu aparece só para ler: trazer de volta é do dono.
  const passada = dados.decididas?.find((c) => c.id === escolhida?.id);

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
      {passada && (
        <Fala>
          <div data-contract="jana-decisao-passada" className={CARTAO}>
            <h2 className="text-lg font-semibold">{tituloSemValor(passada.titulo)}</h2>
            <p className="text-[length:var(--fs-4)] text-muted-foreground">
              {passada.status === 'parqueada' ? 'Você deixou para depois.' : passada.status === 'recusada' ? 'Você disse não.' : ['Você aprovou.', passada.estado?.detalhe].filter(Boolean).join(' ')}
            </p>
            {passada.mensagem?.texto && <p className="mt-3 whitespace-pre-line break-words rounded-[8px] bg-muted px-3.5 py-3 text-[length:var(--fs-4)]">{passada.mensagem.texto}</p>}
          </div>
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
