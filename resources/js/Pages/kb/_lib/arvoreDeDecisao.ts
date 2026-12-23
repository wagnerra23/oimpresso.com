import type { MockTroubleshooter, MockTreeStepFlat } from './mockData';
import type { KbDecisionTree } from './types';

/**
 * Converte a árvore que o controller manda (passos ligados por id) no formato do diálogo
 * (passos ligados por posição, começando em 0). A raiz é `root_step_id`; sem ela, o passo
 * de menor `position`. Ligação para passo inexistente vira fim de caminho (sem próxima).
 */
export function fromDecisionTree(tree: KbDecisionTree): MockTroubleshooter {
  const ordered = [...(tree.steps ?? [])].sort((a, b) => a.position - b.position);
  const rootIdx = ordered.findIndex((s) => s.id === tree.root_step_id);
  if (rootIdx > 0) ordered.unshift(...ordered.splice(rootIdx, 1));
  const indexById = new Map(ordered.map((s, i) => [s.id, i]));
  const flat_steps: MockTreeStepFlat[] = ordered.map((s, i) => ({
    position: i,
    question: s.question,
    yes_next: s.yes_next_step_id != null ? indexById.get(s.yes_next_step_id) : undefined,
    yes_fix: s.yes_fix ?? undefined,
    no_next: s.no_next_step_id != null ? indexById.get(s.no_next_step_id) : undefined,
    no_fix: s.no_fix ?? undefined,
  }));
  return {
    id: tree.id,
    business_id: tree.business_id,
    slug: tree.slug,
    title: tree.title,
    equip: tree.equip,
    when_to_use: tree.when_to_use,
    hue: tree.hue,
    status: tree.status,
    root_step_id: tree.root_step_id,
    flat_steps,
  };
}
