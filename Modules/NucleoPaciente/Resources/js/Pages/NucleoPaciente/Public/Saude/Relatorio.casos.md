---
id: modules-nucleopaciente-pages-nucleopaciente-public-saude-relatorio-casos
casos: Relatório para a consulta e meu histórico · /paciente/{token}/saude/relatorio
irmaos: Relatorio.charter.md (lei) · Relatorio.tsx (tela) · Associacoes/Public/Membro.casos.md (os UCs)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado de saúde da própria pessoa numa rota pública; o que é dela não pode vazar para a associação, para outro paciente ou para outra empresa.
owner: wagner
last_run: "2026-12-05"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-ASSOC-043]
---

# Casos de Uso & Aceite — Relatório para a consulta e meu histórico

> Os casos desta tela são **UC-AMB-45, UC-AMB-46, UC-AMB-48** e moram em
> [`Associacoes/Public/Membro.casos.md`](../../../../../../../Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md),
> onde estavam os bullets de backlog da US. Não são repetidos aqui para o mesmo id não ficar em dois
> arquivos. Teste: `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php`.
