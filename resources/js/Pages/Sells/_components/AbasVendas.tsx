import { usePage } from '@inertiajs/react';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { useTudoNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import { cn } from '@/Lib/utils';
import { ABAS_VENDAS, abasVisiveis, type AbaVenda, type ItemMenu } from './abasVendasDados';

/**
 * Barra de abas do módulo Vendas. Lista, ordem e regra de visibilidade: `abasVendasDados.ts`.
 *
 * Linhas e recuo iguais aos da barra da Fabricação (`FabricacaoAbas`, `.mfg-tabs`) e do
 * `.cli-moduletopnav` do protótipo ([L] 2026-12-10): linha em cima separando a barra do cabeçalho
 * e abas recuadas 24px, o mesmo `px-6` do título do `PageHeader`. Antes a barra saía encostada no
 * menu lateral e sem a linha de cima.
 *
 * A linha de baixo: dentro do `PageHeader` (slot `below`) ela é a borda do próprio cabeçalho. Fora
 * dele — lista de vendas e Caixa do dia, que têm o `.os-head` próprio — passe `linhaInferior`.
 */
export default function AbasVendas({ ativa, linhaInferior = false }: { ativa: AbaVenda; linhaInferior?: boolean }) {
  const props = usePage().props as {
    shell?: { menu?: ItemMenu[] };
    auth?: { can?: Record<string, boolean> };
  };
  const abas = abasVisiveis(ativa, props.shell?.menu, props.auth?.can);
  if (useTudoNoShell(abas)) return null;
  return (
    <div data-contract="tabs" className={cn('border-t border-[var(--border)] px-6', linhaInferior && 'border-b')}>
      <PageHeaderTabs
        ghosts={abas.map((a) => ({ ...a }))}
        activeGhostKey={ativa}
        maxVisible={ABAS_VENDAS.length}
      />
    </div>
  );
}
