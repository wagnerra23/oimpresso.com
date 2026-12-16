# App — Aviso da Jana ao dono, sem Firebase

> Parte do contrato da API do app ([API-CONTRATO-v1.md](../API-CONTRATO-v1.md): regras gerais §0).
> Pedido [W] 2026-12-15 ("Sim, notificação"; "Manter sem Firebase"). Segue a [ADR 0428](../../../decisions/0428-app-das-lojas-avisos-sem-firebase-centrifugo.md).

- O agendador `forja:motor:aviso-celular` (de 15 em 15 min) grava o aviso em `notifications`, do usuário dono:
  - resumo da manhã na hora do resumo, uma vez por dia: "Bom dia! N coisas precisam de você hoje. Primeiro: …";
  - decisão urgente nova, uma vez cada, das 09h às 22h: "Nova decisão: … Toque para ver.".
  Sem valor em reais. Vale com o motor ligado; não depende do aviso no WhatsApp.
- O app lê pela rota que já existe, `GET /api/app/notificacoes` (§6.1): `origem: "IA"`, `destino: { tipo: "jana", id: null }`
  → o toque abre a conversa com a Jana. Na web, o sino mostra "Jana: …" e leva à tela do motor.
- Com o app fechado: o app agenda uma **notificação local** diária na `hora_resumo` (campo de `GET /api/app/motor/cartoes`).
  Nenhum serviço do Google no caminho; nenhum aparelho é registrado no servidor.
- Casos: UC-MOTOR-455..459 em `Modules/Forja/Resources/js/Pages/Forja/Motor/Celular.casos.md`.
