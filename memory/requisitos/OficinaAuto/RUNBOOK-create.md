# RUNBOOK — Pages OficinaAuto Create (V0 scaffold)

> **Tipo:** RUNBOOK MWART (ADR 0104 §F1 PLAN) — V0 placeholder
> **Status:** scaffold
> **Refs:** ADR 0137, SPEC.md US-OFICINA-001

## Telas cobertas

1. `resources/js/Pages/OficinaAuto/Vehicles/Create.tsx` — form criação de veículo
2. `resources/js/Pages/OficinaAuto/ServiceOrders/Create.tsx` — form criação de OS

## Contrato (V0)

### Vehicles/Create.tsx
- **Props:** `vehicleTypes: Record<string, string>`
- **Form fields obrigatórios:** `plate`, `vehicle_type` (default 'automovel')
- **Opcionais:** secondary_plate (Vargas case cavalo+reboque), chassis, secondary_chassis, year fields, renavam, engine, mileage, fuel, color, notes, contact_id
- **Submit:** POST `/oficina-auto/veiculos` (Inertia)
- **Redirect on success:** `/oficina-auto/veiculos/{id}`

### ServiceOrders/Create.tsx
Forma: `OsFormulario` em `prototipo-ui/cowork/Wagner/oficina-forms.jsx`, aprovada por [W] em 2026-12-22.
Contrato: `Create.charter.md` e `Create.casos.md` (UC-OCR-01 a 19, UC-OAG-04 e 05).

| Peça | Onde |
|---|---|
| Listas, último km e OS aberta | `Modules/OficinaAuto/Services/FormularioDaOs.php` (só leitura, por empresa) |
| Partes da tela, comuns à edição | `ServiceOrders/_components/formulario/*` + `EntryCheckinFields` + `CampoCliente` |
| Adiadas (`Inertia::defer`) | `historico` (último km, OS aberta) e `opcoes` (mecânicos, boxes) |
| Obrigatórios | veículo (tela e servidor) e relato (só na tela: a OS da venda e do app nasce sem) |
| Submit | POST `/oficina-auto/ordens-servico` |
| Testes | `FormularioDaOsTest` · `tests/js/oficina-os-formulario.test.tsx` · `tests/js/oficina-os-create-ux.test.tsx` |

#### O que saiu em 2026-12-24 e o que ficou no lugar

| Antes (gaveta de 720px) | Agora |
|---|---|
| Gaveta sobre tela vazia, fechar no X ou fora | Página no módulo, com as abas; Cancelar vai ao Pátio, ou à Agenda se veio dela |
| Lista suspensa de veículos por placa ou tipo | Busca por placa, segunda placa, modelo ou cliente; escolhido vira cartão |
| Links "Cadastrar veículo" (abaixo do campo e na busca vazia) | Um botão "Cadastrar veículo novo", mesma gaveta |
| Tipo de OS no topo | Último grupo, "Dados da OS", com o mesmo padrão |
| "Defeito / Observações", opcional | "Relato", obrigatório na tela, com atalhos |
| Combustível em % livre (régua) | Reserva, 1/4, 1/2, 3/4, Cheio, gravados como 10, 25, 50, 75 e 100 |
| Avarias só escritas à mão | Cinco comuns por toque + "Outra avaria" escrita |
| Mecânico e box só depois, no Pátio e na OS | Também na abertura, opcionais |
| Cliente sempre em branco | Vem com o dono do veículo; pode trocar |
| Botão "Criar OS" | "Abrir OS" |

Ficaram iguais: `?vehicle=`, `?agendamento=`, data de entrada, prazo com hora, avisos da empresa que ligou
funções, confirmação de km, resumo de erros, Ctrl+Enter e a pergunta antes de descartar.

#### Diferenças em relação ao protótipo

- **"Urgente, passa à frente na fila"** não entrou: não há coluna nem regra na fila.
- **Km da última visita** aparece como dica e não preenche o campo.
- **A mais que o protótipo:** cliente, tipo de OS, data de entrada, segunda placa e "Outra avaria", que já existiam.

## Não-goals V0

- ❌ NÃO integrar API CRLV (US-AUTO-002, Sprint 5+)
- ❌ NÃO autocomplete placa via SerPro
- ❌ NÃO upload de foto/CRLV scan (Sprint 4 — US-AUTO-012)
- ❌ NÃO multi-mecânico (Sprint 3 — US-AUTO-006)

## Validação backend (canon)

Server-side authoritative — todas regras no `VehicleController::store` e `ServiceOrderController::store`. Frontend só facilita UX.
