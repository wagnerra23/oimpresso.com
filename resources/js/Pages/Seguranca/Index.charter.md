---
id: resources-js-pages-seguranca-index-charter
page: /seguranca
component: resources/js/Pages/Seguranca/Index.tsx
related_prototype: n/a (herda PT-01 Lista e PT-02 Formulário; tela nova sem protótipo)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: User
related_us: [US-USER-004]
related_adrs: [93, 104, 358]
tier: A
charter_version: 1
---

# Page Charter — /seguranca (DRAFT)

> Casos: [`Index.casos.md`](./Index.casos.md). Serviços: `App\Services\Acesso`. Tudo nasce desligado.

## Mission

O administrador decide quem entra na empresa, de onde e com que regra, vê quem está conectado e encerra o que não reconhece.

## Goals

- **Regras:** segundo fator (livre, todos ou por função), dia e horário, rede, senha (tamanho, validade, repetição). Horário e rede têm prévia de quem ficaria de fora.
- **Pessoas:** data para o acesso acabar; substituto temporário; desligar o segundo fator de quem perdeu o celular; encerrar as conexões.
- **Quem pode o quê:** o que uma pessoa pode e quem tem uma permissão, com os nomes do formulário de função, e a planilha para conferência.
- **Revisão:** revisão periódica com decisão por pessoa e fechamento assinado, tarefas que convém separar e área sem uso em cada função.
- **Cadastros:** o que foi excluído em 90 dias, com volta, e quem abriu cadastro (com a regra ligada).
- **Conectados:** sessões do sistema e acessos do aplicativo, com encerrar.
- **Entradas:** histórico com filtro, planilha e o que foi fora do comum em 7 dias.
- **Suporte:** cada entrada da equipe do sistema na conta, com motivo; e, se a empresa quiser, só depois do sim dela, com prazo.
- **Meus dados:** cópia de tudo da empresa em planilhas, com a senha de novo e prazo para baixar. Só com `backup.exportacao_empresa.enabled`. Também o dono da conta e as funções em arquivo.
- **Nota:** o que falta para a empresa ficar mais segura.

## Non-Goals

- ❌ Mostrar ou guardar senha digitada, segredo do segundo fator ou identificador de sessão.
- ❌ Aplicar horário ou rede a administrador: a empresa nunca se tranca para fora.
- ❌ Listar o usuário central do programa de mesa.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Só administrador da empresa abre e grava | `SegurancaController::empresa` |
| R2 | Tudo filtra pela empresa da sessão | `SegurancaController`, `Aparelhos`, `HistoricoDeEntradas` |
| R3 | Empresa sem linha em `acesso_regras` segue como antes | `RegrasDaEmpresa::PADRAO` |
| R4 | A última conta de administrador não recebe data para acabar | `SegurancaController::pessoa` |
| R5 | Toda mudança de regra fica na auditoria, com antes e depois | `RegistroDeAcesso` |
