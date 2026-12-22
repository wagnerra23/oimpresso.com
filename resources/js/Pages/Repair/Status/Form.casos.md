---
id: resources-js-pages-repair-status-form-casos
casos: Novo e editar status · /repair/status/create · /repair/status/{id}/edit
irmaos: Form.charter.md (lei) · Index.casos.md
tecnica: Caso de uso = narrativa do operador + criterio de aceite verificavel (Dado/Quando/Entao)
por_que: os botões da lista abriam a janela de erro do Inertia; o contrato fixa que eles abrem e salvam
owner: wagner
autor: "[C] 2026-12-22"
last_run: "2026-12-22"
---

# Casos de Uso & Aceite — Novo e editar status

> Derivados do [Form.charter.md](Form.charter.md), do protótipo `repair-status-form.jsx` e do
> `RepairStatusController` — não do `.tsx` ([§5 2026-06-05](../../../../../memory/proibicoes.md)).
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.

## UC-RSTFRM-01 · Os botões da lista abrem o formulário
- **Persona:** quem configura o fluxo da oficina.
- **Aceite:** Dado a lista de status · Quando clico "Adicionar status" ou "Editar" (visita Inertia,
  com `X-Inertia` e `X-Requested-With`) · Então recebo a página `Repair/Status/Form` — vazia no novo,
  com os dados no editar · E o status de outra empresa responde 404.
- **Regressão que defende:** antes de 2026-12-22 as duas rotas devolviam o fragmento de modal
  Blade e o Inertia abria a janela de erro (auditoria Repair, lote 0.3).
- **Teste:** `RepairStatusContratoTest` — *"UC-RSTIDX-11 · UC-RSTFRM-01"*.
- **Status: 🧪**

## UC-RSTFRM-02 · Salvar grava e volta para a lista
- **Aceite:** Dado o formulário preenchido · Quando salvo · Então o status é criado ou alterado na
  minha empresa e volto para `/repair/status` · E nome vazio fica no formulário com o erro, sem gravar
  · E o status de outra empresa não muda.
- **Teste:** `RepairStatusContratoTest` — *"UC-RSTIDX-12 · UC-RSTFRM-02"*.
- **Status: 🧪**
