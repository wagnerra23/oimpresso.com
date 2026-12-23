// As abas do módulo Chamados e onde cada tela mora (ADR 0507). A lista de abas vem do servidor
// (`ghosts` do item "Chamados", VozDoCliente\DataController::abas); aqui fica só o que é da tela.

import type { SubNavItem } from '@/Components/shared/SubNav';

export const MODULO_CHAMADOS = 'Chamados';

/** Chave que cada tela passa ao <ForjaHub> → aba acesa. */
export const ABA_DA_TELA: Record<string, string> = {
  triagem: 'entrada',
  aprovacoes: 'aprovar',
  trabalho: 'andamento',
  backlog: 'andamento',
  quadro: 'andamento',
  tarefas: 'andamento',
  changelog: 'concluidos',
  'roadmap-gantt': 'planejamento',
  saude: 'tecnico',
  mcp: 'tecnico',
  handoffs: 'tecnico',
  integrador: 'tecnico',
  equipe: 'tecnico',
  cc: 'tecnico',
};

export const SUBTITULO_DA_ABA: Record<string, string> = {
  entrada: 'O que chegou e ainda não foi aceito',
  aprovar: 'O que a equipe aceitou e espera a sua decisão',
  andamento: 'O que está na fila ou sendo feito',
  concluidos: 'O que foi entregue',
  planejamento: 'O que vem depois, no tempo',
  tecnico: 'Ferramentas da equipe',
};

/** Telas dentro de uma aba. `value` é a chave da tela. */
export const TELAS_DA_ABA: Record<string, SubNavItem[]> = {
  entrada: [
    { value: 'clientes', label: 'Dos clientes', href: '/voz-do-cliente', inertia: true },
    { value: 'triagem', label: 'Da equipe', href: '/forja/triagem', inertia: true },
  ],
  tecnico: [
    { value: 'saude', label: 'Saúde', href: '/forja/saude', inertia: true },
    { value: 'mcp', label: 'MCP', href: '/forja/mcp', inertia: true },
    { value: 'equipe', label: 'Equipe', href: '/team-mcp/team', inertia: true },
    { value: 'cc', label: 'Sessões', href: '/team-mcp/cc-sessions', inertia: true },
  ],
};

interface ItemDoMenu { label: string; ghosts?: { key: string }[] }

/** A pessoa tem esta aba? Lê o mesmo menu que desenha as abas. */
export function temAba(props: unknown, key: string): boolean {
  const menu = (props as { shell?: { menu?: ItemDoMenu[] } })?.shell?.menu ?? [];
  return !!menu.find((i) => i.label === MODULO_CHAMADOS)?.ghosts?.some((g) => g.key === key);
}
