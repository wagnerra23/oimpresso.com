---
id: resources-js-pages-suprimentos-regras-charter
page: /suprimentos/regras
component: resources/js/Pages/Suprimentos/RegrasPorEmpresa.tsx
related_prototype: n/a (sem desenho próprio; segue a tela de funções da oficina por empresa)
related_us: [US-ESTOQUE-015]
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Estoque
related_adrs: [93, 104]
tier: A
charter_version: 1
---

# Page Charter: /suprimentos/regras (DRAFT)

## Mission
Quem cuida da plataforma liga as regras de compra, estoque e fabricação, empresa por empresa, vendo antes quem perderia algo que usa hoje.

## Goals (faz)
- Mostrar as empresas que têm regra ligada e achar as outras pelo nome ou número.
- Dizer, em cada regra, o que muda; as ligadas vêm primeiro.
- Deixar desligada, com o nome de quem seria afetado, a regra que tiraria de alguém o que usa hoje.
- Guardar quem mudou, quando e o que era antes.

## Non-Goals (não faz)
- Não aparece para a empresa cliente: só `superadmin`.
- Não muda permissão, pacote nem dado gravado.
- Não liga em todas as empresas nem todas as regras de uma vez.

## UX targets
- No celular, o texto da regra quebra a linha e a chave fica à direita, sem rolar para o lado.

## Automation hooks
- `POST /suprimentos/regras/{empresa}` devolve a empresa já conferida de novo.
- `php artisan suprimentos:regras` passa pela mesma conferência.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca oferecer um jeito de forçar a regra que tem motivo contra.
- Nunca usar a empresa da sessão: ela vem no endereço.
