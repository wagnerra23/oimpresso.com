# App — Aparelho para push (a Jana fala primeiro)

> Parte do contrato da API do app ([API-CONTRATO-v1.md](../API-CONTRATO-v1.md): regras gerais §0).
> Pedido [W] 2026-12-15 ("Sim, notificação"), D17 em `docs/lojas-app/DECISOES.md`.

`POST /api/app/push/dispositivo { token:string(≤255), plataforma:"android"|"ios" }` → `200 { ativo:true }`.
`DELETE /api/app/push/dispositivo { token }` → `200 { ativo:false }`. Erro de campo → `422 { erro:"validacao", campos }`.

- Qualquer usuário do app registra (a rota do Ponto, `/ponto/api/push/dispositivo`, segue só para quem bate ponto).
  Empresa e usuário vêm do token; o corpo não escolhe. Mesmos aparelhos e mesmo FCM do lembrete de ponto (ADR 0423),
  pelo contrato `App\Contracts\Notificacao\PushNoApp` que o Ponto implementa.
- O que chega ao dono (agendador `forja:motor:aviso-celular`, de 15 em 15 min), com título "Jana" e `data.url = "/jana"`:
  - resumo da manhã na hora do resumo, uma vez por dia: "Bom dia! N coisas precisam de você hoje. Primeiro: …";
  - decisão urgente nova, uma vez cada, das 09h às 22h: "Nova decisão: … Toque para ver.".
  Sem valor em reais: o texto aparece na tela bloqueada. Não depende do aviso no WhatsApp; vale com o motor ligado.
- Casos: UC-MOTOR-455..459 em `Modules/Forja/Resources/js/Pages/Forja/Motor/Celular.casos.md`.
