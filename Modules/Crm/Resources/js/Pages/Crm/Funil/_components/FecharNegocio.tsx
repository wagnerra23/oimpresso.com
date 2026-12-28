// Fechar negócio (US-CRM-100 e US-CRM-107): perder pede o motivo; ganhar, com contrato, pergunta o que foi prometido.

import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { Stack } from '@/Components/layout';
import { CrmGaveta } from '../../_components/CrmBlocos';
import { Campo, Escolha } from '../../_components/vendas';
import { brl, opcoesDe } from '../../_components/vendasUtil';

export interface DadosDoFechamento { motivo?: string; razao?: string; prometido?: string }

export function FecharNegocio({ titulo, quantos = 1, ganho, rotulo, motivos, pedePrometido, previsto, ocupado, onFechar, onConfirmar }: {
  titulo: string; quantos?: number; ganho: boolean; rotulo: string; motivos: Record<string, string>; pedePrometido: boolean;
  /** O contrato que nasce, ou o que falta para ganhar. Sem ele (quadro do funil), quem confere é o servidor. */
  previsto?: { falta: string | null; mensal: number; unico: number; pela_proposta: boolean } | null;
  ocupado?: boolean; onFechar: () => void; onConfirmar: (d: DadosDoFechamento) => void;
}) {
  const [motivo, setMotivo] = useState('');
  const [texto, setTexto] = useState('');
  const barrado = ganho ? previsto?.falta ?? null : null;
  const falta = (!ganho && motivo === '') || barrado !== null;
  return (
    <CrmGaveta
      titulo={`Marcar como ${rotulo.toLowerCase()}?`}
      subtitulo={quantos > 1 ? `${quantos} negócios` : titulo}
      onFechar={onFechar}
      rodape={
        <>
          <Button variant="outline" onClick={onFechar}>Cancelar</Button>
          <Button disabled={falta || ocupado} aria-describedby={falta ? 'fechar-falta' : undefined}
            onClick={() => onConfirmar(ganho ? { prometido: texto.trim() || undefined } : { motivo, razao: texto.trim() || undefined })}>
            {ocupado ? 'Salvando…' : 'Confirmar'}
          </Button>
        </>
      }
    >
      <Stack gap={4} className="px-[18px] pb-4">
        {!ganho && (
          <Campo id="fechar-motivo" rotulo="Por que perdemos?">
            <Escolha id="fechar-motivo" valor={motivo} aoMudar={setMotivo} opcoes={opcoesDe(motivos)} />
          </Campo>
        )}
        {barrado && <p id="fechar-falta" className="m-0 rounded-md border border-warning/40 bg-warning/10 p-3 text-sm">{barrado}</p>}
        {ganho && !barrado && previsto && (
          <p className="m-0 rounded-md bg-muted p-3 text-sm" data-contract="ganho-contrato">
            O contrato nasce com <strong className="font-medium tabular-nums">{brl(previsto.mensal)}</strong> por mês e <strong className="font-medium tabular-nums">{brl(previsto.unico)}</strong> uma vez{previsto.pela_proposta ? ', como o cliente aceitou.' : ', pelo valor confirmado. Se houver mensalidade, faça uma proposta antes.'}
          </p>
        )}
        {(!ganho || pedePrometido) && !barrado && (
          <Campo id="fechar-texto" rotulo={ganho ? 'O que foi prometido ao cliente?' : 'Detalhe (opcional)'}
            ajuda={ganho ? 'Vai para o contrato e para quem faz a implantação. Escreva prazo, função e condição combinados.' : undefined}>
            <Textarea id="fechar-texto" rows={4} maxLength={ganho ? 5000 : 500} value={texto} onChange={(e) => setTexto(e.target.value)} />
          </Campo>
        )}
        {ganho && !pedePrometido && <p className="m-0 text-sm text-muted-foreground">O negócio sai do funil em aberto. Se foi engano, dá para reabrir na página dele.</p>}
        {falta && !barrado && <p id="fechar-falta" className="m-0 text-xs text-muted-foreground">Escolha o motivo para continuar.</p>}
      </Stack>
    </CrmGaveta>
  );
}
