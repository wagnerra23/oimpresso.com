---
id: resources-js-pages-restaurante-reservas-index-casos
casos: Reservas · /bookings
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a reserva de outro negócio na tela é incidente Tier 0; ampliar em silêncio quem vê as reservas muda a regra de acesso do legado.
owner: wagner
last_run: "2026-11-03"
---

# Casos de Uso & Aceite — Reservas

> Thread `restaurante/playbook/03` (Reservas). Derivados do `BookingController`, do `RestaurantUtil::getBookingsForCalendar`
> e da Blade `restaurant.booking.index` (RUNBOOK-reservas) — não do `Index.tsx`.
> Teste: [`tests/Feature/Restaurante/ReservasContratoTest.php`](../../../../../tests/Feature/Restaurante/ReservasContratoTest.php),
> lane `acessos-pest.yml` (MySQL). A Blade está travada em `ReservasBaselineTest`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-RESV-01 · Com a flag ligada, a tela abre em React
- **Persona:** quem recebe ligação de cliente e confere as reservas do salão.
- **Aceite:** Dado `crud_all_bookings` e a flag `useV2RestauranteReservas` ligada · Quando faço `GET /bookings` como o
  browser faz (`X-Inertia` **e** `X-Requested-With`) · Então renderiza **`Restaurante/Reservas/Index`**.
- **Status: 🧪**

## UC-RESV-02 · Com a flag desligada, ou com `?classico=1`, a Blade continua
- **Aceite:** Dado a flag desligada · Quando faço `GET /bookings` · Então a resposta é a Blade
  `restaurant.booking.index` · E com a flag ligada e `?classico=1` também.
- **Status: 🧪**

## UC-RESV-03 · Só as reservas do meu negócio, com a situação · `[T0]`
- **Aceite:** Dado uma reserva minha `waiting` amanhã com mesa e atendente, uma de outro negócio e uma minha do mês
  passado · Quando a lista carrega (prop deferida `reservas`) · Então vejo a minha com cliente, mesa, atendente e
  situação `waiting` · E não vejo a alheia nem a do mês passado.
- **Status: 🧪**

## UC-RESV-04 · Com só `crud_own_bookings`, só as que eu criei · `[T0]`
- **Aceite:** Dado uma reserva que eu criei e outra que um colega criou comigo de atendente · Quando a lista carrega ·
  Então vejo a minha e não a do colega — a mesma regra do calendário da Blade (`ReservasBaselineTest`).
- **Status: 🧪**

## UC-RESV-05 · Nova reserva na gaveta, só com o que é do meu negócio · `[T0]`
- **Aceite:** Dado `crud_all_bookings` ou `crud_own_bookings` · Quando abro "Nova reserva" · Então as opções
  (`GET /bookings/create`) trazem só clientes, locais e mesas do meu negócio, com mesa e garçom por local · E ao salvar a
  reserva nasce no meu negócio, com a data do `datetime-local` (ISO) ou no formato da empresa (Blade) gravada igual ·
  E cliente, local, mesa ou usuário de outro negócio, mesa de outro local ou fim antes do início voltam 422 sem gravar.
- **Status: 🧪**

## UC-RESV-06 · Ver a reserva e mudar a situação · `[T0]`
- **Aceite:** Dado uma reserva da lista · Quando clico "Ver" e escolho outra situação · Então ela muda · E situação
  fora de aguardando/reservado/concluída/cancelada volta 422 · E a reserva de outro negócio, ou de colega quando só tenho
  `crud_own_bookings`, não muda (`success: 0`).
- **Status: 🧪**

## UC-RESV-07 · Excluir com confirmação · `[T0]`
- **Aceite:** Dado o detalhe da reserva · Quando confirmo "Excluir reserva" · Então ela sai · E a de outro negócio, ou de
  colega com só `crud_own_bookings`, fica.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Enviar notificação ao cliente na gaveta (hoje o detalhe leva à tela clássica) — falta antes de apagar a Blade.
- [BACKLOG] Unificar a regra de quem vê (calendário × reservas de hoje) — decisão [W].
- [BACKLOG] Calendário, se [W] quiser de volta.

## Trilha do tempo
- 2026-10-13 · [CL] criado com a F3 da thread `restaurante/playbook/03`.
- 2026-12-17 · [W+C] criar, ver, mudar situação e excluir nas gavetas (UC-RESV-05..07, ADR 0503); o store passa a conferir os ids do negócio.
