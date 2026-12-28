---
id: modules-associacoes-pages-associacoes-cadastropelolink-casos
casos: Associações · Cartaz do cadastro pelo link · /associacoes/{id}/cadastro-pelo-link
irmaos: CadastroPeloLink.charter.md (lei) · CadastroPeloLink.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
por_que: o QR é a porta da associação. Só quem cuida dela pode ver e trocar.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — CadastroPeloLinkE1ContratoTest entra na lane verticais-pest (MySQL) neste PR."
related_us: [US-ASSOC-034]
---

# Casos de Uso & Aceite — Associações · Cartaz do cadastro (`/associacoes/{id}/cadastro-pelo-link`)

> **Âncora:** E1-01 · ADR 0478.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ACQ-01 | o cartaz mostra o link e o QR só para quem edita | must | `CadastroPeloLinkE1ContratoTest` |
| UC-ACQ-02 | a 99 não vê a associação da 98 (404) | must | `CadastroPeloLinkE1ContratoTest` |
| UC-ACQ-03 | quem pediu para entrar e não recebeu o WhatsApp aparece para a associação | must | `CadastroPeloLinkE1ContratoTest` |

## UC-ACQ-01 · Cartaz para quem edita · `must`

- **Dado** um usuário com `associacoes.editar` e alcance sobre a associação,
- **Quando** abre o cartaz,
- **Então** vê o link `/associacoes/entrar/{codigo}` e o QR; quem só lê recebe 403.
- **Status:** 🧪

## UC-ACQ-02 · Cada empresa só a sua `[T0]` · `must`

- **Dado** a associação da 98,
- **Quando** um usuário da 99 abre o cartaz dela,
- **Então** recebe 404.
- **Status:** 🧪

## UC-ACQ-03 · Falta confirmar · `must`
- **Persona:** secretaria da associação, sem canal de WhatsApp ligado ou com o aviso que não chegou.
- **Aceite:** Dado um pedido pelo QR ainda sem confirmação · Então a tela mostra nome, celular, cidade, quando pediu e até quando vale, uma linha por pessoa, com o telefone para ligar. Some quando a pessoa confirma, o pedido vence (48 h) ou ela entra por outro caminho. No banco, nome e celular seguem cifrados. Só quem edita e tem alcance vê.
- **Âncora:** achado das jornadas de 2026-12-25; LGPD, art. 6º, III (só o necessário para o contato).
- **Teste:** `Modules/Associacoes/Tests/Feature/CadastroPeloLinkE1ContratoTest.php`
- **Status: 🧪**
