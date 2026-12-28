---
id: resources-js-pages-oficina-auto-vehicles-index-casos
casos: Frota dos clientes · /oficina-auto/veiculos
irmaos: Index.charter.md (lei) · ../../../../../memory/requisitos/OficinaAuto/SDD-tela-ordem-servico-v1.0.md (§6 CU)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-23"
last_run_ci: "0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (OficinaAuto · MySQL)"
related_us: [US-OFICINA-001, US-AUTO-001]
related_cu: [CU-OFI-02, CU-OFI-15]
---

# Casos de Uso & Aceite — Frota dos clientes (Index)

> **2026-12-23 — forma nova.** A tela seguiu o protótipo aprovado (`oficina-page.jsx` §Veiculos). Entraram
> UC-OVI-05 a 09; o UC-OVI-04 perdeu a parte da barra "Lista / Grade Avançada", que não existe mais.

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10561). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (OficinaAuto · MySQL)` disparada no branch, run
> [42228129702](https://github.com/wagnerra23/oimpresso.com/actions/runs/42228129702): `VehicleCrudTest` 6 testes, 13 asserções · `VehicleMultiTenantTest` 4 testes, 6 asserções, 0 skipped (verde). A rodada anterior no mesmo branch (42223940931) saiu skip-as-pass sem executar teste, porque o filtro da lane não olhava `resources/js/Pages/OficinaAuto/**`; corrigido no mesmo PR.

> **Nasce neste PR** (chip Onda 2 do passo 5, [ADR 0351](../../../../../memory/decisions/0351-sdd-from-source.md)).
> Deriva do §6 [`CU-OFI-02`/`CU-OFI-15`](../../../../../memory/requisitos/OficinaAuto/SDD-tela-ordem-servico-v1.0.md)
> e do fluxo **F10** do §5.3 — **não** do `Index.tsx`.
>
> ⚠️ **Piloto LIVE** (Martinho, ~91 veículos reais). Os casos **fotografam** o comportamento vivo.
>
> 📌 **Escopo desta tela:** a frota é **dos clientes** da oficina (o caminhão que entra pra
> conserto), não frota própria — é o que o `Index.charter.md` fixa.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.
> **O veredito é da lane** (G-7).
>
> ⚖️ **Força:** lane `PHP / Pest (OficinaAuto · MySQL)` — **ADVISORY**: reprova fica visível e
> **não bloqueia merge**.

## Rastreabilidade

| UC | O que defende | Peso | Âncora (CU/US) | Teste |
|---|---|---|---|---|
| UC-OVI-01 | a lista mostra a frota do meu negócio | must | CU-OFI-02 · US-OFICINA-001 | `VehicleCrudTest` · `ListaDeVeiculosTest` |
| UC-OVI-02 | veículo de outro negócio não aparece | must | CU-OFI-15 · US-AUTO-001 | `VehicleMultiTenantTest` · `ListaDeVeiculosTest` |
| UC-OVI-03 | remover um veículo preserva o histórico | must | CU-OFI-02 · US-OFICINA-001 | `VehicleCrudTest` |
| UC-OVI-04 | "/" leva à busca | should | CU-OFI-02 · US-OFICINA-001 | `tests/js/oficina-veiculos.test.tsx` |
| UC-OVI-05 | sei quem está na oficina agora | must | CU-OFI-02 · US-OFICINA-001 | `ListaDeVeiculosTest` · `tests/js/oficina-veiculos.test.tsx` |
| UC-OVI-06 | vejo a revisão vencida, por km ou por data | must | CU-OFI-02 · US-OFICINA-001 | `ListaDeVeiculosTest` · `tests/js/oficina-veiculos.test.tsx` |
| UC-OVI-07 | acho o veículo pela placa, modelo ou cliente | must | CU-OFI-02 · US-OFICINA-001 | `ListaDeVeiculosTest` · `tests/js/oficina-veiculos.test.tsx` |
| UC-OVI-08 | a lista não fica lenta com mais veículos | should | CU-OFI-02 · US-OFICINA-001 | `ListaDeVeiculosTest` |
| UC-OVI-09 | a linha abre a ficha | must | CU-OFI-02 · US-OFICINA-001 | `tests/js/oficina-veiculos.test.tsx` |

---

## UC-OVI-01 · Ver a frota que passa pela oficina
- **Persona:** atendente de balcão (antes de abrir a OS, confere se o veículo já está cadastrado).
- **Como usa:** abre a lista de veículos e procura pela placa.
- **Aceite:** Dado veículos cadastrados no negócio atual · Quando a lista é consultada · Então
  os veículos **daquele** negócio aparecem.
- **Regressão que defende:** lista vazia por scope mal aplicado — o atendente recadastra um
  veículo que já existe e o histórico de OS se parte em dois.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/VehicleCrudTest.php`
- **Status: 🧪**

## UC-OVI-02 · A frota de um cliente não aparece pro outro `[T0]`
- **Persona:** invariante multi-tenant ([ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
- **Aceite:** Dado veículos do negócio A · Quando a sessão é do negócio B · Então **nenhum** deles
  é listado.
- **Regressão que defende:** vazamento de placa/chassi entre oficinas — dado de cliente terceiro.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/VehicleMultiTenantTest.php`
- **Status: 🧪**

## UC-OVI-03 · Remover da lista não apaga a história
- **Persona:** atendente limpando cadastro antigo.
- **Aceite:** Dado um veículo com OS no passado · Quando é removido pela tela · Então ele sai da
  lista **mas o registro é preservado** (remoção reversível), de modo que as OS antigas continuam
  íntegras.
- **Regressão que defende:** apagar de verdade e deixar OS órfã — perda de histórico de serviço,
  que é o ativo do módulo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/VehicleCrudTest.php`
- **Status: 🧪**

## UC-OVI-04 · Achar um veículo pelo teclado
- **Persona:** atendente no balcão com o caminhão parado na porta.
- **Aceite:** Dado a lista de veículos · Quando aperta "/" fora de um campo · Então o foco vai para a busca (o atalho aparece no próprio campo). Quem já está digitando num campo não perde a barra.
- **Regressão que defende:** busca só pelo mouse.
- **Teste:** `tests/js/oficina-veiculos.test.tsx`
- **Status: 🧪**

## UC-OVI-05 · Saber quem está na oficina agora
- **Persona:** atendente ao telefone: "o meu caminhão está aí?".
- **Aceite:** Dado um veículo com OS aberta · Quando escolhe "Na oficina agora" · Então ele aparece com a etapa da OS. Quem só tem OS entregue, ou nunca veio, aparece como "Fora da oficina" em Todos. Cada opção mostra a contagem, e trocar de opção mantém a busca digitada.
- **Regressão que defende:** usar a situação antiga do cadastro, que ninguém atualiza, e responder errado ao cliente.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeVeiculosTest.php` · `tests/js/oficina-veiculos.test.tsx`
- **Status: 🧪**

## UC-OVI-06 · Ver a revisão vencida
- **Aceite:** Dado a próxima revisão marcada em km ou data · Quando o km da última visita passa do marcado, ou a data passa · Então a linha diz "vencida". O km é o da última OS que o informou; sem nenhuma, o do cadastro. Faltando até 3.000 km ou 30 dias, aparece em alerta. Sem marcação, "Não definida". Sem km para comparar, nada é dado como vencido.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeVeiculosTest.php` · `tests/js/oficina-veiculos.test.tsx`
- **Status: 🧪**

## UC-OVI-07 · Achar o veículo
- **Aceite:** Dado um cadastro com placa "ABC-1D23" · Quando digita com ou sem hífen, a segunda placa, a marca com o modelo ou o cliente · Então ele aparece. Veículo sem dono no cadastro é achado pelo cliente da OS dele. A busca espera parar de digitar e volta para a página 1.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeVeiculosTest.php` · `tests/js/oficina-veiculos.test.tsx`
- **Status: 🧪**

## UC-OVI-08 · A lista não fica lenta com mais veículos
- **Aceite:** Dado 2 ou 8 veículos na página · Quando a lista é montada · Então o número de consultas ao banco é o mesmo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeVeiculosTest.php`
- **Status: 🧪**

## UC-OVI-09 · Abrir a ficha pela linha
- **Aceite:** Dado a lista · Quando clica em qualquer ponto da linha · Então abre a ficha. A placa é um link de verdade, para teclado e nova aba. Sem permissão de cadastrar, não há "Novo veículo".
- **Teste:** `tests/js/oficina-veiculos.test.tsx`
- **Status: 🧪**

---

## Backlog (prosa honesta — vira UC quando ganhar teste que o cite)

- `[BACKLOG]` A placa no padrão visual brasileiro (diferencial registrado após feedback do cliente) segue
  sem teste de aparência.
