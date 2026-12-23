// ForjaHub — topo das telas da equipe, sob /forja/* e /team-mcp/*, que são abas de Chamados.
//
// 2026-12-22 · ADR 0507 ([W]: "o módulo Forja vai se tornar Chamados"). Título, abas e sub-telas
// são os do módulo Chamados, os mesmos da Entrada (/voz-do-cliente). A lista de abas é a do menu
// (`ghosts` do item "Chamados"); em que aba cada tela mora está em `@/Lib/abas-chamados`.
// "Decisões do dia" é da Jana e não passa por aqui.

import { Link, usePage } from '@inertiajs/react';
// O bundle do protótipo (Onda 1) vive AQUI, não no Cockpit: cada Page do hub é um chunk do Vite,
// e só o import no componente compartilhado garante o CSS em Aprovações, Trabalho, Gantt,
// Scorecard e CcSessions.
import '../../../../../../../../resources/css/cowork-forja-bundle.css';
import { Bell, Plus, Search } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import SubNav from '@/Components/shared/SubNav';
import { ABA_DA_TELA, MODULO_CHAMADOS, SUBTITULO_DA_ABA, TELAS_DA_ABA, temAba } from '@/Lib/abas-chamados';

// Abre a command palette global (dona do AppShellV2, atalho ⌘K) sintetizando o
// keydown que o shell escuta no window.
function openCommandPalette() {
  window.dispatchEvent(
    new KeyboardEvent('keydown', { key: 'k', metaKey: true, ctrlKey: true, bubbles: true }),
  );
}

export default function ForjaHub({
  active,
  triagemCount,
  pendencias,
}: {
  active: string;
  /** contagem viva da fila de triagem — vai pro sino (é a "minha fila" do protótipo) */
  triagemCount?: number;
  /** o que espera decisão — número na aba "Aprovar" */
  pendencias?: number;
}) {
  const sino = triagemCount ?? 0;

  // A contagem também desce como prop DA PÁGINA em todo controller do hub (Onda 1 do
  // export, §3.1): no protótipo o badge vive no destino Aprovações em TODA view — é o
  // que avisa que há algo esperando decisão enquanto você está em OUTRA tela. Ler daqui
  // evita repetir a prop nas 9 Pages e faz a próxima do hub nascer com o badge.
  // A prop explícita VENCE: `Aprovacoes/Index` já tem a fila em mãos e passa o número
  // que ela mesma mostra, sem esperar o 2º round-trip do defer.
  // O hook vem ANTES do `??`: `a ?? usePage()` só chamaria o hook quando `a` fosse
  // nulo — chamada condicional, que quebra a regra dos hooks do React.
  const { props } = usePage<{ pendencias?: number }>();
  const naMesa = pendencias ?? props.pendencias;

  const aba = ABA_DA_TELA[active] ?? '';
  // Só mostra a sub-tela que a pessoa pode abrir: a Entrada dos clientes tem permissão própria.
  const telas = (TELAS_DA_ABA[aba] ?? []).filter((t) => t.value !== 'clientes' || temAba(props, 'entrada'));

  return (
    <div className="fj-hub" data-testid="forja-hub">
      <PageHeader
        title="Chamados"
        subtitle={SUBTITULO_DA_ABA[aba]}
        actions={
          <>
            <button type="button" className="fj-bell" title="Minha fila" aria-label="Minha fila" data-testid="forja-sino">
              <Bell size={14} strokeWidth={1.7} />
              {sino > 0 && <span className="fj-bell-badge">{sino}</span>}
            </button>

            <button type="button" className="fj-kbtn" onClick={openCommandPalette} title="Paleta de comandos" aria-label="Buscar (⌘K)" data-testid="forja-busca">
              <Search size={11} />
              Buscar
              <kbd>⌘K</kbd>
            </button>

            <Link href="/forja/triagem" className="os-btn primary" data-testid="forja-novo-issue">
              <Plus size={11} />
              Novo issue
            </Link>
          </>
        }
        below={<ModuleTabs modulo={MODULO_CHAMADOS} active={aba} badges={{ aprovar: naMesa || null }} />}
      />
      {telas.length > 1 && (
        <SubNav variant="segmented" ariaLabel="Telas desta aba" items={telas} className="mx-6 mt-4" />
      )}
    </div>
  );
}
