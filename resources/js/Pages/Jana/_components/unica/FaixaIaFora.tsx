// Faixa da tela única enquanto a IA não responde (UC-JUNICA-25). O estado vem do servidor
// (MonitorDaIa::estado), que conta as falhas da IA; aqui só se diz isso em português simples.

import { AlertTriangle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { quandoParou } from './quandoParou';

export type IaFora = { motivo: string; desde: string };

const MOTIVO: Record<string, string> = {
  sem_credito: 'por falta de crédito na conta da IA',
  chave_invalida: 'porque a IA recusou a chave de acesso',
  fora_do_ar: 'porque a IA está fora do ar',
};

export default function FaixaIaFora({ iaFora }: { iaFora: IaFora }) {
  const quando = quandoParou(iaFora.desde);
  const porque = MOTIVO[iaFora.motivo];
  return (
    <Alert data-contract="unica-ia-fora" className="border-warning/40 bg-warning-soft text-foreground [&>svg]:text-warning-fg">
      <AlertTriangle />
      <AlertTitle>A Jana não consegue responder agora</AlertTitle>
      <AlertDescription>
        A IA que ela usa parou de responder{quando ? ` ${quando}` : ''}{porque ? `, ${porque}` : ''}. Quando ela voltar, a
        Jana responde de novo.
      </AlertDescription>
    </Alert>
  );
}

/** A empresa chegou no limite de IA do mês (UC-IALIM-04). O texto vem do servidor, o mesmo de todas as funções com IA. */
export function FaixaLimiteDaIa({ mensagem }: { mensagem: string }) {
  return (
    <Alert data-contract="unica-limite-ia" className="border-warning/40 bg-warning-soft text-foreground [&>svg]:text-warning-fg">
      <AlertTriangle />
      <AlertTitle>Limite de IA do mês atingido</AlertTitle>
      <AlertDescription>{mensagem}</AlertDescription>
    </Alert>
  );
}
