// A Jana volta sozinha à conversa quando termina, com o resultado (RUNBOOK-tela-unica, "Seis
// mudanças", 4). Entra abaixo da decisão aberta, para o botão Sim não mudar de lugar.

import { router } from '@inertiajs/react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import ResultadoDoTrabalhoLongo from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/ResultadoDoTrabalhoLongo';
import type { TrabalhoDoGerente } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/tipos';
import { Fala } from './DecisaoNaConversa';
import { baixarPlanilha } from './planilha';
import { desfecho, guardarVista, naoVistas, vistas, type Desfecho } from './terminadas';

const FRASE: Record<Desfecho, string> = {
  terminei: 'Terminei:',
  pronto_para_decidir: 'O resultado está pronto, e falta você decidir:',
  parei: 'Parei no meio:',
};

function Aviso({ t, onVista }: { t: TrabalhoDoGerente; onVista: () => void }) {
  const [aberto, setAberto] = useState(false);
  const r = t.trabalho_longo?.relatorio ?? null;
  const cartoes = r?.propostas?.cartoes.length ?? 0;
  const texto = t.estado === 'parado' ? t.motivo : (r?.frase ?? t.resultado);
  return (
    <Fala>
      <p>
        {FRASE[desfecho(t)!]} <strong className="font-semibold">{t.titulo}</strong>
      </p>
      {texto && !aberto && <p className="text-muted-foreground">{texto}</p>}
      {aberto && <ResultadoDoTrabalhoLongo tarefa={t} />}
      <Inline wrap gap={2}>
        {r && (
          <Button size="sm" className="min-h-11 md:min-h-8" variant="outline" aria-expanded={aberto} onClick={() => setAberto((v) => !v)}>
            {aberto ? 'Recolher' : 'Ver o resultado'}
          </Button>
        )}
        {r && r.tabelas.length > 0 && (
          <Button size="sm" className="min-h-11 md:min-h-8" variant="outline" onClick={() => baixarPlanilha(t.titulo, r.tabelas)}>
            Baixar planilha
          </Button>
        )}
        {cartoes > 0 && t.estado === 'precisa_de_voce' && (
          <Button
            size="sm"
            className="min-h-11 md:min-h-8"
            variant="outline"
            onClick={() => {
              onVista();
              router.reload({ only: ['propostas', 'objetivos', 'decididas'] });
            }}
          >
            {cartoes === 1 ? 'Trazer a decisão' : `Trazer as ${cartoes} decisões`}
          </Button>
        )}
        <Button size="sm" className="min-h-11 md:min-h-8" variant="ghost" onClick={onVista}>
          Já vi
        </Button>
      </Inline>
    </Fala>
  );
}

export default function AvisoDeTermino({ trabalhos }: { trabalhos: TrabalhoDoGerente[] }) {
  const [jaVistas, setJaVistas] = useState(vistas);
  const avisos = naoVistas(trabalhos, jaVistas);
  const ref = useRef<HTMLDivElement>(null);
  const antes = useRef(avisos.length);

  // A conversa rola sozinha quando cresce. Aviso que chega depois não pode puxar a decisão debaixo do
  // dedo de quem ia tocar em Sim: a rolagem volta para onde estava.
  useLayoutEffect(() => {
    const chegou = avisos.length > antes.current;
    antes.current = avisos.length;
    let rola = ref.current?.parentElement ?? null;
    while (rola && !/auto|scroll/.test(getComputedStyle(rola).overflowY)) rola = rola.parentElement;
    if (!chegou || !rola) return;
    const alvo = rola;
    const topo = alvo.scrollTop;
    // No segundo quadro: no primeiro a conversa ainda mede o conteúdo novo e desceria de novo.
    let id = requestAnimationFrame(() => {
      id = requestAnimationFrame(() => {
        alvo.scrollTop = topo;
      });
    });
    return () => cancelAnimationFrame(id);
  }, [avisos.length]);

  return (
    <Stack ref={ref} gap={0} role="status" aria-label="O que a Jana terminou" data-contract="jana-terminou">
      {avisos.map((t) => (
        <Aviso key={t.id} t={t} onVista={() => setJaVistas(guardarVista(t))} />
      ))}
    </Stack>
  );
}
