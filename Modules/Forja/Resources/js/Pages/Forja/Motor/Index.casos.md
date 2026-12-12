---
id: resources-js-pages-forja-motor-index-casos
casos: Forja · motor de decisão · /forja/motor
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-12"
---

# Casos de uso — /forja/motor

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Persona: **dono da empresa**. Todos nascem 🧪: os testes rodam só no CI.

## UC-MOTOR-01 · O dono vê só as sugestões da própria empresa
Dado duas empresas com títulos vencidos, quando o ciclo roda para cada uma, cada empresa só tem tarefas com os próprios clientes e o limiar vem do próprio faturamento.
Status: 🧪 (`Tests/Feature/Motor/MotorIsolamentoTest.php`)

## UC-MOTOR-02 · Rodar de novo no mesmo dia não duplica
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-03 · Ninguém decide tarefa de outra empresa
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-04 · Recusar pede motivo
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-05 · Cliente com OS atrasada não recebe cobrança
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-06 · O motor aprende só com o que o dono aprovou, e na empresa certa
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-07 · Grupo de controle nunca vira proposta
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-08 · Nada é enviado a cliente nesta fase
Status: 🧪 (`MotorArquiteturaTest.php`)
