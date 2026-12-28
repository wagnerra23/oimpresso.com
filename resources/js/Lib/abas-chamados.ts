// Chamados, Equipe e Manutenção são três assuntos (ADR 0507, [W] 2026-12-22): Chamados é o que os clientes
// relataram, Equipe é o trabalho de dentro, Manutenção é a parte técnica. As abas da Equipe vêm do servidor
// (`ghosts` do item "Equipe", VozDoCliente\DataController::abasDaEquipe); as da Manutenção, do Superadmin.

export const MODULO_EQUIPE = 'Equipe';

/** Chave que cada tela passa ao <ForjaHub> → aba da Equipe acesa. */
export const ABA_DA_EQUIPE: Record<string, string> = {
  trabalho: 'lista',
  tarefas: 'lista',
  backlog: 'lista',
  triagem: 'lista',
  aprovacoes: 'lista',
  quadro: 'quadro',
  'roadmap-gantt': 'planejamento',
  changelog: 'entregas',
  desenvolvimento: 'desenvolvimento',
};

/** Telas técnicas: moram em Manutenção. */
export const TITULO_DA_MANUTENCAO: Record<string, string> = {
  saude: 'Saúde do sistema',
  mcp: 'MCP',
  handoffs: 'MCP',
  integrador: 'Integrador',
  equipe: 'Acesso ao MCP',
  cc: 'Sessões do Claude',
};

export interface ItemDoMenu { label: string; href?: string; ghosts?: { key: string; label: string; href: string }[] }

export const menuDe = (props: unknown): ItemDoMenu[] => (props as { shell?: { menu?: ItemDoMenu[] } })?.shell?.menu ?? [];

/** A pessoa abre as telas da Equipe? Lê o mesmo menu que ela vê. */
export const temEquipe = (props: unknown): boolean => menuDe(props).some((i) => i.label === MODULO_EQUIPE);

/** Os módulos que a pessoa enxerga, para dizer de qual é o chamado. */
export const modulosDoMenu = (props: unknown): string[] =>
  menuDe(props).map((i) => i.label.trim()).filter((l) => !['Chamados', MODULO_EQUIPE, 'Super Admin'].includes(l));
