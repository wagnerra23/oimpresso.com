// O chamado tocado na lista de assuntos (UC-JUNICA-94): o que a pessoa escreveu e o que a equipe disse.
// Responder e "Ainda não resolveu" ficam na janela Reclamar ou sugerir, a mesma de todas as telas.
// Âncora de design: prototipo-ui/cowork/Wagner/jana-unica-page.jsx (`chamados()`).

import { useEffect, useRef } from 'react';
import { Button } from '@/Components/ui/button';
import { abrirRelatar, type MeuChamado } from '@/Lib/chamados';
import { Fala } from './DecisaoNaConversa';
import { tituloDoChamado } from './linhasDaLista';

export default function ChamadoNaConversa({ c }: { c: MeuChamado }) {
  const aqui = useRef<HTMLDivElement>(null);
  // Entre chaves: no Chrome novo `scrollIntoView` devolve uma promessa, e o React a chamaria como limpeza (tela branca).
  useEffect(() => {
    void aqui.current?.scrollIntoView?.({ block: 'nearest' });
  }, [c.id]);
  const pergunta = c.situacao === 'pergunta';
  const daEquipe = pergunta ? c.conversa.filter((m) => m.equipe).at(-1)?.texto : c.resposta;

  return (
    <div ref={aqui} data-contract="jana-chamado-na-conversa">
      <Fala>
        <h2 className="text-lg font-semibold">{tituloDoChamado(c)}</h2>
        <p className="whitespace-pre-line break-words text-[length:var(--fs-4)] text-muted-foreground">Você escreveu: “{c.texto}”</p>
        {daEquipe && (
          <p className="whitespace-pre-line break-words">
            <b>{pergunta ? 'Pergunta' : 'Resposta'} da equipe:</b> {daEquipe}
          </p>
        )}
        {(pergunta || c.pode_voltar || !daEquipe) && (
          <Button variant="outline" size="sm" className="self-start" onClick={() => abrirRelatar('meus')}>
            {pergunta ? 'Responder' : c.pode_voltar ? 'Ainda não resolveu' : 'Ver o chamado'}
          </Button>
        )}
      </Fala>
    </div>
  );
}
