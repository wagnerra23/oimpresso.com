---
paths:
  - "scripts/governance/**"
  - "scripts/qa/**"
  - "scripts/design/**"
  - ".claude/hooks/**"
  - ".claude/skills/**"
  - ".claude/agents/**"
  - ".claude/workflows/**"
  - ".github/workflows/**"
  - "memory/LICOES_CODE.md"
  - "memory/licoes-rejeitadas.md"
  - "memory/proibicoes.md"
---

# Rule path-scoped — antes de propor mecanismo, leia o limite da lápide

> Carrega ao tocar onde nascem gates, hooks, scripts de governança, skills e workflows. O índice com o **título** de cada lápide §5 está em `memory/proibicoes-essencial.md` (sob demanda desde a [ADR 0512](../../memory/decisions/0512-abertura-so-com-o-que-vale-para-toda-tarefa.md); antes ia no boot, [ADR 0492](../../memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md)); o **limite** (a regra que previne) mora no §5 de [`memory/proibicoes.md`](../../memory/proibicoes.md).

## Regra

1. Antes de propor ou escrever gate, hook, lint, catraca, sonda, script ou workflow novo, procure o tema no índice de lápides e no §5 do `proibicoes.md`:
   ```bash
   grep -n "^### 20" memory/proibicoes.md | grep -i "<palavra do tema>"
   ```
2. Achou lápide do tema: leia o bloco **"O limite"** dela antes de seguir. Se ela mata a ideia, cite a lápide (data + apelido) e não re-proponha.
3. Precisa do contexto inteiro (o que foi tentado, por que caiu, recibos): `memory/licoes-rejeitadas.md`, mesmo cabeçalho.
4. Lápide nova vai na fonte (`memory/licoes-rejeitadas.md`), depois `node scripts/governance/sec5-derive.mjs --write`. Nunca edite `proibicoes-essencial.md` à mão: ele é gerado.
