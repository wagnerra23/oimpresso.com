// ForjaHub — topo das telas da equipe (/forja/*) e das telas técnicas (/team-mcp/*, saúde, MCP, integrador).
//
// 2026-12-22 · ADR 0507 ([W]: "acho que precisa separar melhor os assuntos"). O trabalho de dentro é a
// Equipe; a parte técnica é da Manutenção, com as abas das outras telas da plataforma. Chamados tem tela
// própria (/voz-do-cliente) e "Decisões do dia" é da Jana: nenhum dos dois passa por aqui.

import { Link, usePage } from '@inertiajs/react';
// O bundle do protótipo (Onda 1) vive AQUI, não no Cockpit: cada Page do hub é um chunk do Vite,
// e só o import no componente compartilhado garante o CSS em Aprovações, Trabalho, Gantt,
// Scorecard e CcSessions.
import '../../../../../../../../resources/css/cowork-forja-bundle.css';
import { Bell, Plus, Search, SlidersHorizontal } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import SuperadminTabs from '@/Components/shared/SuperadminTabs';
import { Button } from '@/Components/ui/button';
import { useTudoNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import { ABA_DA_EQUIPE, MODULO_EQUIPE, TITULO_DA_MANUTENCAO, menuDe } from '@/Lib/abas-chamados';

// Abre a command palette global (dona do AppShellV2, atalho ⌘K) sintetizando o
// keydown que o shell escuta no window.
function openCommandPalette() {
  window.dispatchEvent(
    new KeyboardEvent('keydown', { key: 'k', metaKey: true, ctrlKey: true, bubbles: true }),
  );
}

/** O endereço da aba levando o que a pessoa filtrou; o Planejamento só recebe o que ele lê. */
function comFiltros(href: string, url: string, soEstes?: string[]): string {
  const [rota, fixos = ''] = href.split('?');
  const atuais = [...new URLSearchParams(url.split('?')[1] ?? '')].filter(([k]) => k !== 'visao' && (!soEstes || soEstes.includes(k)));
  const q = new URLSearchParams([...atuais, ...new URLSearchParams(fixos)]).toString();
  return q ? `${rota}?${q}` : rota!;
}

export default function ForjaHub({
  active,
  triagemCount,
  pendencias,
  novaTarefa,
  ajustes = false,
}: {
  active: string;
  /** quantas tarefas ainda não têm dono — número no sino */
  triagemCount?: number;
  /** o que espera decisão — número em "Aprovar" */
  pendencias?: number;
  /** Abre a janela "Nova tarefa" na própria lista (US-FORJA-030); sem ela, o botão leva à triagem. */
  novaTarefa?: () => void;
  /** Só o dono vê a porta dos Ajustes, onde se liga cada função. */
  ajustes?: boolean;
}) {
  // A contagem também desce como prop DA PÁGINA em todo controller do hub (Onda 1 do export, §3.1).
  // A prop explícita VENCE: `Aprovacoes/Index` passa o número que ela mesma mostra.
  // O hook vem ANTES do `??`: chamada condicional quebra a regra dos hooks do React.
  const { props, url } = usePage<{ pendencias?: number; filtrosGantt?: string[] }>();
  const naMesa = pendencias ?? props.pendencias ?? 0;
  const semDono = triagemCount ?? 0;

  const abas = menuDe(props).find((i) => i.label === MODULO_EQUIPE)?.ghosts ?? [];
  // Compara o endereço puro de cada aba. O <SubNav> faz a mesma conta, mas recebe o endereço já com os
  // filtros da lista, não reconhecia a aba e desenhava a faixa de novo.
  const abasNoAlto = useTudoNoShell(abas);

  if (TITULO_DA_MANUTENCAO[active]) {
    return (
      <div className="fj-hub" data-testid="forja-hub">
        <PageHeader title={TITULO_DA_MANUTENCAO[active]} below={<SuperadminTabs />} />
      </div>
    );
  }

  const noTrabalho = active === 'trabalho' || active === 'quadro';

  return (
    <div className="fj-hub" data-testid="forja-hub">
      <PageHeader
        title="Equipe"
        subtitle="O trabalho de dentro: o que está na fila, sendo feito e entregue"
        actions={
          <>
            <Link href="/forja/triagem" className="fj-bell" title="Tarefas sem dono" aria-label={`Tarefas sem dono${semDono ? `: ${semDono}` : ''}`} data-testid="forja-sino">
              <Bell size={14} strokeWidth={1.7} aria-hidden />
              {semDono > 0 && <span className="fj-bell-badge">{semDono}</span>}
            </Link>

            <button type="button" className="fj-kbtn" onClick={openCommandPalette} title="Buscar em todo o sistema" aria-label="Buscar (⌘K)" data-testid="forja-busca">
              <Search size={11} aria-hidden />
              Buscar
              <kbd>⌘K</kbd>
            </button>

            {(naMesa > 0 || active === 'aprovacoes') && (
              <Button asChild variant="outline" size="sm">
                <Link href="/forja/aprovacoes" aria-current={active === 'aprovacoes' ? 'page' : undefined} data-testid="forja-aprovar">
                  Aprovar{naMesa > 0 ? ` (${naMesa})` : ''}
                </Link>
              </Button>
            )}

            {ajustes && (
              <Button asChild variant="ghost" size="icon">
                <Link href="/forja/desenvolvimento/ajustes" aria-label="Ajustes da equipe" title="Ajustes da equipe" data-testid="forja-ajustes"><SlidersHorizontal aria-hidden /></Link>
              </Button>
            )}

            {novaTarefa ? (
              <Button size="sm" onClick={novaTarefa} data-testid="forja-nova-tarefa"><Plus aria-hidden />Nova tarefa</Button>
            ) : (
              <Button asChild size="sm">
                <Link href="/forja/triagem" data-testid="forja-novo-issue">
                  <Plus aria-hidden />
                  Nova tarefa
                </Link>
              </Button>
            )}
          </>
        }
        below={abas.length > 0 && !abasNoAlto && (
          <SubNav
            ariaLabel="Seções da Equipe"
            value={ABA_DA_EQUIPE[active] ?? ''}
            items={abas.map((a) => ({
              value: a.key,
              label: a.label,
              inertia: true,
              href: !noTrabalho ? a.href
                : a.key === 'planejamento' ? comFiltros(a.href, url, props.filtrosGantt ?? [])
                : a.key === 'entregas' ? a.href : comFiltros(a.href, url),
            }))}
          />
        )}
      />
    </div>
  );
}
