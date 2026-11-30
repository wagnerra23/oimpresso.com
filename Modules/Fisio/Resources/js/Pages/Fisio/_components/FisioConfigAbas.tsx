// FisioConfigAbas — as seções dentro da aba "Configurações" do Fisio.
//
// Âncora: `ConfigWhatsApp.dc.html` e `ConfigAgendamentoOnline.dc.html`, que mostram
// "WhatsApp · Agendamento pelo app" como abas de uma mesma área. A "Primeira configuração"
// entra aqui também: antes era um item solto no menu lateral; tirá-la de lá sem pôr em
// outro lugar deixaria a tela sem porta de entrada.

import { Link } from '@inertiajs/react';
import { cn } from '@/Lib/utils';

export type SecaoConfig = 'whatsapp' | 'agendamento' | 'onboarding';

const SECOES: Array<[SecaoConfig, string, string]> = [
  ['whatsapp', 'WhatsApp', '/fisio/configuracoes/whatsapp'],
  ['agendamento', 'Agendamento pelo app', '/fisio/configuracoes/agendamento'],
  ['onboarding', 'Primeira configuração', '/fisio/onboarding'],
];

export default function FisioConfigAbas({ ativa }: { ativa: SecaoConfig }) {
  return (
    <nav aria-label="Seções de configuração" className="flex flex-wrap gap-1 px-6 pt-4" data-contract="fisio-config-abas">
      {SECOES.map(([k, rotulo, href]) => (
        <Link
          key={k}
          href={href}
          aria-current={k === ativa ? 'page' : undefined}
          className={cn(
            'rounded-md px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground',
            k === ativa && 'bg-muted font-semibold text-foreground',
          )}
        >
          {rotulo}
        </Link>
      ))}
    </nav>
  );
}
