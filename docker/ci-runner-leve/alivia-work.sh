#!/usr/bin/env bash
# Hook ACTIONS_RUNNER_HOOK_JOB_COMPLETED: roda depois de cada job.
# O runner baixa as actions ANTES do hook de início (limpa-workspace.sh). Com o tmpfs do
# _work cheio, esse download cai com "Can't use 'tar -xzf' ... No space left on device", o
# hook de início nunca roda e a vaga não se recupera. Pior: ela devolve cada job em segundos
# e por isso pega mais jobs que as outras. Medido 2026-12-24 na vaga 4 (PR #13388): todas as
# falhas dos dois últimos commits eram dela, e as outras vagas passavam.
# Aqui, no fim do job, se o _work passou do teto, sai o que o próximo job refaz sozinho: o
# checkout e, se ainda não bastar, o cache de ferramentas. Falha aqui não derruba o job.
set -uo pipefail
work="${ALIVIA_WORK_DIR:-/home/runner/_work}"
teto="${ALIVIA_WORK_TETO:-70}"
uso() { df --output=pcent "$work" | tail -1 | tr -dc 0-9; }

[ -d "$work" ] || exit 0
antes=$(uso)
[ "${antes:-0}" -ge "$teto" ] || exit 0
du -sm "$work"/* 2>/dev/null | sort -rn | head -5 | sed 's/^/alivia-work: MB /'

# _actions e _temp são do job que está terminando; o runner cuida dos dois.
find "$work" -mindepth 1 -maxdepth 1 -type d ! -name '_*' -exec rm -rf {} +
if [ "$(uso)" -ge "$teto" ]; then rm -rf "${work:?}/_tool"; fi
echo "alivia-work: _work em ${antes}% (teto ${teto}%), agora $(uso)%"
exit 0
