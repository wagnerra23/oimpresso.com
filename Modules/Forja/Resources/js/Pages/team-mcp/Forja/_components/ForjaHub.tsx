// ForjaHub — topo das telas do time sob /forja/* e das absorvidas /team-mcp/*.
//
// 2026-12-22 · um topo só ([W]: "as abas da forja ? a forja pode melhorar" → "Pode fazer").
// "Decisões do dia" já usava o PageHeader canon com as abas da Jana, e "Aprovações" usava um
// cabeçalho próprio com duas abas: trocar de uma para a outra trocava o topo inteiro. Agora as
// duas usam o mesmo cabeçalho e a mesma lista de abas (`ghosts` da Jana, no
// `Modules/Jana/Http/Controllers/DataController.php`, a mesma que o sidebar mostra).
// Isto encerra, para este cabeçalho, a réplica do `forja-page.jsx` de 2026-09-02 (ADR 0388);
// sino, busca e "Novo issue" seguem, com os mesmos `data-testid`.
//
// As telas que não têm aba (Triagem, Trabalho, Saúde, MCP, Changelog…) mostram o mesmo topo sem
// aba acesa. As rotas delas seguem vivas.

import { Link, usePage } from '@inertiajs/react';
// O bundle do protótipo (Onda 1) vive AQUI, não no Cockpit: cada Page do hub é um chunk do Vite,
// e só o import no componente compartilhado garante o CSS em Aprovações, Trabalho, Gantt,
// Scorecard e CcSessions.
import '../../../../../../../../resources/css/cowork-forja-bundle.css';
import { Bell, Plus, Search } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';

const SUBTITULO_DA_FORJA =
  'Trabalho do time: aprovações, backlog, telas em andamento, tarefas, changelog e quem fez o quê.';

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
  /** pendências da mesa de Aprovações — número na aba "Aprovações" */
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
  const daPagina = usePage<{ pendencias?: number }>().props.pendencias;
  const naMesa = pendencias ?? daPagina;

  return (
    <div className="fj-hub" data-testid="forja-hub">
      <PageHeader
        title={active === 'aprovacoes' ? 'Aprovações' : 'Forja'}
        subtitle={active === 'aprovacoes' ? 'O que a equipe mandou e espera a sua decisão' : SUBTITULO_DA_FORJA}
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
        below={<ModuleTabs modulo="Jana" active={active} badges={{ aprovacoes: naMesa || null }} />}
      />
    </div>
  );
}
