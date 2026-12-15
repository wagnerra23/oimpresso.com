// Faixa da tela única enquanto a IA não responde (UC-JUNICA-23). O estado vem do servidor
// (MonitorDaIa::estado), que conta as falhas da IA; aqui só se diz isso em português simples.

import { AlertTriangle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';

export type IaFora = { motivo: string; desde: string };

const MOTIVO: Record<string, string> = {
  sem_credito: 'por falta de crédito na conta da IA',
  chave_invalida: 'porque a IA recusou a chave de acesso',
  fora_do_ar: 'porque a IA está fora do ar',
};

/** "hoje às 14:05", "ontem às 09:30" ou "em 10/12 às 14:05". */
export function quandoParou(desde: string, agora: Date = new Date()): string {
  const d = new Date(desde);
  if (Number.isNaN(d.getTime())) return '';
  const hora = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  const dia = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const dias = Math.round((dia(agora) - dia(d)) / 86_400_000);
  if (dias === 0) return `hoje às ${hora}`;
  if (dias === 1) return `ontem às ${hora}`;
  return `em ${d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })} às ${hora}`;
}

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
