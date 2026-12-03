// Abas da PLATAFORMA (PR U2): o menu do superadmin, no máximo 6 itens, com o mesmo nome em todas as
// telas do hub — Painel · Clientes · Indicações · Leis e mapa · Acessos · Suporte. Painel e Clientes
// são do core (/plataforma); as outras quatro já existiam e ficam ligadas aqui. Link comum (<a>): três
// delas não são telas Inertia, e trocar de aba é trocar de tela.
import { BarChart3, Building2, FileLock2, LifeBuoy, Scale, UserPlus } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';

export const ABAS_DA_PLATAFORMA = [
  { chave: 'painel', rotulo: 'Painel', href: '/plataforma', icone: BarChart3 },
  { chave: 'clientes', rotulo: 'Clientes', href: '/plataforma/clientes', icone: Building2 },
  { chave: 'indicacoes', rotulo: 'Indicações', href: '/clinica-plataforma/indicacoes', icone: UserPlus },
  { chave: 'leis', rotulo: 'Leis e mapa', href: '/associacoes/leis', icone: Scale },
  { chave: 'acessos', rotulo: 'Acessos', href: '/suporte/log', icone: FileLock2 },
  { chave: 'suporte', rotulo: 'Suporte', href: '/suporte/empresas', icone: LifeBuoy },
] as const;

export type AbaDaPlataforma = (typeof ABAS_DA_PLATAFORMA)[number]['chave'];

export default function AbasDaPlataforma({ ativa }: { ativa: AbaDaPlataforma }) {
  return (
    <nav aria-label="Plataforma" data-contract="abas-da-plataforma">
      <Inline asChild gap={1} wrap className="border-b border-border">
        <ul>
          {ABAS_DA_PLATAFORMA.map(({ chave, rotulo, href, icone: Icone }) => (
            <li key={chave}>
              <a
                href={href}
                aria-current={chave === ativa ? 'page' : undefined}
                className={cn(
                  'inline-flex min-h-11 items-center gap-2 border-b-2 px-3 text-base',
                  chave === ativa ? 'border-primary font-semibold text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground',
                )}
              >
                <Icone className="size-4" aria-hidden="true" />
                {rotulo}
              </a>
            </li>
          ))}
        </ul>
      </Inline>
    </nav>
  );
}
